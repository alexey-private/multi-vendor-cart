<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'category_id'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function vendors()
    {
        return $this->belongsToMany(Vendor::class)->withPivot(['price', 'stock']);
    }

    /**
     * Scope: Get products in specific category
     */
    public function scopeInCategory($query, int $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    /**
     * Scope: Get products with available stock from any vendor
     */
    public function scopeAvailable($query)
    {
        return $query->whereHas('vendors', function ($q) {
            $q->where('product_vendor.stock', '>', 0);
        });
    }

    /**
     * Scope: Get products with price less than specified (from any vendor)
     */
    public function scopeWithMaxPrice($query, float $maxPrice)
    {
        return $query->whereHas('vendors', function ($q) use ($maxPrice) {
            $q->where('product_vendor.price', '<=', $maxPrice)
              ->where('product_vendor.stock', '>', 0);
        });
    }
}
