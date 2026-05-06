<?php

namespace App\Payments\Exceptions;

use RuntimeException;

class PaymentGatewayNotConfiguredException extends RuntimeException
{
    public function __construct(public readonly string $method)
    {
        parent::__construct("Payment gateway credentials are not configured for [{$method}].");
    }
}
