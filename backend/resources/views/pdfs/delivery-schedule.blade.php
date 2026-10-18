<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery Schedule - {{ $date }}</title>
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
        
        .schedule-container {
            max-width: 1000px;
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
        
        .schedule-date {
            background: #f3f4f6;
            padding: 10px 20px;
            border-radius: 6px;
            display: inline-block;
            font-weight: 600;
            color: #374151;
        }
        
        /* Summary Stats */
        .summary-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 40px;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .stat-card h4 {
            color: #6b7280;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
            text-transform: uppercase;
        }
        
        .stat-card .value {
            color: #1f2937;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .stat-card.morning .value {
            color: #f59e0b;
        }
        
        .stat-card.evening .value {
            color: #8b5cf6;
        }
        
        /* Slot Sections */
        .slot-section {
            margin-bottom: 40px;
        }
        
        .slot-header {
            background: #2563eb;
            color: white;
            padding: 15px 20px;
            border-radius: 8px 8px 0 0;
            font-size: 18px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .slot-icon {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: bold;
        }
        
        .morning-icon {
            background: #f59e0b;
        }
        
        .evening-icon {
            background: #8b5cf6;
        }
        
        .deliveries-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border: 1px solid #e5e7eb;
            border-top: none;
        }
        
        .deliveries-table th {
            background: #f9fafb;
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
            color: #374151;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .deliveries-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #f3f4f6;
        }
        
        .deliveries-table tbody tr:hover {
            background: #f9fafb;
        }
        
        .deliveries-table tbody tr:last-child td {
            border-bottom: none;
        }
        
        .text-right {
            text-align: right;
        }
        
        .text-center {
            text-align: center;
        }
        
        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }
        
        .status-assigned {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .status-delivered {
            background: #dcfce7;
            color: #166534;
        }
        
        .status-failed {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .staff-info {
            font-size: 12px;
            color: #6b7280;
        }
        
        /* Route Information */
        .route-info {
            background: #f8fafc;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
            border: 1px solid #e2e8f0;
        }
        
        .route-info h3 {
            color: #1f2937;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .route-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }
        
        .route-item {
            background: white;
            padding: 15px;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
        }
        
        .route-item h4 {
            color: #1f2937;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .route-item p {
            color: #4b5563;
            font-size: 13px;
            margin-bottom: 3px;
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
            
            .schedule-container {
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="schedule-container">
        <!-- Header -->
        <div class="header">
            <h1>Dairy Pro</h1>
            <h2>DELIVERY SCHEDULE</h2>
            <div class="schedule-date">
                {{ \Carbon\Carbon::parse($date)->format('l, F j, Y') }}
            </div>
        </div>
        
        <!-- Summary Statistics -->
        <div class="summary-stats">
            <div class="stat-card">
                <h4>Total Deliveries</h4>
                <div class="value">{{ $summary['total_deliveries'] }}</div>
            </div>
            <div class="stat-card morning">
                <h4>Morning Slot</h4>
                <div class="value">{{ $summary['morning_count'] }}</div>
            </div>
            <div class="stat-card evening">
                <h4>Evening Slot</h4>
                <div class="value">{{ $summary['evening_count'] }}</div>
            </div>
            <div class="stat-card">
                <h4>Total Value</h4>
                <div class="value">₹{{ number_format($summary['total_value'], 2) }}</div>
            </div>
        </div>
        
        <!-- Route Information -->
        <div class="route-info">
            <h3>Route Information</h3>
            <div class="route-grid">
                <div class="route-item">
                    <h4>Morning Route</h4>
                    <p><strong>Staff:</strong> {{ $routeInfo['morning_staff'] ?? 'Not Assigned' }}</p>
                    <p><strong>Vehicle:</strong> {{ $routeInfo['morning_vehicle'] ?? 'Not Assigned' }}</p>
                    <p><strong>Start Time:</strong> 6:00 AM</p>
                </div>
                <div class="route-item">
                    <h4>Evening Route</h4>
                    <p><strong>Staff:</strong> {{ $routeInfo['evening_staff'] ?? 'Not Assigned' }}</p>
                    <p><strong>Vehicle:</strong> {{ $routeInfo['evening_vehicle'] ?? 'Not Assigned' }}</p>
                    <p><strong>Start Time:</strong> 4:00 PM</p>
                </div>
                <div class="route-item">
                    <h4>Notes</h4>
                    <p>{{ $routeInfo['notes'] ?? 'No special instructions' }}</p>
                </div>
            </div>
        </div>
        
        <!-- Morning Deliveries -->
        <div class="slot-section">
            <div class="slot-header">
                <div class="slot-icon morning-icon">☀</div>
                Morning Deliveries ({{ $morningDeliveries->count() }})
            </div>
            <table class="deliveries-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Address</th>
                        <th>Product</th>
                        <th class="text-center">Qty</th>
                        <th class="text-right">Amount</th>
                        <th class="text-center">Status</th>
                        <th>Staff</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($morningDeliveries as $delivery)
                    <tr>
                        <td>
                            <strong>{{ $delivery->customer->name }}</strong>
                            <br><small>{{ $delivery->customer->phone }}</small>
                        </td>
                        <td>{{ Str::limit($delivery->customer->address, 30) }}</td>
                        <td>{{ $delivery->productVariant->name ?? 'Product' }}</td>
                        <td class="text-center">{{ number_format($delivery->quantity, 0) }}</td>
                        <td class="text-right">₹{{ number_format($delivery->total_amount, 2) }}</td>
                        <td class="text-center">
                            <span class="status-badge status-{{ $delivery->status }}">
                                {{ ucfirst($delivery->status) }}
                            </span>
                        </td>
                        <td>
                            @if($delivery->assigned_staff_id)
                                <div class="staff-info">
                                    {{ $delivery->assignedStaff->name ?? 'Unknown' }}
                                </div>
                            @else
                                <div class="staff-info">Not Assigned</div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="text-center" style="padding: 20px; color: #6b7280;">
                            No morning deliveries scheduled
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        
        <!-- Evening Deliveries -->
        <div class="slot-section">
            <div class="slot-header">
                <div class="slot-icon evening-icon">🌙</div>
                Evening Deliveries ({{ $eveningDeliveries->count() }})
            </div>
            <table class="deliveries-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Address</th>
                        <th>Product</th>
                        <th class="text-center">Qty</th>
                        <th class="text-right">Amount</th>
                        <th class="text-center">Status</th>
                        <th>Staff</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($eveningDeliveries as $delivery)
                    <tr>
                        <td>
                            <strong>{{ $delivery->customer->name }}</strong>
                            <br><small>{{ $delivery->customer->phone }}</small>
                        </td>
                        <td>{{ Str::limit($delivery->customer->address, 30) }}</td>
                        <td>{{ $delivery->productVariant->name ?? 'Product' }}</td>
                        <td class="text-center">{{ number_format($delivery->quantity, 0) }}</td>
                        <td class="text-right">₹{{ number_format($delivery->total_amount, 2) }}</td>
                        <td class="text-center">
                            <span class="status-badge status-{{ $delivery->status }}">
                                {{ ucfirst($delivery->status) }}
                            </span>
                        </td>
                        <td>
                            @if($delivery->assigned_staff_id)
                                <div class="staff-info">
                                    {{ $delivery->assignedStaff->name ?? 'Unknown' }}
                                </div>
                            @else
                                <div class="staff-info">Not Assigned</div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="text-center" style="padding: 20px; color: #6b7280;">
                            No evening deliveries scheduled
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p><strong>Delivery Schedule Generated on {{ now()->format('M d, Y \a\t h:i A') }}</strong></p>
            <p>For any queries, contact us at info@dairypro.com or call +91 98765 43210</p>
        </div>
    </div>
</body>
</html>
