<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventory extends Model
{
    protected $fillable = [
        'warehouse_id',
        'listing_id',
        'sku',
        'quantity_on_hand',
        'quantity_reserved',
        'low_stock_threshold',
        'stock_status',
        'auto_hide_when_oos',
        'auto_pause_when_oos',
        'mark_sold_when_oos',
    ];

    protected function casts(): array
    {
        return [
            'auto_hide_when_oos' => 'boolean',
            'auto_pause_when_oos' => 'boolean',
            'mark_sold_when_oos' => 'boolean',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function availableQuantity(): int
    {
        return max(0, $this->quantity_on_hand - $this->quantity_reserved);
    }
}
