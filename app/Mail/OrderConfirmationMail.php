<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OrderConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
    }

    /**
     * Build the message. $order is available in the view automatically:
     * Mailable exposes its public constructor properties as view variables.
     */
    public function build(): self
    {
        return $this->subject("Order Confirmation - Order #{$this->order->id}")
            ->view('emails.order-confirmation');
    }
}
