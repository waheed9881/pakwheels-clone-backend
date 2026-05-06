<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminSubscriptionPlanController extends Controller
{
    private function serialize(SubscriptionPlan $plan): array
    {
        $matrix = is_array($plan->feature_matrix) ? $plan->feature_matrix : [];
        $featuredSlots = array_key_exists('featured_slots', $matrix) ? $matrix['featured_slots'] : null;

        return [
            'id' => $plan->id,
            'slug' => $plan->slug,
            'name' => $plan->name,
            'billing_interval' => $plan->billing_interval,
            'price' => $plan->price,
            'currency' => $plan->currency,
            'trial_days' => $plan->trial_days,
            'listing_quota' => $plan->listing_quota,
            'feature_matrix' => $matrix,
            'featured_slots' => $featuredSlots,
            'is_active' => (bool) $plan->is_active,
            'created_at' => $plan->created_at?->toIso8601String(),
            'updated_at' => $plan->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $existingMatrix
     * @return array<string, mixed>
     */
    private function normalizedFeatureMatrix(?array $existingMatrix, ?int $featuredSlots): array
    {
        $base = is_array($existingMatrix) ? $existingMatrix : [];

        return array_merge($base, ['featured_slots' => $featuredSlots]);
    }

    public function index(): JsonResponse
    {
        $plans = SubscriptionPlan::query()
            ->orderBy('price')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $plans->map(fn (SubscriptionPlan $p): array => $this->serialize($p))->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatedPayload($request, null);
        $plan = SubscriptionPlan::query()->create($data);

        return response()->json(['data' => $this->serialize($plan)], 201);
    }

    public function update(Request $request, SubscriptionPlan $subscriptionPlan): JsonResponse
    {
        $data = $this->validatedPayload($request, $subscriptionPlan);
        $subscriptionPlan->fill($data);
        $subscriptionPlan->save();

        return response()->json(['data' => $this->serialize($subscriptionPlan->fresh())]);
    }

    public function destroy(SubscriptionPlan $subscriptionPlan): JsonResponse
    {
        if ($subscriptionPlan->subscriptions()->exists()) {
            return response()->json([
                'message' => 'This plan cannot be deleted while dealers are subscribed to it.',
            ], 422);
        }

        $subscriptionPlan->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPayload(Request $request, ?SubscriptionPlan $existing): array
    {
        $slugRule = [
            'string',
            'max:255',
            'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            Rule::unique('subscription_plans', 'slug')->ignore($existing?->id),
        ];

        if ($existing === null) {
            $validated = $request->validate([
                'slug' => array_merge(['required'], $slugRule),
                'name' => ['required', 'string', 'max:255'],
                'billing_interval' => ['required', 'string', Rule::in(['monthly'])],
                'price' => ['required', 'numeric', 'min:0'],
                'currency' => ['sometimes', 'string', 'max:8', Rule::in(['BDT'])],
                'trial_days' => ['sometimes', 'integer', 'min:0', 'max:65535'],
                'listing_quota' => ['nullable', 'integer', 'min:1'],
                'featured_slots' => ['nullable', 'integer', 'min:0'],
                'is_active' => ['sometimes', 'boolean'],
            ]);
            $trialDays = array_key_exists('trial_days', $validated) ? (int) $validated['trial_days'] : 3;
        } else {
            $validated = $request->validate([
                'slug' => array_merge(['sometimes'], $slugRule),
                'name' => ['sometimes', 'string', 'max:255'],
                'billing_interval' => ['sometimes', 'string', Rule::in(['monthly'])],
                'price' => ['sometimes', 'numeric', 'min:0'],
                'currency' => ['sometimes', 'string', 'max:8', Rule::in(['BDT'])],
                'trial_days' => ['sometimes', 'integer', 'min:0', 'max:65535'],
                'listing_quota' => ['nullable', 'integer', 'min:1'],
                'featured_slots' => ['nullable', 'integer', 'min:0'],
                'is_active' => ['sometimes', 'boolean'],
            ]);
            $trialDays = array_key_exists('trial_days', $validated)
                ? (int) $validated['trial_days']
                : (int) $existing->trial_days;
        }

        $currency = strtoupper((string) ($validated['currency'] ?? ($existing?->currency ?? 'BDT')));
        if ($currency !== 'BDT') {
            $currency = 'BDT';
        }

        if ($existing === null) {
            $listingQuota = array_key_exists('listing_quota', $validated) && $validated['listing_quota'] !== null
                ? (int) $validated['listing_quota']
                : null;
            $featuredSlots = array_key_exists('featured_slots', $validated) && $validated['featured_slots'] !== null
                ? (int) $validated['featured_slots']
                : null;
            $existingMatrix = [];
        } else {
            $listingQuota = array_key_exists('listing_quota', $validated)
                ? ($validated['listing_quota'] !== null ? (int) $validated['listing_quota'] : null)
                : $existing->listing_quota;
            $featuredSlots = array_key_exists('featured_slots', $validated)
                ? ($validated['featured_slots'] !== null ? (int) $validated['featured_slots'] : null)
                : $this->featuredSlotsFromMatrix(is_array($existing->feature_matrix) ? $existing->feature_matrix : []);
            $existingMatrix = is_array($existing->feature_matrix) ? $existing->feature_matrix : [];
        }

        $featureMatrix = $this->normalizedFeatureMatrix($existingMatrix, $featuredSlots);

        $isActive = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : ($existing !== null ? (bool) $existing->is_active : true);

        return [
            'slug' => $validated['slug'] ?? $existing?->slug,
            'name' => $validated['name'] ?? $existing?->name,
            'billing_interval' => $validated['billing_interval'] ?? $existing?->billing_interval,
            'price' => $validated['price'] ?? $existing?->price,
            'currency' => $currency,
            'trial_days' => $trialDays,
            'listing_quota' => $listingQuota,
            'feature_matrix' => $featureMatrix,
            'is_active' => $isActive,
        ];
    }

    /**
     * @param  array<string, mixed>  $matrix
     */
    private function featuredSlotsFromMatrix(array $matrix): ?int
    {
        if (! array_key_exists('featured_slots', $matrix)) {
            return null;
        }

        $v = $matrix['featured_slots'];

        return $v === null ? null : (int) $v;
    }
}
