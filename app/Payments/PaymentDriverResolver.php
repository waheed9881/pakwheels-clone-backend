<?php

namespace App\Payments;

use App\Payments\Contracts\PaymentDriver;
use App\Payments\Drivers\BkashPaymentDriver;
use App\Payments\Drivers\SslCommerzPaymentDriver;
use App\Payments\Drivers\StubPaymentDriver;
use App\Payments\Exceptions\PaymentGatewayNotConfiguredException;

final class PaymentDriverResolver
{
    public function __construct(
        private readonly SslCommerzPaymentDriver $sslCommerz,
        private readonly BkashPaymentDriver $bkash,
    ) {}

    public function forMethod(string $method): PaymentDriver
    {
        $allowStub = (bool) config('payments.stub_fallback');

        return match ($method) {
            'sslcommerz' => $this->sslCommerz->configured()
                ? $this->sslCommerz
                : $this->stubOrFail('sslcommerz', $allowStub),
            'bkash' => $this->bkash->configured()
                ? $this->bkash
                : $this->stubOrFail('bkash', $allowStub),
            'nagad' => $this->stubOrFail('nagad', $allowStub),
            'rocket', 'bank_transfer', 'cash' => new StubPaymentDriver($method),
            default => new StubPaymentDriver($method),
        };
    }

    private function stubOrFail(string $method, bool $allowStub): PaymentDriver
    {
        if (! $allowStub) {
            throw new PaymentGatewayNotConfiguredException($method);
        }

        return new StubPaymentDriver($method);
    }
}
