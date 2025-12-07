<?php

namespace Tests\Feature;

use App\Jobs\NotifyVendorJob;
use App\Models\Category;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OrderProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_processing_chooses_cheapest_vendor_and_applies_category_discount()
    {
        // Prevent actual jobs from running
        Queue::fake();

        // 1. Setup Data
        $catElectronics = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $catBooks = Category::create(['name' => 'Books', 'slug' => 'books']);

        $vendorA = Vendor::create(['name' => 'Vendor A', 'email' => 'a@test.com']);
        $vendorB = Vendor::create(['name' => 'Vendor B', 'email' => 'b@test.com']);

        $productPhone = Product::create(['name' => 'Phone', 'category_id' => $catElectronics->id]);
        $productBook = Product::create(['name' => 'Book', 'category_id' => $catBooks->id]);

        // Phone: Vendor A is cheapest (100 vs 120)
        $productPhone->vendors()->attach([
            $vendorA->id => ['price' => 100, 'stock' => 10],
            $vendorB->id => ['price' => 120, 'stock' => 10],
        ]);

        // Book: Vendor B is cheapest (40 vs 50)
        $productBook->vendors()->attach([
            $vendorA->id => ['price' => 50, 'stock' => 10],
            $vendorB->id => ['price' => 40, 'stock' => 10],
        ]);

        // 2. Perform Checkout
        // Phone: Base 100. Category Disc 10% (Electronics) => 90. Vendor A.
        // Book: Base 40. No Category Disc. Vendor B.
        // Total: 90 + 40 = 130.
        $payload = [
            'customer_email' => 'customer@example.com',
            'items' => [
                ['product_id' => $productPhone->id, 'quantity' => 1],
                ['product_id' => $productBook->id, 'quantity' => 1],
            ],
        ];

        $response = $this->postJson('/api/checkout', $payload);

        // 3. Assertions
        $response->assertStatus(201);

        $response->assertJson([
            'data' => [
                'total_amount' => 128,
            ],
        ]);

        // Check DB for Main Order
        $this->assertDatabaseHas('orders', [
            'customer_email' => 'customer@example.com',
            'total_amount' => 128,
        ]);

        // Check SubOrder for Vendor A (Phone)
        $this->assertDatabaseHas('sub_orders', [
            'vendor_id' => $vendorA->id,
            'amount' => 90,
        ]);

        // Check SubOrder for Vendor B (Book)
        $this->assertDatabaseHas('sub_orders', [
            'vendor_id' => $vendorB->id,
            'amount' => 38,
        ]);

        // Verify Jobs were dispatched for both sub-orders
        Queue::assertPushed(NotifyVendorJob::class, 2);
    }

    public function test_order_fails_when_product_not_available()
    {
        Queue::fake();

        $vendor = Vendor::create(['name' => 'Vendor', 'email' => 'v@test.com']);
        $category = Category::create(['name' => 'Test Category', 'slug' => 'test-category']);
        $product = Product::create(['name' => 'Unavailable Product', 'category_id' => $category->id]);

        $payload = [
            'customer_email' => 'customer@example.com',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ];

        $response = $this->postJson('/api/checkout', $payload);

        $response->assertStatus(400)
            ->assertJson([
                'error' => 'Order failed',
                'message' => 'Product #'.$product->id.' is not available.'
            ]);

        // Verify no orders were created
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('sub_orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_order_fails_when_insufficient_stock()
    {
        Queue::fake();

        $vendor = Vendor::create(['name' => 'Vendor', 'email' => 'v@test.com']);
        $category = Category::create(['name' => 'Test Category 2', 'slug' => 'test-category-2']);
        $product = Product::create(['name' => 'Limited Stock Product', 'category_id' => $category->id]);

        $product->vendors()->attach([
            $vendor->id => ['price' => 50, 'stock' => 2], // Only 2 in stock
        ]);

        $payload = [
            'customer_email' => 'customer@example.com',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5], // Requesting 5
            ],
        ];

        $response = $this->postJson('/api/checkout', $payload);

        $response->assertStatus(400)
            ->assertJson([
                'error' => 'Order failed',
                'message' => 'Insufficient stock for Product #'.$product->id.'.'
            ]);

        // Verify no orders were created
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('sub_orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_order_with_loyalty_discount_for_frequent_customer()
    {
        Queue::fake();

        $user = \App\Models\User::factory()->create();
        // Create 6 previous orders to qualify for loyalty discount
        \App\Models\Order::factory()->count(6)->create(['user_id' => $user->id]);

        $electronics = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $vendor = Vendor::create(['name' => 'Vendor', 'email' => 'v@test.com']);
        $product = Product::create(['name' => 'Phone', 'category_id' => $electronics->id]);

        $product->vendors()->attach([
            $vendor->id => ['price' => 100, 'stock' => 10],
        ]);

        $payload = [
            'customer_email' => 'customer@example.com',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ];

        // Mock authenticated user
        $this->actingAs($user);

        $response = $this->postJson('/api/checkout', $payload);

        $response->assertStatus(201);

        // Electronics 10% + Loyalty 5% = 15% total discount
        // 100 - 15 = 85 final price
        $response->assertJson([
            'data' => [
                'total_amount' => 85,
            ],
        ]);

        // Verify sub-order amount
        $this->assertDatabaseHas('sub_orders', [
            'amount' => 85,
        ]);
    }

    public function test_order_with_quantity_discount()
    {
        Queue::fake();

        $electronics = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $vendor = Vendor::create(['name' => 'Vendor', 'email' => 'v@test.com']);
        $product = Product::create(['name' => 'Phone', 'category_id' => $electronics->id]);

        $product->vendors()->attach([
            $vendor->id => ['price' => 100, 'stock' => 20],
        ]);

        $payload = [
            'customer_email' => 'customer@example.com',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 10], // 10 items = 10% discount
            ],
        ];

        $response = $this->postJson('/api/checkout', $payload);

        $response->assertStatus(201);

        // Electronics 10% + Quantity 10% = 20% total discount
        // 100 - 20 = 80 final price per item
        // 80 * 10 = 800 total
        $response->assertJson([
            'data' => [
                'total_amount' => 800,
            ],
        ]);
    }

    public function test_stock_is_decremented_after_successful_order()
    {
        Queue::fake();

        $vendor = Vendor::create(['name' => 'Vendor', 'email' => 'v@test.com']);
        $category = Category::create(['name' => 'Test Category 3', 'slug' => 'test-category-3']);
        $product = Product::create(['name' => 'Phone', 'category_id' => $category->id]);

        $product->vendors()->attach([
            $vendor->id => ['price' => 100, 'stock' => 10],
        ]);

        $payload = [
            'customer_email' => 'customer@example.com',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ];

        $response = $this->postJson('/api/checkout', $payload);

        $response->assertStatus(201);

        // Verify stock was decremented
        $this->assertDatabaseHas('product_vendor', [
            'product_id' => $product->id,
            'vendor_id' => $vendor->id,
            'stock' => 7, // 10 - 3
        ]);
    }

    public function test_invalid_request_data_returns_validation_error()
    {
        $payload = [
            'customer_email' => 'not-an-email',
            'items' => [
                ['product_id' => 'not-a-number', 'quantity' => -1],
            ],
        ];

        $response = $this->postJson('/api/checkout', $payload);

        $response->assertStatus(422); // Validation error
    }
}
