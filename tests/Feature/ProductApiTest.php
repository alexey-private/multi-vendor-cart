<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_products_with_best_prices()
    {
        // Setup data
        $electronics = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $books = Category::create(['name' => 'Books', 'slug' => 'books']);

        $vendorA = Vendor::create(['name' => 'Vendor A', 'email' => 'a@test.com']);
        $vendorB = Vendor::create(['name' => 'Vendor B', 'email' => 'b@test.com']);

        $phone = Product::create(['name' => 'Phone', 'category_id' => $electronics->id]);
        $book = Product::create(['name' => 'Book', 'category_id' => $books->id]);

        // Phone: Vendor A cheaper (100) vs Vendor B (120)
        $phone->vendors()->attach([
            $vendorA->id => ['price' => 100, 'stock' => 10],
            $vendorB->id => ['price' => 120, 'stock' => 5],
        ]);

        // Book: Vendor B cheaper (40) vs Vendor A (50)
        $book->vendors()->attach([
            $vendorA->id => ['price' => 50, 'stock' => 8],
            $vendorB->id => ['price' => 40, 'stock' => 12],
        ]);

        // Test API
        $response = $this->getJson('/api/products/best-prices');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'category',
                        'best_price' => [
                            'price',
                            'stock',
                            'vendor_id'
                        ],
                        'available_vendors'
                    ]
                ],
                'total'
            ]);

        // Verify data
        $response->assertJson([
            'total' => 2,
            'data' => [
                [
                    'id' => $phone->id,
                    'name' => 'Phone',
                    'category' => ['name' => 'Electronics'],
                    'best_price' => [
                        'price' => 100,
                        'stock' => 10,
                        'vendor_id' => $vendorA->id
                    ],
                    'available_vendors' => 2
                ],
                [
                    'id' => $book->id,
                    'name' => 'Book',
                    'category' => ['name' => 'Books'],
                    'best_price' => [
                        'price' => 40,
                        'stock' => 12,
                        'vendor_id' => $vendorB->id
                    ],
                    'available_vendors' => 2
                ]
            ]
        ]);
    }

    public function test_filter_products_by_category()
    {
        $electronics = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $books = Category::create(['name' => 'Books', 'slug' => 'books']);

        $vendor = Vendor::create(['name' => 'Vendor', 'email' => 'v@test.com']);

        $phone = Product::create(['name' => 'Phone', 'category_id' => $electronics->id]);
        $book = Product::create(['name' => 'Book', 'category_id' => $books->id]);

        $phone->vendors()->attach([$vendor->id => ['price' => 100, 'stock' => 5]]);
        $book->vendors()->attach([$vendor->id => ['price' => 20, 'stock' => 3]]);

        // Filter by electronics category
        $response = $this->getJson("/api/products/best-prices?category_id={$electronics->id}");

        $response->assertStatus(200)
            ->assertJson([
                'total' => 1,
                'data' => [
                    [
                        'id' => $phone->id,
                        'name' => 'Phone',
                        'category' => ['id' => $electronics->id, 'name' => 'Electronics']
                    ]
                ]
            ]);
    }

    public function test_filter_products_by_max_price()
    {
        $category = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $vendor = Vendor::create(['name' => 'Vendor', 'email' => 'v@test.com']);

        $cheapProduct = Product::create(['name' => 'Cheap Phone', 'category_id' => $category->id]);
        $expensiveProduct = Product::create(['name' => 'Expensive Phone', 'category_id' => $category->id]);

        $cheapProduct->vendors()->attach([$vendor->id => ['price' => 50, 'stock' => 5]]);
        $expensiveProduct->vendors()->attach([$vendor->id => ['price' => 200, 'stock' => 3]]);

        // Filter by max price 100
        $response = $this->getJson('/api/products/best-prices?max_price=100');

        $response->assertStatus(200)
            ->assertJson([
                'total' => 1,
                'data' => [
                    [
                        'id' => $cheapProduct->id,
                        'name' => 'Cheap Phone',
                        'best_price' => ['price' => 50]
                    ]
                ]
            ]);
    }

    public function test_get_single_product_details()
    {
        $category = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $vendorA = Vendor::create(['name' => 'Vendor A', 'email' => 'a@test.com']);
        $vendorB = Vendor::create(['name' => 'Vendor B', 'email' => 'b@test.com']);

        $product = Product::create(['name' => 'Phone', 'category_id' => $category->id]);

        $product->vendors()->attach([
            $vendorA->id => ['price' => 100, 'stock' => 10],
            $vendorB->id => ['price' => 120, 'stock' => 5],
        ]);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'category',
                    'best_price',
                    'all_vendor_options'
                ]
            ])
            ->assertJson([
                'data' => [
                    'id' => $product->id,
                    'name' => 'Phone',
                    'category' => ['name' => 'Electronics'],
                    'best_price' => [
                        'price' => 100,
                        'stock' => 10,
                        'vendor_id' => $vendorA->id,
                        'vendor_name' => 'Vendor A'
                    ],
                    'all_vendor_options' => [
                        [
                            'vendor_id' => $vendorA->id,
                            'vendor_name' => 'Vendor A',
                            'price' => 100,
                            'stock' => 10
                        ],
                        [
                            'vendor_id' => $vendorB->id,
                            'vendor_name' => 'Vendor B',
                            'price' => 120,
                            'stock' => 5
                        ]
                    ]
                ]
            ]);
    }

    public function test_product_not_found_returns_404()
    {
        $response = $this->getJson('/api/products/999');

        $response->assertStatus(404);
    }

    public function test_products_only_show_available_stock()
    {
        $category = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $vendor = Vendor::create(['name' => 'Vendor', 'email' => 'v@test.com']);

        $availableProduct = Product::create(['name' => 'Available Phone', 'category_id' => $category->id]);
        $outOfStockProduct = Product::create(['name' => 'Out of Stock Phone', 'category_id' => $category->id]);

        $availableProduct->vendors()->attach([$vendor->id => ['price' => 100, 'stock' => 5]]);
        $outOfStockProduct->vendors()->attach([$vendor->id => ['price' => 200, 'stock' => 0]]);

        $response = $this->getJson('/api/products/best-prices');

        $response->assertStatus(200)
            ->assertJson([
                'total' => 1,
                'data' => [
                    [
                        'id' => $availableProduct->id,
                        'name' => 'Available Phone'
                    ]
                ]
            ]);
    }
}
