<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DealerProfileResource;
use App\Models\Dealer;

class DealerProfileController extends Controller
{
    public function show(string $slug): DealerProfileResource
    {
        $dealer = Dealer::query()
            ->where('slug', $slug)
            ->with([
                'branches',
                'listings' => fn ($q) => $q->publicCatalog()->with(['media', 'brand'])->latest()->limit(100),
            ])
            ->firstOrFail();

        return new DealerProfileResource($dealer);
    }
}
