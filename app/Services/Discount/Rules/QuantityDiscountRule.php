<?php

namespace App\Services\Discount\Rules;

use App\Models\OrderItem;
use App\Models\User;
use App\Services\Discount\DiscountRuleInterface;

class QuantityDiscountRule implements DiscountRuleInterface
{
    /**
     * Map of Quantity Threshold => Discount Percentage.
     * Order is important: processed from top to bottom.
     */
    protected array $thresholds = [
        20 => 0.20, // 20 items = 20% off
        10 => 0.10, // 10 items = 10% off
        5 => 0.05, // 5 items  = 5% off
    ];

    public function calculate(OrderItem $item, ?User $user, float $currentPrice): float
    {
        $quantity = $item->quantity;
        $price = $item->price;

        // krsort($this->thresholds); // Uncomment if order is not guaranteed

        foreach ($this->thresholds as $threshold => $percentage) {
            if ($quantity >= $threshold) {
                return $currentPrice * $percentage;
            }
        }

        return 0.0;
    }
}
