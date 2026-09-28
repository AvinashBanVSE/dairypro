<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Order - {{ $purchaseOrder->po_number }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Arial', 'Helvetica', sans-serif;
            font-size: 11px;
            line-height: 1.4;
            color: #333;
        }
        
        .header {
            background-color: #2563eb;
            color: white;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .header h1 {
            font-size: 24px;
            margin-bottom: 5px;
        }
        
        .header .po-number {
            font-size: 14px;
            font-weight: normal;
        }
        
        .company-info {
            margin-bottom: 20px;
        }
        
        .company-info h2 {
            font-size: 16px;
            color: #2563eb;
            margin-bottom: 10px;
        }
        
        .info-grid {
            display: table;
            width: 100%;
            margin-bottom: 20px;
        }
        
        .info-row {
            display: table-row;
        }
        
        .info-cell {
            display: table-cell;
            padding: 8px;
            border: 1px solid #e5e7eb;
            vertical-align: top;
        }
        
        .info-cell strong {
            display: block;
            color: #6b7280;
            font-size: 10px;
            margin-bottom: 3px;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        .items-table thead {
            background-color: #f3f4f6;
        }
        
        .items-table th {
            padding: 10px;
            text-align: left;
            font-weight: 600;
            border: 1px solid #e5e7eb;
            font-size: 10px;
            color: #374151;
        }
        
        .items-table td {
            padding: 8px 10px;
            border: 1px solid #e5e7eb;
        }
        
        .items-table tr:nth-child(even) {
            background-color: #f9fafb;
        }
        
        .text-right {
            text-align: right;
        }
        
        .text-center {
            text-align: center;
        }
        
        .totals {
            width: 350px;
            margin-left: auto;
            margin-top: 20px;
        }
        
        .totals table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .totals td {
            padding: 8px;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .totals .grand-total {
            background-color: #2563eb;
            color: white;
            font-weight: bold;
            font-size: 14px;
        }
        
        .footer {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid #e5e7eb;
            font-size: 10px;
            color: #6b7280;
        }
        
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
        }
        
        .status-draft {
            background-color: #fef3c7;
            color: #92400e;
        }
        
        .status-pending {
            background-color: #dbeafe;
            color: #1e40af;
        }
        
        .status-ordered {
            background-color: #e0e7ff;
            color: #3730a3;
        }
        
        .status-received {
            background-color: #d1fae5;
            color: #065f46;
        }
        
        .status-cancelled {
            background-color: #fee2e2;
            color: #991b1b;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>PURCHASE ORDER</h1>
        <div class="po-number">{{ $purchaseOrder->po_number }}</div>
    </div>

    <div class="company-info">
        <h2>{{ $purchaseOrder->branch->business->business_name ?? 'Company Name' }}</h2>
        <div>{{ $purchaseOrder->branch->name ?? 'Branch Name' }}</div>
        @if($purchaseOrder->branch->address)
        <div>{{ $purchaseOrder->branch->address }}</div>
        @endif
        @if($purchaseOrder->branch->phone)
        <div>Phone: {{ $purchaseOrder->branch->phone }}</div>
        @endif
    </div>

    <div class="info-grid">
        <div class="info-row">
            <div class="info-cell">
                <strong>SUPPLIER</strong>
                <div style="font-weight: 600;">{{ $purchaseOrder->supplier->name }}</div>
                @if($purchaseOrder->supplier->contact_person)
                <div>{{ $purchaseOrder->supplier->contact_person }}</div>
                @endif
                @if($purchaseOrder->supplier->phone)
                <div>Phone: {{ $purchaseOrder->supplier->phone }}</div>
                @endif
                @if($purchaseOrder->supplier->email)
                <div>Email: {{ $purchaseOrder->supplier->email }}</div>
                @endif
            </div>
            <div class="info-cell">
                <strong>PO DETAILS</strong>
                <div>Order Date: {{ \Carbon\Carbon::parse($purchaseOrder->order_date)->format('d M Y') }}</div>
                @if($purchaseOrder->expected_delivery_date)
                <div>Expected Delivery: {{ \Carbon\Carbon::parse($purchaseOrder->expected_delivery_date)->format('d M Y') }}</div>
                @endif
                <div>Status: 
                    <span class="status-badge status-{{ strtolower($purchaseOrder->status) }}">
                        {{ strtoupper($purchaseOrder->status) }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th style="width: 40%;">Product</th>
                <th style="width: 15%;" class="text-center">Quantity</th>
                <th style="width: 15%;" class="text-right">Unit Price</th>
                <th style="width: 25%;" class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($purchaseOrder->items as $index => $item)
            <tr>
                <td class="text-center">{{ $index + 1 }}</td>
                <td>
                    <div style="font-weight: 600;">{{ $item->productVariant->name }}</div>
                    <div style="font-size: 10px; color: #6b7280;">
                        SKU: {{ $item->productVariant->sku }}
                        @if($item->productVariant->content_quantity && $item->productVariant->content_unit)
                        | {{ $item->productVariant->content_quantity }}{{ $item->productVariant->content_unit }}
                        @endif
                    </div>
                </td>
                <td class="text-center">{{ number_format($item->quantity, 0) }}</td>
                <td class="text-right">₹{{ number_format($item->unit_price, 2) }}</td>
                <td class="text-right">₹{{ number_format($item->total_price, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="totals">
        <table>
            <tr>
                <td>Subtotal:</td>
                <td class="text-right">₹{{ number_format($purchaseOrder->subtotal, 2) }}</td>
            </tr>
            @if($purchaseOrder->tax_amount > 0)
            <tr>
                <td>Tax:</td>
                <td class="text-right">₹{{ number_format($purchaseOrder->tax_amount, 2) }}</td>
            </tr>
            @endif
            @if($purchaseOrder->discount_amount > 0)
            <tr>
                <td>Discount:</td>
                <td class="text-right">-₹{{ number_format($purchaseOrder->discount_amount, 2) }}</td>
            </tr>
            @endif
            <tr class="grand-total">
                <td>TOTAL AMOUNT:</td>
                <td class="text-right">₹{{ number_format($purchaseOrder->total_amount, 2) }}</td>
            </tr>
        </table>
    </div>

    @if($purchaseOrder->notes)
    <div style="margin-top: 20px; padding: 15px; background-color: #f9fafb; border-left: 4px solid #2563eb;">
        <strong>Notes:</strong><br>
        {{ $purchaseOrder->notes }}
    </div>
    @endif

    <div class="footer">
        <div style="margin-bottom: 10px;">
            <strong>Terms & Conditions:</strong>
        </div>
        <div>
            1. Please confirm receipt of this purchase order.<br>
            2. Deliver items as per the expected delivery date mentioned above.<br>
            3. Any discrepancies in quantity or quality should be reported immediately.<br>
            4. Payment terms as per agreement.
        </div>
        <div style="margin-top: 20px; text-align: center; color: #9ca3af;">
            Generated on {{ \Carbon\Carbon::now()->format('d M Y, h:i A') }}
        </div>
    </div>
</body>
</html>
