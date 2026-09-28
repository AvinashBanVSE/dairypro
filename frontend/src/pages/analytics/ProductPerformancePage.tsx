import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useAuthStore } from '@/store/authStore'
import { 
  BarChart3, 
  TrendingUp, 
  Package, 
  IndianRupee,
  Calendar,
  ArrowUp,
  ArrowDown,
  Minus,
  Loader2
} from 'lucide-react'
import { 
  BarChart, 
  Bar, 
  XAxis, 
  YAxis, 
  CartesianGrid, 
  Tooltip, 
  Legend, 
  ResponsiveContainer,
  PieChart,
  Pie,
  Cell
} from 'recharts'
import apiService from '@/services/api'
import { getTodayLocal, getFirstDayOfMonthLocal } from '@/utils/dateUtils'

interface ProductPerformance {
  top_products: Array<{
    product_name: string
    total_subscriptions: number
    revenue_projection: number
    growth_rate: number
  }>
  product_categories: Array<{
    category_name: string
    subscription_count: number
    revenue: number
  }>
  monthly_trends: Array<{
    month: string
    subscriptions: number
    revenue: number
  }>
  delivery_slot_performance: {
    morning: number
    evening: number
  }
  billing_type_performance: {
    prepaid: number
    postpaid: number
    pay_per_parcel: number
  }
}

export default function ProductPerformancePage() {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore()
  const requiresBusinessContext = isPortalOwner || isBusinessOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true
  
  const [dateRange, setDateRange] = useState({
    from: getFirstDayOfMonthLocal(),
    to: getTodayLocal()
  })

  // Fetch product performance data using existing top-products endpoint
  const { data: performanceData, isLoading, error } = useQuery({
    queryKey: ['product-performance', dateRange, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getTopProducts({
      limit: 10,
      date_from: dateRange.from,
      date_to: dateRange.to
    }),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Transform data to match expected structure
  const topProducts = (performanceData as any)?.data || []
  const data = {
    top_products: topProducts.map((item: any) => ({
      product_name: item.product_name,
      total_subscriptions: item.sales_units,
      revenue_projection: item.revenue,
      growth_rate: 0 // Will be 0 for now as we don't have historical comparison
    })),
    product_categories: [],
    monthly_trends: [],
    delivery_slot_performance: { morning: 0, evening: 0 },
    billing_type_performance: { prepaid: 0, postpaid: 0, pay_per_parcel: 0 }
  } as ProductPerformance

  const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('en-IN', {
      style: 'currency',
      currency: 'INR',
      minimumFractionDigits: 0,
      maximumFractionDigits: 0,
    }).format(amount)
  }

  const getTrendIcon = (growth: number) => {
    if (growth > 0) return <ArrowUp className="w-4 h-4 text-green-600" />
    if (growth < 0) return <ArrowDown className="w-4 h-4 text-red-600" />
    return <Minus className="w-4 h-4 text-gray-600" />
  }

  const getTrendColor = (growth: number) => {
    if (growth > 0) return 'text-green-600'
    if (growth < 0) return 'text-red-600'
    return 'text-gray-600'
  }

  const COLORS = ['#3B82F6', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6', '#06B6D4']

  if (isLoading) {
    return (
      <div className="p-6">
        <div className="flex items-center justify-center h-64">
          <Loader2 className="w-8 h-8 animate-spin text-blue-600" />
        </div>
      </div>
    )
  }

  if (error) {
    return (
      <div className="p-6">
        <div className="bg-red-50 border border-red-200 rounded-lg p-4">
          <p className="text-red-800">Failed to load product performance data. Please try again.</p>
        </div>
      </div>
    )
  }

  return (
    <div className="p-6 space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Product Performance Analysis</h1>
          <p className="text-gray-600">Analyze product subscription trends and performance metrics</p>
        </div>
        <div className="mt-4 sm:mt-0 flex gap-4">
          <div className="flex gap-2">
            <input
              type="date"
              value={dateRange.from}
              onChange={(e) => setDateRange({ ...dateRange, from: e.target.value })}
              className="input"
            />
            <input
              type="date"
              value={dateRange.to}
              onChange={(e) => setDateRange({ ...dateRange, to: e.target.value })}
              className="input"
            />
          </div>
        </div>
      </div>

      {/* Top Products */}
      <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div className="flex items-center justify-between mb-6">
          <h2 className="text-lg font-semibold text-gray-900">Top Performing Products</h2>
          <BarChart3 className="w-5 h-5 text-gray-400" />
        </div>
        
        <div className="space-y-4">
          {data?.top_products?.slice(0, 10).map((product, index) => (
            <div key={index} className="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
              <div className="flex items-center space-x-4">
                <div className="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                  <span className="text-sm font-medium text-blue-600">{index + 1}</span>
                </div>
                <div>
                  <p className="font-medium text-gray-900">{product.product_name}</p>
                  <p className="text-sm text-gray-500">{product.total_subscriptions} subscriptions</p>
                </div>
              </div>
              <div className="flex items-center space-x-6">
                <div className="text-right">
                  <p className="font-medium text-gray-900">{formatCurrency(product.revenue_projection)}</p>
                  <p className="text-sm text-gray-500">revenue</p>
                </div>
                <div className="flex items-center space-x-2">
                  {getTrendIcon(product.growth_rate)}
                  <span className={`text-sm font-medium ${getTrendColor(product.growth_rate)}`}>
                    {product.growth_rate > 0 ? '+' : ''}{product.growth_rate.toFixed(1)}%
                  </span>
                </div>
              </div>
            </div>
          )) || (
            <div className="text-center py-8 text-gray-500">
              <Package className="w-12 h-12 mx-auto mb-2 text-gray-300" />
              <p>No product data available</p>
            </div>
          )}
        </div>
      </div>

      {/* Charts */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Product Categories */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Subscriptions by Category</h3>
          <ResponsiveContainer width="100%" height={300}>
            <PieChart>
              <Pie
                data={data?.product_categories || []}
                cx="50%"
                cy="50%"
                labelLine={false}
                label={({ category_name, subscription_count }: any) => `${category_name}: ${subscription_count}`}
                outerRadius={80}
                fill="#8884d8"
                dataKey="subscription_count"
              >
                {(data?.product_categories || []).map((_, index) => (
                  <Cell key={`cell-${index}`} fill={COLORS[index % COLORS.length]} />
                ))}
              </Pie>
              <Tooltip />
              <Legend />
            </PieChart>
          </ResponsiveContainer>
        </div>

        {/* Monthly Trends */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Monthly Subscription Trends</h3>
          <ResponsiveContainer width="100%" height={300}>
            <BarChart data={data?.monthly_trends || []}>
              <CartesianGrid strokeDasharray="3 3" />
              <XAxis dataKey="month" />
              <YAxis />
              <Tooltip formatter={(value, name) => [value, name === 'subscriptions' ? 'Subscriptions' : 'Revenue']} />
              <Legend />
              <Bar dataKey="subscriptions" fill="#3B82F6" name="Subscriptions" />
              <Bar dataKey="revenue" fill="#10B981" name="Revenue" />
            </BarChart>
          </ResponsiveContainer>
        </div>
      </div>

      {/* Performance Metrics */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Delivery Slot Performance</h3>
            <Calendar className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Morning</span>
              <span className="font-medium">{data?.delivery_slot_performance?.morning || 0}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Evening</span>
              <span className="font-medium">{data?.delivery_slot_performance?.evening || 0}</span>
            </div>
          </div>
        </div>

        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Billing Type Performance</h3>
            <IndianRupee className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Prepaid</span>
              <span className="font-medium">{data?.billing_type_performance?.prepaid || 0}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Postpaid</span>
              <span className="font-medium">{data?.billing_type_performance?.postpaid || 0}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Pay per Parcel</span>
              <span className="font-medium">{data?.billing_type_performance?.pay_per_parcel || 0}</span>
            </div>
          </div>
        </div>

        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Quick Stats</h3>
            <TrendingUp className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Total Products</span>
              <span className="font-medium">{data?.top_products?.length || 0}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Total Subscriptions</span>
              <span className="font-medium">
                {data?.top_products?.reduce((sum, product) => sum + product.total_subscriptions, 0) || 0}
              </span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Total Revenue</span>
              <span className="font-medium">
                {formatCurrency(data?.top_products?.reduce((sum, product) => sum + product.revenue_projection, 0) || 0)}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
