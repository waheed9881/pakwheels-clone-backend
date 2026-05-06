<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BrandNewsItem;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\Review;
use App\Services\BangladeshAutomotiveNewsPulse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class EditorialController extends Controller
{
    public function brandNews(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 12), 1), 48);

        $paginator = BrandNewsItem::query()
            ->with(['brand:id,name,slug,logo_path'])
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->orderByDesc('published_at')
            ->paginate($perPage);

        $rows = $paginator->getCollection()->map(function (BrandNewsItem $item): array {
            return [
                'id' => $item->id,
                'title' => $item->title,
                'slug' => $item->slug,
                'excerpt' => $item->excerpt,
                'cover_image_path' => $item->cover_image_path,
                'published_at' => $item->published_at,
                'brand' => $item->brand ? [
                    'name' => $item->brand->name,
                    'slug' => $item->brand->slug,
                    'logo_path' => $item->brand->logo_path,
                ] : null,
            ];
        })->values()->all();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function brandNewsShow(string $slug): JsonResponse
    {
        $item = BrandNewsItem::query()
            ->with(['brand:id,name,slug,logo_path'])
            ->where('slug', $slug)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->firstOrFail();

        return response()->json([
            'data' => [
                'id' => $item->id,
                'title' => $item->title,
                'slug' => $item->slug,
                'excerpt' => $item->excerpt,
                'cover_image_path' => $item->cover_image_path,
                'body' => $item->body,
                'published_at' => $item->published_at,
                'brand' => $item->brand ? [
                    'name' => $item->brand->name,
                    'slug' => $item->brand->slug,
                    'logo_path' => $item->brand->logo_path,
                ] : null,
            ],
        ]);
    }

    /** Homepage new-car strip — Bangladesh automotive headlines via Google News RSS (cached; no paid API key). */
    public function newCarsPulse(): JsonResponse
    {
        $data = Cache::remember('api.editorial.new_cars_pulse.v3', now()->addMinutes(15), function (): array {
            if (function_exists('set_time_limit')) {
                @set_time_limit(120);
            }

            try {
                return (new BangladeshAutomotiveNewsPulse)->fetchAll();
            } catch (\Throwable $e) {
                Log::warning('newCarsPulse aggregate failed', ['message' => $e->getMessage()]);

                return ['latest' => [], 'popular' => [], 'upcoming' => []];
            }
        });

        return response()->json([
            'data' => $data,
            'meta' => [
                'provider' => 'google_news_rss_bd',
                'cache_ttl_minutes' => 15,
            ],
        ]);
    }

    /**
     * New cars landing payload for Bangladesh: comparisons, reviews, stories, FAQs, partner strips.
     */
    public function newCarsLanding(): JsonResponse
    {
        $data = Cache::remember('api.editorial.new_cars_landing.v2', now()->addMinutes(5), function (): array {
            $articles = BrandNewsItem::query()
                ->with(['brand:id,name,slug,logo_path'])
                ->whereNotNull('published_at')
                ->where('published_at', '<=', now())
                ->orderByDesc('published_at')
                ->limit(5)
                ->get()
                ->map(function (BrandNewsItem $item): array {
                    return [
                        'id' => $item->id,
                        'title' => $item->title,
                        'slug' => $item->slug,
                        'excerpt' => $item->excerpt,
                        'cover_image_path' => $item->cover_image_path,
                        'published_at' => $item->published_at,
                        'brand' => $item->brand ? [
                            'name' => $item->brand->name,
                            'slug' => $item->brand->slug,
                            'logo_path' => $item->brand->logo_path,
                        ] : null,
                    ];
                })
                ->values()
                ->all();

            $compareRows = Listing::query()
                ->publicCatalog()
                ->where('listing_type', 'new_car')
                ->with(['coverMedia', 'brand:id,name', 'vehicleModel:id,name'])
                ->orderByDesc('view_count')
                ->limit(12)
                ->get();

            $comparisonPairs = [];
            for ($i = 0; $i + 1 < $compareRows->count(); $i += 2) {
                $comparisonPairs[] = [
                    'left' => $this->listingBriefForCompare($compareRows[$i]),
                    'right' => $this->listingBriefForCompare($compareRows[$i + 1]),
                ];
                if (count($comparisonPairs) >= 3) {
                    break;
                }
            }

            $newCarIds = Listing::query()
                ->publicCatalog()
                ->where('listing_type', 'new_car')
                ->pluck('id');

            $listingReviews = [];
            if ($newCarIds->isNotEmpty()) {
                $listingReviews = Review::query()
                    ->publicApproved()
                    ->where('reviewable_type', 'listing')
                    ->whereIn('reviewable_id', $newCarIds)
                    ->with(['reviewer:id,name'])
                    ->with(['reviewable' => function ($q): void {
                        $q->select(['id', 'public_id', 'title'])->with(['coverMedia']);
                    }])
                    ->latest()
                    ->limit(4)
                    ->get()
                    ->map(function (Review $review): array {
                        $listing = $review->reviewable instanceof Listing ? $review->reviewable : null;

                        return [
                            'id' => $review->id,
                            'rating' => $review->rating,
                            'title' => $review->title,
                            'body' => $review->body,
                            'created_at' => $review->created_at,
                            'reviewer_name' => $review->reviewer?->name,
                            'listing' => $listing ? [
                                'public_id' => $listing->public_id,
                                'title' => $listing->title,
                                'thumb_path' => $listing->coverMedia?->path,
                            ] : null,
                        ];
                    })
                    ->values()
                    ->all();
            }

            return [
                'articles' => $articles,
                'comparison_pairs' => $comparisonPairs,
                'listing_reviews' => $listingReviews,
                'faqs' => [
                    [
                        'question' => 'Which are the most popular new cars available in Bangladesh?',
                        'answer' => 'Trending showroom listings appear under Popular New Cars on this page — they are ranked from live inventory views and featured placements from verified dealers.',
                    ],
                    [
                        'question' => 'Which are the most popular new car brands?',
                        'answer' => 'Use New Cars by Make to jump straight into a brand’s showroom listings. Inventory refreshes as dealers publish new models and trims.',
                    ],
                    [
                        'question' => 'Are there any upcoming cars?',
                        'answer' => 'The Upcoming Cars grid surfaces listings tagged as upcoming or expected launches in their showroom profile — availability follows dealer announcements.',
                    ],
                    [
                        'question' => 'Which brands offer electric cars?',
                        'answer' => 'Filter new inventory by fuel type (electric / hybrid) from listings search, or browse Electric / Hybrid shortcuts under New Cars by Category.',
                    ],
                ],
                'financing_partners' => [
                    ['name' => 'BRAC Bank'],
                    ['name' => 'Eastern Bank'],
                    ['name' => 'Dutch-Bangla Bank'],
                    ['name' => 'Prime Bank'],
                    ['name' => 'City Bank'],
                    ['name' => 'Standard Chartered Bangladesh'],
                ],
                'insurance_partners' => [
                    ['name' => 'Green Delta Insurance'],
                    ['name' => 'Sadharan Bima Corporation'],
                    ['name' => 'Pragati Insurance'],
                    ['name' => 'Popular Life Insurance'],
                    ['name' => 'MetLife Bangladesh'],
                    ['name' => 'Guardian Life Insurance'],
                ],
            ];
        });

        return response()->json(['data' => $data]);
    }

    /** @return array{id: string, title: string, thumb_path: ?string, subtitle: string} */
    private function listingBriefForCompare(Listing $listing): array
    {
        $brand = $listing->brand?->name;
        $model = $listing->vehicleModel?->name;
        $subtitle = trim(implode(' ', array_filter([$brand, $model])));

        return [
            'id' => (string) $listing->public_id,
            'title' => $listing->title,
            'thumb_path' => $listing->coverMedia?->path,
            'subtitle' => $subtitle !== '' ? $subtitle : ($brand ?? $listing->title),
        ];
    }

    public function testimonials(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->query('limit', 12), 1), 24);

        $reviews = Review::query()
            ->publicApproved()
            ->where('reviewable_type', Dealer::class)
            ->with(['reviewer:id,name', 'reviewable'])
            ->latest()
            ->limit($limit)
            ->get();

        $payload = $reviews->map(function (Review $review): array {
            $dealer = $review->reviewable instanceof Dealer ? $review->reviewable : null;

            return [
                'id' => $review->id,
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'verified_purchase' => $review->verified_purchase,
                'created_at' => $review->created_at,
                'reviewer' => [
                    'name' => $review->reviewer?->name,
                ],
                'dealer' => $dealer ? [
                    'slug' => $dealer->slug,
                    'business_name' => $dealer->business_name,
                ] : null,
            ];
        });

        return response()->json(['data' => $payload]);
    }
}
