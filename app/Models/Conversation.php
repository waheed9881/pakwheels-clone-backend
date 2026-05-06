<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = [
        'listing_id',
        'dealer_id',
        'subject',
        'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function scopeForUser($query, int $userId): void
    {
        $query->where(function ($q) use ($userId): void {
            $q->whereHas('participants', fn ($p) => $p->where('user_id', $userId))
                ->orWhere(function ($q2) use ($userId): void {
                    $q2->whereNull('listing_id')
                        ->whereNotNull('dealer_id')
                        ->whereHas('dealer', function ($dq) use ($userId): void {
                            $dq->where('owner_user_id', $userId)
                                ->orWhereHas('staffLinks', fn ($sq) => $sq->where('user_id', $userId));
                        });
                })
                ->orWhere(function ($q3) use ($userId): void {
                    $q3->whereNotNull('listing_id')
                        ->whereHas('listing', function ($lq) use ($userId): void {
                            $lq->whereNotNull('dealer_id')
                                ->whereHas('dealer', function ($dq) use ($userId): void {
                                    $dq->where('owner_user_id', $userId)
                                        ->orWhereHas('staffLinks', fn ($sq) => $sq->where('user_id', $userId));
                                });
                        });
                });
        });
    }
}
