<?php

namespace App\Services;

use App\Models\FeaturedBoostPackage;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\User;
use App\Payments\Exceptions\PaymentGatewayNotConfiguredException;
use App\Payments\PaymentDriverResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class PaymentIntentCreator
{
    public function __construct(
        private readonly PaymentDriverResolver $resolver,
    ) {}

    public function create(Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'currency' => ['nullable', 'string', 'max:8'],
            'method' => ['required', Rule::in(['bkash', 'nagad', 'sslcommerz', 'rocket', 'bank_transfer', 'cash'])],
            'payable_type' => ['nullable', 'string', 'max:64', Rule::in(array_keys(Relation::morphMap()))],
            /** For `listing`, pass numeric id or `public_id` (UUID string). Other morph types expect numeric ids. */
            'payable_id' => ['nullable'],
            /** Required when paying for a listing featured boost package. */
            'listing_boost_package_slug' => ['nullable', 'string', 'max:64'],
            'return_url' => ['nullable', 'url'],
            'success_url' => ['nullable', 'url'],
            'fail_url' => ['nullable', 'url'],
            'cancel_url' => ['nullable', 'url'],
            'callback_url' => ['nullable', 'url'],
        ]);

        if (! empty($data['payable_type']) && (! array_key_exists('payable_id', $data) || $data['payable_id'] === null || $data['payable_id'] === '')) {
            return response()->json(['message' => 'payable_id is required when payable_type is set.'], 422);
        }

        if (empty($data['payable_type']) && array_key_exists('payable_id', $data) && $data['payable_id'] !== null && $data['payable_id'] !== '') {
            return response()->json(['message' => 'payable_type is required when payable_id is set.'], 422);
        }

        $payableModel = null;
        $paymentMeta = null;
        if (! empty($data['payable_type'])) {
            $payableModel = $this->resolvePayableModel($data['payable_type'], $data['payable_id']);
            if (! $payableModel) {
                return response()->json(['message' => 'Payable not found.'], 422);
            }
            if ($payableModel instanceof Listing) {
                Gate::forUser($request->user())->authorize('update', $payableModel);
                $slug = $data['listing_boost_package_slug'] ?? null;
                if (empty($slug)) {
                    return response()->json(['message' => 'listing_boost_package_slug is required when payable_type is listing.'], 422);
                }
                $pkg = FeaturedBoostPackage::query()->where('slug', $slug)->where('is_active', true)->first();
                if (! $pkg) {
                    return response()->json(['message' => 'Invalid featured boost package.'], 422);
                }
                $data['amount'] = (float) $pkg->price;
                $data['currency'] = $pkg->currency;
                $paymentMeta = [
                    'listing_boost' => [
                        'slug' => $pkg->slug,
                        'duration_days' => $pkg->duration_days,
                    ],
                ];
            }
        }

        if (in_array($data['method'], ['sslcommerz', 'bkash', 'nagad'], true) && (float) $data['amount'] < 10) {
            return response()->json(['message' => 'Minimum amount for this gateway is 10.'], 422);
        }

        /** @var User $user */
        $user = $request->user();

        $returnUrl = $data['return_url'] ?? config('app.url');

        $payment = Payment::query()->create([
            'payer_user_id' => $user->id,
            'payable_type' => $payableModel ? $data['payable_type'] : null,
            'payable_id' => $payableModel ? $payableModel->getKey() : null,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? 'BDT',
            'method' => $data['method'],
            'status' => 'pending',
            'meta' => $paymentMeta,
        ]);

        $withPid = static function (string $url) use ($payment): string {
            $glue = str_contains($url, '?') ? '&' : '?';

            return $url.$glue.'payment_pid='.rawurlencode($payment->public_id);
        };

        $context = [
            'success_url' => $withPid($data['success_url'] ?? $returnUrl.'?payment=success'),
            'fail_url' => $withPid($data['fail_url'] ?? $returnUrl.'?payment=fail'),
            'cancel_url' => $withPid($data['cancel_url'] ?? $returnUrl.'?payment=cancel'),
            'callback_url' => $withPid($data['callback_url'] ?? $returnUrl.'?payment=callback'),
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => $user->phone,
        ];

        try {
            $driver = $this->resolver->forMethod($data['method']);
            $result = $driver->initiate($payment, $context);
        } catch (PaymentGatewayNotConfiguredException $e) {
            $payment->delete();

            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('payment_intent_failed', [
                'payment_id' => $payment->id,
                'method' => $data['method'],
                'exception' => $e,
            ]);
            $payment->delete();

            return response()->json(['message' => 'Payment could not be started. Try again later.'], 503);
        }

        $payment->forceFill([
            'gateway_reference' => $result->gatewayReference,
            'gateway_payload' => $result->gatewayRaw,
        ])->save();

        DB::table('payment_gateway_logs')->insert([
            'payment_id' => $payment->id,
            'gateway' => $data['method'],
            'direction' => 'outbound',
            'payload' => json_encode($result->gatewayRaw),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'payment_public_id' => $payment->public_id,
            'redirect_url' => $result->redirectUrl,
            'gateway_reference' => $result->gatewayReference,
            'method' => $data['method'],
        ]);
    }

    private function resolvePayableModel(string $type, mixed $identifier): ?Model
    {
        $class = Relation::getMorphedModel($type);
        if (! $class) {
            return null;
        }

        if ($type === 'listing') {
            return Listing::query()
                ->where(function ($q) use ($identifier): void {
                    $q->where('public_id', (string) $identifier);
                    if (is_numeric((string) $identifier) && ctype_digit((string) $identifier)) {
                        $q->orWhere('id', (int) $identifier);
                    }
                })
                ->first();
        }

        if (! is_numeric((string) $identifier) || ! ctype_digit((string) $identifier)) {
            return null;
        }

        return $class::query()->find((int) $identifier);
    }
}
