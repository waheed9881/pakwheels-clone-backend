<?php

namespace App\Payments\Drivers;

use App\Models\Payment;
use App\Payments\Contracts\PaymentDriver;
use App\Payments\PaymentInitiationResult;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class BkashPaymentDriver implements PaymentDriver
{
    public function label(): string
    {
        return 'bkash';
    }

    public function configured(): bool
    {
        foreach (['app_key', 'app_secret', 'username', 'password'] as $key) {
            $v = config('payments.bkash.'.$key);
            if (! is_string($v) || $v === '') {
                return false;
            }
        }

        return true;
    }

    public function initiate(Payment $payment, array $context): PaymentInitiationResult
    {
        if (! $this->configured()) {
            throw new RuntimeException('bKash is not configured.');
        }

        $sandbox = (bool) config('payments.bkash.sandbox');
        $base = $sandbox
            ? (string) config('payments.bkash.base_url_sandbox')
            : (string) config('payments.bkash.base_url_live');

        $appKey = (string) config('payments.bkash.app_key');
        $appSecret = (string) config('payments.bkash.app_secret');
        $username = (string) config('payments.bkash.username');
        $password = (string) config('payments.bkash.password');

        $grant = Http::timeout(30)
            ->withHeaders([
                'username' => $username,
                'password' => $password,
                'Content-Type' => 'application/json',
            ])
            ->post($base.'/tokenized/checkout/token/grant', [
                'app_key' => $appKey,
                'app_secret' => $appSecret,
            ]);

        if (! $grant->successful()) {
            throw new RuntimeException('bKash token grant failed: '.$grant->body());
        }

        /** @var array<string, mixed> $grantJson */
        $grantJson = $grant->json() ?? [];
        $idToken = isset($grantJson['id_token']) ? (string) $grantJson['id_token'] : '';
        if ($idToken === '') {
            throw new RuntimeException('bKash token grant returned no id_token.');
        }

        $amount = number_format((float) $payment->amount, 2, '.', '');
        $payerRef = $context['customer_phone'] ?: ($context['customer_email'] ?: '01700000000');

        $createBody = [
            'mode' => '0011',
            'payerReference' => $payerRef,
            'callbackURL' => $context['callback_url'],
            'amount' => $amount,
            'currency' => $payment->currency,
            'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->public_id,
        ];

        $create = Http::timeout(30)
            ->withHeaders([
                'Authorization' => $idToken,
                'X-APP-Key' => $appKey,
                'Content-Type' => 'application/json',
            ])
            ->post($base.'/tokenized/checkout/create', $createBody);

        if (! $create->successful()) {
            throw new RuntimeException('bKash create payment failed: '.$create->body());
        }

        /** @var array<string, mixed> $cj */
        $cj = $create->json() ?? [];

        $redirect = '';
        foreach (['bkashURL', 'bkashUrl', 'paymentRedirectURL'] as $k) {
            if (! empty($cj[$k]) && is_string($cj[$k])) {
                $redirect = $cj[$k];
                break;
            }
        }

        if ($redirect === '') {
            throw new RuntimeException('bKash create payment returned no redirect URL.');
        }

        $paymentId = isset($cj['paymentID']) ? (string) $cj['paymentID'] : null;

        return new PaymentInitiationResult(
            redirectUrl: $redirect,
            gatewayReference: $paymentId,
            gatewayRaw: $cj,
        );
    }
}
