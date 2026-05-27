@component('mail::message')
# {{ $type === 'certificate' ? '80G Certificate Issued' : 'Thank You for Your Donation!' }}

Dear {{ $donation->name }},

@if($type === 'certificate')
We are pleased to inform you that your 80G certificate for your donation of **₹{{ $donation->amount }}** is now available.

@component('mail::button', ['url' => $certificateUrl])
Download Certificate
@endcomponent

@else
Thank you for your generous donation of **₹{{ $donation->amount }}**.
@endif

If you have any questions, feel free to contact us.

Thanks,<br>
**Your Enira Caring Foundation Team**
@endcomponent