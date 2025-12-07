<?php

namespace App\Services;

use App\Jobs\NotifyVendorJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SubOrder;
use App\Models\User;
use App\Services\Discount\DiscountManager;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class OrderService
{
    public function __construct(
        protected PriceFinderService $priceFinder,
        protected DiscountManager $discountManager
    ) {}

    /**
     * Process the order: find best prices, apply discounts, group by vendor.
     *
     * @param  array  $cartItems  Array of ['product_id' => int, 'quantity' => int]
     *
     * @throws \Exception
     */
    public function processOrder(array $cartItems, ?User $user, string $customerEmail): Order
    {
        return DB::transaction(function () use ($cartItems, $user, $customerEmail) {
            // 1. Create Main Order
            $order = Order::create([
                'user_id' => $user?->id,
                'customer_email' => $customerEmail,
                'total_amount' => 0,
                'status' => 'processing',
            ]);

            // 2. Prepare Data
            $vendorGroups = $this->groupItemsByVendor($cartItems);

            // 3. Process Logic
            $grandTotal = $this->createSubOrders($order, $vendorGroups, $user);

            // 4. Update Main Order
            $order->total_amount = $grandTotal;
            $order->status = 'completed';
            $order->save();

            return $order;
        });
    }

    /**
     * Group cart items by the best vendor price.
     */
    protected function groupItemsByVendor(array $cartItems): array
    {
        $vendorGroups = [];

        foreach ($cartItems as $cartItem) {
            $productId = $cartItem['product_id'];
            $quantity = $cartItem['quantity'];

            $bestPriceEntry = $this->priceFinder->findBestPrice($productId);

            if (! $bestPriceEntry) {
                throw new \Exception("Product #{$productId} is not available.");
            }

            if ($bestPriceEntry->stock < $quantity) {
                throw new \Exception("Insufficient stock for Product #{$productId}.");
            }

            $vendorId = $bestPriceEntry->vendor_id;
            if (! isset($vendorGroups[$vendorId])) {
                $vendorGroups[$vendorId] = [];
            }

            $vendorGroups[$vendorId][] = [
                'product_id' => $productId,
                'price' => $bestPriceEntry->price,
                'quantity' => $quantity,
            ];
        }

        return $vendorGroups;
    }

    /**
     * Create sub-orders, apply discounts, and dispatch notifications using bulk operations.
     */
    protected function createSubOrders(Order $order, array $vendorGroups, ?User $user): float
    {
        try {
            // 1. Bulk create SubOrders
            $subOrders = $this->createSubOrdersBulk($order, $vendorGroups);

            // 2. Bulk create OrderItems
            $orderItemsData = $this->prepareOrderItemsData($subOrders, $vendorGroups);
            OrderItem::insert($orderItemsData['items']);

            // 3. Apply discounts and update prices
            $this->applyDiscountsToOrderItems($subOrders, $user);

            // 4. Update SubOrder amounts
            $this->updateSubOrderAmounts($subOrders);

            // 5. Bulk decrement stock
            $this->decrementStockBulk($orderItemsData['stock_updates']);

            // 6. Clear price cache for affected products
            $this->priceFinder->clearProductsCache($orderItemsData['product_ids']);

            // 7. Bulk dispatch jobs
            $this->dispatchVendorNotificationJobs($subOrders);

            // Calculate grand total
            return $subOrders->sum('amount');
        } catch (\Exception $e) {
            // Debug: re-throw with more context
            throw new \Exception('Bulk sub-orders creation failed: ' . $e->getMessage());
        }
    }

    /**
     * Bulk create sub-orders for all vendors.
     */
    private function createSubOrdersBulk(Order $order, array $vendorGroups): Collection
    {
        $subOrdersData = [];
        foreach ($vendorGroups as $vendorId => $items) {
            $subOrdersData[] = [
                'order_id' => $order->id,
                'vendor_id' => $vendorId,
                'amount' => 0, // Will be calculated later
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        SubOrder::insert($subOrdersData);
        return SubOrder::where('order_id', $order->id)->get();
    }

    /**
     * Prepare order items data for bulk insertion.
     */
    private function prepareOrderItemsData(Collection $subOrders, array $vendorGroups): array
    {
        $orderItemsData = [];
        $productIds = [];
        $stockUpdates = [];

        foreach ($subOrders as $subOrder) {
            $vendorId = $subOrder->vendor_id;
            $items = $vendorGroups[$vendorId];

            $this->processSubOrderItems($subOrder, $items, $orderItemsData, $productIds, $stockUpdates);
        }

        return [
            'items' => $orderItemsData,
            'product_ids' => array_unique($productIds),
            'stock_updates' => $stockUpdates,
        ];
    }

    /**
     * Process items for a single sub-order.
     */
    private function processSubOrderItems(SubOrder $subOrder, array $items, array &$orderItemsData, array &$productIds, array &$stockUpdates): void
    {
        foreach ($items as $itemData) {
            $orderItemsData[] = [
                'sub_order_id' => $subOrder->id,
                'product_id' => $itemData['product_id'],
                'quantity' => $itemData['quantity'],
                'price' => $itemData['price'], // Will be updated after discounts
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $productIds[] = $itemData['product_id'];

            // Prepare stock updates
            $stockUpdates[] = [
                'product_id' => $itemData['product_id'],
                'vendor_id' => $subOrder->vendor_id,
                'quantity' => $itemData['quantity'],
            ];
        }
    }

    /**
     * Apply discounts to all order items.
     */
    private function applyDiscountsToOrderItems(Collection $subOrders, ?User $user): void
    {
        $orderItems = OrderItem::with('product.category')
            ->whereIn('sub_order_id', $subOrders->pluck('id'))
            ->get();

        foreach ($orderItems as $orderItem) {
            // Apply Dynamic Discounts
            $discountPerUnit = $this->discountManager->calculateTotalDiscount($orderItem, $user);
            $finalPrice = max(0, $orderItem->price - $discountPerUnit);

            // Update price individually (could be optimized further)
            $orderItem->price = $finalPrice;
            $orderItem->save();
        }
    }

    /**
     * Update amounts for all sub-orders.
     */
    private function updateSubOrderAmounts(\Illuminate\Database\Eloquent\Collection $subOrders): void
    {
        foreach ($subOrders as $subOrder) {
            $total = $subOrder->items()->sum(DB::raw('price * quantity'));
            $subOrder->amount = $total;
            $subOrder->save();
        }
    }

    /**
     * Bulk decrement stock for all affected products.
     */
    private function decrementStockBulk(array $stockUpdates): void
    {
        foreach ($stockUpdates as $update) {
            DB::table('product_vendor')
                ->where('product_id', $update['product_id'])
                ->where('vendor_id', $update['vendor_id'])
                ->decrement('stock', $update['quantity']);
        }
    }

    /**
     * Dispatch notification jobs for all vendors.
     */
    private function dispatchVendorNotificationJobs(\Illuminate\Database\Eloquent\Collection $subOrders): void
    {
        $jobs = $subOrders->map(fn($subOrder) => new NotifyVendorJob($subOrder));
        Bus::batch($jobs)->dispatch();
    }
}
