<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Requested Documents - Enira Caring Foundation</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f4f4f4;
            padding: 20px;
        }
        .email-container {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px 30px;
            text-align: center;
        }
        .header h1 {
            font-size: 32px;
            margin-bottom: 8px;
            font-weight: 700;
        }
        .header p {
            font-size: 16px;
            opacity: 0.95;
        }
        .content {
            padding: 40px 30px;
            background: white;
        }
        .greeting {
            font-size: 18px;
            color: #2c3e50;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .message {
            color: #555;
            margin-bottom: 16px;
            font-size: 15px;
        }
        .document-section {
            background: #f8f9ff;
            border: 2px solid #e8ebff;
            border-radius: 8px;
            padding: 25px;
            margin: 30px 0;
        }
        .document-section h3 {
            color: #667eea;
            margin-bottom: 20px;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .document-section h3::before {
            content: "📄";
            font-size: 24px;
        }
        .document-list {
            list-style: none;
        }
        .document-item {
            padding: 14px 16px;
            margin: 10px 0;
            background: white;
            border-left: 4px solid #667eea;
            border-radius: 6px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            transition: transform 0.2s ease;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .document-item:hover {
            transform: translateX(4px);
        }
        .document-item::before {
            content: "✓";
            color: #667eea;
            font-weight: bold;
            font-size: 18px;
            flex-shrink: 0;
        }
        .document-item span {
            color: #2c3e50;
            font-weight: 500;
        }
        .document-count {
            display: inline-block;
            background: #667eea;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            margin-left: 8px;
        }
        .info-box {
            background: #fff9e6;
            border-left: 4px solid #ffc107;
            padding: 16px;
            margin: 20px 0;
            border-radius: 6px;
        }
        .info-box p {
            color: #856404;
            font-size: 14px;
            margin: 0;
        }
        .signature {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid #f0f0f0;
        }
        .signature p {
            margin: 4px 0;
        }
        .signature strong {
            color: #667eea;
            font-size: 16px;
        }
        .footer {
            background: #2c3e50;
            color: #ecf0f1;
            padding: 25px 30px;
            text-align: center;
        }
        .footer p {
            margin: 8px 0;
            font-size: 13px;
        }
        .footer-links {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        .footer-links a {
            color: #667eea;
            text-decoration: none;
            margin: 0 10px;
            font-weight: 500;
        }
        .contact-info {
            background: #f8f9ff;
            padding: 20px;
            border-radius: 8px;
            margin: 20px 0;
            text-align: center;
        }
        .contact-info p {
            margin: 8px 0;
            color: #555;
            font-size: 14px;
        }
        @media only screen and (max-width: 600px) {
            body {
                padding: 10px;
            }
            .header {
                padding: 30px 20px;
            }
            .header h1 {
                font-size: 24px;
            }
            .content {
                padding: 30px 20px;
            }
            .document-section {
                padding: 20px 15px;
            }
        }
    </style>
</head>
<body>
    <div class="email-container">
        <div class="header">
            <h1>🌟 Enira Caring Foundation</h1>
            <p>Empowering Communities, Transforming Lives</p>
        </div>
        
        <div class="content">
            <p class="greeting">Dear {{ $name }},</p>
            
            <p class="message">
                Thank you for your interest in Enira Caring Foundation. We are delighted to inform you that your document request has been <strong style="color: #28a745;">approved</strong>!
            </p>
            
            <p class="message">
                We are pleased to provide you with the following official documents as requested:
            </p>
            
            <div class="document-section">
                <h3>
                    Your Requested Documents
                    <span class="document-count">{{ count($documents) }} {{ count($documents) === 1 ? 'Document' : 'Documents' }}</span>
                </h3>
                <ul class="document-list">
                    @foreach($documents as $document)
                        <li class="document-item">
                            <span>{{ $document }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            
            <div class="info-box">
                <p>
                    <strong>📎 Note:</strong> All documents are attached to this email as PDF files. You can view, download, and save them for your records.
                </p>
            </div>
            
            <p class="message">
                These documents are official certificates and registrations of Enira Caring Foundation.             </p>
            
            <div class="contact-info">
                <p><strong>Need more information?</strong></p>
                <p>If you have any questions or require additional documents, please don't hesitate to reach out to us.</p>
                <p style="margin-top: 12px;">
                    📧 Email: <a href="mailto:contact@enira.org" style="color: #667eea;">eniracaring@gmail.com</a><br>
                    📞 Phone: +91 9565200005
                </p>
            </div>
            
            <div class="signature">
                <p class="message">Thank you for your support and interest in our mission to create positive change in communities.</p>
                <p style="margin-top: 16px;">Warm regards,</p>
                <p><strong>The Enira Caring Foundation Team</strong></p>
                <p style="color: #888; font-size: 14px;">Making a Difference Together</p>
            </div>
        </div>
        
        <div class="footer">
            <p><strong>&copy; {{ date('Y') }} Enira Caring Foundation</strong></p>
            <p>All rights reserved.</p>
            <p style="margin-top: 12px; opacity: 0.8;">This is an automated email. Please do not reply to this message.</p>
            
            <div class="footer-links">
                <a href="https://eniracaring.org">Website</a> •
                <a href="https://eniracaring.org/about">About Us</a> •
                <a href="https://eniracaring.org/contact">Contact</a>
            </div>
        </div>
    </div>
</body>
</html>