<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DealerBranch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DealerBranchController extends Controller
{
    private function dealerOrAbort(Request $request)
    {
        $dealer = $request->user()->ownedDealers()->first();
        abort_if(! $dealer, 404, 'No dealer profile.');

        return $dealer;
    }

    public function index(Request $request): JsonResponse
    {
        $dealer = $this->dealerOrAbort($request);

        return response()->json(['data' => $dealer->branches()->orderByDesc('is_primary')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $dealer = $this->dealerOrAbort($request);
        $this->authorize('update', $dealer);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address_line' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:128'],
            'district' => ['nullable', 'string', 'max:128'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'working_hours' => ['nullable', 'array'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $branch = $dealer->branches()->create($data);

        return response()->json(['data' => $branch], 201);
    }

    public function update(Request $request, DealerBranch $branch): JsonResponse
    {
        $this->authorizeBranch($request, $branch);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'address_line' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:128'],
            'district' => ['nullable', 'string', 'max:128'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'working_hours' => ['nullable', 'array'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $branch->update($data);

        return response()->json(['data' => $branch->fresh()]);
    }

    public function destroy(Request $request, DealerBranch $branch): JsonResponse
    {
        $this->authorizeBranch($request, $branch);
        $branch->delete();

        return response()->json(['message' => 'Branch removed.']);
    }

    private function authorizeBranch(Request $request, DealerBranch $branch): void
    {
        abort_unless($request->user()?->managesDealer($branch->dealer), 403);
    }
}
