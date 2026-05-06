<?php

namespace App\Payments\Drivers;

use App\Models\Payment;
use App\Payments\Contracts\PaymentDriver;
use App\Payments\PaymentInitiationResult;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SslCommerzPaymentDriver implements PaymentDriver
{
    public function label(): string
    {
        return 'sslcommerz';
    }

    public function configured(): bool
    {
        $id = config('payments.sslcommerz.store_id');
        $pw = config('payments.sslcommerz.store_password');

        return is_string($id) && $id !== '' && is_string($pw) && $pw !== '';
    }

    public function initiate(Payment $payment, array $context): PaymentInitiationResult
    {
        if (! $this->configured()) {
            throw new RuntimeException('SSLCommerz is not configured.');
        }

        $sandbox = (bool) config('payments.sslcommerz.sandbox');
        $endpoint = $sandbox
            ? 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php';

        $tranId = 'txn'.substr(str_replace('-', '', $payment->public_id), 0, 26);

        $amount = number_format((float) $payment->amount, 2, '.', '');
        $phone = $context['customer_phone'] ?: '01700000000';
        $email = $context['customer_email'] ?: 'customer@example.com';
        $name = $context['customer_name'] ?: 'Customer';

        $payload = [
            'store_id' => config('payments.sslcommerz.store_id'),
            'store_passwd' => config('payments.sslcommerz.store_password'),
            'total_amount' => $amount,
            'currency' => $payment->currency,
            'tran_id' => $tranId,
            'success_url' => $context['success_url'],
            'fail_url' => $context['fail_url'],
            'cancel_url' => $context['cancel_url'],
            'cus_name' => $name,
            'cus_email' => $email,
            'cus_phone' => $phone,
            'cus_add1' => 'Dhaka',
            'cus_city' => 'Dhaka',
            'cus_country' => 'Bangladesh',
            'shipping_method' => 'NO',
            'product_name' => 'BanglaRChaka payment',
            'product_category' => 'service',
            'product_profile' => 'general',
            'value_a' => $payment->public_id,
        ];

        $response = Http::asForm()
            ->timeout(30)
            ->post($endpoint, $payload);

        if (! $response->successful()) {
            throw new RuntimeException('SSLCommerz HTTP error: '.$response->status());
        }

        /** @var array<string, mixed> $json */
        $json = $response->json() ?? [];

        $gatewayUrl = isset($json['GatewayPageURL']) ? (string) $json['GatewayPageURL'] : '';
        $sessionKey = isset($json['sessionkey']) ? (string) $json['sessionkey'] : null;

        if ($gatewayUrl === '') {
            throw new RuntimeException(
                'SSLCommerz session failed: '.(isset($json['failedreason']) ? (string) $json['failedreason'] : 'unknown'),
            );
        }

        return new PaymentInitiationResult(
            redirectUrl: $gatewayUrl,
            gatewayReference: $sessionKey ?? $tranId,
            gatewayRaw: array_merge($json, ['tran_id' => $tranId]),
        );
    }
}
