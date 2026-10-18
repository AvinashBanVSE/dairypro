<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Statement - {{ $customer->name }}</title>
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
            background: #fff;
        }
        
        .statement-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 40px;
            background: white;
        }
        
        /* Header */
        .header {
            text-align: center;
            margin-bottom: 40px;
            padding-bottom: 20px;
            border-bottom: 3px solid #2563eb;
        }
        
        .header h1 {
            color: #2563eb;
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .header h2 {
            color: #1f2937;
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 20px;
        }
        
        .statement-period {
            background: #f3f4f6;
            padding: 10px 20px;
            border-radius: 6px;
            display: inline-block;
            font-weight: 600;
            color: #374151;
        }
        
        /* Customer Info */
        .customer-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            margin-bottom: 40px;
        }
        
        .info-section {
            background: #f9fafb;
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid #2563eb;
        }
        
        .info-section h3 {
            color: #1f2937;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .info-section p {
            margin-bottom: 8px;
            color: #4b5563;
        }
        
        .info-section strong {
            color: #1f2937;
            font-weight: 600;
        }
        
        /* Summary Cards */
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 40px;
        }
        
        .summary-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .summary-card h4 {
            color: #6b7280;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
            text-transform: uppercase;
        }
        
        .summary-card .value {
            color: #1f2937;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .summary-card.positive .value {
            color: #059669;
        }
        
        .summary-card.negative .value {
            color: #dc2626;
        }
        
        /* Transactions Table */
        .transactions-section {
            margin-bottom: 40px;
        }
        
        .transactions-section h3 {
            color: #1f2937;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
        }
        
        .transactions-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .transactions-table thead {
            background: #2563eb;
            color: white;
        }
        
        .transactions-table th {
            padding: 15px 20px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
        }
        
        .transactions-table td {
            padding: 15px 20px;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .transactions-table tbody tr:hover {
            background: #f9fafb;
        }
        
        .transactions-table tbody tr:last-child td {
            border-bottom: none;
        }
        
        .text-right {
            text-align: right;
        }
        
        .text-center {
            text-align: center;
        }
        
        .transaction-type {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .type-invoice {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .type-payment {
            background: #dcfce7;
            color: #166534;
        }
        
        .type-adjustment {
            background: #fef3c7;
            color: #92400e;
        }
        
        /* Footer */
        .footer {
            margin-top: 50px;
            padding-top: 30px;
            border-top: 2px solid #2563eb;
            text-align: center;
            color: #6b7280;
            font-size: 14px;
        }
        
        .footer p {
            margin-bottom: 5px;
        }
        
        /* Print Styles */
        @media print {
            body {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            
            .statement-container {
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="statement-container">
        <!-- Header -->
        <div class="header">
            <h1>Dairy Pro</h1>
            <h2>CUSTOMER STATEMENT</h2>
            <div class="statement-period">
                Statement Period: {{ $startDate }} to {{ $endDate }}
            </div>
        </div>
        
        <!-- Customer Information -->
        <div class="customer-info">
            <div class="info-section">
                <h3>Customer Information:</h3>
                <p><strong>{{ $customer->name }}</strong></p>
                <p>{{ $customer->phone }}</p>
                <p>{{ $customer->address }}</p>
                @if($customer->email)
                    <p>{{ $customer->email }}</p>
                @endif
                <p><strong>Customer Code:</strong> {{ $customer->customer_code }}</p>
            </div>
            
            <div class="info-section">
                <h3>Statement Details:</h3>
                <p><strong>Statement Date:</strong> {{ now()->format('M d, Y') }}</p>
                <p><strong>Customer Since:</strong> {{ $customer->created_at->format('M d, Y') }}</p>
                <p><strong>Account Status:</strong> {{ $customer->is_active ? 'Active' : 'Inactive' }}</p>
                <p><strong>Current Balance:</strong> ₹{{ number_format($customer->current_balance, 2) }}</p>
            </div>
        </div>
        
        <!-- Summary Cards -->
        <div class="summary-cards">
            <div class="summary-card">
                <h4>Total Invoices</h4>
                <div class="value">{{ $summary['total_invoices'] }}</div>
            </div>
            <div class="summary-card">
                <h4>Total Amount</h4>
                <div class="value">₹{{ number_format($summary['total_amount'], 2) }}</div>
            </div>
            <div class="summary-card">
                <h4>Total Paid</h4>
                <div class="value positive">₹{{ number_format($summary['total_paid'], 2) }}</div>
            </div>
            <div class="summary-card {{ $summary['outstanding_balance'] > 0 ? 'negative' : 'positive' }}">
                <h4>Outstanding</h4>
                <div class="value">₹{{ number_format($summary['outstanding_balance'], 2) }}</div>
            </div>
        </div>
        
        <!-- Transactions Table -->
        <div class="transactions-section">
            <h3>Transaction History</h3>
            <table class="transactions-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Reference</th>
                        <th>Description</th>
                        <th class="text-right">Debit</th>
                        <th class="text-right">Credit</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($transactions as $transaction)
                    @php
                        $type = $transaction['transaction_type'] ?? 'other';
                        $typeLabel = ucwords(str_replace('_', ' ', $type));
                        // Map to existing CSS badges
                        $typeClass = 'type-invoice';
                        if ($type === 'payment' || $type === 'prepaid_advance') {
                            $typeClass = 'type-payment';
                        } elseif (in_array($type, ['credit_note', 'debit_note'])) {
                            $typeClass = 'type-adjustment';
                        }
                        $refType = $transaction['reference_type'] ?? '-';
                        $refId = $transaction['reference_id'] ?? null;
                    @endphp
                    <tr>
                        <td>{{ $transaction['transaction_date'] ?? '' }}</td>
                        <td>
                            <span class="transaction-type {{ $typeClass }}">
                                {{ $typeLabel }}
                            </span>
                        </td>
                        <td>{{ $refType }}@if($refId) #{{ $refId }}@endif</td>
                        <td>{{ $transaction['description'] ?? '' }}</td>
                        <td class="text-right">
                            @if(($transaction['debit_amount'] ?? 0) > 0)
                                ₹{{ number_format($transaction['debit_amount'], 2) }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-right">
                            @if(($transaction['credit_amount'] ?? 0) > 0)
                                ₹{{ number_format($transaction['credit_amount'], 2) }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-right">₹{{ number_format($transaction['balance'] ?? 0, 2) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p><strong>Thank you for your business!</strong></p>
            <p>For any queries regarding this statement, contact us at info@dairypro.com or call +91 98765 43210</p>
            <p>This statement was generated on {{ now()->format('M d, Y \a\t h:i A') }}</p>
        </div>
    </div>
</body>
</html>
