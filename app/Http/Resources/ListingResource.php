<?php

namespace App\Http\Resources;

use App\Models\Listing;
use App\Support\ListingDynamicAttributes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Listing */
class ListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            /** DB pk — inventory linking & admin tools (only when the viewer may edit this listing). */
            'internal_listing_id' => $this->when(
                (bool) $request->user()?->can('update', $this->resource),
                $this->id,
            ),
            'title' => $this->title,
            'slug' => $this->slug,
            'listing_type' => $this->listing_type,
            'description' => $this->description,
            'price' => $this->price,
            'currency' => $this->currency,
            'condition' => $this->condition,
            'status' => $this->status,
            /** Buyer linked when the seller marks the vehicle sold — used for verified purchase reviews. */
            'sold_to_user_id' => $this->when(
                (bool) $request->user()?->can('update', $this->resource),
                $this->sold_to_user_id,
            ),
            'sold_buyer_email' => $this->when(
                (bool) $request->user()?->can('update', $this->resource),
                fn (): ?string => $this->soldToBuyer?->email,
            ),
            /** Approved reviews tab is shown only once a listing is sold. */
            'reviews_enabled' => $this->status === 'sold',
            /** True when this signed-in user is the buyer recorded on the sale. */
            'can_submit_listing_review' => (bool) $request->user()
                && $this->status === 'sold'
                && $this->sold_to_user_id
                && $request->user()->id === $this->sold_to_user_id,
            'featured' => $this->featured,
            'featured_until' => $this->featured_until,
            'urgent' => $this->urgent,
            'location_city' => $this->location_city,
            'vehicle_year' => $this->vehicle_year,
            'mileage_km' => $this->mileage_km,
            'fuel_type' => $this->fuel_type,
            'transmission' => $this->transmission,
            'dynamic_attributes' => ListingDynamicAttributes::forApiResponse($this->dynamic_attributes),
            'expires_at' => $this->expires_at,
            'approved_at' => $this->approved_at,
            'view_count' => $this->view_count,
            'wishlist_count' => $this->wishlist_count,
            /** True when the authenticated user may update this listing (seller, dealer staff, moderators). */
            'can_manage' => ($request->user('sanctum') ?? $request->user())?->can('update', $this->resource) ?? false,
            'inventory' => $this->whenLoaded('inventory', function () {
                return [
                    'sku' => $this->inventory->sku,
                    'quantity_on_hand' => $this->inventory->quantity_on_hand,
                    'quantity_reserved' => $this->inventory->quantity_reserved,
                    'available' => $this->inventory->availableQuantity(),
                    'stock_status' => $this->inventory->stock_status,
                ];
            }),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'slug' => $this->category->slug,
                'name' => $this->category->name,
            ]),
            'brand' => $this->whenLoaded('brand', fn () => [
                'id' => $this->brand->id,
                'slug' => $this->brand->slug,
                'name' => $this->brand->name,
            ]),
            'vehicle_model' => $this->whenLoaded('vehicleModel', fn () => [
                'id' => $this->vehicleModel->id,
                'slug' => $this->vehicleModel->slug,
                'name' => $this->vehicleModel->name,
            ]),
            'dealer' => $this->whenLoaded('dealer', fn () => new DealerSummaryResource($this->dealer)),
            'media' => ListingMediaResource::collection($this->whenLoaded('media')),
            'open_auction' => $this->whenLoaded('openAuction', function () {
                if ($this->openAuction === null) {
                    return null;
                }

                $a = $this->openAuction;

                return [
                    'id' => $a->public_id,
                    'display_status' => $a->displayStatus(),
                    'accepting_bids' => $a->displayAcceptingBids(),
                    'ends_at' => $a->ends_at,
                    'starts_at' => $a->starts_at,
                    'current_high_amount' => $a->current_high_amount,
                    'minimum_next_bid' => $a->minimumNextBidAmount(),
                    'bid_count' => $a->bid_count,
                ];
            }),
            'seller' => $this->whenLoaded('seller', fn () => [
                'id' => $this->seller->id,
                'name' => $this->seller->name,
                'email' => $this->seller->email,
                'phone' => $this->seller->phone,
                'avatar_path' => $this->seller->avatar_path,
                'status' => $this->seller->status,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
