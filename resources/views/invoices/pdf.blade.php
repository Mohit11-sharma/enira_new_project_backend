<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice #{{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #222; }
        .header { margin-bottom: 30px; }
        .header h1 { margin: 0; }
        .details, .items { width: 100%; margin-bottom: 20px; }
        .items th, .items td { border: 1px solid #ddd; padding: 8px; }
        .items th { background: #f0f0f0; }
        .total { text-align: right; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Invoice</h1>
        <p><strong>Invoice #:</strong> {{ $invoice->invoice_number }}</p>
        <p><strong>Date:</strong> {{ $invoice->invoice_date }}</p>
    </div>
    <div class="details">
        <p><strong>Billed To:</strong> {{ $invoice->customer_name }}<br>
        {{ $invoice->customer_address }}<br>
        {{ $invoice->customer_email }}</p>
    </div>
    <table class="items">
        <thead>
            <tr>
                <th>Product</th>
                <th>Qty</th>
                <th>Price</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
        @foreach($invoice->order->items as $item)
            <tr>
                <td>{{ $item->product->name ?? $item->product_name }}</td>
                <td>{{ $item->quantity }}</td>
                <td>{{ $item->price }}</td>
                <td>{{ $item->total_price ?? $item->price * $item->quantity }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="total">Subtotal: ₹{{ $invoice->subtotal }}</p>
    <p class="total">Tax: ₹{{ $invoice->tax_amount }}</p>
    <p class="total">Total: ₹{{ $invoice->total_amount }}</p>
</body>
</html>