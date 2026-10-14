<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice - {{ $invoice->invoice_number }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 15px;
            background: #ffffff;
            color: #2c3e50;
            font-size: 12px;
            line-height: 1.4;
        }
        
        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            background: #ffffff;
            box-shadow: 0 0 25px rgba(0,0,0,0.15);
            border-radius: 12px;
            overflow: hidden;
        }
        
        /* Header Section */
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            position: relative;
            overflow: hidden;
        }
        
        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="50" cy="50" r="1" fill="white" opacity="0.1"/></pattern></defs><rect width="100" height="100" fill="url(%23grain)"/></svg>');
            opacity: 0.3;
        }
        
        .header-content {
            position: relative;
            z-index: 1;
        }
        
        .company-section {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 25px;
        }
        
        .company-info {
            flex: 1;
        }
        
        .company-logo {
            width: 70px;
            height: 70px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: bold;
            border: 3px solid rgba(255,255,255,0.3);
        }
        
        .company-name {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 8px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.3);
        }
        
        .company-tagline {
            font-size: 16px;
            opacity: 0.9;
            margin-bottom: 15px;
            font-weight: 300;
        }
        
        .company-address {
            font-size: 12px;
            opacity: 0.8;
            line-height: 1.6;
        }
        
        .invoice-meta {
            background: rgba(255,255,255,0.15);
            padding: 20px;
            border-radius: 8px;
            backdrop-filter: blur(10px);
            min-width: 280px;
        }
        
        .invoice-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 15px;
            text-align: center;
        }
        
        .detail-row {
            margin-bottom: 8px;
            font-size: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .detail-label {
            font-weight: 600;
            opacity: 0.9;
        }
        
        .detail-value {
            font-weight: 500;
            text-align: right;
        }
        
        .status-badge {
            display: inline-block;
            padding: 6px 15px;
            border-radius: 25px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-draft {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-pending {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .status-paid {
            background: #d4edda;
            color: #155724;
        }
        
        /* Customer Section */
        .customer-section {
            background: rgba(255,255,255,0.1);
            padding: 20px;
            border-radius: 8px;
            backdrop-filter: blur(10px);
        }
        
        .customer-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 10px;
            opacity: 0.9;
        }
        
        .customer-details {
            font-size: 12px;
            line-height: 1.5;
        }
        
        .customer-name {
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        /* Content Section */
        .content {
            padding: 35px;
        }
        
        .section-title {
            font-size: 18px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 3px solid #e9ecef;
            position: relative;
        }
        
        .section-title::after {
            content: '';
            position: absolute;
            bottom: -3px;
            left: 0;
            width: 60px;
            height: 3px;
            background: linear-gradient(90deg, #667eea, #764ba2);
        }
        
        /* Items Table */
        .items-container {
            margin-bottom: 30px;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            background: #ffffff;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        
        .items-table thead {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        }
        
        .items-table th {
            padding: 18px 15px;
            text-align: left;
            font-weight: 700;
            font-size: 12px;
            color: #495057;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            border-bottom: 2px solid #dee2e6;
        }
        
        .items-table td {
            padding: 15px;
            border-bottom: 1px solid #f1f3f4;
            font-size: 11px;
            vertical-align: top;
        }
        
        .items-table tbody tr:hover {
            background: #f8f9fa;
            transform: translateY(-1px);
            transition: all 0.2s ease;
        }
        
        .items-table tbody tr:last-child td {
            border-bottom: none;
        }
        
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-bold { font-weight: 600; }
        
        .date-cell {
            font-size: 11px;
            color: #6c757d;
            font-weight: 500;
        }
        
        .shift-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .shift-morning {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            color: #1565c0;
        }
        
        .shift-evening {
            background: linear-gradient(135deg, #fff3e0, #ffcc80);
            color: #ef6c00;
        }
        
        .shift-pos {
            background: linear-gradient(135deg, #f3e5f5, #e1bee7);
            color: #7b1fa2;
        }
        
        .product-name {
            font-weight: 500;
            color: #2c3e50;
            line-height: 1.4;
        }
        
        .quantity-cell {
            font-weight: 600;
            color: #495057;
        }
        
        .price-cell {
            font-weight: 600;
            color: #28a745;
        }
        
        .amount-cell {
            font-weight: 700;
            color: #2c3e50;
        }
        
        /* Summary Section */
        .summary-section {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
            border: 1px solid #dee2e6;
        }
        
        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .summary-table td {
            padding: 12px 0;
            border-bottom: 1px solid #e9ecef;
            font-size: 13px;
        }
        
        .summary-table tr:last-child td {
            border-bottom: none;
            font-weight: 700;
            font-size: 16px;
            color: #2c3e50;
            background: linear-gradient(135deg, #e9ecef, #f8f9fa);
            padding: 15px 0;
            border-radius: 8px;
        }
        
        .summary-label {
            text-align: left;
            color: #6c757d;
            font-weight: 500;
        }
        
        .summary-amount {
            text-align: right;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .total-row {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 8px;
            margin-top: 15px;
        }
        
        .total-row td {
            background: transparent !important;
            color: white !important;
            font-weight: 700 !important;
            font-size: 18px !important;
            padding: 18px 0 !important;
        }
        
        /* Amount in Words */
        .amount-words {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border: 2px solid #dee2e6;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
            font-style: italic;
            font-size: 13px;
            line-height: 1.6;
        }
        
        .amount-words strong {
            color: #495057;
            font-weight: 600;
        }
        
        /* Payment Section with QR Code */
        .payment-section {
            display: flex;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .payment-info {
            flex: 2;
            background: #f8f9fa;
            padding: 25px;
            border-radius: 10px;
            border: 1px solid #dee2e6;
        }
        
        .qr-section {
            flex: 1;
            background: #ffffff;
            padding: 25px;
            border-radius: 10px;
            border: 2px solid #dee2e6;
            text-align: center;
        }
        
        .qr-code {
            width: 150px;
            height: 150px;
            background: #f8f9fa;
            border: 2px solid #dee2e6;
            border-radius: 10px;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            color: #6c757d;
            position: relative;
            overflow: hidden;
        }
        
        .qr-code::before {
            content: '';
            position: absolute;
            top: 10px;
            left: 10px;
            right: 10px;
            bottom: 10px;
            background: 
                linear-gradient(90deg, #000 1px, transparent 1px),
                linear-gradient(0deg, #000 1px, transparent 1px);
            background-size: 10px 10px;
            opacity: 0.3;
        }
        
        .qr-text {
            font-size: 10px;
            color: #6c757d;
            margin-top: 10px;
            line-height: 1.4;
        }
        
        .payment-methods {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 20px;
        }
        
        .payment-method {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #dee2e6;
            text-align: center;
        }
        
        .payment-method h4 {
            font-size: 12px;
            font-weight: 600;
            color: #495057;
            margin-bottom: 8px;
        }
        
        .payment-method p {
            font-size: 10px;
            color: #6c757d;
            line-height: 1.4;
        }
        
        /* Footer */
        .footer {
            background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
            color: white;
            padding: 30px;
            border-radius: 0 0 12px 12px;
        }
        
        .footer-content {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 30px;
            margin-bottom: 25px;
        }
        
        .footer-section h4 {
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 15px;
            color: #ecf0f1;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .footer-section p {
            font-size: 11px;
            line-height: 1.6;
            color: #bdc3c7;
            margin-bottom: 8px;
        }
        
        .footer-notes {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid #34495e;
            font-size: 11px;
            color: #95a5a6;
            font-style: italic;
        }
        
        /* Print Styles */
        @media print {
            body {
                padding: 0;
                font-size: 10px;
            }
            
            .invoice-container {
                box-shadow: none;
                border-radius: 0;
            }
            
            .header {
                background: #2c3e50 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    @php
        $biz = $invoice->business;
        $bizSettings = $biz ? ($biz->settings ?? []) : [];
        $companyName = $biz->business_name ?? '';
        $companyTagline = $biz->invoice_footer ?? $bizSettings['tagline'] ?? 'Fresh Dairy Products & Quality Service';
        $companyAddress = $biz->getBillingAddress() ?? '';
        $companyPhone = $biz->phone ?? '';
        $companyEmail = $biz->email ?? '';
        $gstin = $biz->getGstin();
        $upi = $biz->getUpiId();
        $bank = $biz->getBankDetails();
        $bankName = $bank['name'] ?? null;
        $bankAccount = $bank['account'] ?? null;
        $bankIfsc = $bank['ifsc'] ?? null;
        $taxAmount = (float) $invoice->tax_amount;
        $gstRate = $invoice->gst_rate;
        $invoiceTerms = $biz->getInvoiceTerms();
        $invoiceFooter = $biz->getInvoiceFooter() ?? '';
        $logoUrl = $biz->getLogoUrl();
        $signatureUrl = $biz->getSignatureUrl();
    @endphp
    <div class="invoice-container">
        <!-- Header -->
        <div class="header">
            <div class="header-content">
                <div class="company-section">
                    <div class="company-info">
                        <div class="company-logo">🥛</div>
                        <div class="company-name">{{ $companyName ?: '—' }}</div>
                        <div class="company-tagline">{{ $companyTagline }}</div>
                        <div class="company-address">
                            @if($companyAddress){{ $companyAddress }}<br>@endif
                            @if($companyPhone || $companyEmail)
                                @if($companyPhone)Phone: {{ $companyPhone }}@endif
                                @if($companyPhone && $companyEmail) | @endif
                                @if($companyEmail)Email: {{ $companyEmail }}@endif
                                <br>
                            @endif
                            @if($gstin)GSTIN: {{ $gstin }}@endif
                        </div>
                    </div>
                    
                    <div class="invoice-meta">
                        <div class="invoice-title">INVOICE</div>
                        <div class="detail-row">
                            <span class="detail-label">Invoice No:</span>
                            <span class="detail-value">{{ $invoice->invoice_number }}</span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Date:</span>
                            <span class="detail-value">{{ \Carbon\Carbon::parse($invoice->created_at)->format('d-M-Y') }}</span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Period:</span>
                            <span class="detail-value">
                                {{ \Carbon\Carbon::parse($invoice->billing_period_start)->format('d M') }} - 
                                {{ \Carbon\Carbon::parse($invoice->billing_period_end)->format('d M Y') }}
                            </span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Status:</span>
                            <span class="status-badge status-{{ $invoice->status }}">
                                {{ ucfirst($invoice->status) }}
                            </span>
                        </div>
                    </div>
                </div>
                
                <div class="customer-section">
                    <div class="customer-title">Bill To:</div>
                    <div class="customer-details">
                        <div class="customer-name">{{ $invoice->customer->name }}</div>
                        <div>{{ $invoice->customer->phone ?? 'N/A' }}</div>
                        <div>{{ Str::limit($invoice->customer->address ?? 'N/A', 50) }}</div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Content -->
        <div class="content">
            <!-- Items Section -->
            <div class="items-container">
                <div class="section-title">Invoice Details</div>
                <table class="items-table">
                    <thead>
                        <tr>
                            <th style="width: 4%;">Sr</th>
                            <th style="width: 12%;">Date</th>
                            <th style="width: 8%;">Shift</th>
                            <th style="width: 32%;">Product/Item</th>
                            <th style="width: 6%;">Qty</th>
                            <th style="width: 10%;">Rate</th>
                            @if($taxAmount > 0)
                                <th style="width: 10%;">HSN</th>
                                <th style="width: 8%;">GST%</th>
                            @endif
                            <th style="width: 10%;">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $sr = 1;
                            $grandTotal = 0;
                            $currentDate = null;
                        @endphp

                        @foreach($invoice->invoiceItems->sortBy('item_date') as $item)
                            @php
                                $isNewDate = $currentDate !== $item->item_date;
                                $currentDate = $item->item_date;
                                $grandTotal += $item->amount;
                            @endphp

                            <tr>
                                <td class="text-center">{{ $sr++ }}</td>
                                <td class="text-center date-cell">
                                    @if($isNewDate)
                                        {{ \Carbon\Carbon::parse($item->item_date)->format('d M') }}
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($item->item_type == 'delivery')
                                        @php
                                            $delivery = \App\Models\Delivery::find($item->reference_id);
                                        @endphp
                                        @if($delivery)
                                            <span class="shift-badge shift-{{ $delivery->delivery_slot }}">
                                                {{ ucfirst(substr($delivery->delivery_slot, 0, 3)) }}
                                            </span>
                                        @endif
                                    @else
                                        <span class="shift-badge shift-pos">POS</span>
                                    @endif
                                </td>
                                <td class="product-name">{{ Str::limit($item->description, 50) }}</td>
                                <td class="text-center quantity-cell">{{ $item->quantity }}</td>
                                <td class="text-right price-cell">₹{{ number_format($item->unit_price, 2) }}</td>
                                @if($taxAmount > 0)
                                    <td class="text-center">{{ $item->hsn_code ?: '-' }}</td>
                                    <td class="text-center">{{ $item->gst_rate ? rtrim(rtrim(number_format((float) $item->gst_rate, 2), '0'), '.').'%' : '-' }}</td>
                                @endif
                                <td class="text-right amount-cell">₹{{ number_format($item->amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            
            <!-- Summary Section -->
            <div class="summary-section">
                <div class="section-title">Payment Summary</div>
                <table class="summary-table">
                    <tr>
                        <td class="summary-label">Subtotal</td>
                        <td class="summary-amount">₹{{ number_format($grandTotal, 2) }}</td>
                    </tr>
                    @if($taxAmount > 0)
                        @php
                            $taxBreakdown = $invoice->invoiceItems
                                ->filter(fn($item) => $item->tax_amount > 0)
                                ->groupBy('gst_rate')
                                ->map(fn($group) => $group->sum('tax_amount'));
                        @endphp
                        @foreach($taxBreakdown as $rate => $taxForRate)
                            <tr>
                                <td class="summary-label">GST @ {{ rtrim(rtrim(number_format((float) $rate, 2), '0'), '.') }}%</td>
                                <td class="summary-amount">₹{{ number_format($taxForRate, 2) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td class="summary-label">Total Tax</td>
                            <td class="summary-amount">₹{{ number_format($taxAmount, 2) }}</td>
                        </tr>
                        <tr>
                            <td class="summary-label">Total (including tax)</td>
                            <td class="summary-amount">₹{{ number_format((float) $invoice->total_amount, 2) }}</td>
                        </tr>
                    @endif
                    <tr class="total-row">
                        <td class="summary-label">Grand Total Payable</td>
                        <td class="summary-amount">₹{{ number_format((float) $invoice->total_amount, 2) }}</td>
                    </tr>
                </table>
            </div>

            <!-- Amount in Words -->
            <div class="amount-words">
                <strong>Amount in Words:</strong> "Rupees {{ ucwords(strtolower(\App\Helpers\NumberToWordsHelper::convert((float) $invoice->total_amount))) }} only"
            </div>
            
            <!-- Payment Section with QR Code -->
            <div class="payment-section">
                <div class="payment-info">
                    <div class="section-title">Payment Information</div>
                    <div class="payment-methods">
                        <div class="payment-method">
                            <h4>Bank Transfer</h4>
                            <p>
                                @if($bankName)Bank: {{ $bankName }}<br>@endif
                                @if($bankAccount)Account: {{ $bankAccount }}<br>@endif
                                @if($bankIfsc)IFSC: {{ $bankIfsc }}<br>@endif
                                @if(!$bankName && !$bankAccount && !$bankIfsc)—@endif
                            </p>
                        </div>
                        <div class="payment-method">
                            <h4>UPI Payment</h4>
                            <p>
                                @if($upi)UPI ID: {{ $upi }}<br>@endif
                                @if($companyPhone)Phone: {{ $companyPhone }}<br>@endif
                                @if($upi)Scan QR Code@else—@endif
                            </p>
                        </div>
                    </div>
                    <div style="margin-top: 20px; padding: 15px; background: white; border-radius: 8px; border: 1px solid #dee2e6;">
                        <strong style="color: #495057; font-size: 12px;">Payment Terms:</strong>
                        <p style="font-size: 11px; color: #6c757d; margin-top: 5px; line-height: 1.4;">
                            Due Date: {{ \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') }}<br>
                            @if($invoiceTerms)
                                {{ $invoiceTerms }}
                            @else
                                Payment within 10 days of invoice date<br>
                                Late payment charges may apply
                            @endif
                        </p>
                    </div>
                </div>

                <div class="qr-section">
                    <div class="qr-code">
                        <div style="text-align: center;">
                            <div style="font-size: 24px; margin-bottom: 5px;">📱</div>
                            <div style="font-size: 9px; color: #6c757d;">QR Code</div>
                        </div>
                    </div>
                    <div class="qr-text">
                        @if($upi)<strong>Scan to Pay</strong><br>
                        UPI: {{ $upi }}<br>@endif
                        Amount: ₹{{ number_format((float) $invoice->total_amount, 2) }}
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <div class="footer-content">
                <div class="footer-section">
                    <h4>Contact Information</h4>
                    @if($companyPhone)<p>Phone: {{ $companyPhone }}</p>@endif
                    @if($companyEmail)<p>Email: {{ $companyEmail }}</p>@endif
                    @if($gstin)<p>GSTIN: {{ $gstin }}</p>@endif
                </div>
                
                <div class="footer-section">
                    <h4>Business Hours</h4>
                    <p>Monday - Saturday: 6:00 AM - 8:00 PM</p>
                    <p>Sunday: 8:00 AM - 6:00 PM</p>
                    <p>Delivery: 6:00 AM - 7:00 PM</p>
                    <p>Emergency: 24/7 Support</p>
                </div>
                
                <div class="footer-section">
                    <h4>Service Areas</h4>
                    @if($companyAddress)<p>{{ Str::limit($companyAddress, 80) }}</p>@else<p>—</p>@endif
                    <p>Free Delivery within 5km</p>
                    <p>Express Delivery Available</p>
                    <p>Bulk Orders Welcome</p>
                </div>
            </div>
            
            <div class="footer-notes">
                @if($invoiceFooter)
                    {{ $invoiceFooter }}
                @else
                    <strong>Important:</strong> Please raise any claims or disputes within 24 hours of delivery.
                    Thank you for your continued business with us! | Quality Assured | Fresh Daily
                @endif
            </div>
        </div>
    </div>
</body>
</html>