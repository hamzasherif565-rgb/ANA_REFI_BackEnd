<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class CommunityComment extends Model
{
    use HasUuids;

    protected $table = 'community_comments';
    public $timestamps = false;
    protected $fillable = ['post_id', 'user_id', 'body'];

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
