<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;

class SubscriptionPlanController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = SubscriptionPlan::query()
            ->where('is_active', true)
            ->orderBy('price')
            ->get(['id', 'slug', 'name', 'billing_interval', 'price', 'currency', 'trial_days', 'listing_quota', 'feature_matrix']);

        return response()->json(['data' => $plans]);
    }
}
