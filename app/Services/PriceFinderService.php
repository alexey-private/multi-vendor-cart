<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PriceFinderService
{
    private const CACHE_TTL = 3600; // 1 hour
    private const CACHE_KEY_PREFIX = 'best_price_';

    /**
     * Find the vendor with the lowest price for a given product.
     *
     * @return object|null Returns the pivot row (product_vendor) or custom object
     */
    public function findBestPrice(int $productId)
    {
        $cacheKey = self::CACHE_KEY_PREFIX . $productId;

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($productId) {
            // We look into product_vendor table
            // We ensure stock > 0
            return DB::table('product_vendor')
                ->where('product_id', $productId)
                ->where('stock', '>', 0)
                ->orderBy('price', 'asc')
                ->first();
        });
    }

    /**
     * Clear cache for a specific product.
     * Call this when product prices or stock change.
     *
     * @param int $productId
     */
    public function clearProductCache(int $productId): void
    {
        $cacheKey = self::CACHE_KEY_PREFIX . $productId;
        Cache::forget($cacheKey);
    }

    /**
     * Clear cache for multiple products.
     *
     * @param array $productIds
     */
    public function clearProductsCache(array $productIds): void
    {
        foreach ($productIds as $productId) {
            $this->clearProductCache($productId);
        }
    }
}
