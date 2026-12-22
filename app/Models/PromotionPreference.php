<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionPreference extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'categories', 'enabled'];
    protected $casts = ['categories' => 'array', 'enabled' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
