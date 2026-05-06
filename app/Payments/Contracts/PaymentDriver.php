<?php

namespace App\Payments\Contracts;

use App\Models\Payment;
use App\Payments\PaymentInitiationResult;

interface PaymentDriver
{
    public function label(): string;

    public function configured(): bool;

    /**
     * @param  array{
     *     success_url:string,
     *     fail_url:string,
     *     cancel_url:string,
     *     callback_url:string,
     *     customer_name:?string,
     *     customer_email:?string,
     *     customer_phone:?string
     * }  $context
     */
    public function initiate(Payment $payment, array $context): PaymentInitiationResult;
}
