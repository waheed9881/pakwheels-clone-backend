<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    public function indexListing(Listing $listing): JsonResponse
    {
        $this->authorize('view', $listing);

        if ($listing->status !== 'sold') {
            return response()->json([
                'data' => [
                    'current_page' => 1,
                    'data' => [],
                    'first_page_url' => null,
                    'from' => null,
                    'last_page' => 1,
                    'last_page_url' => null,
                    'links' => [],
                    'next_page_url' => null,
                    'path' => request()->path(),
                    'per_page' => 20,
                    'prev_page_url' => null,
                    'to' => null,
                    'total' => 0,
                ],
            ]);
        }

        $reviews = $listing->reviews()
            ->publicApproved()
            ->with('reviewer:id,name')
            ->latest()
            ->paginate(20);

        return response()->json(['data' => $reviews]);
    }

    public function indexDealer(string $slug): JsonResponse
    {
        $dealer = Dealer::where('slug', $slug)->firstOrFail();

        $reviews = $dealer->reviews()
            ->publicApproved()
            ->with('reviewer:id,name')
            ->latest()
            ->paginate(20);

        return response()->json(['data' => $reviews]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reviewable_type' => ['required', Rule::in(['listing', 'dealer'])],
            'reviewable_id' => ['required'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'verified_purchase' => ['sometimes', 'boolean'],
        ]);

        if ($data['reviewable_type'] === 'listing') {
            $rid = $data['reviewable_id'];
            $subject = Listing::query()
                ->where(function ($q) use ($rid): void {
                    $q->where('public_id', (string) $rid);
                    if (is_numeric((string) $rid) && ctype_digit((string) $rid)) {
                        $q->orWhere('id', (int) $rid);
                    }
                })
                ->firstOrFail();
            $this->authorize('view', $subject);

            abort_unless($subject->status === 'sold', 422, 'Reviews unlock only after this listing is marked sold.');
            abort_if(! $subject->sold_to_user_id, 422, 'The seller must record the buyer on this sold listing before reviews are enabled.');
            abort_unless(
                (int) $subject->sold_to_user_id === (int) $request->user()->id,
                403,
                'Only the verified buyer assigned to this sale can submit a listing review.'
            );
        } else {
            $subject = Dealer::findOrFail((int) $data['reviewable_id']);
        }

        $review = Review::create([
            'reviewer_user_id' => $request->user()->id,
            'reviewable_type' => $data['reviewable_type'],
            'reviewable_id' => $subject->id,
            'rating' => $data['rating'],
            'title' => $data['title'] ?? null,
            'body' => $data['body'] ?? null,
            'verified_purchase' => $data['reviewable_type'] === 'listing'
                ? true
                : (bool) ($data['verified_purchase'] ?? false),
            'approved_at' => $request->user()->hasAnyRole(['super_admin', 'admin']) ? now() : null,
        ]);

        return response()->json(['data' => $review], 201);
    }

    public function reply(Request $request, Review $review): JsonResponse
    {
        $subject = $review->reviewable;

        if ($subject instanceof Listing) {
            $this->authorize('update', $subject);
        } elseif ($subject instanceof Dealer) {
            $this->authorize('update', $subject);
        } else {
            abort(403);
        }

        $data = $request->validate(['body' => ['required', 'string']]);

        $reply = $review->replies()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
        ]);

        return response()->json(['data' => $reply], 201);
    }
}
