<?php

namespace App\Services\Discount;

use App\Models\OrderItem;
use App\Models\User;
use App\Services\Discount\Rules\CategoryDiscountRule;
use App\Services\Discount\Rules\LoyaltyCustomerDiscountRule;
use App\Services\Discount\Rules\QuantityDiscountRule;

class DiscountManager
{
    protected array $rules = [];

    public function __construct()
    {
        // Register default rules
        // In a real app, this could be injected or configured via config files
        $this->rules = [
            new CategoryDiscountRule,
            new LoyaltyCustomerDiscountRule,
            new QuantityDiscountRule,
        ];
    }

    public function addRule(DiscountRuleInterface $rule): void
    {
        $this->rules[] = $rule;
    }

    /**
     * Calculate total discount for an item based on all rules.
     * Discounts are summed (each calculated from original price).
     */
    public function calculateTotalDiscount(OrderItem $item, ?User $user): float
    {
        $totalDiscount = 0.0;

        foreach ($this->rules as $rule) {
            $totalDiscount += $rule->calculate($item, $user, $item->price);
        }

        // Ensure discount doesn't exceed price
        return min($totalDiscount, $item->price);
    }
}
