@component('mail::message')
# {{ $isFirstDonation ? 'Welcome to Our Donor Family!' : 'Thank You for Your Continued Support!' }}

Dear {{ $donor->name }},

@if($isFirstDonation)
We are deeply grateful for your first donation of **Rs. {{ number_format($donation->amount, 2) }}** to **{{ $donation->cause }}**.

Your donor ID is **{{ $donor->unique_id }}**, and your contribution is already helping us move our mission forward.
@else
Thank you for your generous support. We have received your donation of **Rs. {{ number_format($donation->amount, 2) }}** for **{{ $donation->cause }}**.

Your donor ID remains **{{ $donor->unique_id }}**, and your cumulative support now stands at **Rs. {{ number_format($donor->total_amount, 2) }}**.
@endif

## Donation Details

- **Amount:** Rs. {{ number_format($donation->amount, 2) }}
- **Cause:** {{ $donation->cause }} ({{ $donation->cause_code }})
- **Frequency:** {{ ucfirst($donation->frequency) }}
- **Payment ID:** {{ $donation->razorpay_payment_id ?? 'Pending confirmation' }}
- **Certificate Number:** {{ $donation->certificate_number ?? ($donor->unique_id . '-' . $donation->id . '-' . $donation->created_at->format('Ymd')) }}
- **Donation Date:** {{ $donation->created_at->format('F d, Y') }}

@if($donation->want_80g)
This donation is eligible for tax deduction under Section 80G of the Income Tax Act.
@endif

Your donation invoice is attached to this email. Your donation certificate is also attached for your records.

Thank you for believing in our mission and making a real difference.

Warm regards,<br>
**{{ config('app.name') }}**

<small>If you have any questions, please contact us at eniracaring@gmail.com.</small>
@endcomponent
