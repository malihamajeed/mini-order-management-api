<?php

namespace App\Jobs;

use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Post-processing step for a freshly created order, run asynchronously off
 * the request/response cycle. Dispatched by OrderService::createOrder()
 * only after its DB::transaction() has committed (see the comment there),
 * so this job never runs against a still-uncommitted order.
 */
class ProcessOrderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
    }

    /**
     * Reload the order fresh from the database (rather than trusting the
     * queued/serialized snapshot), flip it to 'completed', and email the
     * owning user a confirmation.
     */
    public function handle(): void
    {
        $order = $this->order->fresh(['items.product', 'user']);

        $order->status = 'completed';
        $order->save();

        Mail::to($order->user->email)->send(new OrderConfirmationMail($order));
    }
}
