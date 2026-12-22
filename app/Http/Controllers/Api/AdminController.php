<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\FeatureRequest;
use App\Models\Listing;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserContact;
use App\Models\Competition;
use App\Models\VolunteerRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function featurePrice()
    {
        return response()->json(['data' => [
            'amount_egp' => (int) config('services.paymob.feature_price_egp', 500),
            'currency' => 'EGP',
            'checkout_available' => app(\App\Services\PaymobService::class)->isConfigured(),
            'packages' => config('promotions.packages'),
        ]]);
    }

    public function listings(Request $request)
    {
        return ListingResource::collection(Listing::with('userByHostId.profileById')
            ->latest()->paginate(min((int) $request->integer('per_page', 100), 100)));
    }

    public function updateListingStatus(Request $request, Listing $listing)
    {
        $data = $request->validate(['status' => ['required', 'in:active,draft,blocked']]);
        if ($listing->type === 'stay' && $data['status'] === 'active' && $listing->ai_verification_status !== 'approved') {
            $listing->ai_verification_status = 'admin_approved';
            $listing->ai_verification_request_id = null;
            $listing->ai_verified_at = now();
        }
        $listing->update($data);
        return response()->json(['data' => $listing->refresh()]);
    }

    public function competitions(Request $request)
    {
        return response()->json(['data' => Competition::latest()->paginate(min((int) $request->integer('per_page', 100), 100))]);
    }

    public function updateCompetitionStatus(Request $request, Competition $competition)
    {
        $data = $request->validate(['status' => ['required', 'in:draft,upcoming,open,closed,completed,cancelled']]);
        $competition->update($data);
        return response()->json(['data' => $competition->refresh()]);
    }

    public function publicProfiles(Request $request)
    {
        $ids = array_filter(explode(',', (string) $request->query('ids', '')));
        $query = Profile::query()->select(['id', 'display_name', 'avatar_url', 'bio', 'account_type', 'created_at']);
        if ($ids) $query->whereIn('id', $ids); elseif ($request->user()) $query->whereKey($request->user()->id); else return response()->json(['data' => []]);
        return response()->json(['data' => $query->get()]);
    }

    public function hostListings(Request $request)
    {
        return ListingResource::collection(Listing::with('userByHostId.profileById')
            ->where('host_id', $request->user()->id)->latest()->paginate(100));
    }

    public function hostCompetitions(Request $request)
    {
        return response()->json(['data' => Competition::where('host_id', $request->user()->id)->latest()->paginate(100)]);
    }

    public function saveHostVerification(Request $request)
    {
        $data = $request->validate(['first_name' => ['required', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'], 'national_id' => ['required', 'digits:14'], 'id_front_path' => ['required', 'string', 'max:1024'], 'id_back_path' => ['required', 'string', 'max:1024']]);
        foreach (['id_front_path', 'id_back_path'] as $field) {
            $path = $data[$field];
            abort_unless(str_starts_with($path, 'identity-docs/'.$request->user()->id.'/') && \Illuminate\Support\Facades\Storage::disk(\App\Services\MediaStorage::documentsDisk())->exists($path), 422, 'Upload both identity documents before submitting verification.');
        }
        return response()->json(['data' => \App\Models\HostVerification::updateOrCreate(['user_id' => $request->user()->id], [...$data, 'status' => 'pending'])], 201);
    }

    public function hostVerifications(Request $request)
    {
        return response()->json(['data' => \App\Models\HostVerification::with('userByUserId.profileById')->latest()->paginate(min((int) $request->integer('per_page', 50), 100))]);
    }

    public function updateHostVerification(Request $request, \App\Models\HostVerification $verification)
    {
        $data = $request->validate(['status' => ['required', 'in:pending,approved,rejected']]);
        $verification->update($data);
        return response()->json(['data' => $verification->refresh()]);
    }

    public function users(Request $request)
    {
        $query = Profile::query()->with('userById');
        if ($request->filled('search')) $query->where('display_name', 'like', '%'.$request->string('search')->toString().'%');
        $profiles = $query->latest()->paginate(min((int) $request->integer('per_page', 30), 100));
        $phones = UserContact::whereIn('user_id', collect($profiles->items())->pluck('id'))->pluck('phone', 'user_id');
        $rows = collect($profiles->items())->map(function ($profile) use ($phones): array {
            $roles = $profile->userById?->userRoleByUserId()->pluck('role')
                ->map(fn (string $role) => \App\Models\UserRole::forApi($role)) ?? collect();
            if ($profile->userById?->is_super_admin && !$roles->contains('admin')) $roles->push('admin');

            return [...$profile->toArray(), 'email' => $profile->userById?->email, 'phone' => $phones[$profile->id] ?? null,
                'roles' => $roles->all()];
        });
        return response()->json(['data' => $rows, 'meta' => ['current_page' => $profiles->currentPage(), 'last_page' => $profiles->lastPage(), 'total' => $profiles->total()]]);
    }

    public function block(Request $request, string $user)
    {
        $data = $request->validate(['is_blocked' => ['required', 'boolean']]);
        $profile = Profile::findOrFail($user);
        abort_if($profile->id === $request->user()->id, 422, 'You cannot block your own account.');
        $profile->update(['is_blocked' => $data['is_blocked']]);
        User::whereKey($user)->update(['banned_until' => $data['is_blocked'] ? now()->addYears(20) : null]);
        return response()->json(['data' => $profile->refresh()]);
    }

    public function updateRoles(Request $request, User $user)
    {
        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', 'distinct', \Illuminate\Validation\Rule::in(['traveler', 'host', 'admin'])],
        ]);
        $roles = collect($data['roles'])->map(fn (string $role) => \App\Models\UserRole::forAccountType($role))->unique()->values();
        abort_if($user->id === $request->user()->id && !$roles->contains('admin') && !$request->user()->is_super_admin,
            422, 'You cannot remove your own admin access.');
        abort_if($user->is_super_admin && !$request->user()->is_super_admin, 403, 'Only a super admin can change a super admin account.');
        $accountType = $roles->contains('admin') ? 'admin' : ($roles->contains('host') ? 'host' : 'traveler');

        DB::transaction(function () use ($user, $roles, $accountType): void {
            $user->userRoleByUserId()->delete();
            foreach ($roles as $role) $user->userRoleByUserId()->create(['role' => $role]);
            Profile::updateOrCreate(['id' => $user->id], ['account_type' => $accountType, 'role_selected' => true]);
        });

        return response()->json(['data' => ['user_id' => $user->id, 'roles' => $roles->map(fn (string $role) => \App\Models\UserRole::forApi($role)), 'account_type' => $accountType]]);
    }

    public function featureRequests(Request $request)
    {
        $query = FeatureRequest::with('listingByListingId')->latest();
        if ($request->user()->hasRole('host') && !$request->user()->hasRole('admin')) $query->where('host_id', $request->user()->id);
        return response()->json(['data' => $query->paginate(min((int) $request->integer('per_page', 50), 100))]);
    }

    public function createFeatureRequest(Request $request)
    {
        $data = $request->validate([
            'listing_id' => ['required', 'uuid', 'exists:public_listings,id'],
            'package_code' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(config('promotions.packages')))],
            'send_day' => ['required_with:package_code', 'nullable', 'integer', 'between:1,7'],
        ]);
        $listing = Listing::findOrFail($data['listing_id']);
        abort_unless($listing->host_id === $request->user()->id && $listing->type === 'product', 403);
        if (isset($data['package_code'])) {
            abort_unless($listing->status === 'active' && filled($listing->category), 422, 'An active product with a category is required.');
        }
        $featureRequest = FeatureRequest::firstOrCreate(
            ['listing_id' => $listing->id, 'host_id' => $request->user()->id, 'status' => 'pending',
                'package_code' => $data['package_code'] ?? null, 'send_day' => isset($data['package_code']) ? $data['send_day'] : null],
            ['amount' => (int) (isset($data['package_code']) ? config('promotions.packages.'.$data['package_code'].'.price') : config('services.paymob.feature_price_egp', 500)), 'payment_method' => 'paymob', 'payment_status' => 'pending'],
        );
        return response()->json(['data' => $featureRequest], $featureRequest->wasRecentlyCreated ? 201 : 200);
    }

    public function createFeaturePaymentIntent(Request $request, FeatureRequest $featureRequest, \App\Services\PaymobService $paymob)
    {
        abort_unless($featureRequest->host_id === $request->user()->id, 403);
        abort_unless($featureRequest->status === 'pending' && $featureRequest->payment_status !== 'paid', 422, 'This feature request is no longer payable.');
        abort_unless($paymob->isConfigured(), 503, 'Electronic payments are not configured yet.');
        $phone = $request->user()->phone ?: UserContact::where('user_id', $request->user()->id)->value('phone');
        abort_unless($phone, 422, 'Add a phone number to your profile before paying.');
        $payment = DB::transaction(function () use ($featureRequest) {
            $locked = FeatureRequest::whereKey($featureRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending' && $locked->payment_status !== 'paid', 422, 'This feature request is no longer payable.');
            abort_if(\App\Models\Payment::where('feature_request_id', $locked->id)->where('status', 'pending')->where('expires_at', '>', now())->exists(), 409, 'A payment attempt is already pending.');
            return \App\Models\Payment::create([
                'feature_request_id' => $locked->id, 'provider' => 'paymob', 'status' => 'pending',
                'amount_cents' => $locked->amount * 100, 'currency' => 'EGP',
                'expires_at' => now()->addMinutes(30),
            ]);
        });
        try {
            $intent = $paymob->createCheckout($payment, $request->user(), 'ANA Refi feature request '.$featureRequest->id, rtrim(config('services.paymob.frontend_url'), '/').'/feature/'.$featureRequest->listing_id.'?featureRequestId='.$featureRequest->id);
            $payment->update(['intention_id' => $intent['intention_id'], 'paymob_order_id' => $intent['order_id']]);
        } catch (\Throwable $error) {
            $payment->update(['status' => 'failed']);
            \Illuminate\Support\Facades\Log::error('Paymob feature intention creation failed', ['payment_id' => $payment->id, 'reason' => $error->getMessage()]);
            return response()->json(['message' => $error->getMessage()], str_contains($error->getMessage(), 'not configured') || str_contains($error->getMessage(), 'PAYMOB_FRONTEND_URL') ? 503 : 502);
        }
        return response()->json(['data' => ['payment_id' => $payment->id, 'status' => $payment->status, 'amount_cents' => $payment->amount_cents, 'currency' => $payment->currency, 'checkout_url' => $intent['checkout_url']]], 201);
    }

    public function featurePaymentStatus(Request $request, FeatureRequest $featureRequest)
    {
        abort_unless($featureRequest->host_id === $request->user()->id || $request->user()->hasRole('admin'), 403);
        $payment = \App\Models\Payment::where('feature_request_id', $featureRequest->id)->latest()->first();
        return response()->json(['data' => ['request_status' => $featureRequest->status, 'payment_status' => $featureRequest->payment_status,
            'package_code' => $featureRequest->package_code, 'send_day' => $featureRequest->send_day,
            'attempt_status' => $payment?->status ?? 'unpaid', 'attempt_expires_at' => $payment?->expires_at,
            'amount_cents' => $featureRequest->amount * 100, 'currency' => 'EGP', 'requires_review' => $payment?->requires_review ?? false,
            'checkout_available' => app(\App\Services\PaymobService::class)->isConfigured()]]);
    }

    public function updateFeatureRequest(Request $request, FeatureRequest $featureRequest)
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected,pending'], 'admin_note' => ['sometimes', 'nullable', 'string', 'max:2000']]);
        $verifiedPaymentExists = \App\Models\Payment::where('feature_request_id', $featureRequest->id)
            ->where('status', 'paid')
            ->where('requires_review', false)
            ->exists();
        abort_if($data['status'] === 'approved' && ($featureRequest->payment_status !== 'paid' || !$verifiedPaymentExists), 422, 'A verified payment is required before approval.');
        if ($data['status'] === 'approved' && $featureRequest->package_code && !$featureRequest->next_send_at) {
            $package = config('promotions.packages.'.$featureRequest->package_code);
            abort_unless($package && $featureRequest->send_day, 422, 'Invalid promotion package.');
            $first = now(config('promotions.timezone'))->startOfDay();
            $first->addDays(($featureRequest->send_day - $first->dayOfWeekIso + 7) % 7);
            $data['next_send_at'] = $first->utc();
            $data['ends_at'] = $first->copy()->setTimezone(config('promotions.timezone'))->addWeeks($package['weeks'])->utc();
        }
        $featureRequest->update($data);
        if ($data['status'] === 'approved' && !$featureRequest->package_code) Listing::whereKey($featureRequest->listing_id)->update(['is_featured' => true]);
        return response()->json(['data' => $featureRequest->refresh()]);
    }

    public function toggleFeatured(Request $request, Listing $listing)
    {
        $data = $request->validate(['is_featured' => ['required', 'boolean']]);
        abort_unless($listing->type === 'product', 422, 'Only products may be featured.');
        abort_unless($listing->status === 'active', 422, 'Only active products may be featured.');
        if ($data['is_featured']) {
            DB::transaction(function () use ($listing) {
                $count = Listing::where('type', 'product')->where('status', 'active')->where('is_featured', true)->lockForUpdate()->count();
                abort_if(!$listing->is_featured && $count >= 3, 422, 'A maximum of three active products can be featured.');
                $listing->update(['is_featured' => true]);
            });
        } else $listing->update(['is_featured' => false]);
        return response()->json(['data' => $listing->refresh()]);
    }

    public function volunteers(Request $request)
    {
        $query = VolunteerRequest::query()->latest();
        // This route is public; anonymous visitors should only see approved volunteers.
        if (!$request->user() || !$request->user()->hasRole('admin')) $query->where('status', 'approved');
        return response()->json(['data' => $query->paginate(min((int) $request->integer('per_page', 30), 100))]);
    }

    public function applyVolunteer(Request $request)
    {
        $data = $request->validate(['full_name' => ['required', 'string', 'min:2', 'max:100'], 'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'min:10', 'max:20'], 'interest_area' => ['required', 'string', 'min:2', 'max:100'],
            'availability' => ['required', 'string', 'min:2', 'max:200'], 'motivation' => ['required', 'string', 'min:10', 'max:1500'],
            'age' => ['sometimes', 'nullable', 'integer', 'min:13', 'max:100'], 'avatar_url' => ['sometimes', 'nullable', 'url'],
            'bio' => ['sometimes', 'nullable', 'string'], 'location' => ['sometimes', 'nullable', 'string'], 'skills' => ['sometimes', 'array'],
            'languages' => ['sometimes', 'array'], 'experience' => ['sometimes', 'nullable', 'string'], 'accessibility' => ['sometimes', 'nullable', 'string']]);
        return response()->json(['data' => VolunteerRequest::updateOrCreate(['user_id' => $request->user()->id], [...$data, 'status' => 'pending'])], 201);
    }

    public function myVolunteerApplication(Request $request)
    {
        return response()->json(['data' => VolunteerRequest::where('user_id', $request->user()->id)->latest()->first()]);
    }

    public function updateVolunteer(Request $request, VolunteerRequest $volunteer)
    {
        $volunteer->update($request->validate(['status' => ['required', 'in:pending,approved,rejected']]));
        return response()->json(['data' => $volunteer->refresh()]);
    }

    public function deleteVolunteer(VolunteerRequest $volunteer)
    {
        $volunteer->delete(); return response()->noContent();
    }

    public function serviceRequests(Request $request)
    {
        $column = $request->query('mode') === 'sent' ? 'requester_id' : 'volunteer_user_id';
        return response()->json(['data' => \App\Models\VolunteerServiceRequest::with('volunteerRequestByVolunteerId')->where($column, $request->user()->id)->latest()->paginate(30)]);
    }

    public function createServiceRequest(Request $request)
    {
        $data = $request->validate(['volunteer_id' => ['required', 'uuid', 'exists:public_volunteer_requests,id'], 'requested_date' => ['required', 'date', 'after_or_equal:today'],
            'requested_time' => ['sometimes', 'nullable', 'string', 'max:100'], 'location' => ['required', 'string', 'max:1000'], 'reason' => ['required', 'string', 'max:5000'],
            'people_count' => ['sometimes', 'integer', 'min:1', 'max:100'], 'notes' => ['sometimes', 'nullable', 'string', 'max:5000']]);
        $volunteer = VolunteerRequest::where('status', 'approved')->findOrFail($data['volunteer_id']);
        abort_if($volunteer->user_id === $request->user()->id, 422, 'You cannot request yourself.');
        $row = \App\Models\VolunteerServiceRequest::create([...$data, 'requester_id' => $request->user()->id, 'volunteer_id' => $volunteer->id, 'volunteer_user_id' => $volunteer->user_id, 'status' => 'pending']);
        return response()->json(['data' => $row], 201);
    }

    public function updateServiceRequest(Request $request, \App\Models\VolunteerServiceRequest $serviceRequest)
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected,completed,cancelled']]);
        if ($data['status'] === 'cancelled') {
            abort_unless($serviceRequest->requester_id === $request->user()->id, 403);
            abort_unless(in_array($serviceRequest->status, ['pending', 'approved'], true), 422);
        } else {
            abort_unless($serviceRequest->volunteer_user_id === $request->user()->id || $request->user()->hasRole('admin'), 403);
            abort_unless(($serviceRequest->status === 'pending' && in_array($data['status'], ['approved', 'rejected'], true)) || ($serviceRequest->status === 'approved' && $data['status'] === 'completed'), 422);
        }
        $serviceRequest->update($data);
        return response()->json(['data' => $serviceRequest->refresh()]);
    }

    public function stats()
    {
        return response()->json(['data' => ['travelers' => Profile::where('account_type', 'traveler')->count(), 'hosts' => Profile::where('account_type', 'host')->count(),
            'bookings' => \App\Models\Booking::count(), 'volunteers' => VolunteerRequest::where('status', 'approved')->count(),
            'listings' => Listing::where('status', 'active')->where(fn ($q) => $q->where('type', '!=', 'stay')->orWhereIn('ai_verification_status', ['approved', 'admin_approved']))->count(), 'competitions' => \App\Models\Competition::count()]]);
    }
}
