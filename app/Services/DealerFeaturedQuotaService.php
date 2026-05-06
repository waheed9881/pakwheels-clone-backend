<?php

namespace App\Services;

use App\Models\Dealer;
use App\Models\Listing;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

class DealerFeaturedQuotaService
{
    /**
     * @return array{
     *   has_plan: bool,
     *   plan_name: string|null,
     *   slots: int|null,
     *   used: int,
     *   can_enable_more: bool,
     *   period_end: CarbonImmutable|null
     * }
     */
    public static function snapshot(Dealer $dealer): array
    {
        $subscription = self::activeSubscription($dealer);

        if (! $subscription || ! $subscription->plan) {
            return [
                'has_plan' => false,
                'plan_name' => null,
                'slots' => 0,
                'used' => self::usedSlots($dealer),
                'can_enable_more' => false,
                'period_end' => null,
            ];
        }

        $slots = self::featuredSlotsFromPlan($subscription->plan);
        $used = self::usedSlots($dealer);
        $unlimited = $slots === null;
        $periodEnd = self::subscriptionFeaturedUntil($subscription);

        return [
            'has_plan' => true,
            'plan_name' => $subscription->plan->name,
            'slots' => $slots,
            'used' => $used,
            'can_enable_more' => $unlimited || $used < $slots,
            'period_end' => $periodEnd,
        ];
    }

    public static function activeSubscription(Dealer $dealer): ?Subscription
    {
        return $dealer->subscriptions()
            ->whereIn('status', ['active', 'trialing'])
            ->where(function ($q): void {
                $q->whereNull('current_period_end')
                    ->orWhere('current_period_end', '>', now());
            })
            ->with('plan')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Plan limit: missing key => 0 slots; JSON null => unlimited.
     */
    public static function featuredSlotsFromPlan(?SubscriptionPlan $plan): ?int
    {
        if (! $plan) {
            return 0;
        }

        $matrix = $plan->feature_matrix;
        if (! is_array($matrix) || ! array_key_exists('featured_slots', $matrix)) {
            return 0;
        }

        $raw = $matrix['featured_slots'];
        if ($raw === null) {
            return null;
        }

        return max(0, (int) $raw);
    }

    public static function usedSlots(Dealer $dealer): int
    {
        return Listing::query()
            ->where('dealer_id', $dealer->id)
            ->where('featured', true)
            ->where(function ($q): void {
                $q->whereNull('featured_until')
                    ->orWhere('featured_until', '>', now());
            })
            ->count();
    }

    private static function subscriptionFeaturedUntil(Subscription $subscription): ?CarbonImmutable
    {
        $candidates = array_filter([
            $subscription->current_period_end,
            $subscription->trial_ends_at,
        ]);

        if ($candidates === []) {
            return null;
        }

        /** @var Carbon $best */
        $best = collect($candidates)->sortByDesc(fn ($d) => $d->timestamp)->first();

        return CarbonImmutable::parse($best);
    }
}
