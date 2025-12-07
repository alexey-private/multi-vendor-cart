<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SubOrder;
use App\Models\User;
use App\Services\Discount\Rules\CategoryDiscountRule;
use App\Services\Discount\Rules\LoyaltyCustomerDiscountRule;
use App\Services\Discount\Rules\QuantityDiscountRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscountTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_discount_applies_to_electronics()
    {
        // Setup
        $cat = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $prod = Product::create(['name' => 'TV', 'category_id' => $cat->id]);

        $user = User::factory()->create();
        $order = \App\Models\Order::factory()->create(['user_id' => $user->id]);
        $vendor = \App\Models\Vendor::create(['name' => 'V', 'email' => 'v@v.com']);
        $subOrder = SubOrder::create(['order_id' => $order->id, 'vendor_id' => $vendor->id, 'amount' => 100]);

        $item = new OrderItem;
        $item->sub_order_id = $subOrder->id;
        $item->product_id = $prod->id;
        $item->price = 100.00;
        $item->quantity = 1;
        $item->save();

        $item->load('product.category');

        $rule = new CategoryDiscountRule;
        $discount = $rule->calculate($item, null, 100.0);

        // 10% of 100 is 10
        $this->assertEquals(10.0, $discount);
    }

    public function test_category_discount_does_not_apply_to_furniture()
    {
        $cat = Category::create(['name' => 'Furniture', 'slug' => 'furniture']);
        $prod = Product::create(['name' => 'Chair', 'category_id' => $cat->id]);

        $item = new OrderItem;
        $item->setRelation('product', $prod);
        $prod->setRelation('category', $cat);

        $rule = new CategoryDiscountRule;
        $discount = $rule->calculate($item, null, 100.0);

        $this->assertEquals(0.0, $discount);
    }

    public function test_loyalty_discount_applies_to_frequent_buyers()
    {
        $user = User::factory()->create();

        \App\Models\Order::factory()->count(6)->create(['user_id' => $user->id]);

        $item = new OrderItem(['price' => 100, 'quantity' => 1]);

        $rule = new LoyaltyCustomerDiscountRule;
        $discount = $rule->calculate($item, $user, 100.0);

        $this->assertEquals(5.0, $discount);
    }

    public function test_quantity_discount_applies_correctly()
    {
        $rule = new QuantityDiscountRule;

        // Case 1: Less than 5 items (0%)
        $itemLow = new OrderItem(['price' => 100, 'quantity' => 4]);
        $this->assertEquals(0.0, $rule->calculate($itemLow, null, 100.0));

        // Case 2: 5 items (5%)
        $itemMedium = new OrderItem(['price' => 100, 'quantity' => 5]);
        $this->assertEquals(5.0, $rule->calculate($itemMedium, null, 100.0));

        // Case 3: 12 items (10%)
        $itemHigh = new OrderItem(['price' => 100, 'quantity' => 12]);
        $this->assertEquals(10.0, $rule->calculate($itemHigh, null, 100.0));

        // Case 4: 25 items (20%)
        $itemBulk = new OrderItem(['price' => 100, 'quantity' => 25]);
        $this->assertEquals(20.0, $rule->calculate($itemBulk, null, 100.0));
    }
}
