@component('mail::message')
# Thank you for your order!

Dear {{ $invoice->customer_name }},

Your invoice (No. {{ $invoice->invoice_number ?? $invoice->id }}) is attached.

@if($customMessage)
{{ $customMessage }}
@endif

@component('mail::button', ['url' => url('storage/' . $invoice->pdf_path)])
Download Invoice
@endcomponent

Thanks,<br>
{{ config('app.name') }}
@endcomponent
