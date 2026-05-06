<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DealerWarehouseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();

        return response()->json([
            'data' => $dealer->warehouses()->with('branch:id,name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();
        $this->authorize('update', $dealer);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'branch_id' => ['nullable', 'exists:dealer_branches,id'],
        ]);

        if (! empty($data['branch_id'])) {
            $branch = $dealer->branches()->where('id', $data['branch_id'])->firstOrFail();
            abort_unless($branch->dealer_id === $dealer->id, 403);
        }

        $warehouse = $dealer->warehouses()->create($data);

        return response()->json(['data' => $warehouse], 201);
    }

    public function update(Request $request, Warehouse $warehouse): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();
        abort_unless($warehouse->dealer_id === $dealer->id, 403);
        $this->authorize('update', $dealer);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'branch_id' => ['nullable', 'exists:dealer_branches,id'],
        ]);

        $warehouse->update($data);

        return response()->json(['data' => $warehouse->fresh()]);
    }

    public function destroy(Request $request, Warehouse $warehouse): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();
        abort_unless($warehouse->dealer_id === $dealer->id, 403);
        $this->authorize('update', $dealer);

        abort_if($warehouse->inventories()->exists(), 422, 'Warehouse still has inventory records.');

        $warehouse->delete();

        return response()->json(['message' => 'Warehouse deleted.']);
    }
}
