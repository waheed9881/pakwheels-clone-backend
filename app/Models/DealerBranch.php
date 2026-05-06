<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DealerBranch extends Model
{
    protected $fillable = [
        'dealer_id',
        'name',
        'address_line',
        'city',
        'district',
        'postal_code',
        'latitude',
        'longitude',
        'working_hours',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'working_hours' => 'array',
            'is_primary' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class, 'branch_id');
    }
}
