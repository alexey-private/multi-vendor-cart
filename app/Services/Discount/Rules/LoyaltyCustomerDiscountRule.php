<?php

namespace App\Services\Discount\Rules;

use App\Models\OrderItem;
use App\Models\User;
use App\Services\Discount\DiscountRuleInterface;

class LoyaltyCustomerDiscountRule implements DiscountRuleInterface
{
    /**
     * Apply 5% discount for loyal customers (more than 5 previous orders).
     */
    public function calculate(OrderItem $item, ?User $user, float $currentPrice): float
    {
        if (! $user) {
            return 0.0;
        }

        // Check previous orders count (excluding current one ideally, but simplified here)
        // In a real app, we might cache this value on the user model.
        $orderCount = $user->orders()->count();

        if ($orderCount > 5) {
            return $currentPrice * 0.05;
        }

        return 0.0;
    }
}
