<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Report - {{ $reportTitle }}</title>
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
        
        .report-container {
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
        
        .report-period {
            background: #f3f4f6;
            padding: 10px 20px;
            border-radius: 6px;
            display: inline-block;
            font-weight: 600;
            color: #374151;
        }
        
        /* Key Metrics */
        .key-metrics {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 40px;
        }
        
        .metric-card {
            background: white;
            padding: 25px;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            position: relative;
            overflow: hidden;
        }
        
        .metric-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
        }
        
        .metric-card.revenue::before {
            background: #059669;
        }
        
        .metric-card.orders::before {
            background: #2563eb;
        }
        
        .metric-card.customers::before {
            background: #7c3aed;
        }
        
        .metric-card.avg-order::before {
            background: #dc2626;
        }
        
        .metric-card h4 {
            color: #6b7280;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
            text-transform: uppercase;
        }
        
        .metric-card .value {
            color: #1f2937;
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .metric-card .change {
            font-size: 12px;
            font-weight: 600;
        }
        
        .change.positive {
            color: #059669;
        }
        
        .change.negative {
            color: #dc2626;
        }
        
        /* Charts Section */
        .charts-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 40px;
        }
        
        .chart-container {
            background: white;
            padding: 25px;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .chart-container h3 {
            color: #1f2937;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            text-align: center;
        }
        
        .chart-placeholder {
            height: 200px;
            background: #f9fafb;
            border: 2px dashed #d1d5db;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6b7280;
            font-size: 14px;
        }
        
        /* Top Products Table */
        .top-products {
            margin-bottom: 40px;
        }
        
        .top-products h3 {
            color: #1f2937;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
        }
        
        .products-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .products-table thead {
            background: #2563eb;
            color: white;
        }
        
        .products-table th {
            padding: 15px 20px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
        }
        
        .products-table td {
            padding: 15px 20px;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .products-table tbody tr:hover {
            background: #f9fafb;
        }
        
        .products-table tbody tr:last-child td {
            border-bottom: none;
        }
        
        .text-right {
            text-align: right;
        }
        
        .text-center {
            text-align: center;
        }
        
        .rank-badge {
            display: inline-block;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: #2563eb;
            color: white;
            font-size: 12px;
            font-weight: 600;
            text-align: center;
            line-height: 24px;
        }
        
        .rank-badge.gold {
            background: #f59e0b;
        }
        
        .rank-badge.silver {
            background: #6b7280;
        }
        
        .rank-badge.bronze {
            background: #d97706;
        }
        
        /* Summary Section */
        .summary-section {
            background: #f8fafc;
            padding: 30px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            margin-bottom: 40px;
        }
        
        .summary-section h3 {
            color: #1f2937;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            text-align: center;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 30px;
        }
        
        .summary-item {
            background: white;
            padding: 20px;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
        }
        
        .summary-item h4 {
            color: #1f2937;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .summary-item p {
            color: #4b5563;
            font-size: 14px;
            margin-bottom: 5px;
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
            
            .report-container {
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="report-container">
        <!-- Header -->
        <div class="header">
            <h1>Dairy Pro</h1>
            <h2>SALES REPORT</h2>
            <div class="report-period">
                {{ $reportTitle }}
            </div>
        </div>
        
        <!-- Key Metrics -->
        <div class="key-metrics">
            <div class="metric-card revenue">
                <h4>Total Revenue</h4>
                <div class="value">₹{{ number_format($metrics['total_revenue'], 2) }}</div>
                <div class="change {{ $metrics['revenue_change'] >= 0 ? 'positive' : 'negative' }}">
                    {{ $metrics['revenue_change'] >= 0 ? '+' : '' }}{{ number_format($metrics['revenue_change'], 1) }}%
                </div>
            </div>
            <div class="metric-card orders">
                <h4>Total Orders</h4>
                <div class="value">{{ number_format($metrics['total_orders']) }}</div>
                <div class="change {{ $metrics['orders_change'] >= 0 ? 'positive' : 'negative' }}">
                    {{ $metrics['orders_change'] >= 0 ? '+' : '' }}{{ number_format($metrics['orders_change'], 1) }}%
                </div>
            </div>
            <div class="metric-card customers">
                <h4>Active Customers</h4>
                <div class="value">{{ number_format($metrics['active_customers']) }}</div>
                <div class="change {{ $metrics['customers_change'] >= 0 ? 'positive' : 'negative' }}">
                    {{ $metrics['customers_change'] >= 0 ? '+' : '' }}{{ number_format($metrics['customers_change'], 1) }}%
                </div>
            </div>
            <div class="metric-card avg-order">
                <h4>Avg Order Value</h4>
                <div class="value">₹{{ number_format($metrics['avg_order_value'], 2) }}</div>
                <div class="change {{ $metrics['avg_order_change'] >= 0 ? 'positive' : 'negative' }}">
                    {{ $metrics['avg_order_change'] >= 0 ? '+' : '' }}{{ number_format($metrics['avg_order_change'], 1) }}%
                </div>
            </div>
        </div>
        
        <!-- Charts Section -->
        <div class="charts-section">
            <div class="chart-container">
                <h3>Revenue Trend</h3>
                <div class="chart-placeholder">
                    📈 Revenue trend chart would be displayed here
                </div>
            </div>
            <div class="chart-container">
                <h3>Product Performance</h3>
                <div class="chart-placeholder">
                    🥛 Product performance chart would be displayed here
                </div>
            </div>
        </div>
        
        <!-- Top Products -->
        <div class="top-products">
            <h3>Top Performing Products</h3>
            <table class="products-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Product</th>
                        <th class="text-center">Quantity Sold</th>
                        <th class="text-right">Revenue</th>
                        <th class="text-center">Growth</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($topProducts as $index => $product)
                    <tr>
                        <td class="text-center">
                            @if($index === 0)
                                <span class="rank-badge gold">1</span>
                            @elseif($index === 1)
                                <span class="rank-badge silver">2</span>
                            @elseif($index === 2)
                                <span class="rank-badge bronze">3</span>
                            @else
                                <span class="rank-badge">{{ $index + 1 }}</span>
                            @endif
                        </td>
                        <td>
                            <strong>{{ $product['name'] }}</strong>
                            @if($product['category'])
                                <br><small style="color: #6b7280;">{{ $product['category'] }}</small>
                            @endif
                        </td>
                        <td class="text-center">{{ number_format($product['quantity_sold']) }}</td>
                        <td class="text-right">₹{{ number_format($product['revenue'], 2) }}</td>
                        <td class="text-center">
                            <span class="change {{ $product['growth'] >= 0 ? 'positive' : 'negative' }}">
                                {{ $product['growth'] >= 0 ? '+' : '' }}{{ number_format($product['growth'], 1) }}%
                            </span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        
        <!-- Summary Section -->
        <div class="summary-section">
            <h3>Report Summary</h3>
            <div class="summary-grid">
                <div class="summary-item">
                    <h4>Performance Highlights</h4>
                    <p>• Best performing product: {{ $summary['best_product'] }}</p>
                    <p>• Peak sales day: {{ $summary['peak_day'] }}</p>
                    <p>• Average delivery time: {{ $summary['avg_delivery_time'] }}</p>
                </div>
                <div class="summary-item">
                    <h4>Customer Insights</h4>
                    <p>• New customers: {{ $summary['new_customers'] }}</p>
                    <p>• Repeat customers: {{ $summary['repeat_customers'] }}</p>
                    <p>• Customer satisfaction: {{ $summary['satisfaction_score'] }}%</p>
                </div>
                <div class="summary-item">
                    <h4>Recommendations</h4>
                    <p>• Focus on top 3 products</p>
                    <p>• Expand delivery coverage</p>
                    <p>• Improve customer retention</p>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p><strong>Sales Report Generated on {{ now()->format('M d, Y \a\t h:i A') }}</strong></p>
            <p>For detailed analytics, contact us at info@dairypro.com or call +91 98765 43210</p>
        </div>
    </div>
</body>
</html>
