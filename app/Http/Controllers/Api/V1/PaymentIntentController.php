<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PaymentIntentCreator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentIntentController extends Controller
{
    public function __construct(
        private readonly PaymentIntentCreator $paymentIntentCreator,
    ) {}

    public function store(Request $request): JsonResponse
    {
        return $this->paymentIntentCreator->create($request);
    }
}
