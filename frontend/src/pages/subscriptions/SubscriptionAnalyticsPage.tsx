import { useQuery } from '@tanstack/react-query'
import { 
  TrendingUp, 
  Users, 
  Package, 
  IndianRupee, 
  Calendar,
  BarChart3,
  PieChart,
  Activity,
  // ArrowUp,
  // ArrowDown,
  // Minus
} from 'lucide-react'
import apiService from '@/services/api'
import { useAuthStore } from '@/store/authStore'
import { formatIndianDate } from '@/lib/dateUtils'

// import { Subscription } from '@/types'


interface SubscriptionAnalytics {
  total_active_subscriptions: number
  total_paused_subscriptions: number
  total_cancelled_subscriptions: number
  total_revenue_projection: number
  monthly_revenue_projection: number
  popular_products: Array<{
    product_name: string
    subscription_count: number
    revenue_projection: number
  }>
  subscription_trends: Array<{
    month: string
    active_count: number
    revenue: number
  }>
  customer_breakdown: {
    retail_customers: number
    wholesale_customers: number
    retail_revenue: number
    wholesale_revenue: number
  }
  delivery_schedule_breakdown: {
    daily: number
    alternate: number
    weekly_once: number
    weekly_twice: number
    weekly_thrice: number
    custom: number
  }
}

export default function SubscriptionAnalyticsPage() {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore();
  const requiresBusinessContext = isPortalOwner || isBusinessOwner;
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true;
  
  // Fetch subscription analytics
  const { data: analytics, isLoading, error } = useQuery({
    queryKey: ['subscription-analytics', selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get('/subscriptions/analytics'),
    enabled: hasBusinessContext,
    retry: false,
  })

  const analyticsData = analytics?.data as SubscriptionAnalytics

  if (isLoading) {
    return (
      <div className="p-6">
        <div className="flex items-center justify-center h-64">
          <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
        </div>
      </div>
    )
  }

  if (error) {
    return (
      <div className="p-6">
        <div className="bg-red-50 border border-red-200 rounded-lg p-4">
          <p className="text-red-800">Failed to load subscription analytics. Please try again.</p>
        </div>
      </div>
    )
  }

  const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('en-IN', {
      style: 'currency',
      currency: 'INR',
      minimumFractionDigits: 0,
      maximumFractionDigits: 0,
    }).format(amount)
  }

  // const getTrendIcon = (current: number, previous: number) => {
  //   if (current > previous) return <ArrowUp className="w-4 h-4 text-green-600" />
  //   if (current < previous) return <ArrowDown className="w-4 h-4 text-red-600" />
  //   return <Minus className="w-4 h-4 text-gray-600" />
  // }

  // const getTrendColor = (current: number, previous: number) => {
  //   if (current > previous) return 'text-green-600'
  //   if (current < previous) return 'text-red-600'
  //   return 'text-gray-600'
  // }

  return (
    <div className="p-6 space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Subscription Analytics</h1>
          <p className="text-gray-600 mt-1">Comprehensive insights into subscription performance</p>
        </div>
        <div className="flex items-center space-x-2 text-sm text-gray-500">
          <Calendar className="w-4 h-4" />
          <span>Last updated: {formatIndianDate(new Date())}</span>
        </div>
      </div>

      {/* Key Metrics */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        {/* Total Active Subscriptions */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-gray-600">Active Subscriptions</p>
              <p className="text-2xl font-bold text-gray-900">
                {analyticsData?.total_active_subscriptions || 0}
              </p>
            </div>
            <div className="p-3 bg-blue-100 rounded-lg">
              <Activity className="w-6 h-6 text-blue-600" />
            </div>
          </div>
          <div className="mt-4 flex items-center text-sm">
            <span className="text-gray-500">Paused: {analyticsData?.total_paused_subscriptions || 0}</span>
          </div>
        </div>

        {/* Total Revenue Projection */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-gray-600">Total Revenue Projection</p>
              <p className="text-2xl font-bold text-gray-900">
                {formatCurrency(analyticsData?.total_revenue_projection || 0)}
              </p>
            </div>
            <div className="p-3 bg-green-100 rounded-lg">
              <IndianRupee className="w-6 h-6 text-green-600" />
            </div>
          </div>
          <div className="mt-4 flex items-center text-sm">
            <span className="text-gray-500">Monthly: {formatCurrency(analyticsData?.monthly_revenue_projection || 0)}</span>
          </div>
        </div>

        {/* Customer Breakdown */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-gray-600">Customer Types</p>
              <p className="text-2xl font-bold text-gray-900">
                {analyticsData?.customer_breakdown?.retail_customers || 0}
              </p>
              <p className="text-sm text-gray-500">Retail Customers</p>
            </div>
            <div className="p-3 bg-purple-100 rounded-lg">
              <Users className="w-6 h-6 text-purple-600" />
            </div>
          </div>
          <div className="mt-4 flex items-center text-sm">
            <span className="text-gray-500">Wholesale: {analyticsData?.customer_breakdown?.wholesale_customers || 0}</span>
          </div>
        </div>

        {/* Popular Products */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-gray-600">Top Product</p>
              <p className="text-lg font-bold text-gray-900 truncate">
                {analyticsData?.popular_products?.[0]?.product_name || 'N/A'}
              </p>
            </div>
            <div className="p-3 bg-orange-100 rounded-lg">
              <Package className="w-6 h-6 text-orange-600" />
            </div>
          </div>
          <div className="mt-4 flex items-center text-sm">
            <span className="text-gray-500">
              {analyticsData?.popular_products?.[0]?.subscription_count || 0} subscriptions
            </span>
          </div>
        </div>
      </div>

      {/* Charts and Detailed Analytics */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Popular Products */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Popular Products</h3>
            <BarChart3 className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            {analyticsData?.popular_products?.slice(0, 5).map((product, index) => (
              <div key={index} className="flex items-center justify-between">
                <div className="flex items-center space-x-3">
                  <div className="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center">
                    <span className="text-sm font-medium text-blue-600">{index + 1}</span>
                  </div>
                  <div>
                    <p className="font-medium text-gray-900">{product.product_name}</p>
                    <p className="text-sm text-gray-500">{product.subscription_count} subscriptions</p>
                  </div>
                </div>
                <div className="text-right">
                  <p className="font-medium text-gray-900">{formatCurrency(product.revenue_projection)}</p>
                  <p className="text-sm text-gray-500">revenue</p>
                </div>
              </div>
            )) || (
              <div className="text-center py-8 text-gray-500">
                <Package className="w-12 h-12 mx-auto mb-2 text-gray-300" />
                <p>No subscription data available</p>
              </div>
            )}
          </div>
        </div>

        {/* Delivery Schedule Breakdown */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Delivery Schedules</h3>
            <PieChart className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            {analyticsData?.delivery_schedule_breakdown && Object.entries(analyticsData.delivery_schedule_breakdown).map(([schedule, count]) => (
              <div key={schedule} className="flex items-center justify-between">
                <div className="flex items-center space-x-3">
                  <div className="w-3 h-3 bg-blue-500 rounded-full"></div>
                  <span className="font-medium text-gray-900 capitalize">
                    {schedule.replace('_', ' ')}
                  </span>
                </div>
                <span className="text-sm font-medium text-gray-600">{count}</span>
              </div>
            )) || (
              <div className="text-center py-8 text-gray-500">
                <Calendar className="w-12 h-12 mx-auto mb-2 text-gray-300" />
                <p>No schedule data available</p>
              </div>
            )}
          </div>
        </div>
      </div>

      {/* Revenue Breakdown */}
      <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div className="flex items-center justify-between mb-6">
          <h3 className="text-lg font-semibold text-gray-900">Revenue Breakdown</h3>
          <TrendingUp className="w-5 h-5 text-gray-400" />
        </div>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
          <div className="space-y-4">
            <h4 className="font-medium text-gray-900">Customer Type Revenue</h4>
            <div className="space-y-3">
              <div className="flex items-center justify-between p-3 bg-green-50 rounded-lg">
                <div className="flex items-center space-x-3">
                  <div className="w-3 h-3 bg-green-500 rounded-full"></div>
                  <span className="font-medium text-gray-900">Retail Customers</span>
                </div>
                <span className="font-bold text-green-600">
                  {formatCurrency(analyticsData?.customer_breakdown?.retail_revenue || 0)}
                </span>
              </div>
              <div className="flex items-center justify-between p-3 bg-blue-50 rounded-lg">
                <div className="flex items-center space-x-3">
                  <div className="w-3 h-3 bg-blue-500 rounded-full"></div>
                  <span className="font-medium text-gray-900">Wholesale Customers</span>
                </div>
                <span className="font-bold text-blue-600">
                  {formatCurrency(analyticsData?.customer_breakdown?.wholesale_revenue || 0)}
                </span>
              </div>
            </div>
          </div>
          <div className="space-y-4">
            <h4 className="font-medium text-gray-900">Monthly Projection</h4>
            <div className="p-4 bg-gray-50 rounded-lg">
              <div className="text-center">
                <p className="text-3xl font-bold text-gray-900">
                  {formatCurrency(analyticsData?.monthly_revenue_projection || 0)}
                </p>
                <p className="text-sm text-gray-500 mt-1">Expected monthly revenue</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Subscription Trends */}
      {analyticsData?.subscription_trends && analyticsData.subscription_trends.length > 0 && (
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-6">
            <h3 className="text-lg font-semibold text-gray-900">Subscription Trends</h3>
            <BarChart3 className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            {analyticsData.subscription_trends.slice(0, 6).map((trend, index) => (
              <div key={index} className="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                <div>
                  <p className="font-medium text-gray-900">{trend.month}</p>
                  <p className="text-sm text-gray-500">{trend.active_count} active subscriptions</p>
                </div>
                <div className="text-right">
                  <p className="font-bold text-gray-900">{formatCurrency(trend.revenue)}</p>
                  <p className="text-sm text-gray-500">revenue</p>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  )
}
