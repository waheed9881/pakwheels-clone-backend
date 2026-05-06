<?php

namespace App\Models;

use App\Services\Auctions\AuctionCompletionNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Auction extends Model
{
    protected $fillable = [
        'public_id',
        'dealer_id',
        'listing_id',
        'created_by_user_id',
        'starting_bid',
        'bid_increment',
        'reserve_price',
        'auction_sheet_url',
        'status',
        'starts_at',
        'ends_at',
        'current_high_amount',
        'leading_bid_id',
        'bid_count',
        'completion_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'starting_bid' => 'decimal:2',
            'bid_increment' => 'decimal:2',
            'reserve_price' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'current_high_amount' => 'decimal:2',
            'completion_notified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Auction $auction): void {
            if (empty($auction->public_id)) {
                $auction->public_id = (string) Str::uuid();
            }
        });
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $query = static::query();

        if (is_string($value) && Str::isUuid($value)) {
            return $query->where('public_id', $value)->firstOrFail();
        }

        if (is_numeric($value)) {
            return $query->where('id', (int) $value)->firstOrFail();
        }

        return $query->where('public_id', (string) $value)->firstOrFail();
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function bids(): HasMany
    {
        return $this->hasMany(AuctionBid::class);
    }

    public function leadingBid(): BelongsTo
    {
        return $this->belongsTo(AuctionBid::class, 'leading_bid_id');
    }

    /** Normalize status based on wall-clock (scheduled → active → ended). */
    public function syncTemporalState(): void
    {
        if (in_array($this->status, ['cancelled', 'ended'], true)) {
            return;
        }

        $now = now();

        if ($this->status === 'scheduled' && $this->starts_at && $this->starts_at->lte($now)) {
            $this->status = 'active';
            $this->save();
        }

        if (in_array($this->status, ['scheduled', 'active'], true) && $this->ends_at->lte($now)) {
            $this->status = 'ended';
            $this->save();
            $this->markListingSoldIfEligible();
            app(AuctionCompletionNotifier::class)->notifyStakeholders($this->fresh());
        }
    }

    public function reserveMet(): ?bool
    {
        if ($this->reserve_price === null) {
            return null;
        }

        if ($this->current_high_amount === null) {
            return false;
        }

        return bccomp((string) $this->current_high_amount, (string) $this->reserve_price, 2) >= 0;
    }

    public function saleCompleted(): bool
    {
        if ($this->displayStatus() !== 'ended') {
            return false;
        }

        if ($this->current_high_amount === null) {
            return false;
        }

        $reserveMet = $this->reserveMet();

        return $reserveMet === null || $reserveMet === true;
    }

    public function closedByReserve(): bool
    {
        if (! $this->saleCompleted() || $this->reserveMet() !== true) {
            return false;
        }

        if (! $this->updated_at || ! $this->ends_at) {
            return false;
        }

        return $this->updated_at->diffInSeconds($this->ends_at) <= 2;
    }

    public function closeAsSold(): void
    {
        if ($this->status !== 'ended') {
            $this->status = 'ended';
        }
        $this->ends_at = now();
        $this->save();
        $this->markListingSoldIfEligible();
        app(AuctionCompletionNotifier::class)->notifyStakeholders($this->fresh());
    }

    private function markListingSoldIfEligible(): void
    {
        if (! $this->saleCompleted()) {
            return;
        }

        $listing = $this->listing()->first();
        if (! $listing || $listing->status === 'sold') {
            return;
        }

        $listing->status = 'sold';
        $listing->save();
    }

    public function isAcceptingBids(): bool
    {
        $this->syncTemporalState();
        $this->refresh();

        if ($this->status !== 'active') {
            return false;
        }

        return $this->ends_at->gt(now());
    }

    public function minimumNextBidAmount(): string
    {
        $high = $this->current_high_amount;
        if ($high === null) {
            return (string) $this->starting_bid;
        }

        return bcadd((string) $high, (string) $this->bid_increment, 2);
    }

    /** Read-only UI status without persisting clock transitions (cheap for catalog lists). */
    public function displayStatus(): string
    {
        if ($this->status === 'cancelled') {
            return 'cancelled';
        }

        if ($this->ends_at->lte(now())) {
            return 'ended';
        }

        if ($this->status === 'scheduled' && $this->starts_at && $this->starts_at->gt(now())) {
            return 'scheduled';
        }

        return 'active';
    }

    public function displayAcceptingBids(): bool
    {
        return $this->displayStatus() === 'active' && $this->ends_at->gt(now());
    }
}
