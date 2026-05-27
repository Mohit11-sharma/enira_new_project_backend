<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use App\Models\Donation;
use App\Models\Donor;

class DonationCertificate extends Mailable
{
    use Queueable, SerializesModels;

    public $donation;
    public $donor;
    public $pdfPath;
    public $isFirstDonation;
    public $invoicePath;

    public function __construct(Donation $donation, Donor $donor, $pdfPath, $isFirstDonation = false, $invoicePath = null)
    {
        $this->donation = $donation;
        $this->donor = $donor;
        $this->pdfPath = $pdfPath;
        $this->isFirstDonation = $isFirstDonation;
        $this->invoicePath = $invoicePath;
    }

    public function build()
    {
        $subject = $this->isFirstDonation 
            ? 'Thank You for Your First Donation - Invoice and Tax Receipt Enclosed'
            : 'Thank You for Your Donation - Invoice and Tax Receipt Enclosed';

        $mail = $this->subject($subject)
            ->markdown('emails.donation-certificate');

        if ($this->pdfPath) {
            $mail->attach(Storage::disk('public')->path($this->pdfPath), [
                'as' => 'donation_certificate_' . ($this->donation->certificate_number ?? ($this->donor->unique_id . '_' . $this->donation->id)) . '.pdf',
                'mime' => 'application/pdf',
            ]);
        }

        if ($this->invoicePath) {
            $mail->attach(Storage::disk('public')->path($this->invoicePath), [
                'as' => 'donation_invoice_' . $this->donation->id . '.pdf',
                'mime' => 'application/pdf',
            ]);
        }

        return $mail;
    }
}
