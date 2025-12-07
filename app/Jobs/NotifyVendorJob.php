<?php

namespace App\Jobs;

use App\Models\SubOrder;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class NotifyVendorJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(public SubOrder $subOrder)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Ensure relationships are loaded if needed, or access via ID
        $vendorName = $this->subOrder->vendor->name;
        $subOrderId = $this->subOrder->id;

        // Simulate notification via log
        Log::info("Simulated Email: Notify vendor '{$vendorName}' for sub-order #{$subOrderId}. Total amount: {$this->subOrder->amount}");
    }
}
