<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRequest;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class CheckoutController extends Controller
{
    public function __construct(protected OrderService $orderService) {}

    /**
     * Handle the incoming order request.
     *
     * @param CheckoutRequest $request
     * @return JsonResponse
     */
    public function store(CheckoutRequest $request): JsonResponse
    {
        try {
            // not implemented auth for this task, I assume guest checkout or auth is handled elsewhere.
            // We pass null for user as requested by typical task scope unless we implemented auth.
            $user = $request->user();

            $order = $this->orderService->processOrder(
                $request->items,
                $user,
                $request->customer_email
            );

            // Load sub-orders with vendor relationship
            $order->load('subOrders.vendor');

            // Return a clean structure
            return response()->json([
                'message' => 'Order placed successfully',
                'data' => [
                    'order_id' => $order->id,
                    'total_amount' => $order->total_amount,
                    'status' => $order->status,
                    'sub_orders' => $order->subOrders->map(function ($subOrder) {
                        return [
                            'id' => $subOrder->id,
                            'vendor' => $subOrder->vendor->name,
                            'amount' => $subOrder->amount,
                            'status' => $subOrder->status,
                        ];
                    }),
                ]
            ], 201);

        } catch (\Exception $e) {
            Log::error("Order processing failed: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);

            // Return appropriate error code
            return response()->json([
                'error' => 'Order failed',
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
