import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { getTodayLocal, getDaysAgoLocal } from '@/utils/dateUtils'
import apiService from '@/services/api'
import { useAuthStore } from '@/store/authStore'
import { 
  BarChart3, 
  TrendingUp, 
  IndianRupee,
  Users,
  ShoppingCart,
  Package,
  Truck,
  Calendar,
  Loader2,
  ArrowUp,
  ArrowDown,
  FileSpreadsheet
} from 'lucide-react'
import {
  LineChart,
  Line,
  BarChart,
  Bar,
  PieChart,
  Pie,
  Cell,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  Legend,
  ResponsiveContainer
} from 'recharts'
import toast from 'react-hot-toast'



import { formatForDisplay } from '@/lib/dateUtils'
export default function ReportsPage() {
  const { user, selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore()
  
  // Portal owners and business owners need business context
  const requiresBusinessContext = isPortalOwner || isBusinessOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true
  
  const [dateRange, setDateRange] = useState<'today' | 'week' | 'month' | 'year'>('month')
  const [startDate, setStartDate] = useState(getDaysAgoLocal(30))
  const [endDate, setEndDate] = useState(getTodayLocal())

  // Fetch report data
  const { data: reportStatsResponse, isLoading } = useQuery({
    queryKey: ['report-stats', startDate, endDate, user?.branch_id, selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      const response = await apiService.getReportStats({
        date_from: startDate,
        date_to: endDate,
        branch_id: user?.branch_id
      })
      return response
    },
    enabled: hasBusinessContext,
    retry: false,
  })

  const reportStats = (reportStatsResponse as any)?.data

  const stats = reportStats || {
    sales: { today: 0, week: 0, month: 0, growth: 0 },
    deliveries: { total: 0, completed: 0, pending: 0, failed: 0 },
    customers: { total: 0, active: 0, new_this_month: 0 },
    inventory: { total_products: 0, low_stock: 0, out_of_stock: 0 }
  }

  // Fetch sales trend data
  const { data: salesTrendResponse } = useQuery({
    queryKey: ['sales-trend', startDate, endDate, user?.branch_id, selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      const response = await apiService.getSalesTrend({
        date_from: startDate,
        date_to: endDate,
        branch_id: user?.branch_id,
        group_by: 'day'
      })
      return response
    },
    enabled: hasBusinessContext,
    retry: false,
  })

  // Fetch delivery status data
  const { data: deliveryStatusResponse } = useQuery({
    queryKey: ['delivery-status', startDate, endDate, user?.branch_id, selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      const response = await apiService.getDeliveryStatus({
        date_from: startDate,
        date_to: endDate,
        branch_id: user?.branch_id
      })
      return response
    },
    enabled: hasBusinessContext,
    retry: false,
  })

  // Fetch top products data
  const { data: topProductsResponse } = useQuery({
    queryKey: ['top-products', startDate, endDate, user?.branch_id, selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      const response = await apiService.getTopProducts({
        limit: 5,
        date_from: startDate,
        date_to: endDate,
        branch_id: user?.branch_id
      })
      return response
    },
    enabled: hasBusinessContext,
    retry: false,
  })

  // Chart data from API responses
  const salesTrendData = Array.isArray((salesTrendResponse as any)?.data) ? (salesTrendResponse as any).data : []
  
  const deliveryStatusArray = Array.isArray((deliveryStatusResponse as any)?.data) ? (deliveryStatusResponse as any).data : []
  const deliveryStatusData = deliveryStatusArray.map((item: any) => ({
    name: item.status,
    value: item.count,
    color: item.status === 'Completed' ? '#10b981' : item.status === 'Pending' ? '#f59e0b' : '#ef4444'
  }))

  const topProductsArray = Array.isArray((topProductsResponse as any)?.data) ? (topProductsResponse as any).data : []
  const productPerformanceData = topProductsArray.map((item: any) => ({
    product: item.product_name,
    sales: item.sales_units,
    revenue: item.revenue
  }))

  // Quick range handlers
  const handleQuickRange = (range: 'today' | 'week' | 'month' | 'year') => {
    const today = getTodayLocal()
    let from = today
    
    switch(range) {
      case 'today':
        from = today
        break
      case 'week':
        from = getDaysAgoLocal(7)
        break
      case 'month':
        from = getDaysAgoLocal(30)
        break
      case 'year':
        from = getDaysAgoLocal(365)
        break
    }
    
    setStartDate(from)
    setEndDate(today)
    setDateRange(range)
  }

  // Export to CSV functionality
  const exportToCSV = () => {
    const csvContent = `Report Generated: ${formatForDisplay(new Date())}\n\n` +
      `Sales Summary\n` +
      `Today,Week,Month,Growth\n` +
      `${stats.sales.today},${stats.sales.week},${stats.sales.month},${stats.sales.growth}%\n\n` +
      `Delivery Summary\n` +
      `Total,Completed,Pending,Failed\n` +
      `${stats.deliveries.total},${stats.deliveries.completed},${stats.deliveries.pending},${stats.deliveries.failed}\n\n` +
      `Customer Summary\n` +
      `Total,Active,New This Month\n` +
      `${stats.customers.total},${stats.customers.active},${stats.customers.new_this_month}\n\n` +
      `Inventory Summary\n` +
      `Total Products,Low Stock,Out of Stock\n` +
      `${stats.inventory.total_products},${stats.inventory.low_stock},${stats.inventory.out_of_stock}\n`

    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' })
    const link = document.createElement('a')
    const url = URL.createObjectURL(blob)
    link.setAttribute('href', url)
    link.setAttribute('download', `dairy-pro-report-${getTodayLocal()}.csv`)
    link.style.visibility = 'hidden'
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    toast.success('Report exported successfully!')
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
            <BarChart3 className="h-8 w-8 text-indigo-600" />
            Reports & Analytics
          </h1>
          <p className="mt-2 text-gray-600">Comprehensive business insights and reports</p>
        </div>
        <button 
          onClick={exportToCSV}
          className="btn-primary btn-lg flex items-center gap-2"
        >
          <FileSpreadsheet className="h-5 w-5" />
          Export to CSV
        </button>
      </div>

      {/* Date Range Filter */}
      <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
        <div className="flex flex-col md:flex-row gap-4 items-end">
          <div className="flex-1">
            <label className="block text-sm font-medium text-gray-700 mb-2">
              Quick Range
            </label>
            <div className="flex gap-2">
              <button
                onClick={() => handleQuickRange('today')}
                className={`px-4 py-2 rounded-lg font-medium transition-colors ${
                  dateRange === 'today'
                    ? 'bg-indigo-500 text-white'
                    : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                }`}
              >
                Today
              </button>
              <button
                onClick={() => handleQuickRange('week')}
                className={`px-4 py-2 rounded-lg font-medium transition-colors ${
                  dateRange === 'week'
                    ? 'bg-indigo-500 text-white'
                    : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                }`}
              >
                Week
              </button>
              <button
                onClick={() => handleQuickRange('month')}
                className={`px-4 py-2 rounded-lg font-medium transition-colors ${
                  dateRange === 'month'
                    ? 'bg-indigo-500 text-white'
                    : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                }`}
              >
                Month
              </button>
              <button
                onClick={() => handleQuickRange('year')}
                className={`px-4 py-2 rounded-lg font-medium transition-colors ${
                  dateRange === 'year'
                    ? 'bg-indigo-500 text-white'
                    : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                }`}
              >
                Year
              </button>
            </div>
          </div>
          <div className="flex gap-2">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-2">
                Start Date
              </label>
              <input
                type="date"
                value={startDate}
                onChange={(e) => setStartDate(e.target.value)}
                className="input"
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-2">
                End Date
              </label>
              <input
                type="date"
                value={endDate}
                onChange={(e) => setEndDate(e.target.value)}
                className="input"
              />
            </div>
          </div>
        </div>
      </div>

      {/* Key Metrics */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div className="bg-gradient-to-br from-green-50 to-green-100 rounded-xl p-6 border border-green-200 hover:shadow-lg transition-shadow">
          <div className="flex items-center justify-between mb-4">
            <div className="bg-green-200 p-3 rounded-lg">
              <IndianRupee className="h-6 w-6 text-green-700" />
            </div>
            <div className={`flex items-center gap-1 text-sm font-medium ${stats.sales.growth >= 0 ? 'text-green-600' : 'text-red-600'}`}>
              {stats.sales.growth >= 0 ? <ArrowUp className="h-4 w-4" /> : <ArrowDown className="h-4 w-4" />}
              {Math.abs(stats.sales.growth)}%
            </div>
          </div>
          <div>
            <p className="text-sm font-medium text-green-600 mb-1">Total Sales</p>
            <p className="text-2xl font-bold text-green-900">
              {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : `₹${stats.sales.month.toLocaleString('en-IN')}`}
            </p>
            <p className="text-xs text-green-600 mt-1">This month</p>
          </div>
        </div>

        <div className="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl p-6 border border-blue-200 hover:shadow-lg transition-shadow">
          <div className="flex items-center justify-between mb-4">
            <div className="bg-blue-200 p-3 rounded-lg">
              <Truck className="h-6 w-6 text-blue-700" />
            </div>
          </div>
          <div>
            <p className="text-sm font-medium text-blue-600 mb-1">Total Deliveries</p>
            <p className="text-2xl font-bold text-blue-900">
              {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : stats.deliveries.total}
            </p>
            <p className="text-xs text-blue-600 mt-1">{stats.deliveries.completed} completed</p>
          </div>
        </div>

        <div className="bg-gradient-to-br from-purple-50 to-purple-100 rounded-xl p-6 border border-purple-200 hover:shadow-lg transition-shadow">
          <div className="flex items-center justify-between mb-4">
            <div className="bg-purple-200 p-3 rounded-lg">
              <Users className="h-6 w-6 text-purple-700" />
            </div>
          </div>
          <div>
            <p className="text-sm font-medium text-purple-600 mb-1">Active Customers</p>
            <p className="text-2xl font-bold text-purple-900">
              {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : stats.customers.active}
            </p>
            <p className="text-xs text-purple-600 mt-1">{stats.customers.new_this_month} new this month</p>
          </div>
        </div>

        <div className="bg-gradient-to-br from-orange-50 to-orange-100 rounded-xl p-6 border border-orange-200 hover:shadow-lg transition-shadow">
          <div className="flex items-center justify-between mb-4">
            <div className="bg-orange-200 p-3 rounded-lg">
              <Package className="h-6 w-6 text-orange-700" />
            </div>
          </div>
          <div>
            <p className="text-sm font-medium text-orange-600 mb-1">Inventory Items</p>
            <p className="text-2xl font-bold text-orange-900">
              {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : stats.inventory.total_products}
            </p>
            <p className="text-xs text-orange-600 mt-1">{stats.inventory.low_stock} low stock alerts</p>
          </div>
        </div>
      </div>

      {/* Report Sections */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Sales Performance */}
        <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
          <h3 className="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
            <TrendingUp className="h-5 w-5 text-green-600" />
            Sales Performance
          </h3>
          <div className="space-y-4">
            <div className="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
              <div>
                <p className="text-sm text-gray-600">Today's Sales</p>
                <p className="text-xl font-bold text-gray-900">₹{stats.sales.today.toLocaleString('en-IN')}</p>
              </div>
              <Calendar className="h-8 w-8 text-gray-400" />
            </div>
            <div className="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
              <div>
                <p className="text-sm text-gray-600">This Week</p>
                <p className="text-xl font-bold text-gray-900">₹{stats.sales.week.toLocaleString('en-IN')}</p>
              </div>
              <Calendar className="h-8 w-8 text-gray-400" />
            </div>
            <div className="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
              <div>
                <p className="text-sm text-gray-600">This Month</p>
                <p className="text-xl font-bold text-gray-900">₹{stats.sales.month.toLocaleString('en-IN')}</p>
              </div>
              <Calendar className="h-8 w-8 text-gray-400" />
            </div>
          </div>
        </div>

        {/* Delivery Statistics */}
        <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
          <h3 className="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
            <Truck className="h-5 w-5 text-blue-600" />
            Delivery Statistics
          </h3>
          <div className="space-y-4">
            <div className="flex items-center justify-between p-4 bg-green-50 rounded-lg border border-green-200">
              <div>
                <p className="text-sm text-green-600 font-medium">Completed</p>
                <p className="text-2xl font-bold text-green-900">{stats.deliveries.completed}</p>
              </div>
              <div className="text-right">
                <p className="text-sm text-green-600">{((stats.deliveries.completed / stats.deliveries.total) * 100).toFixed(1)}%</p>
              </div>
            </div>
            <div className="flex items-center justify-between p-4 bg-yellow-50 rounded-lg border border-yellow-200">
              <div>
                <p className="text-sm text-yellow-600 font-medium">Pending</p>
                <p className="text-2xl font-bold text-yellow-900">{stats.deliveries.pending}</p>
              </div>
              <div className="text-right">
                <p className="text-sm text-yellow-600">{((stats.deliveries.pending / stats.deliveries.total) * 100).toFixed(1)}%</p>
              </div>
            </div>
            <div className="flex items-center justify-between p-4 bg-red-50 rounded-lg border border-red-200">
              <div>
                <p className="text-sm text-red-600 font-medium">Failed</p>
                <p className="text-2xl font-bold text-red-900">{stats.deliveries.failed}</p>
              </div>
              <div className="text-right">
                <p className="text-sm text-red-600">{((stats.deliveries.failed / stats.deliveries.total) * 100).toFixed(1)}%</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Additional Reports */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm hover:shadow-md transition-shadow cursor-pointer">
          <div className="flex items-center gap-4 mb-4">
            <div className="bg-indigo-100 p-3 rounded-lg">
              <BarChart3 className="h-6 w-6 text-indigo-600" />
            </div>
            <div>
              <h4 className="font-bold text-gray-900">Product Performance</h4>
              <p className="text-sm text-gray-600">Top selling products</p>
            </div>
          </div>
          <Link to="/analytics/products" className="btn-secondary btn-sm w-full">
            View Report
          </Link>
        </div>

        <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm hover:shadow-md transition-shadow cursor-pointer">
          <div className="flex items-center gap-4 mb-4">
            <div className="bg-purple-100 p-3 rounded-lg">
              <Users className="h-6 w-6 text-purple-600" />
            </div>
            <div>
              <h4 className="font-bold text-gray-900">Customer Insights</h4>
              <p className="text-sm text-gray-600">Behavior & trends</p>
            </div>
          </div>
          <Link to="/analytics/customers" className="btn-secondary btn-sm w-full">
            View Report
          </Link>
        </div>

        <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm hover:shadow-md transition-shadow cursor-pointer">
          <div className="flex items-center gap-4 mb-4">
            <div className="bg-green-100 p-3 rounded-lg">
              <ShoppingCart className="h-6 w-6 text-green-600" />
            </div>
            <div>
              <h4 className="font-bold text-gray-900">Revenue Analysis</h4>
              <p className="text-sm text-gray-600">Income breakdown</p>
            </div>
          </div>
          <button className="btn-secondary btn-sm w-full">
            View Report
          </button>
        </div>
      </div>

      {/* Charts */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Sales Trend Chart */}
        <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
          <h3 className="text-lg font-bold text-gray-900 mb-4">Sales Trend (Weekly)</h3>
          <ResponsiveContainer width="100%" height={300}>
            <LineChart data={salesTrendData}>
              <CartesianGrid strokeDasharray="3 3" stroke="#e5e7eb" />
              <XAxis dataKey="date" stroke="#6b7280" />
              <YAxis stroke="#6b7280" />
              <Tooltip 
                contentStyle={{ 
                  backgroundColor: '#fff', 
                  border: '1px solid #e5e7eb',
                  borderRadius: '8px'
                }}
              />
              <Legend />
              <Line 
                type="monotone" 
                dataKey="sales" 
                stroke="#10b981" 
                strokeWidth={2}
                name="Sales (₹)"
              />
              <Line 
                type="monotone" 
                dataKey="deliveries" 
                stroke="#3b82f6" 
                strokeWidth={2}
                name="Deliveries"
              />
            </LineChart>
          </ResponsiveContainer>
        </div>

        {/* Delivery Status Pie Chart */}
        <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
          <h3 className="text-lg font-bold text-gray-900 mb-4">Delivery Status Distribution</h3>
          <ResponsiveContainer width="100%" height={300}>
            <PieChart>
              <Pie
                data={deliveryStatusData}
                cx="50%"
                cy="50%"
                labelLine={false}
                label={({ name, percent }) => `${name}: ${(percent * 100).toFixed(0)}%`}
                outerRadius={100}
                fill="#8884d8"
                dataKey="value"
              >
                {deliveryStatusData.map((entry: any, index: number) => (
                  <Cell key={`cell-${index}`} fill={entry.color} />
                ))}
              </Pie>
              <Tooltip />
              <Legend />
            </PieChart>
          </ResponsiveContainer>
        </div>
      </div>

      {/* Product Performance Bar Chart */}
      <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
        <h3 className="text-lg font-bold text-gray-900 mb-4">Top 5 Products Performance</h3>
        <ResponsiveContainer width="100%" height={350}>
          <BarChart data={productPerformanceData}>
            <CartesianGrid strokeDasharray="3 3" stroke="#e5e7eb" />
            <XAxis dataKey="product" stroke="#6b7280" />
            <YAxis yAxisId="left" stroke="#6b7280" />
            <YAxis yAxisId="right" orientation="right" stroke="#6b7280" />
            <Tooltip 
              contentStyle={{ 
                backgroundColor: '#fff', 
                border: '1px solid #e5e7eb',
                borderRadius: '8px'
              }}
            />
            <Legend />
            <Bar yAxisId="left" dataKey="sales" fill="#8b5cf6" name="Sales (Units)" />
            <Bar yAxisId="right" dataKey="revenue" fill="#10b981" name="Revenue (₹)" />
          </BarChart>
        </ResponsiveContainer>
      </div>
    </div>
  )
}
