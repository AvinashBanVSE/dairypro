import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { getTodayLocal } from '@/utils/dateUtils'
import { formatCurrency } from '@/utils'
import { 
  Truck, 
  Users, 
  Package, 
  ShoppingCart,
  Plus,
  Building2,
  TrendingUp
} from 'lucide-react'
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip'
import apiService from '@/services/api'
import { DashboardStats, DeliveryStats, StockAlert } from '@/types'
import { useAuthStore } from '@/store/authStore'

export default function DashboardPage() {
  const { isPortalOwner, isBusinessOwner, selectedBusinessId, selectedBranchId, currentBusiness } = useAuthStore()
  
  // Fetch dashboard stats from new API endpoint
  const { data: dashboardResponse } = useQuery({
    queryKey: ['dashboard-statistics', selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      const response = await apiService.get<any>('/dashboard/statistics')
      return response.data // Extract the data property from axios response
    },
    retry: false,
  })

  // Fetch delivery stats for today - DISABLED to prevent 404 errors
  useQuery({
    queryKey: ['delivery-stats', getTodayLocal()],
    queryFn: () => apiService.get<DeliveryStats>('/deliveries/stats/summary'),
    enabled: false, // Disable until backend API is ready
    retry: false,
  })

  // Fetch stock alerts - DISABLED to prevent 401 errors
  useQuery({
    queryKey: ['stock-alerts'],
    queryFn: () => apiService.get<StockAlert[]>('/inventory/alerts'),
    enabled: false, // Disable until backend API is ready
    retry: false,
  })

  const stats = dashboardResponse || {
    today_deliveries: { total: 0, pending: 0, delivered: 0, amount: 0 },
    inventory_alerts: { critical: 0, warning: 0, total: 0 },
    sales_today: { counter_sales: 0, amount: 0 },
    customers: { total: 0, active_subscriptions: 0, outstanding_balance: 0 }
  }

  // Regular Dashboard Component
  const RegularDashboard = ({ stats }: { stats: DashboardStats }) => (
    <>
      {/* Stats Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <StatCard
          title="Today's Deliveries"
          value={stats.today_deliveries.total}
          subtitle={`${stats.today_deliveries.pending} pending, ${stats.today_deliveries.delivered} delivered`}
          icon={Truck}
          href="/deliveries"
          iconColor="text-blue-500"
          tooltip="Click to view and manage deliveries"
        />
        
        <StatCard
          title="Counter Sales"
          value={stats.sales_today.counter_sales}
          subtitle={formatCurrency(stats.sales_today.amount)}
          icon={ShoppingCart}
          href="/pos"
          iconColor="text-green-500"
          tooltip="Click to access point of sale terminal"
        />
        
        <StatCard
          title="Stock Alerts"
          value={stats.inventory_alerts.total}
          subtitle={`${stats.inventory_alerts.critical} critical, ${stats.inventory_alerts.warning} warning`}
          icon={Package}
          href="/inventory"
          iconColor="text-red-500"
          tooltip="Click to check inventory levels and stock alerts"
        />
        
        <StatCard
          title="Active Customers"
          value={stats.customers.total}
          subtitle={`${stats.customers.active_subscriptions} subscriptions`}
          icon={Users}
          href="/customers"
          iconColor="text-purple-500"
          tooltip="Click to manage customer information and subscriptions"
        />
      </div>

      {/* Revenue and Balance Cards */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Today's Revenue */}
        <div className="card">
          <div className="card-header">
            <h3 className="text-lg font-medium">Today's Revenue</h3>
          </div>
          <div className="card-content">
            <div className="space-y-4">
              <div className="flex justify-between">
                <span className="text-gray-600">Deliveries</span>
                <span className="font-medium">{formatCurrency(stats.today_deliveries.amount)}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-600">Counter Sales</span>
                <span className="font-medium">{formatCurrency(stats.sales_today.amount)}</span>
              </div>
              <hr />
              <div className="flex justify-between text-lg font-bold">
                <span>Total</span>
                <span>{formatCurrency(Number(stats.today_deliveries.amount) + Number(stats.sales_today.amount))}</span>
              </div>
            </div>
          </div>
        </div>

        {/* Outstanding Balance */}
        <div className="card">
          <div className="card-header">
            <h3 className="text-lg font-medium">Outstanding Balance</h3>
          </div>
          <div className="card-content">
            <div className="text-center">
              <div className="text-3xl font-bold text-gray-900">
                {formatCurrency(stats.customers.outstanding_balance)}
              </div>
              <p className="text-gray-600 mt-2">Total amount pending from customers</p>
              <Link 
                to="/customers?tab=outstanding" 
                className="btn-primary btn-sm mt-4"
              >
                View Details
              </Link>
            </div>
          </div>
        </div>
      </div>

      {/* Quick Actions */}
      <div className="card">
        <div className="card-header">
          <h3 className="text-lg font-medium">Quick Actions</h3>
        </div>
        <div className="card-content">
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
            <Tooltip>
              <TooltipTrigger asChild>
                <Link
                  to="/deliveries/new"
                  className="flex flex-col items-center p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
                >
                  <Truck className="h-8 w-8 text-blue-500 mb-2" />
                  <span className="text-sm font-medium">New Delivery</span>
                </Link>
              </TooltipTrigger>
              <TooltipContent>Create a new delivery order</TooltipContent>
            </Tooltip>
            
            <Tooltip>
              <TooltipTrigger asChild>
                <Link
                  to="/customers/new"
                  className="flex flex-col items-center p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
                >
                  <Users className="h-8 w-8 text-purple-500 mb-2" />
                  <span className="text-sm font-medium">Add Customer</span>
                </Link>
              </TooltipTrigger>
              <TooltipContent>Register a new customer</TooltipContent>
            </Tooltip>
            
            <Tooltip>
              <TooltipTrigger asChild>
                <Link
                  to="/pos"
                  className="flex flex-col items-center p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
                >
                  <ShoppingCart className="h-8 w-8 text-green-500 mb-2" />
                  <span className="text-sm font-medium">POS Sale</span>
                </Link>
              </TooltipTrigger>
              <TooltipContent>Process a counter sale transaction</TooltipContent>
            </Tooltip>
            
            <Tooltip>
              <TooltipTrigger asChild>
                <Link
                  to="/inventory/add-stock"
                  className="flex flex-col items-center p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
                >
                  <Plus className="h-8 w-8 text-orange-500 mb-2" />
                  <span className="text-sm font-medium">Add Stock</span>
                </Link>
              </TooltipTrigger>
              <TooltipContent>Add inventory stock</TooltipContent>
            </Tooltip>
          </div>
        </div>
      </div>
    </>
  )

  const StatCard = ({ 
    title, 
    value, 
    subtitle, 
    icon: Icon, 
    href,
    iconColor = 'text-blue-500',
    tooltip = ''
  }: {
    title: string
    value: string | number
    subtitle: string
    icon: any
    href: string
    iconColor?: string
    tooltip?: string
  }) => (
    <Tooltip>
      <TooltipTrigger asChild>
        <Link to={href} className="card hover:shadow-md transition-shadow">
          <div className="card-content p-6">
            <div className="flex items-center">
              <Icon className={`h-8 w-8 ${iconColor}`} />
              <div className="ml-4 flex-1">
                <p className="text-sm font-medium text-gray-600">{title}</p>
                <p className="text-2xl font-bold text-gray-900">{value}</p>
                <p className="text-sm text-gray-500">{subtitle}</p>
              </div>
            </div>
          </div>
        </Link>
      </TooltipTrigger>
      {tooltip && <TooltipContent>{tooltip}</TooltipContent>}
    </Tooltip>
  )

  // Render Portal Owner Dashboard
  if (isPortalOwner) {
    return (
      <div className="space-y-6">
        {/* Header */}
        <div className="flex justify-between items-start">
          <div>
            <h1 className="text-3xl font-bold text-gray-900">Platform Dashboard</h1>
            <p className="mt-2 text-gray-600">Portal Owner - Platform Overview</p>
          </div>
          <Link to="/portal" className="btn-primary">
            <Building2 className="w-4 h-4 mr-2" />
            Go to Portal
          </Link>
        </div>
        
        {/* Portal Quick Stats */}
        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div className="card">
            <div className="card-content p-6">
              <div className="flex items-center">
                <Building2 className="h-8 w-8 text-blue-500" />
                <div className="ml-4">
                  <p className="text-sm font-medium text-gray-600">Platform Access</p>
                  <p className="text-2xl font-bold text-gray-900">Portal Owner</p>
                  <p className="text-sm text-gray-500">Manage all businesses</p>
                </div>
              </div>
            </div>
          </div>
          
          <div className="card">
            <div className="card-content p-6">
              <div className="flex items-center">
                <TrendingUp className="h-8 w-8 text-green-500" />
                <div className="ml-4">
                  <p className="text-sm font-medium text-gray-600">Current Business</p>
                  <p className="text-lg font-bold text-gray-900">{currentBusiness?.business_name || 'None Selected'}</p>
                  <p className="text-sm text-gray-500">{currentBusiness?.business_code || 'Select via Portal'}</p>
                </div>
              </div>
            </div>
          </div>
          
          <div className="card">
            <div className="card-content p-6">
              <div className="flex items-center">
                <Users className="h-8 w-8 text-purple-500" />
                <div className="ml-4">
                  <p className="text-sm font-medium text-gray-600">Quick Actions</p>
                  <p className="text-lg font-bold text-gray-900">Portal Management</p>
                  <p className="text-sm text-gray-500">Business & user admin</p>
                </div>
              </div>
            </div>
          </div>
        </div>
        
        {/* Portal Actions */}
        <div className="card">
          <div className="card-header">
            <h3 className="text-lg font-medium">Portal Owner Actions</h3>
          </div>
          <div className="card-content">
            <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
              <Tooltip>
                <TooltipTrigger asChild>
                  <Link
                    to="/portal"
                    className="flex flex-col items-center p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
                  >
                    <Building2 className="h-8 w-8 text-blue-500 mb-2" />
                    <span className="text-sm font-medium">Portal Dashboard</span>
                  </Link>
                </TooltipTrigger>
                <TooltipContent>Access portal management dashboard</TooltipContent>
              </Tooltip>
              
              <Tooltip>
                <TooltipTrigger asChild>
                  <Link
                    to="/portal/businesses/create"
                    className="flex flex-col items-center p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
                  >
                    <Plus className="h-8 w-8 text-green-500 mb-2" />
                    <span className="text-sm font-medium">Create Business</span>
                  </Link>
                </TooltipTrigger>
                <TooltipContent>Register a new business</TooltipContent>
              </Tooltip>
              
              <Tooltip>
                <TooltipTrigger asChild>
                  <Link
                    to="/users"
                    className="flex flex-col items-center p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
                  >
                    <Users className="h-8 w-8 text-purple-500 mb-2" />
                    <span className="text-sm font-medium">Manage Users</span>
                  </Link>
                </TooltipTrigger>
                <TooltipContent>Manage system users and permissions</TooltipContent>
              </Tooltip>
              
              <Tooltip>
                <TooltipTrigger asChild>
                  <Link
                    to="/branches"
                    className="flex flex-col items-center p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
                  >
                    <Package className="h-8 w-8 text-orange-500 mb-2" />
                    <span className="text-sm font-medium">Manage Branches</span>
                  </Link>
                </TooltipTrigger>
                <TooltipContent>Manage business branches</TooltipContent>
              </Tooltip>
            </div>
          </div>
        </div>
        
        {/* Regular dashboard content if current business is selected */}
        {currentBusiness && (
          <div className="pt-6 border-t border-gray-200">
            <h2 className="text-xl font-semibold text-gray-900 mb-4">Current Business Overview - {currentBusiness.business_name}</h2>
            <RegularDashboard stats={stats} />
          </div>
        )}
      </div>
    )
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div>
        <h1 className="text-3xl font-bold text-gray-900">Dashboard</h1>
        <p className="mt-2 text-gray-600">
          {isBusinessOwner ? `Business Owner - ${currentBusiness?.business_name || 'Business Dashboard'}` : "Welcome back! Here's what's happening today."}
        </p>
      </div>

      <RegularDashboard stats={stats} />
    </div>
  )
}
