<?php

namespace App\Services\Discount\Rules;

use App\Models\OrderItem;
use App\Models\User;
use App\Services\Discount\DiscountRuleInterface;

class CategoryDiscountRule implements DiscountRuleInterface
{
    /**
     * Map of Category Name => Discount Percentage (0.10 = 10%)
     */
    protected array $categoryDiscounts = [
        'Electronics' => 0.10,
        'Books' => 0.05,
    ];

    public function calculate(OrderItem $item, ?User $user, float $currentPrice): float
    {
        // Ensure product and category are loaded
        if (! $item->product || ! $item->product->category) {
            return 0.0;
        }

        $categoryName = $item->product->category->name;

        if (array_key_exists($categoryName, $this->categoryDiscounts)) {
            return $currentPrice * $this->categoryDiscounts[$categoryName];
        }

        return 0.0;
    }
}
