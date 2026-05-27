<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Donation Certificate</title>
    <style>
        @page {
            margin: 0;
        }
        body {
            margin: 0;
            padding: 40px;
            font-family: 'DejaVu Sans', Arial, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
        }
        .certificate {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 50px;
            border: 10px solid #16a34a;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 3px solid #16a34a;
            padding-bottom: 20px;
        }
        .logo {
            font-size: 48px;
            font-weight: bold;
            color: #16a34a;
            margin-bottom: 10px;
        }
        .org-name {
            font-size: 24px;
            color: #334155;
            font-weight: 600;
        }
        .title {
            font-size: 32px;
            font-weight: bold;
            color: #16a34a;
            text-align: center;
            margin: 30px 0;
            text-transform: uppercase;
            letter-spacing: 2px;
        }
        .content {
            line-height: 1.8;
            color: #334155;
            font-size: 14px;
        }
        .donor-info {
            background: #f0fdf4;
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
            border-left: 4px solid #16a34a;
        }
        .info-row {
            display: flex;
            margin: 10px 0;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 8px;
        }
        .info-label {
            font-weight: bold;
            color: #475569;
            min-width: 180px;
        }
        .info-value {
            color: #1e293b;
            flex: 1;
        }
        .amount-highlight {
            background: #16a34a;
            color: white;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            font-size: 24px;
            font-weight: bold;
            margin: 20px 0;
        }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 2px solid #e2e8f0;
            text-align: center;
            font-size: 12px;
            color: #64748b;
        }
        .signature-section {
            display: flex;
            justify-content: space-between;
            margin-top: 50px;
        }
        .signature {
            text-align: center;
            width: 45%;
        }
        .signature-line {
            border-top: 2px solid #334155;
            margin-top: 40px;
            padding-top: 10px;
            font-weight: 600;
        }
        .badge {
            display: inline-block;
            background: #fef3c7;
            color: #92400e;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin-top: 10px;
        }
        .watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-45deg);
            font-size: 120px;
            color: rgba(22, 163, 74, 0.05);
            font-weight: bold;
            z-index: -1;
        }
    </style>
</head>
<body>
    <div class="watermark">VERIFIED</div>
    
    <div class="certificate">
        <div class="header">
            <div class="logo">₹</div>
            <div class="org-name">Enira Caring Foundation</div>
            <div style="font-size: 12px; color: #64748b; margin-top: 5px;">
                Registered under Section 80G of Income Tax Act
            </div>
        </div>

        <div class="title">Certificate of Donation</div>

        <div class="content">
            <p style="text-align: center; font-size: 16px; margin: 20px 0;">
                This is to certify that we have received a generous donation from
            </p>

            <div class="donor-info">
                <div class="info-row">
                    <span class="info-label">Donor Name:</span>
                    <span class="info-value">{{ $donor->name }}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Donor ID:</span>
                    <span class="info-value">{{ $donor->unique_id }}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Email:</span>
                    <span class="info-value">{{ $donor->email }}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Phone:</span>
                    <span class="info-value">{{ $donor->phone }}</span>
                </div>
                @if($donation->pan)
                <div class="info-row">
                    <span class="info-label">PAN:</span>
                    <span class="info-value">{{ $donation->pan }}</span>
                </div>
                @endif
            </div>

            <div class="amount-highlight">
                Amount: ₹{{ number_format($donation->amount, 2) }}
            </div>

            <div class="donor-info">
                <div class="info-row">
                    <span class="info-label">Cause:</span>
                    <span class="info-value">{{ $donation->cause }} ({{ $donation->cause_code }})</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Payment ID:</span>
                    <span class="info-value">{{ $donation->razorpay_payment_id }}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Date of Donation:</span>
                    <span class="info-value">{{ $donation->created_at->format('F d, Y') }}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Payment Method:</span>
                    <span class="info-value">{{ ucfirst($donation->payment_method) }}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Certificate Number:</span>
                    <span class="info-value">{{ $donation->certificate_number ?? ($donor->unique_id . '-' . $donation->id . '-' . $donation->created_at->format('Ymd')) }}</span>
                </div>
            </div>

            @if($donation->want_80g)
            <div style="background: #fef3c7; padding: 15px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #f59e0b;">
                <strong>80G Tax Benefit:</strong> This donation is eligible for tax deduction under Section 80G of the Income Tax Act, 1961. Please retain this certificate for your tax records.
            </div>
            @endif

            <p style="text-align: center; margin-top: 30px; font-size: 14px; line-height: 1.8;">
                Your contribution will directly support {{ strtolower($donation->cause) }} and help us create lasting positive change in the community. We deeply appreciate your generosity and commitment to our mission.
            </p>

            @if($donor->donation_count > 1)
            <div style="text-align: center;">
                <span class="badge">Valued Supporter - {{ $donor->donation_count }} Donations - Total: ₹{{ number_format($donor->total_amount, 2) }}</span>
            </div>
            @endif
        </div>

        <div class="signature-section">
            <div class="signature">
                <div class="signature-line">
                    Authorized Signatory
                </div>
                <div style="font-size: 11px; color: #64748b; margin-top: 5px;">
                    Enira Caring Foundation
                </div>
            </div>
            <div class="signature">
                <div class="signature-line">
                    Date: {{ now()->format('d/m/Y') }}
                </div>
                <div style="font-size: 11px; color: #64748b; margin-top: 5px;">
                    Certificate Issue Date
                </div>
            </div>
        </div>

        <div class="footer">
            <p><strong>Enira Caring Foundation</strong></p>
            <p>Email: eniracaring@gmail.com | Website: www.eniracaringfoundation.org</p>
            <p style="margin-top: 10px; font-size: 10px;">
                This is a computer-generated certificate and does not require a physical signature.<br>
                Certificate Number: {{ $donation->certificate_number ?? ($donor->unique_id . '-' . $donation->id . '-' . $donation->created_at->format('Ymd')) }}
            </p>
        </div>
    </div>
</body>
</html>
