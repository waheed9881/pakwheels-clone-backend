<?php

namespace App\Http\Resources;

use App\Support\ListingDynamicAttributes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compact payload for GET /listings (grid / catalog). Omits description, inventory,
 * nested dealer/category/brand payloads, and loads only the first gallery image.
 *
 * @mixin \App\Models\Listing
 */
class ListingSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $forOwner = $request->boolean('mine');
        $user = $request->user('sanctum') ?? $request->user();

        return [
            'id' => $this->public_id,
            'title' => $this->title,
            'slug' => $this->slug,
            'listing_type' => $this->listing_type,
            'price' => $this->price,
            'currency' => $this->currency,
            'condition' => $this->condition,
            'featured' => $this->featured,
            'urgent' => $this->urgent,
            'location_city' => $this->location_city,
            'vehicle_year' => $this->vehicle_year,
            'mileage_km' => $this->mileage_km,
            'fuel_type' => $this->fuel_type,
            'transmission' => $this->transmission,
            'dynamic_attributes' => ListingDynamicAttributes::forApiResponse($this->dynamic_attributes),
            'view_count' => $this->view_count,
            'wishlist_count' => $this->wishlist_count,
            'approved_at' => $this->approved_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'status' => $this->when($forOwner, $this->status),
            'can_manage' => $this->when($forOwner, $user?->can('update', $this->resource) ?? false),
            'media' => $this->when(
                $this->relationLoaded('coverMedia'),
                fn () => ListingMediaResource::collection(
                    $this->coverMedia !== null ? [$this->coverMedia] : [],
                ),
            ),
            'seller' => $this->whenLoaded('seller', fn () => [
                'id' => $this->seller->id,
                'name' => $this->seller->name,
                'phone' => $this->seller->phone,
            ]),
            'has_live_auction' => (bool) ($this->resource->has_live_auction ?? false),
        ];
    }
}
