<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class CommunityPost extends Model
{
    use HasUuids;
    use HasFactory;

    protected $table = 'public_community_posts';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $fillable = ['id', 'user_id', 'listing_id', 'title', 'body', 'image_url', 'images', 'created_at'];
    protected function casts(): array
    {
        return array (
  'created_at' => 'datetime',
  'images' => 'array',
);
    }

    public function listingByListingId(): BelongsTo { return $this->belongsTo(\App\Models\Listing::class, 'listing_id', 'id'); }

    public function userByUserId(): BelongsTo { return $this->belongsTo(\App\Models\User::class, 'user_id', 'id'); }

    public function likes()
    {
        return $this->belongsToMany(User::class, 'community_likes', 'post_id', 'user_id');
    }

    public function comments()
    {
        return $this->hasMany(CommunityComment::class, 'post_id');
    }
}
