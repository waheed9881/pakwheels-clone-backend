<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Dealer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'owner_user_id',
        'slug',
        'business_name',
        'about',
        'logo_path',
        'banner_path',
        'whatsapp',
        'website',
        'verified_at',
        'avg_response_time_seconds',
        'response_rate_percent',
        'subscription_status',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'settings' => 'array',
            'response_rate_percent' => 'decimal:2',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(DealerBranch::class);
    }

    public function staffLinks(): HasMany
    {
        return $this->hasMany(DealerStaff::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function subscriptions(): MorphMany
    {
        return $this->morphMany(Subscription::class, 'subscriber');
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    public function auctions(): HasMany
    {
        return $this->hasMany(Auction::class);
    }
}
