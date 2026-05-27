@component('mail::message')
# Order Confirmation

Hello {{ $order->shipping_name }},

Thank you for your order! Your order has been successfully placed.

## Order Details
- **Order Number:** {{ $orderNumber }}
- **Total Amount:** ₹{{ number_format($totalAmount, 2) }}
- **Order Date:** {{ $order->created_at->format('F d, Y') }}

## Shipping Address
{{ $shippingAddress['name'] }}  
{{ $shippingAddress['address'] }}  
{{ $shippingAddress['city'] }}, {{ $shippingAddress['state'] }} {{ $shippingAddress['postal_code'] }}  
{{ $shippingAddress['country'] }}

@component('mail::button', ['url' => config('app.frontend_url') . '/orders/' . $order->id])
View Order Details
@endcomponent

If you have any questions, please don't hesitate to contact us.

Thanks,<br>
{{ config('app.name') }}
@endcomponent