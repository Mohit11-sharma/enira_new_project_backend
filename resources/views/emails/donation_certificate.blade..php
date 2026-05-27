@component('mail::message')
# {{ $isFirstDonation ? 'Welcome to Our Donors Family!' : 'Thank You for Your Continued Support!' }}

Dear {{ $donor->name }},

@if($isFirstDonation)
We are deeply grateful for your generous first donation of ₹{{ number_format($donation->amount, 2) }} to **{{ $donation->cause }}**.

Your unique Donor ID is: **{{ $donor->unique_id }}**

You are now part of our mission to make a positive impact in the community.
@else
Thank you for your continued generosity! Your recent donation of ₹{{ number_format($donation->amount, 2) }} brings your total contribution to ₹{{ number_format($donor->total_amount, 2) }}.

Your Donor ID: **{{ $donor->unique_id }}**
@endif

## Donation Details

- **Amount:** ₹{{ number_format($donation->amount, 2) }}
- **Cause:** {{ $donation->cause }} ({{ $donation->cause_code }})
- **Payment ID:** {{ $donation->razorpay_payment_id }}
- **Date:** {{ $donation->created_at->format('F d, Y') }}

@if($donation->want_80g)
**80G Tax Benefit:** Your donation is eligible for tax deduction under Section 80G of the Income Tax Act.
@endif

Your tax receipt certificate is attached to this email.

## Your Impact

Your contribution directly supports our programs in:
- {{ $donation->cause }}
- Community development
- Sustainable change

Thank you for believing in our mission and making a difference!

Warm regards,<br>
**{{ config('app.name') }}**

---

<small>If you have any questions, please contact us at eniracaring@gmail.com</small>
@endcomponent