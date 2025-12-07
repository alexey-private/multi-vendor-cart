<?php

namespace App\Http\Middleware;

use App\Models\Order;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckOrderAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $orderId = $request->route('order') ?? $request->route('id');

        if (!$orderId) {
            return response()->json([
                'error' => 'Order ID is required',
            ], 400);
        }

        $order = Order::find($orderId);

        if (!$order) {
            return response()->json([
                'error' => 'Order not found',
            ], 404);
        }

        $user = $request->user();

        // Check if user owns the order or is admin
        if ($user && ($order->user_id === $user->id || $user->is_admin)) {
            // Attach order to request for use in controller
            $request->merge(['order' => $order]);
            return $next($request);
        }

        // Check if order belongs to customer email (for guest checkout)
        if (!$user && $request->has('customer_email')) {
            if ($order->customer_email === $request->input('customer_email')) {
                $request->merge(['order' => $order]);
                return $next($request);
            }
        }

        return response()->json([
            'error' => 'Unauthorized',
            'message' => 'You do not have access to this order',
        ], 403);
    }
}
