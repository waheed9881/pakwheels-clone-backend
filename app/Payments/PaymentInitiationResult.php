<?php

namespace App\Payments;

readonly class PaymentInitiationResult
{
    /**
     * @param  array<string, mixed>  $gatewayRaw
     */
    public function __construct(
        public string $redirectUrl,
        public ?string $gatewayReference,
        public array $gatewayRaw = [],
    ) {}
}
