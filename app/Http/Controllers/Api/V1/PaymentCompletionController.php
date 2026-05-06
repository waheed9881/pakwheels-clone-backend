<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingBoostOrder;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PaymentCompletionController extends Controller
{
    /**
     * Marks stub-method payments completed after redirect (cash / bank_transfer / rocket).
     * When payable is a listing, extends featured placement using payment meta (boost package).
     */
    public function completeStub(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($payment->payer_user_id === $request->user()->id, 403);

        if ($payment->status !== 'pending') {
            return response()->json(['message' => 'Payment is not pending.'], 422);
        }

        if (! in_array($payment->method, ['cash', 'bank_transfer', 'rocket'], true)) {
            return response()->json(['message' => 'This completion endpoint only applies to demo stub methods.'], 422);
        }

        return DB::transaction(function () use ($request, $payment): JsonResponse {
            $payment->forceFill(['status' => 'completed'])->save();

            $listing = null;
            $durationDays = 7;
            $payment->loadMissing('payable');
            if ($payment->payable instanceof Listing) {
                $listing = $payment->payable;
                Gate::forUser($request->user())->authorize('update', $listing);

                $meta = $payment->meta;
                if (is_array($meta) && isset($meta['listing_boost']['duration_days'])) {
                    $durationDays = max(1, (int) $meta['listing_boost']['duration_days']);
                }

                $base = now();
                if ($listing->featured && $listing->featured_until && $listing->featured_until->isFuture()) {
                    $base = $listing->featured_until;
                }
                $featuredUntil = $base->copy()->addDays($durationDays);

                $listing->forceFill([
                    'featured' => true,
                    'featured_until' => $featuredUntil,
                ])->save();

                ListingBoostOrder::create([
                    'listing_id' => $listing->id,
                    'user_id' => $request->user()->id,
                    'boost_type' => 'paid_package',
                    'status' => 'completed',
                    'starts_at' => now(),
                    'ends_at' => $featuredUntil,
                    'amount' => $payment->amount,
                ]);

                return response()->json([
                    'message' => 'Payment recorded.',
                    'payment_public_id' => $payment->public_id,
                    'listing_boosted' => true,
                    'featured_until' => $featuredUntil->toIso8601String(),
                    'featured_boost_days' => $durationDays,
                ]);
            }

            return response()->json([
                'message' => 'Payment recorded.',
                'payment_public_id' => $payment->public_id,
                'listing_boosted' => false,
            ]);
        });
    }
}
