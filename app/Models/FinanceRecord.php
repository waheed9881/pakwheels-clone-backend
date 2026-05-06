<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceRecord extends Model
{
    protected $fillable = [
        'dealer_id',
        'dealer_branch_id',
        'record_type',
        'title',
        'reference',
        'counterparty',
        'status',
        'amount',
        'tax_amount',
        'recorded_on',
        'due_on',
        'meta',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'recorded_on' => 'date',
            'due_on' => 'date',
            'meta' => 'array',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function dealerBranch(): BelongsTo
    {
        return $this->belongsTo(DealerBranch::class, 'dealer_branch_id');
    }
}
