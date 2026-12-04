<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('auth_users', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('email')->nullable();
            $table->string('encrypted_password')->nullable();
            $table->boolean('is_super_admin')->default(false);
            $table->timestamps();
        });
        Schema::create('public_user_roles', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('user_id');
            $table->string('role');
        });
        Schema::create('public_profiles', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('account_type')->default('traveler');
            $table->boolean('role_selected')->default(false);
            $table->boolean('is_blocked')->default(false);
            $table->timestamps();
        });
        Schema::create('public_user_contacts', function (Blueprint $table): void {
            $table->string('user_id')->primary();
            $table->string('phone')->nullable();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('public_profiles');
        Schema::dropIfExists('public_user_contacts');
        Schema::dropIfExists('public_user_roles');
        Schema::dropIfExists('auth_users');
        parent::tearDown();
    }

    public function test_traveler_role_is_returned_using_the_public_api_name(): void
    {
        $user = $this->createUser();
        $this->addRole($user, 'user');

        $this->actingAs($user)->getJson('/api/v1/auth/user')
            ->assertOk()->assertJsonPath('data.roles.0', 'traveler');
    }

    public function test_regular_users_cannot_access_admin_endpoints(): void
    {
        $user = $this->createUser();
        $this->addRole($user, 'user');

        $this->actingAs($user)->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_admin_can_change_roles_and_profile_account_type_together(): void
    {
        $admin = $this->createUser();
        $target = $this->createUser();
        $this->addRole($admin, 'admin');

        $this->actingAs($admin)->patchJson('/api/v1/admin/users/'.$target->id.'/roles', ['roles' => ['host']])
            ->assertOk()->assertJsonPath('data.roles.0', 'host')->assertJsonPath('data.account_type', 'host');

        $this->assertSame(['host'], DB::table('public_user_roles')->where('user_id', $target->id)->pluck('role')->all());
        $this->assertSame('host', DB::table('public_profiles')->where('id', $target->id)->value('account_type'));
        $this->actingAs($target)->getJson('/api/v1/auth/user')->assertJsonPath('data.roles.0', 'host');
    }

    private function createUser(): User
    {
        $user = new User();
        $user->forceFill(['id' => (string) Str::uuid(), 'email' => Str::uuid().'@example.test', 'is_super_admin' => false])->save();
        return $user;
    }

    private function addRole(User $user, string $role): void
    {
        DB::table('public_user_roles')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'role' => $role]);
    }
}
