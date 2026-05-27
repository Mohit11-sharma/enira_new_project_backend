<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Donation Invoice</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #1f2937;
            margin: 32px;
            font-size: 12px;
        }
        .header,
        .section {
            margin-bottom: 24px;
        }
        .title {
            font-size: 28px;
            font-weight: 700;
            color: #166534;
            margin: 0 0 6px;
        }
        .subtitle {
            color: #4b5563;
            margin: 0;
        }
        .grid {
            width: 100%;
            border-collapse: collapse;
        }
        .grid td,
        .grid th {
            border: 1px solid #d1d5db;
            padding: 10px 12px;
            vertical-align: top;
        }
        .grid th {
            background: #f3f4f6;
            text-align: left;
        }
        .summary {
            width: 100%;
            border-collapse: collapse;
            margin-top: 18px;
        }
        .summary td {
            padding: 8px 12px;
            border: 1px solid #d1d5db;
        }
        .summary .label {
            width: 70%;
            background: #f9fafb;
            font-weight: 600;
        }
        .summary .value {
            text-align: right;
            font-weight: 700;
        }
        .note {
            background: #ecfdf5;
            border-left: 4px solid #16a34a;
            padding: 12px 14px;
            color: #166534;
        }
        .muted {
            color: #6b7280;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1 class="title">Donation Invoice</h1>
        <p class="subtitle">{{ config('app.name', 'Enira Caring Foundation') }}</p>
        <p class="subtitle">Invoice reference: DON-{{ str_pad((string) $donation->id, 6, '0', STR_PAD_LEFT) }}</p>
    </div>

    <table class="grid">
        <tr>
            <th style="width: 50%;">Issued By</th>
            <th style="width: 50%;">Billed To</th>
        </tr>
        <tr>
            <td>
                <strong>{{ config('app.name', 'Enira Caring Foundation') }}</strong><br>
                Email: eniracaring@gmail.com<br>
                Type: Charitable donation receipt
            </td>
            <td>
                <strong>{{ $donor->name }}</strong><br>
                Email: {{ $donor->email }}<br>
                Phone: {{ $donor->phone ?? 'N/A' }}<br>
                Address: {{ $donor->address ?? 'N/A' }}
            </td>
        </tr>
    </table>

    <div class="section">
        <table class="grid">
            <tr>
                <th>Description</th>
                <th style="width: 20%;">Frequency</th>
                <th style="width: 22%;">Amount</th>
            </tr>
            <tr>
                <td>
                    Donation towards {{ $donation->cause }} ({{ $donation->cause_code }})<br>
                    <span class="muted">Payment ID: {{ $donation->razorpay_payment_id ?? 'N/A' }}</span>
                </td>
                <td>{{ ucfirst($donation->frequency) }}</td>
                <td>Rs. {{ number_format($donation->amount, 2) }}</td>
            </tr>
        </table>

        <table class="summary">
            <tr>
                <td class="label">Donation Date</td>
                <td class="value">{{ $donation->created_at->format('d M Y') }}</td>
            </tr>
            <tr>
                <td class="label">Payment Method</td>
                <td class="value">{{ ucfirst($donation->payment_method ?? 'unknown') }}</td>
            </tr>
            <tr>
                <td class="label">Total Received</td>
                <td class="value">Rs. {{ number_format($donation->amount, 2) }}</td>
            </tr>
        </table>
    </div>

    <div class="note">
        Thank you for your support. This invoice has been generated automatically for your donation records.
        @if($donation->want_80g)
        This donation is marked as eligible for 80G tax benefit based on the details shared at checkout.
        @endif
    </div>
</body>
</html>
