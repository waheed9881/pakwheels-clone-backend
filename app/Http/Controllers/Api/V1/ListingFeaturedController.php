<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\FeaturedBoostPackage;
use App\Models\Listing;
use App\Services\DealerFeaturedQuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListingFeaturedController extends Controller
{
    public function options(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('update', $listing);

        $packages = FeaturedBoostPackage::query()->active()->ordered()->get([
            'slug',
            'name',
            'duration_days',
            'price',
            'currency',
        ]);

        $dealerSubscription = null;
        $listing->loadMissing('dealer');
        if ($listing->dealer_id && $listing->dealer) {
            $snap = DealerFeaturedQuotaService::snapshot($listing->dealer);
            $dealerSubscription = [
                'plan_name' => $snap['plan_name'],
                'featured_slots' => $snap['slots'],
                'featured_slots_used' => $snap['used'],
                'can_enable_via_plan' => $snap['has_plan'] && $snap['can_enable_more'],
                'featured_until_plan' => $snap['period_end']?->toIso8601String(),
            ];
        }

        return response()->json([
            'packages' => $packages,
            'dealer_subscription' => $dealerSubscription,
            'listing' => [
                'featured' => (bool) $listing->featured,
                'featured_until' => $listing->featured_until,
            ],
        ]);
    }

    public function fromPlan(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('update', $listing);

        $validated = $request->validate([
            'featured' => ['required', 'boolean'],
        ]);

        if (! $validated['featured']) {
            $listing->forceFill([
                'featured' => false,
                'featured_until' => null,
            ])->save();

            return response()->json([
                'data' => new ListingResource($listing->load(['category', 'brand', 'vehicleModel', 'dealer', 'inventory', 'media'])),
            ]);
        }

        abort_if(! $listing->dealer_id, 422, 'Featured slots apply to dealer listings only. Purchase a featured package for this ad.');
        abort_if(! $listing->dealer, 422, 'Dealer not found for this listing.');
        abort_if($listing->status !== 'active' || ! $listing->approved_at, 422, 'Only approved active listings can be featured.');

        $snap = DealerFeaturedQuotaService::snapshot($listing->dealer);

        abort_if(! $snap['has_plan'], 422, 'No active dealer subscription with featured slots. Buy a featured package or upgrade your dealer plan.');
        abort_if(! $snap['can_enable_more'], 422, 'Featured slot limit reached for your plan. Buy a featured package or upgrade.');

        $already = $listing->featured
            && ($listing->featured_until === null || $listing->featured_until->isFuture());

        if ($already) {
            return response()->json([
                'data' => new ListingResource($listing->load(['category', 'brand', 'vehicleModel', 'dealer', 'inventory', 'media'])),
            ]);
        }

        $until = $snap['period_end'] ?? now()->addDays(30);

        $listing->forceFill([
            'featured' => true,
            'featured_until' => $until,
        ])->save();

        return response()->json([
            'data' => new ListingResource($listing->fresh()->load(['category', 'brand', 'vehicleModel', 'dealer', 'inventory', 'media'])),
        ]);
    }
}
