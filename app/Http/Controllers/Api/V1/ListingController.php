<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreListingRequest;
use App\Http\Requests\Api\V1\UpdateListingRequest;
use App\Http\Resources\ListingResource;
use App\Http\Resources\ListingSummaryResource;
use App\Models\Category;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\User;
use App\Support\ListingMarketplaceIndexes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ListingController extends Controller
{
    /**
     * Apply min/max price filters using `price` when set, or overlapping JSON range
     * (`dynamic_attributes.price_min` / `price_max` aliases) for showroom rows with null price.
     */
    private function applyListingPriceRange(Request $request, Builder $query): void
    {
        if (! $request->filled('min_price') && ! $request->filled('max_price')) {
            return;
        }

        $driver = $query->getConnection()->getDriverName();
        $min = $request->filled('min_price') ? $request->query('min_price') : null;
        $max = $request->filled('max_price') ? $request->query('max_price') : null;

        if (! in_array($driver, ['sqlite', 'mysql'], true)) {
            if ($min !== null) {
                $query->where('price', '>=', $min);
            }
            if ($max !== null) {
                $query->where('price', '<=', $max);
            }

            return;
        }

        if ($driver === 'sqlite') {
            $jMin = "COALESCE(CAST(json_extract(dynamic_attributes, '$.price_min') AS REAL), CAST(json_extract(dynamic_attributes, '$.min_price') AS REAL))";
            $jMax = "COALESCE(CAST(json_extract(dynamic_attributes, '$.price_max') AS REAL), CAST(json_extract(dynamic_attributes, '$.max_price') AS REAL))";
        } else {
            $jMin = 'COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(dynamic_attributes, \'$.price_min\')) AS DECIMAL(14,2)), CAST(JSON_UNQUOTE(JSON_EXTRACT(dynamic_attributes, \'$.min_price\')) AS DECIMAL(14,2)))';
            $jMax = 'COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(dynamic_attributes, \'$.price_max\')) AS DECIMAL(14,2)), CAST(JSON_UNQUOTE(JSON_EXTRACT(dynamic_attributes, \'$.max_price\')) AS DECIMAL(14,2)))';
        }

        $effLow = "COALESCE({$jMin}, {$jMax})";
        $effHigh = "COALESCE({$jMax}, {$jMin})";

        $query->where(function ($outer) use ($min, $max, $effLow, $effHigh): void {
            $outer->where(function ($priced) use ($min, $max): void {
                $priced->whereNotNull('price');
                if ($min !== null) {
                    $priced->where('price', '>=', $min);
                }
                if ($max !== null) {
                    $priced->where('price', '<=', $max);
                }
            })->orWhere(function ($jsonRow) use ($min, $max, $effLow, $effHigh): void {
                $jsonRow->whereNull('price')->whereNotNull('dynamic_attributes');
                $jsonRow->whereRaw("({$effLow}) IS NOT NULL");
                if ($max !== null) {
                    $jsonRow->whereRaw("({$effLow}) <= ?", [$max]);
                }
                if ($min !== null) {
                    $jsonRow->whereRaw("({$effHigh}) >= ?", [$min]);
                }
            });
        });
    }

    /**
     * Comma-separated positive integers (e.g. brand_ids=1,2,3).
     *
     * @return int[]
     */
    private function parseIntListCsv(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }
        $parts = array_map(static fn ($v) => (int) $v, explode(',', str_replace(' ', '', $raw)));

        return array_values(array_unique(array_filter($parts, fn (int $i) => $i > 0)));
    }

    /**
     * Comma-separated tokens (e.g. fuel_types=petrol,diesel).
     *
     * @return string[]
     */
    private function parseStringListCsv(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }
        $parts = array_map(static fn ($s) => trim((string) $s), explode(',', $raw));

        return array_values(array_unique(array_filter($parts, fn (string $s) => $s !== '')));
    }

    /**
     * OR match on title / search_blob (optional description) for keyword-style hints (body, colour, variant, assembly).
     */
    private function applyOrLikeHints(Builder $query, ?string $csv, bool $includeDescription = false): void
    {
        $terms = $this->parseStringListCsv($csv);
        if ($terms === []) {
            return;
        }
        $query->where(function ($outer) use ($terms, $includeDescription): void {
            foreach ($terms as $raw) {
                $t = strtolower(trim($raw));
                if ($t === '') {
                    continue;
                }
                $like = '%'.addcslashes($t, '%_\\').'%';
                $outer->orWhere(function ($inner) use ($like, $includeDescription): void {
                    $inner->where('title', 'like', $like)
                        ->orWhere('search_blob', 'like', $like);
                    if ($includeDescription) {
                        $inner->orWhere('description', 'like', $like);
                    }
                });
            }
        });
    }

    /**
     * OR across regional tokens — also matches location_city (PakWheels-style “registered in” proxy for BD).
     */
    private function applyOrRegionalHints(Builder $query, ?string $csv): void
    {
        $terms = $this->parseStringListCsv($csv);
        if ($terms === []) {
            return;
        }
        $query->where(function ($outer) use ($terms): void {
            foreach ($terms as $raw) {
                $t = strtolower(trim($raw));
                if ($t === '') {
                    continue;
                }
                $like = '%'.addcslashes($t, '%_\\').'%';
                $outer->orWhere(function ($inner) use ($like): void {
                    $inner->whereRaw('LOWER(TRIM(COALESCE(location_city, ?))) like ?', ['', $like])
                        ->orWhere('title', 'like', $like)
                        ->orWhere('search_blob', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            }
        });
    }

    /**
     * Pivot-backed feature facets + legacy LIKE fallback for listings without indexed tags (AND across slugs).
     *
     * @param  string[]  $skip
     */
    private function applyFeatureSlugsFilter(Builder $query, mixed $csv, array $skip = []): void
    {
        if (in_array('feature_tag', $skip, true)) {
            return;
        }
        $slugs = $this->parseStringListCsv($csv);
        if ($slugs === []) {
            return;
        }
        $syn = ListingMarketplaceIndexes::featureSlugSynonyms();
        foreach ($slugs as $slug) {
            $key = strtolower(trim((string) $slug));
            if ($key === '') {
                continue;
            }
            $terms = array_map(static fn ($t) => strtolower(trim((string) $t)), $syn[$key] ?? [$slug]);
            $terms = array_values(array_filter($terms, fn (string $s) => $s !== ''));

            $query->where(function (Builder $w) use ($key, $terms): void {
                $w->whereHas('featureTags', fn (Builder $q) => $q->where('tag', $key))
                    ->orWhere(function (Builder $fb) use ($terms): void {
                        $fb->whereDoesntHave('featureTags')
                            ->where(function (Builder $any) use ($terms): void {
                                foreach ($terms as $tl) {
                                    $like = '%'.addcslashes($tl, '%_\\').'%';
                                    $any->orWhere(function (Builder $inner) use ($like): void {
                                        $inner->where('title', 'like', $like)
                                            ->orWhere('search_blob', 'like', $like)
                                            ->orWhere('description', 'like', $like);
                                    });
                                }
                            });
                    });
            });
        }
    }

    /** assembly_types + fallback assembly_hints OR for untagged listings. Skip key: assembly. */
    private function applyAssemblyMarketplaceFilter(Request $request, Builder $query, array $skip): void
    {
        if (in_array('assembly', $skip, true)) {
            return;
        }
        $types = $this->parseStringListCsv($request->query('assembly_types'));
        $hints = $request->filled('assembly_hints') ? trim((string) $request->query('assembly_hints')) : '';

        if ($types === [] && $hints === '') {
            return;
        }

        if ($types !== [] && $hints !== '') {
            $query->where(function (Builder $outer) use ($types, $hints): void {
                $outer->whereIn('assembly_type', $types)
                    ->orWhere(function (Builder $legacy) use ($hints): void {
                        $legacy->whereNull('assembly_type');
                        $this->applyOrLikeHints($legacy, $hints, true);
                    });
            });

            return;
        }

        if ($types !== []) {
            $query->whereIn('assembly_type', $types);

            return;
        }

        $this->applyOrLikeHints($query, $hints, true);
    }

    /** registration_regions + fallback registration_hints (OR for untagged). Skip key: registration. */
    private function applyRegistrationMarketplaceFilter(Request $request, Builder $query, array $skip): void
    {
        if (in_array('registration', $skip, true)) {
            return;
        }
        $regions = $this->parseStringListCsv($request->query('registration_regions'));
        $hints = $request->filled('registration_hints') ? trim((string) $request->query('registration_hints')) : '';

        if ($regions === [] && $hints === '') {
            return;
        }

        if ($regions !== [] && $hints !== '') {
            $query->where(function (Builder $outer) use ($regions, $hints): void {
                $outer->whereIn('registration_region', $regions)
                    ->orWhere(function (Builder $legacy) use ($hints): void {
                        $legacy->whereNull('registration_region');
                        $this->applyOrRegionalHints($legacy, $hints);
                    });
            });

            return;
        }

        if ($regions !== []) {
            $query->whereIn('registration_region', $regions);

            return;
        }

        $this->applyOrRegionalHints($query, $hints);
    }

    /**
     * Parse engine_capacity from JSON dynamic_attributes (e.g. "1498 cc", "660cc").
     *
     * @param  string[]  $skip
     */
    private function applyEngineCcRange(Request $request, Builder $query, array $skip = []): void
    {
        if (in_array('engine_cc', $skip, true)) {
            return;
        }
        if (! $request->filled('min_engine_cc') && ! $request->filled('max_engine_cc')) {
            return;
        }

        $min = $request->filled('min_engine_cc') ? max(0, (int) $request->query('min_engine_cc')) : null;
        $max = $request->filled('max_engine_cc') ? max(0, (int) $request->query('max_engine_cc')) : null;

        $table = $query->getModel()->getTable();
        $driver = $query->getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $ccExpr = "CAST(TRIM(REPLACE(REPLACE(REPLACE(LOWER(COALESCE(json_extract({$table}.dynamic_attributes, '$.engine_capacity'), '')), 'cc', ''), ',', ''), ' ', '')) AS INTEGER)";
        } else {
            $ccExpr = "CAST(TRIM(REPLACE(REPLACE(REPLACE(LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT({$table}.dynamic_attributes, '$.engine_capacity')), '')), 'cc', ''), ',', ''), ' ', '')) AS UNSIGNED)";
        }

        $query->whereNotNull('dynamic_attributes');
        $query->whereRaw("({$ccExpr}) IS NOT NULL AND ({$ccExpr}) >= 1");
        if ($min !== null) {
            $query->whereRaw("({$ccExpr}) >= ?", [$min]);
        }
        if ($max !== null) {
            $query->whereRaw("({$ccExpr}) <= ?", [$max]);
        }
    }

    /**
     * @param  string[]  $skip  Facet mode: omit one dimension (brand, vehicle_model, fuel, transmission, mileage, urgent, individual_only, body_hints, paint_hints, q, variant_hints, assembly, registration, engine_cc, feature_tag).
     */
    private function applyListingIndexFilters(Request $request, Builder $query, array $skip = []): void
    {
        if ($type = $request->query('listing_type')) {
            $query->where('listing_type', $type);
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->query('category_id'));
        }

        if (! in_array('brand', $skip, true)) {
            $brandIds = $this->parseIntListCsv($request->query('brand_ids'));
            if ($brandIds !== []) {
                $query->whereIn('brand_id', $brandIds);
            } elseif ($request->filled('brand_id')) {
                $query->where('brand_id', (int) $request->query('brand_id'));
            }
        }

        if (! in_array('vehicle_model', $skip, true)) {
            $modelIds = $this->parseIntListCsv($request->query('vehicle_model_ids'));
            if ($modelIds !== []) {
                $query->whereIn('vehicle_model_id', $modelIds);
            }
        }

        if ($request->filled('city')) {
            $city = (string) $request->query('city');
            $query->whereRaw('LOWER(TRIM(location_city)) = LOWER(TRIM(?))', [$city]);
        }

        if (! in_array('q', $skip, true) && $request->filled('q')) {
            $q = (string) $request->query('q');
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner
                    ->where('title', 'like', $like)
                    ->orWhere('search_blob', 'like', $like)
                    ->orWhere('description', 'like', $like);
            });
        }

        if ($request->boolean('dealer_only')) {
            $query->whereNotNull('dealer_id');
        }

        if (! in_array('individual_only', $skip, true) && $request->boolean('individual_only')) {
            $query->whereNull('dealer_id');
        }

        if ($request->boolean('verified_dealer_only')) {
            $query->whereHas('dealer', fn ($q) => $q->whereNotNull('verified_at'));
        }

        if (! in_array('featured', $skip, true) && $request->boolean('featured')) {
            $query->where('featured', true);
        }

        if (! in_array('urgent', $skip, true) && $request->boolean('urgent')) {
            $query->where('urgent', true);
        }

        $this->applyListingPriceRange($request, $query);

        if ($request->filled('min_year') || $request->filled('max_year')) {
            $minY = $request->filled('min_year') ? (int) $request->query('min_year') : null;
            $maxY = $request->filled('max_year') ? (int) $request->query('max_year') : null;
            $query->where(function ($inner) use ($minY, $maxY): void {
                $inner->whereNull('vehicle_year')->orWhere(function ($y) use ($minY, $maxY): void {
                    if ($minY !== null) {
                        $y->where('vehicle_year', '>=', $minY);
                    }
                    if ($maxY !== null) {
                        $y->where('vehicle_year', '<=', $maxY);
                    }
                });
            });
        }

        if (! in_array('mileage', $skip, true)) {
            if ($request->filled('min_mileage')) {
                $query->whereNotNull('mileage_km')
                    ->where('mileage_km', '>=', (int) $request->query('min_mileage'));
            }
            if ($request->filled('max_mileage')) {
                $query->whereNotNull('mileage_km')
                    ->where('mileage_km', '<=', (int) $request->query('max_mileage'));
            }
        }

        if (! in_array('fuel', $skip, true)) {
            $fuels = array_values(array_unique(array_filter(array_merge(
                $this->parseStringListCsv($request->query('fuel_types')),
                $request->filled('fuel_type') ? [strtolower((string) $request->query('fuel_type'))] : [],
            ), fn ($v) => is_string($v) && $v !== '')));
            if ($fuels !== []) {
                if (count($fuels) === 1) {
                    $query->where('fuel_type', $fuels[0]);
                } else {
                    $query->whereIn('fuel_type', $fuels);
                }
            }
        }

        if (! in_array('transmission', $skip, true)) {
            $trans = array_values(array_unique(array_filter(array_merge(
                $this->parseStringListCsv($request->query('transmissions')),
                $request->filled('transmission') ? [strtolower((string) $request->query('transmission'))] : [],
            ), fn ($v) => is_string($v) && $v !== '')));
            if ($trans !== []) {
                if (count($trans) === 1) {
                    $query->where('transmission', $trans[0]);
                } else {
                    $query->whereIn('transmission', $trans);
                }
            }
        }

        if ($request->filled('condition')) {
            $query->where('condition', $request->query('condition'));
        }

        if (! in_array('body_hints', $skip, true)) {
            $this->applyOrLikeHints($query, $request->query('body_hints'));
        }

        if (! in_array('paint_hints', $skip, true)) {
            $this->applyOrLikeHints($query, $request->query('paint_hints'), false);
        }

        if (! in_array('variant_hints', $skip, true)) {
            $this->applyOrLikeHints($query, $request->query('variant_hints'), true);
        }

        $this->applyAssemblyMarketplaceFilter($request, $query, $skip);
        $this->applyRegistrationMarketplaceFilter($request, $query, $skip);

        $this->applyFeatureSlugsFilter($query, $request->query('feature_slugs'), $skip);

        $this->applyEngineCcRange($request, $query, $skip);
    }

    private function newListingIndexQuery(Request $request, bool $withMedia = true): Builder
    {
        $query = Listing::query();
        if ($withMedia) {
            $query->with([
                'seller:id,name,phone',
                'coverMedia',
            ]);
        }

        $user = $request->user('sanctum') ?? $request->user();

        if ($request->boolean('mine')) {
            abort_if(! $user, 401);
            $query->where(function ($inner) use ($user): void {
                $inner->where('user_id', $user->id);
                $dealerIds = Dealer::query()
                    ->where('owner_user_id', $user->id)
                    ->pluck('id')
                    ->merge($user->dealerStaffLinks()->pluck('dealer_id'))
                    ->unique()
                    ->values()
                    ->all();
                if ($dealerIds !== []) {
                    $inner->orWhereIn('dealer_id', $dealerIds);
                }
            });
        } else {
            $query->publicCatalog();
        }

        $this->applyListingIndexFilters($request, $query, []);

        return $query;
    }

    /** Faceted counts matching current refinements minus one facet group (PakWheels-style marginal counts). */
    public function filterFacets(Request $request): JsonResponse
    {
        $table = (new Listing)->getTable();
        $facet = function (Request $rq, string $skip, string $column, bool $notNull) use ($table): array {
            $q = Listing::query();
            $user = $rq->user('sanctum') ?? $rq->user();
            if ($rq->boolean('mine')) {
                if (! $user) {
                    return [];
                }
                $q->where(function ($inner) use ($user): void {
                    $inner->where('user_id', $user->id);
                    $dealerIds = Dealer::query()
                        ->where('owner_user_id', $user->id)
                        ->pluck('id')
                        ->merge($user->dealerStaffLinks()->pluck('dealer_id'))
                        ->unique()
                        ->values()
                        ->all();
                    if ($dealerIds !== []) {
                        $inner->orWhereIn('dealer_id', $dealerIds);
                    }
                });
            } else {
                $q->publicCatalog();
            }
            $this->applyListingIndexFilters($rq, $q, [$skip]);
            if ($notNull) {
                $q->whereNotNull($column);
            }
            $rows = $q->selectRaw("{$table}.{$column} AS facet_key, COUNT(*) AS facet_count")
                ->groupBy("{$table}.{$column}")
                ->orderByDesc('facet_count')
                ->limit(96)
                ->get();

            return $rows->map(fn ($r) => [
                'key' => $r->facet_key,
                'count' => (int) $r->facet_count,
            ])->values()->all();
        };

        $featureTagsFacet = function (Request $rq) use ($table): array {
            $fq = Listing::query()->join('listing_feature_tags', "{$table}.id", '=', 'listing_feature_tags.listing_id');
            $fq->selectRaw('listing_feature_tags.tag AS facet_key, COUNT(DISTINCT '.$table.'.id) AS facet_count');
            $user = $rq->user('sanctum') ?? $rq->user();
            if ($rq->boolean('mine')) {
                if (! $user) {
                    return [];
                }
                $fq->where(function ($inner) use ($user): void {
                    $inner->where("{$table}.user_id", $user->id);
                    $dealerIds = Dealer::query()
                        ->where('owner_user_id', $user->id)
                        ->pluck('id')
                        ->merge($user->dealerStaffLinks()->pluck('dealer_id'))
                        ->unique()
                        ->values()
                        ->all();
                    if ($dealerIds !== []) {
                        $inner->orWhereIn("{$table}.dealer_id", $dealerIds);
                    }
                });
            } else {
                $fq->publicCatalog();
            }

            $this->applyListingIndexFilters($rq, $fq, ['feature_tag']);

            $rows = $fq->groupBy('listing_feature_tags.tag')
                ->orderByDesc('facet_count')
                ->limit(96)
                ->get();

            return $rows->map(fn ($r) => [
                'key' => $r->facet_key,
                'count' => (int) $r->facet_count,
            ])->values()->all();
        };

        $data = [
            'brands' => $facet($request, 'brand', 'brand_id', true),
            'vehicle_models' => $facet($request, 'vehicle_model', 'vehicle_model_id', true),
            'fuel_types' => $facet($request, 'fuel', 'fuel_type', false),
            'transmissions' => $facet($request, 'transmission', 'transmission', false),
            'assembly_types' => $facet($request, 'assembly', 'assembly_type', true),
            'registration_regions' => $facet($request, 'registration', 'registration_region', true),
            'feature_tags' => $featureTagsFacet($request),
        ];

        return response()->json(['data' => $data]);
    }

    /**
     * When the seller owns or staffs exactly one dealer, use it for new listings so plan featured slots apply.
     */
    private function resolveSingleManagedDealerId(User $user): ?int
    {
        $ids = $user->ownedDealers()
            ->pluck('id')
            ->merge($user->dealerStaffLinks()->pluck('dealer_id'))
            ->unique()
            ->values();

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->newListingIndexQuery($request, true);

        $query->withExists([
            'auctions as has_live_auction' => function ($q): void {
                $q->whereIn('auctions.status', ['scheduled', 'active'])
                    ->where('auctions.ends_at', '>', now());
            },
        ]);

        $sort = $request->query('sort', 'newest');
        match ($sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'views' => $query->orderByDesc('view_count'),
            default => $query->latest(),
        };

        $paginator = $query->paginate((int) $request->query('per_page', 20))->withQueryString();

        return ListingSummaryResource::collection($paginator);
    }

    public function store(StoreListingRequest $request): ListingResource
    {
        $validated = $request->validated();
        $staff = $request->user()?->hasAnyRole(['super_admin', 'admin', 'moderator']);

        $dealerId = $validated['dealer_id'] ?? null;
        if ($dealerId === null || $dealerId === '') {
            $dealerId = $this->resolveSingleManagedDealerId($request->user());
        }

        if ($dealerId !== null && $dealerId !== '') {
            $dealer = Dealer::findOrFail((int) $dealerId);
            abort_unless($request->user()?->managesDealer($dealer), 403);
        } else {
            $dealerId = null;
        }

        $category = Category::findOrFail($validated['category_id']);

        $listing = Listing::create([
            'user_id' => $request->user()->id,
            'dealer_id' => $dealerId,
            'category_id' => $category->id,
            'brand_id' => $validated['brand_id'] ?? null,
            'vehicle_model_id' => $validated['vehicle_model_id'] ?? null,
            'listing_type' => $validated['listing_type'] ?? $category->listing_type,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'price' => $validated['price'] ?? null,
            'currency' => $validated['currency'] ?? 'BDT',
            'condition' => $validated['condition'] ?? 'used',
            'status' => 'active',
            'approved_at' => now(),
            'featured' => $staff && (bool) ($validated['featured'] ?? false),
            'urgent' => $staff && (bool) ($validated['urgent'] ?? false),
            'location_city' => $validated['location_city'] ?? null,
            'location_lat' => $validated['location_lat'] ?? null,
            'location_lng' => $validated['location_lng'] ?? null,
            'vehicle_year' => $validated['vehicle_year'] ?? null,
            'mileage_km' => $validated['mileage_km'] ?? null,
            'fuel_type' => $validated['fuel_type'] ?? null,
            'transmission' => $validated['transmission'] ?? null,
            'dynamic_attributes' => $validated['dynamic_attributes'] ?? null,
        ]);

        ListingMarketplaceIndexes::persistForListing($listing);

        return new ListingResource($listing->load(['category', 'brand', 'vehicleModel', 'dealer', 'inventory', 'media']));
    }

    public function show(Request $request, Listing $listing): ListingResource
    {
        $this->authorizeForUser($request->user('sanctum'), 'view', $listing);

        $listing->increment('view_count');

        $loads = [
            'category',
            'brand',
            'vehicleModel',
            'dealer',
            'inventory',
            'media',
            'seller',
            'openAuction',
        ];
        $listing->loadMissing($loads);
        if ($request->user()?->can('update', $listing)) {
            $listing->loadMissing([
                'soldToBuyer:id,email,name',
            ]);
        }

        return new ListingResource($listing);
    }

    public function update(UpdateListingRequest $request, Listing $listing): ListingResource
    {
        $validated = $request->validated();
        $staff = $request->user()?->hasAnyRole(['super_admin', 'admin', 'moderator']);

        if (array_key_exists('dealer_id', $validated)) {
            $rawDealerId = $validated['dealer_id'];
            if ($rawDealerId === null || $rawDealerId === '') {
                if (! $staff) {
                    unset($validated['dealer_id']);
                }
            } else {
                $dealer = Dealer::findOrFail((int) $rawDealerId);
                abort_unless($request->user()?->managesDealer($dealer), 403);
                if (! $staff && $listing->dealer_id !== null && (int) $listing->dealer_id !== (int) $rawDealerId) {
                    abort(422, 'This listing is already linked to a dealer.');
                }
            }
        }

        $soldBuyerEmail = isset($validated['sold_buyer_email']) ? ($validated['sold_buyer_email'] ?? null) : null;
        $touchBuyer = array_key_exists('sold_buyer_email', $validated);
        unset($validated['sold_buyer_email']);

        $listing->fill($validated);

        if ($listing->dealer_id === null) {
            $autoDealerId = $this->resolveSingleManagedDealerId($request->user());
            if ($autoDealerId !== null) {
                $dealer = Dealer::findOrFail($autoDealerId);
                abort_unless($request->user()?->managesDealer($dealer), 403);
                $listing->dealer_id = $autoDealerId;
            }
        }

        if ($touchBuyer) {
            if (is_string($soldBuyerEmail) && trim($soldBuyerEmail) !== '') {
                $buyer = User::query()->where('email', strtolower(trim($soldBuyerEmail)))->first();
                $listing->sold_to_user_id = $buyer?->id;
            } else {
                $listing->sold_to_user_id = null;
            }
        }

        if ($staff && $listing->isDirty('status') && $listing->status === 'active' && $listing->approved_at === null) {
            $listing->approved_at = now();
        }

        $listing->save();

        ListingMarketplaceIndexes::persistForListing($listing);

        $loads = ['category', 'brand', 'vehicleModel', 'dealer', 'inventory', 'media', 'seller', 'openAuction'];
        $listing->loadMissing($loads);
        if ($request->user()?->can('update', $listing)) {
            $listing->loadMissing([
                'soldToBuyer:id,email,name',
            ]);
        }

        return new ListingResource($listing);
    }

    public function destroy(Request $request, Listing $listing): Response
    {
        $this->authorize('delete', $listing);
        $listing->delete();

        return response()->noContent();
    }
}
