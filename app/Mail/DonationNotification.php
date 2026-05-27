<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class DonationNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $donation;
    public $type;
    public $certificateUrl;

    /**
     * Create a new message instance.
     */
    public function __construct($donation, $type = 'donation', $certificateUrl = null)
    {
        $this->donation = $donation;
        $this->type = $type;
        $this->certificateUrl = $certificateUrl;
    }
    
    public function build()
    {
        $subject = $this->type === 'certificate'
            ? 'Your 80G Certificate is Ready!'
            : 'Thank You for Your Donation!';

        return $this->subject($subject)
            ->markdown('emails.donation');
    }
}
