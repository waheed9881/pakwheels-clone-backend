<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Dealer;
use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = Conversation::query()
            ->forUser($request->user()->id)
            ->with(['listing', 'dealer', 'participants.user:id,name'])
            ->latest('last_message_at')
            ->paginate(25);

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['nullable', 'integer', 'exists:listings,id'],
            'listing_public_id' => ['nullable', 'string', 'max:64'],
            'dealer_slug' => ['nullable', 'string', 'max:255'],
        ]);

        $hasListing = $request->filled('listing_id') || $request->filled('listing_public_id');
        $hasDealer = $request->filled('dealer_slug');

        abort_if(! $hasListing && ! $hasDealer, 422, 'Provide listing_public_id, listing_id, or dealer_slug.');
        abort_if($hasListing && $hasDealer, 422, 'Send only one of listing identifiers or dealer_slug.');

        if ($hasDealer) {
            return $this->storeDealerConversation($request, (string) $data['dealer_slug']);
        }

        return $this->storeListingConversation($request, $data);
    }

    protected function storeListingConversation(Request $request, array $data): JsonResponse
    {
        $listing = $request->filled('listing_public_id')
            ? Listing::query()->where('public_id', $data['listing_public_id'])->firstOrFail()
            : Listing::query()->findOrFail((int) $data['listing_id']);

        $this->authorize('view', $listing);

        $buyerId = $request->user()->id;
        $sellerId = $listing->user_id;

        abort_if($buyerId === $sellerId, 422, 'Cannot message yourself.');

        $conversation = Conversation::query()
            ->where('listing_id', $listing->id)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $buyerId))
            ->whereHas('participants', fn ($q) => $q->where('user_id', $sellerId))
            ->first();

        if (! $conversation) {
            $conversation = Conversation::create([
                'listing_id' => $listing->id,
                'dealer_id' => $listing->dealer_id,
                'subject' => $listing->title,
                'last_message_at' => now(),
            ]);

            foreach ([$buyerId, $sellerId] as $uid) {
                ConversationParticipant::firstOrCreate(
                    ['conversation_id' => $conversation->id, 'user_id' => $uid],
                    [],
                );
            }
        }

        return response()->json([
            'data' => $conversation->load(['listing', 'dealer', 'participants.user']),
        ], 201);
    }

    protected function storeDealerConversation(Request $request, string $slug): JsonResponse
    {
        $dealer = Dealer::query()->where('slug', $slug)->firstOrFail();

        $buyerId = $request->user()->id;
        $ownerId = $dealer->owner_user_id;

        abort_if($buyerId === $ownerId, 422, 'Cannot message your own showroom.');
        abort_if($dealer->staffLinks()->where('user_id', $buyerId)->exists(), 422, 'Use staff tools instead of buyer chat.');

        $conversation = Conversation::query()
            ->whereNull('listing_id')
            ->where('dealer_id', $dealer->id)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $buyerId))
            ->whereHas('participants', fn ($q) => $q->where('user_id', $ownerId))
            ->first();

        if (! $conversation) {
            $conversation = Conversation::create([
                'listing_id' => null,
                'dealer_id' => $dealer->id,
                'subject' => $dealer->business_name.' · showroom',
                'last_message_at' => now(),
            ]);

            foreach ([$buyerId, $ownerId] as $uid) {
                ConversationParticipant::firstOrCreate(
                    ['conversation_id' => $conversation->id, 'user_id' => $uid],
                    [],
                );
            }
        }

        return response()->json([
            'data' => $conversation->load(['listing', 'dealer', 'participants.user']),
        ], 201);
    }
}
