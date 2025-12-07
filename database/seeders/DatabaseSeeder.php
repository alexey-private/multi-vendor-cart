<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Categories
        $catElectronics = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $catBooks = Category::create(['name' => 'Books', 'slug' => 'books']);

        // 2. Vendors
        $vendorA = Vendor::create(['name' => 'TechStore A', 'email' => 'vendorA@example.com']);
        $vendorB = Vendor::create(['name' => 'BookStore B', 'email' => 'vendorB@example.com']);
        $vendorC = Vendor::create(['name' => 'MegaShop C', 'email' => 'vendorC@example.com']);

        // 3. Products
        $p1 = Product::create(['name' => 'Smartphone X', 'category_id' => $catElectronics->id]);
        $p2 = Product::create(['name' => 'Clean Architecture', 'category_id' => $catBooks->id]);
        $p3 = Product::create(['name' => 'Headphones  X', 'category_id' => $catElectronics->id]);

        // 4. Attach Vendors with Prices and Stock

        // Smartphone X: Vendor A is cheaper ($900 vs $950)
        $p1->vendors()->attach([
            $vendorA->id => ['price' => 900.00, 'stock' => 10],
            $vendorB->id => ['price' => 950.00, 'stock' => 5],
        ]);

        // Clean Architecture: Vendor C is cheaper ($25 vs $30)
        $p2->vendors()->attach([
            $vendorB->id => ['price' => 30.00, 'stock' => 50],
            $vendorC->id => ['price' => 25.00, 'stock' => 20],
        ]);

        // Headphones: Only Vendor C has it
        $p3->vendors()->attach([
            $vendorC->id => ['price' => 100.00, 'stock' => 15],
        ]);
    }
}
