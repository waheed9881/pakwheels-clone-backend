<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Listing extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'public_id',
        'user_id',
        'sold_to_user_id',
        'dealer_id',
        'category_id',
        'brand_id',
        'vehicle_model_id',
        'listing_type',
        'title',
        'slug',
        'description',
        'price',
        'currency',
        'condition',
        'status',
        'featured',
        'featured_until',
        'urgent',
        'expires_at',
        'approved_at',
        'rejection_reason',
        'view_count',
        'inquiry_count',
        'wishlist_count',
        'location_city',
        'location_lat',
        'location_lng',
        'vehicle_year',
        'mileage_km',
        'fuel_type',
        'transmission',
        'compatibility_years',
        'dynamic_attributes',
        'search_blob',
        'assembly_type',
        'registration_region',
    ];

    protected function casts(): array
    {
        return [
            'featured' => 'boolean',
            'featured_until' => 'datetime',
            'urgent' => 'boolean',
            'expires_at' => 'datetime',
            'approved_at' => 'datetime',
            'price' => 'decimal:2',
            'location_lat' => 'decimal:7',
            'location_lng' => 'decimal:7',
            'compatibility_years' => 'array',
            'dynamic_attributes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Listing $listing): void {
            if (empty($listing->public_id)) {
                $listing->public_id = (string) Str::uuid();
            }
            if (empty($listing->slug)) {
                $listing->slug = Str::slug($listing->title).'-'.Str::lower(Str::random(6));
            }
        });
    }

    public function resolveRouteBinding($value, $field = null)
    {
        // PostgreSQL rejects comparing a bigint `id` to a UUID string; avoid `orWhere('id', $uuid)`.
        $query = static::query();

        if (is_string($value) && Str::isUuid($value)) {
            return $query->where('public_id', $value)->firstOrFail();
        }

        if (is_numeric($value)) {
            return $query->where('id', (int) $value)->firstOrFail();
        }

        return $query->where('public_id', (string) $value)->firstOrFail();
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function soldToBuyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_to_user_id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(ListingMedia::class)->orderBy('sort_order');
    }

    /** First gallery image by `sort_order` — efficient for catalog cards. */
    public function coverMedia(): HasOne
    {
        return $this->hasOne(ListingMedia::class)->ofMany('sort_order', 'min');
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(ListingInquiry::class);
    }

    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class);
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(Review::class, 'reviewable');
    }

    public function auctions(): HasMany
    {
        return $this->hasMany(Auction::class);
    }

    /** Marketplace feature facets (synonym hits indexed at ingest / reindex). */
    public function featureTags(): HasMany
    {
        return $this->hasMany(ListingFeatureTag::class);
    }

    /** Live timed auction row for this listing (DB also enforces one open auction per listing). */
    public function openAuction(): HasOne
    {
        return $this->hasOne(Auction::class)
            ->whereIn('auctions.status', ['scheduled', 'active'])
            ->where('auctions.ends_at', '>', now())
            ->orderByDesc('auctions.id');
    }

    public function scopePublicCatalog($query)
    {
        return $query
            ->whereIn('status', ['active', 'sold'])
            ->whereNotNull('approved_at');
    }
}
