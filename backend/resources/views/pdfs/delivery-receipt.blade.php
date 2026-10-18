<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery Receipt {{ $delivery->id }}</title>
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
        
        .receipt-container {
            max-width: 600px;
            margin: 0 auto;
            padding: 30px;
            background: white;
        }
        
        /* Header */
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #2563eb;
        }
        
        .header h1 {
            color: #2563eb;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .header h2 {
            color: #1f2937;
            font-size: 20px;
            font-weight: 600;
        }
        
        /* Delivery Info */
        .delivery-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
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
        
        /* Product Details */
        .product-section {
            background: #f9fafb;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        
        .product-section h3 {
            color: #1f2937;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .product-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        .product-info {
            background: white;
            padding: 15px;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
        }
        
        .product-info h4 {
            color: #1f2937;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .product-info p {
            color: #6b7280;
            font-size: 14px;
            margin-bottom: 5px;
        }
        
        /* Status Badge */
        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-delivered {
            background: #dcfce7;
            color: #166534;
        }
        
        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }
        
        .status-failed {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .status-assigned {
            background: #dbeafe;
            color: #1e40af;
        }
        
        /* Footer */
        .footer {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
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
            
            .receipt-container {
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-container">
        <!-- Header -->
        <div class="header">
            <h1>Dairy Pro</h1>
            <h2>DELIVERY RECEIPT</h2>
        </div>
        
        <!-- Delivery Information -->
        <div class="delivery-info">
            <div class="info-section">
                <h3>Customer Information:</h3>
                <p><strong>{{ $delivery->customer->name }}</strong></p>
                <p>{{ $delivery->customer->phone }}</p>
                <p>{{ $delivery->customer->address }}</p>
                @if($delivery->customer->email)
                    <p>{{ $delivery->customer->email }}</p>
                @endif
            </div>
            
            <div class="info-section">
                <h3>Delivery Details:</h3>
                <p><strong>Receipt #:</strong> {{ $delivery->id }}</p>
                <p><strong>Date:</strong> {{ $delivery->delivery_date }}</p>
                <p><strong>Slot:</strong> {{ ucfirst($delivery->delivery_slot) }}</p>
                <p><strong>Status:</strong> 
                    <span class="status-badge status-{{ $delivery->status }}">
                        {{ ucfirst($delivery->status) }}
                    </span>
                </p>
            </div>
        </div>
        
        <!-- Product Information -->
        <div class="product-section">
            <h3>Product Details:</h3>
            <div class="product-details">
                <div class="product-info">
                    <h4>Product Information</h4>
                    <p><strong>Product:</strong> {{ $delivery->productVariant->name ?? 'Product' }}</p>
                    @if($delivery->productVariant->description)
                        <p><strong>Description:</strong> {{ $delivery->productVariant->description }}</p>
                    @endif
                    <p><strong>Quantity:</strong> {{ number_format($delivery->quantity, 0) }}</p>
                </div>
                
                <div class="product-info">
                    <h4>Pricing Information</h4>
                    <p><strong>Unit Price:</strong> ₹{{ number_format($delivery->unit_price, 2) }}</p>
                    <p><strong>Total Amount:</strong> ₹{{ number_format($delivery->total_amount, 2) }}</p>
                    @if($delivery->notes)
                        <p><strong>Notes:</strong> {{ $delivery->notes }}</p>
                    @endif
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p><strong>Thank you for choosing Dairy Pro!</strong></p>
            <p>For any queries, contact us at info@dairypro.com or call +91 98765 43210</p>
        </div>
    </div>
</body>
</html>
