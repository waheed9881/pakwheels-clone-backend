<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FeaturedBoostPackage;
use Illuminate\Http\JsonResponse;

class FeaturedBoostPackageCatalogController extends Controller
{
    /** Public catalog for pricing strips (post-ad, marketing). */
    public function index(): JsonResponse
    {
        $rows = FeaturedBoostPackage::query()
            ->active()
            ->ordered()
            ->get([
                'slug',
                'name',
                'duration_days',
                'price',
                'currency',
            ]);

        return response()->json(['data' => $rows]);
    }
}
