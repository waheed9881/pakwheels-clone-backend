<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DealerDirectoryController extends Controller
{
    /** @var list<string> */
    private const LISTING_TYPE_FILTERS = [
        'used_car',
        'new_car',
        'used_bike',
        'new_bike',
        'accessory',
        'auto_part',
        'tyre_rim',
        'service',
    ];

    private function listingTypeFilter(Request $request): ?string
    {
        if (! $request->filled('listing_type')) {
            return null;
        }
        $raw = (string) $request->query('listing_type');

        return in_array($raw, self::LISTING_TYPE_FILTERS, true) ? $raw : null;
    }

    public function index(Request $request): JsonResponse
    {
        $listingType = $this->listingTypeFilter($request);

        $listingScope = function ($q) use ($listingType): void {
            $q->publicCatalog();
            if ($listingType !== null) {
                $q->where('listing_type', $listingType);
            }
        };

        $query = Dealer::query()
            ->with(['branches'])
            ->withCount(['listings' => $listingScope])
            ->whereNull('deleted_at');

        if ($listingType !== null) {
            $query->whereHas('listings', $listingScope);
        }

        if ($request->filled('city')) {
            $city = (string) $request->query('city');
            $query->whereHas('branches', fn ($q) => $q->where('city', $city));
        }

        if ($request->boolean('verified_only')) {
            $query->whereNotNull('verified_at');
        }

        if ($request->filled('q')) {
            $q = (string) $request->query('q');
            $query->where(function ($builder) use ($q): void {
                $builder->where('business_name', 'like', '%'.$q.'%')
                    ->orWhere('slug', 'like', '%'.$q.'%');
            });
        }

        $rows = $query->orderByDesc('verified_at')->orderByDesc('listings_count')
            ->paginate((int) $request->query('per_page', 20));

        return response()->json(['data' => $rows]);
    }
}
