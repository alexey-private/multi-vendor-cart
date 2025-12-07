<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'customer_email', 'total_amount', 'status'];

    /**
     * Boot method - called when model is booted
     */
    protected static function booted()
    {
        // Event: Before creating order
        static::creating(function ($order) {
            // can set values by default
            if (!$order->status) {
                $order->status = 'pending';
            }

            Log::info("Creating new order for customer: {$order->customer_email}");
        });

        // Event: After order is created
        static::created(function ($order) {
            Log::info("Order #{$order->id} created successfully. Total: {$order->total_amount}");

            // here we can send email to customer, create notification and etc.
            // Mail::to($order->customer_email)->send(new OrderCreated($order));
        });

        // Event: Before updating order
        static::updating(function ($order) {
            // check: cannot modify completed order
            if ($order->isDirty('status') && $order->getOriginal('status') === 'completed') {
                Log::warning("Attempt to modify completed order #{$order->id}");
                // we can throw an exception or just log
            }
        });

        // Event: After order is updated
        static::updated(function ($order) {
            // if status changed to "completed"
            if ($order->wasChanged('status') && $order->status === 'completed') {
                Log::info("Order #{$order->id} marked as completed");
                // here we can send final notification
            }
        });

        // Event: Before deleting order
        static::deleting(function ($order) {
            // check: cannot delete order with sub-orders
            if ($order->subOrders()->count() > 0) {
                Log::warning("Cannot delete order #{$order->id} with sub-orders");
                return false; // cancel deletion
            }
        });
    }

    public function subOrders()
    {
        return $this->hasMany(SubOrder::class);
    }

    /**
     * Scope: Get only completed orders
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope: Get orders with total amount greater than specified
     */
    public function scopeWithMinAmount($query, float $amount)
    {
        return $query->where('total_amount', '>=', $amount);
    }

    /**
     * Scope: Get orders for specific customer email
     */
    public function scopeForCustomer($query, string $email)
    {
        return $query->where('customer_email', $email);
    }

    /**
     * Scope: Get orders with sub-orders (eager loading)
     */
    public function scopeWithSubOrders($query)
    {
        return $query->with('subOrders');
    }
}
