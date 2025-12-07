<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\PriceFinderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(protected PriceFinderService $priceFinder) {}

    /**
     * Get products with their best prices.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::with(['category', 'vendors'])
            ->available(); // Only products with available stock

        // Filter by category if provided
        if ($request->has('category_id')) {
            $query->inCategory($request->category_id);
        }

        // Filter by max price if provided
        if ($request->has('max_price')) {
            $query->withMaxPrice((float) $request->max_price);
        }

        $products = $query->get();

        // For each product, find the best price
        $productsWithPrices = $products->map(function ($product) {
            $bestPrice = $this->priceFinder->findBestPrice($product->id);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category ? [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                ] : null,
                'best_price' => $bestPrice ? [
                    'price' => $bestPrice->price,
                    'stock' => $bestPrice->stock,
                    'vendor_id' => $bestPrice->vendor_id,
                ] : null,
                'available_vendors' => $product->vendors->count(),
            ];
        });

        return response()->json([
            'data' => $productsWithPrices,
            'total' => $productsWithPrices->count(),
        ]);
    }

    /**
     * Get a specific product with best price details.
     *
     * @param int $productId
     * @return JsonResponse
     */
    public function show(int $productId): JsonResponse
    {
        $product = Product::with(['category', 'vendors'])->findOrFail($productId);

        $bestPrice = $this->priceFinder->findBestPrice($productId);

        // Get all vendor options for this product
        $vendorOptions = $product->vendors->map(function ($vendor) use ($product) {
            $pivot = $product->vendors->find($vendor->id)->pivot;
            return [
                'vendor_id' => $vendor->id,
                'vendor_name' => $vendor->name,
                'price' => $pivot->price,
                'stock' => $pivot->stock,
            ];
        });

        return response()->json([
            'data' => [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category ? [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                ] : null,
                'best_price' => $bestPrice ? [
                    'price' => $bestPrice->price,
                    'stock' => $bestPrice->stock,
                    'vendor_id' => $bestPrice->vendor_id,
                    'vendor_name' => $product->vendors->find($bestPrice->vendor_id)->name ?? null,
                ] : null,
                'all_vendor_options' => $vendorOptions,
            ]
        ]);
    }
}
