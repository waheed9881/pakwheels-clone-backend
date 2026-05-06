<?php

namespace App\Models;

use App\Notifications\SpaResetPassword;
use Database\Factories\UserFactory;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'email',
    'phone',
    'password',
    'google_id',
    'avatar_path',
    'locale',
    'country_code',
    'preferred_currency',
    'status',
    'registration_type',
    'pending_dealer_business_name',
    'nid_number',
    'trade_license_no',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'nid_number'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use CanResetPassword, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /** @var list<string> */
    protected $appends = ['nid'];

    public function getNidAttribute(): ?string
    {
        return $this->nid_number;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new SpaResetPassword($token));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'nid_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function ownedDealers(): HasMany
    {
        return $this->hasMany(Dealer::class, 'owner_user_id');
    }

    public function dealerStaffLinks(): HasMany
    {
        return $this->hasMany(DealerStaff::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'user_id');
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function auctionBids(): HasMany
    {
        return $this->hasMany(AuctionBid::class);
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function managesDealer(Dealer $dealer): bool
    {
        if ($this->id === $dealer->owner_user_id) {
            return true;
        }

        if ($this->dealerStaffLinks()->where('dealer_id', $dealer->id)->exists()) {
            return true;
        }

        return Employee::query()
            ->where('user_id', $this->id)
            ->where('dealer_id', $dealer->id)
            ->exists();
    }
}
