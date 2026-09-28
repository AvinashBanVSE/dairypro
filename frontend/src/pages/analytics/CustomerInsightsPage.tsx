import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { 
  Users, 
  TrendingUp, 
  MapPin,
  ShoppingBag,
  ArrowUp,
  ArrowDown,
  Minus,
  Loader2,
  UserCheck,
  Clock
} from 'lucide-react'
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  Legend,
  PieChart,
  Pie,
  Cell,
  LineChart,
  Line,
  ResponsiveContainer
} from 'recharts'
import apiService from '@/services/api'
import { useAuthStore } from '@/store/authStore'
import { getTodayLocal, getFirstDayOfMonthLocal } from '@/utils/dateUtils'

interface CustomerInsights {
  customer_segments: Array<{
    segment: string
    count: number
    revenue: number
    growth_rate: number
  }>
  geographic_distribution: Array<{
    area: string
    customer_count: number
    subscription_count: number
  }>
  customer_lifecycle: Array<{
    stage: string
    count: number
    percentage: number
  }>
  subscription_patterns: Array<{
    pattern: string
    count: number
    average_value: number
  }>
  customer_retention: {
    new_customers: number
    returning_customers: number
    churned_customers: number
    retention_rate: number
  }
  monthly_customer_trends: Array<{
    month: string
    new_customers: number
    active_customers: number
    churned_customers: number
  }>
}

export default function CustomerInsightsPage() {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore()
  const requiresBusinessContext = isPortalOwner || isBusinessOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true
  
  const [dateRange, setDateRange] = useState({
    from: getFirstDayOfMonthLocal(),
    to: getTodayLocal()
  })

  // Fetch customer insights data using existing stats endpoint
  const { data: insightsData, isLoading, error } = useQuery({
    queryKey: ['customer-insights', dateRange, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getReportStats({
      date_from: dateRange.from,
      date_to: dateRange.to
    }),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Transform stats data to match expected CustomerInsights structure
  const statsData = (insightsData as any)?.data
  const data = {
    customer_segments: [],
    geographic_distribution: [],
    customer_lifecycle: [],
    subscription_patterns: [],
    customer_retention: {
      new_customers: statsData?.customers?.new_this_month || 0,
      returning_customers: statsData?.customers?.active || 0,
      churned_customers: 0,
      retention_rate: statsData?.customers?.active && statsData?.customers?.total 
        ? ((statsData.customers.active / statsData.customers.total) * 100) 
        : 0
    },
    monthly_customer_trends: []
  } as CustomerInsights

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
          <p className="text-red-800">Failed to load customer insights data. Please try again.</p>
        </div>
      </div>
    )
  }

  return (
    <div className="p-6 space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Customer Insights & Analytics</h1>
          <p className="text-gray-600">Analyze customer behavior, segments, and business patterns</p>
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

      {/* Customer Segments */}
      <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div className="flex items-center justify-between mb-6">
          <h2 className="text-lg font-semibold text-gray-900">Customer Segments</h2>
          <Users className="w-5 h-5 text-gray-400" />
        </div>
        
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {data?.customer_segments?.map((segment, index) => (
            <div key={index} className="p-4 bg-gray-50 rounded-lg">
              <div className="flex items-center justify-between mb-2">
                <h3 className="font-medium text-gray-900">{segment.segment}</h3>
                <div className="flex items-center space-x-2">
                  {getTrendIcon(segment.growth_rate)}
                  <span className={`text-sm font-medium ${getTrendColor(segment.growth_rate)}`}>
                    {segment.growth_rate > 0 ? '+' : ''}{segment.growth_rate.toFixed(1)}%
                  </span>
                </div>
              </div>
              <div className="space-y-1">
                <div className="flex justify-between">
                  <span className="text-sm text-gray-600">Customers</span>
                  <span className="font-medium">{segment.count}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-sm text-gray-600">Revenue</span>
                  <span className="font-medium">{formatCurrency(segment.revenue)}</span>
                </div>
              </div>
            </div>
          )) || (
            <div className="col-span-full text-center py-8 text-gray-500">
              <Users className="w-12 h-12 mx-auto mb-2 text-gray-300" />
              <p>No customer segment data available</p>
            </div>
          )}
        </div>
      </div>

      {/* Charts */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Geographic Distribution */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Geographic Distribution</h3>
          <ResponsiveContainer width="100%" height={300}>
            <BarChart data={data?.geographic_distribution || []}>
              <CartesianGrid strokeDasharray="3 3" />
              <XAxis dataKey="area" />
              <YAxis />
              <Tooltip />
              <Legend />
              <Bar dataKey="customer_count" fill="#3B82F6" name="Customers" />
              <Bar dataKey="subscription_count" fill="#10B981" name="Subscriptions" />
            </BarChart>
          </ResponsiveContainer>
        </div>

        {/* Customer Lifecycle */}
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Customer Lifecycle</h3>
          <ResponsiveContainer width="100%" height={300}>
            <PieChart>
              <Pie
                data={data?.customer_lifecycle || []}
                cx="50%"
                cy="50%"
                labelLine={false}
                label={({ stage, percentage }) => `${stage}: ${percentage}%`}
                outerRadius={80}
                fill="#8884d8"
                dataKey="count"
              >
                {(data?.customer_lifecycle || []).map((_, index) => (
                  <Cell key={`cell-${index}`} fill={COLORS[index % COLORS.length]} />
                ))}
              </Pie>
              <Tooltip />
              <Legend />
            </PieChart>
          </ResponsiveContainer>
        </div>
      </div>

      {/* Monthly Trends */}
      <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <h3 className="text-lg font-semibold text-gray-900 mb-4">Monthly Customer Trends</h3>
        <ResponsiveContainer width="100%" height={400}>
          <LineChart data={data?.monthly_customer_trends || []}>
            <CartesianGrid strokeDasharray="3 3" />
            <XAxis dataKey="month" />
            <YAxis />
            <Tooltip />
            <Legend />
            <Line type="monotone" dataKey="new_customers" stroke="#3B82F6" name="New Customers" />
            <Line type="monotone" dataKey="active_customers" stroke="#10B981" name="Active Customers" />
            <Line type="monotone" dataKey="churned_customers" stroke="#EF4444" name="Churned Customers" />
          </LineChart>
        </ResponsiveContainer>
      </div>

      {/* Performance Metrics */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Customer Retention</h3>
            <UserCheck className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            <div className="flex justify-between items-center">
              <span className="text-gray-600">New Customers</span>
              <span className="font-medium">{data?.customer_retention?.new_customers || 0}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Returning</span>
              <span className="font-medium">{data?.customer_retention?.returning_customers || 0}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Churned</span>
              <span className="font-medium">{data?.customer_retention?.churned_customers || 0}</span>
            </div>
            <div className="flex justify-between items-center border-t pt-3">
              <span className="text-gray-600 font-medium">Retention Rate</span>
              <span className="font-bold text-green-600">
                {(data?.customer_retention?.retention_rate || 0).toFixed(1)}%
              </span>
            </div>
          </div>
        </div>

        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Subscription Patterns</h3>
            <ShoppingBag className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            {data?.subscription_patterns?.slice(0, 3).map((pattern, index) => (
              <div key={index} className="flex justify-between items-center">
                <span className="text-gray-600 text-sm">{pattern.pattern}</span>
                <div className="text-right">
                  <div className="font-medium">{pattern.count}</div>
                  <div className="text-xs text-gray-500">{formatCurrency(pattern.average_value)} avg</div>
                </div>
              </div>
            )) || (
              <div className="text-center py-4 text-gray-500">
                <Clock className="w-8 h-8 mx-auto mb-2 text-gray-300" />
                <p className="text-sm">No pattern data</p>
              </div>
            )}
          </div>
        </div>

        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Quick Stats</h3>
            <TrendingUp className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Total Segments</span>
              <span className="font-medium">{data?.customer_segments?.length || 0}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Total Customers</span>
              <span className="font-medium">
                {data?.customer_segments?.reduce((sum, segment) => sum + segment.count, 0) || 0}
              </span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Total Revenue</span>
              <span className="font-medium">
                {formatCurrency(data?.customer_segments?.reduce((sum, segment) => sum + segment.revenue, 0) || 0)}
              </span>
            </div>
          </div>
        </div>

        <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Geographic Coverage</h3>
            <MapPin className="w-5 h-5 text-gray-400" />
          </div>
          <div className="space-y-3">
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Areas Covered</span>
              <span className="font-medium">{data?.geographic_distribution?.length || 0}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Top Area</span>
              <span className="font-medium text-sm">
                {data?.geographic_distribution?.[0]?.area || 'N/A'}
              </span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Customers in Top Area</span>
              <span className="font-medium">
                {data?.geographic_distribution?.[0]?.customer_count || 0}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
