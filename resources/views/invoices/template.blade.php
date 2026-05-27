<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice #{{ $order->order_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #333; }
        .header { text-align: center; margin-bottom: 30px; }
        .invoice-box { max-width: 800px; margin: auto; padding: 30px; border: 1px solid #eee; background: #fff; }
        .details, .items { width: 100%; margin-bottom: 20px; }
        .details td { padding: 5px 0; }
        .items th, .items td { border-bottom: 1px solid #eee; padding: 8px; text-align: left; }
        .items th { background: #f5f5f5; }
        .total { text-align: right; font-size: 1.2em; font-weight: bold; }
    </style>
</head>
<body>
    <div class="invoice-box">
        <div class="header">
            <h2>Invoice</h2>
            <p>Order #: {{ $order->order_number }}</p>
            <p>Date: {{ \Carbon\Carbon::parse($order->created_at)->format('d M Y') }}</p>
        </div>

        <table class="details">
            <tr>
                <td>
                    <strong>Customer:</strong><br>
                    {{ $order->customer_name }}<br>
                    {{ $order->customer_email }}<br>
                    {{ $order->customer_phone }}
                </td>
                <td>
                    <strong>Shipping Address:</strong><br>
                    {{ $order->shipping_address }}<br>
                    {{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}
                </td>
            </tr>
        </table>

        <table class="items">
            <tr>
                <th>#</th>
                <th>Product</th>
                <th>Qty</th>
                <th>Unit Price</th>
                <th>Total</th>
            </tr>
            @foreach($order->items as $index => $item)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $item->name }}</td>
                <td>{{ $item->quantity }}</td>
                <td>₹{{ number_format($item->price, 2) }}</td>
                <td>₹{{ number_format($item->price * $item->quantity, 2) }}</td>
            </tr>
            @endforeach
        </table>

        <p class="total">
            Grand Total: ₹{{ number_format($order->total_amount, 2) }}
        </p>

        <p>
            <strong>Payment Method:</strong> {{ $order