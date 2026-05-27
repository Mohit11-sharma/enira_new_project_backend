<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Invoice;

class InvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public $invoice;
    public $pdfPath;
    public $customMessage;

    /**
     * Create a new message instance.
     */
    public function __construct(Invoice $invoice, $pdfPath, $customMessage = null)
    {
        $this->invoice = $invoice;
        $this->pdfPath = $pdfPath;
        $this->customMessage = $customMessage;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Invoice Mail',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.invoice',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    public function build()
    {
        return $this->subject('Your Invoice from ' . config('app.name'))
            ->markdown('emails.invoice')
            ->attach(storage_path('app/public/' . $this->pdfPath), [
                'as' => 'invoice_' . $this->invoice->invoice_number . '.pdf',
                'mime' => 'application/pdf',
            ]);
    }
}
