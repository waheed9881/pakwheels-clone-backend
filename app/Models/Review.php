<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Review extends Model
{
    protected $fillable = [
        'reviewer_user_id',
        'reviewable_type',
        'reviewable_id',
        'rating',
        'title',
        'body',
        'verified_purchase',
        'approved_at',
        'moderator_note',
    ];

    protected function casts(): array
    {
        return [
            'verified_purchase' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    public function replies(): HasMany
    {
        return $this->hasMany(ReviewReply::class);
    }

    public function scopePublicApproved($query)
    {
        return $query->whereNotNull('approved_at');
    }
}
