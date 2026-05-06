<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Listing;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DealerInventoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();

        $query = Inventory::query()
            ->whereHas('warehouse', fn ($q) => $q->where('dealer_id', $dealer->id))
            ->with(['warehouse', 'listing:id,public_id,title,status,featured,approved_at']);

        if ($request->filled('stock_status')) {
            $query->where('stock_status', $request->query('stock_status'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 30)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();
        $this->authorize('update', $dealer);

        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'listing_id' => ['nullable', 'exists:listings,id'],
            'sku' => ['nullable', 'string', 'max:128'],
            'quantity_on_hand' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'auto_hide_when_oos' => ['sometimes', 'boolean'],
            'auto_pause_when_oos' => ['sometimes', 'boolean'],
            'mark_sold_when_oos' => ['sometimes', 'boolean'],
        ]);

        $warehouse = Warehouse::findOrFail($data['warehouse_id']);
        abort_unless($warehouse->dealer_id === $dealer->id, 403);

        if (! empty($data['listing_id'])) {
            $listing = Listing::findOrFail($data['listing_id']);
            abort_unless($listing->dealer_id === $dealer->id, 403);
            abort_unless($request->user()->can('update', $listing), 403);
            abort_if(
                Inventory::where('listing_id', $listing->id)->exists(),
                422,
                'Listing already linked to inventory.',
            );
        }

        $inventory = Inventory::create([
            'warehouse_id' => $warehouse->id,
            'listing_id' => $data['listing_id'] ?? null,
            'sku' => $data['sku'] ?? null,
            'quantity_on_hand' => $data['quantity_on_hand'],
            'quantity_reserved' => 0,
            'low_stock_threshold' => $data['low_stock_threshold'] ?? 0,
            'stock_status' => 'in_stock',
            'auto_hide_when_oos' => (bool) ($data['auto_hide_when_oos'] ?? false),
            'auto_pause_when_oos' => (bool) ($data['auto_pause_when_oos'] ?? false),
            'mark_sold_when_oos' => (bool) ($data['mark_sold_when_oos'] ?? true),
        ]);

        return response()->json(['data' => $inventory->load('listing', 'warehouse')], 201);
    }

    public function update(Request $request, Inventory $inventory): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();
        abort_unless($inventory->warehouse->dealer_id === $dealer->id, 403);
        $this->authorize('update', $dealer);

        $data = $request->validate([
            'listing_id' => ['sometimes', 'nullable', 'exists:listings,id'],
            'sku' => ['nullable', 'string', 'max:128'],
            'quantity_on_hand' => ['sometimes', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'auto_hide_when_oos' => ['sometimes', 'boolean'],
            'auto_pause_when_oos' => ['sometimes', 'boolean'],
            'mark_sold_when_oos' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('listing_id', $data)) {
            $listingId = $data['listing_id'];
            unset($data['listing_id']);

            if ($listingId === null) {
                $inventory->listing_id = null;
            } else {
                $listing = Listing::findOrFail($listingId);
                abort_unless($listing->dealer_id === $dealer->id, 403);
                abort_unless($request->user()->can('update', $listing), 403);
                abort_if(
                    Inventory::query()
                        ->where('listing_id', $listing->id)
                        ->whereKeyNot($inventory->id)
                        ->exists(),
                    422,
                    'Listing already linked to inventory.',
                );
                $inventory->listing_id = $listing->id;
            }
        }

        if ($data !== []) {
            $inventory->fill($data);
        }
        $inventory->save();

        return response()->json(['data' => $inventory->fresh(['listing', 'warehouse'])]);
    }
}
