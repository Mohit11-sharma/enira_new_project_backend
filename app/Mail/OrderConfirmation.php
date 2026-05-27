<?php
// filepath: app/Mail/OrderConfirmation.php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Order;

class OrderConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    public $order;
    public $pdfPath;

    /**
     * Create a new message instance.
     */
    public function __construct(Order $order, $pdfPath = null)
    {
        $this->order = $order;
        $this->pdfPath = $pdfPath;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        $email = $this->subject('Order Confirmation - ' . $this->order->order_number)
            ->markdown('emails.order_confirmation')
            ->with([
                'order' => $this->order,
                'orderNumber' => $this->order->order_number,
                'totalAmount' => $this->order->total_amount,
                'shippingAddress' => [
                    'name' => $this->order->shipping_name,
                    'address' => $this->order->shipping_address,
                    'city' => $this->order->shipping_city,
                    'state' => $this->order->shipping_state,
                    'postal_code' => $this->order->shipping_postal_code,
                    'country' => $this->order->shipping_country,
                ]
            ]);

        if ($this->pdfPath && file_exists(storage_path('app/public/' . $this->pdfPath))) {
            $email->attach(storage_path('app/public/' . $this->pdfPath), [
                'as' => 'invoice_' . $this->order->order_number . '.pdf',
                'mime' => 'application/pdf',
            ]);
        }

        return $email;
    }
}