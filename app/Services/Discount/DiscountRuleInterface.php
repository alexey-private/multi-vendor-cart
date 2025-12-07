<?php

namespace App\Services\Discount;

use App\Models\OrderItem;
use App\Models\User;

interface DiscountRuleInterface
{
    /**
     * Calculate discount amount for a specific item.
     *
     * @param OrderItem $item The order item
     * @param User|null $user The user (if authenticated)
     * @param float $currentPrice The current price after previous discounts
     * @return float The discount amount
     */
    public function calculate(OrderItem $item, ?User $user, float $currentPrice): float;
}
