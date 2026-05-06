<?php

namespace App\Payments\Drivers;

use App\Models\Payment;
use App\Payments\Contracts\PaymentDriver;
use App\Payments\PaymentInitiationResult;

final class StubPaymentDriver implements PaymentDriver
{
    public function __construct(
        private readonly string $methodLabel,
    ) {}

    public function label(): string
    {
        return $this->methodLabel;
    }

    public function configured(): bool
    {
        return true;
    }

    public function initiate(Payment $payment, array $context): PaymentInitiationResult
    {
        $ref = 'stub_'.$payment->public_id;

        return new PaymentInitiationResult(
            redirectUrl: $context['callback_url'],
            gatewayReference: $ref,
            gatewayRaw: [
                'stub' => true,
                'method' => $this->methodLabel,
                'reference' => $ref,
            ],
        );
    }
}
