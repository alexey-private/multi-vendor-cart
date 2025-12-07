<?php

use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Products API (higher rate limit for browsing)
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/products/best-prices', [ProductController::class, 'index']);
    Route::get('/products/{productId}', [ProductController::class, 'show']);
});

// Checkout with rate limiting (10 requests per minute per IP)
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/checkout', [CheckoutController::class, 'store']);
});
