<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Orders\CancelOrderService;
use App\Services\Orders\PlaceOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Order::query()->with(['items.listing']);

        if (! $request->user()->hasAnyRole(['super_admin', 'admin', 'moderator'])) {
            $dealerIds = $request->user()->ownedDealers()->pluck('id')
                ->merge($request->user()->dealerStaffLinks()->pluck('dealer_id'))
                ->unique()
                ->filter()
                ->values();

            $query->where(function ($q) use ($request, $dealerIds) {
                $uid = $request->user()->id;
                $q->where('buyer_user_id', $uid)
                    ->orWhere('seller_user_id', $uid);

                if ($dealerIds->isNotEmpty()) {
                    $q->orWhereIn('dealer_id', $dealerIds);
                }
            });
        }

        $orders = $query->latest()->paginate((int) $request->query('per_page', 20));

        return OrderResource::collection($orders)->response();
    }

    public function store(Request $request, PlaceOrderService $placeOrder): JsonResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.listing_id' => ['required', 'integer', 'exists:listings,id'],
            'lines.*.quantity' => ['sometimes', 'integer', 'min:1'],
        ]);

        $order = $placeOrder->place($request->user(), $data['lines']);

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $this->authorize('view', $order);

        return (new OrderResource($order->load(['items.listing'])))->response();
    }

    public function cancel(Request $request, Order $order, CancelOrderService $cancelOrder): JsonResponse
    {
        $this->authorize('cancel', $order);

        $cancelOrder->cancel($order, $request->user());

        return response()->json(['message' => 'Order cancelled.', 'data' => new OrderResource($order->fresh(['items.listing']))]);
    }
}
