import { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { 
  Plus, 
  Calendar, 
  Trash2, 
  Search, 
  Eye, 
  CheckCircle, 
  Clock,
  Package,
  TrendingUp,
  Filter,
  Loader2,
  AlertTriangle,
  TrendingDown,
  IndianRupee,
  ShoppingBag,
  Users,
  X,
  BarChart3,
  Pause,
  Play,
  Edit,
  RefreshCw
} from 'lucide-react'
import apiService from '@/services/api'
import { Subscription, PaginatedResponse } from '@/types'
import { formatIndianDate } from '@/lib/dateUtils'

// import { formatQuantity } from '@/utils/formatQuantity' // Removed - using direct display
import toast from 'react-hot-toast'
import SubscriptionFormDialog from './SubscriptionFormDialog'
import PauseSubscriptionDialog from './PauseSubscriptionDialog'
import SubscriptionHistoryDialog from './SubscriptionHistoryDialog'
import SubscriptionDetailsDialog from './SubscriptionDetailsDialog'
import PortalSubscriptionSummary from './PortalSubscriptionSummary'
import { Link } from 'react-router-dom'
import { useAuthStore } from '@/store/authStore'


export default function SubscriptionsPage() {
  const queryClient = useQueryClient()
  const { selectedBusinessId, selectedBranchId, isBusinessOwner, canActInBranch } = useAuthStore()
  const [page, setPage] = useState(1)
  const [searchTerm, setSearchTerm] = useState('')
  const [filterCustomerId] = useState<string>('')
  const [showFormDialog, setShowFormDialog] = useState(false)
  const [showPauseDialog, setShowPauseDialog] = useState(false)
  const [editingSubscription, setEditingSubscription] = useState<Subscription | undefined>(undefined)
  const [pausingSubscription, setPausingSubscription] = useState<Subscription | null>(null)
  const [deleteConfirm, setDeleteConfirm] = useState<string | null>(null)
  const [preSelectedCustomer, setPreSelectedCustomer] = useState<any>(null)
  const [showQuickAdd, setShowQuickAdd] = useState(false)
  const [showHistoryDialog, setShowHistoryDialog] = useState(false)
  const [historySubscription, setHistorySubscription] = useState<Subscription | null>(null)
  const [showDetailsDialog, setShowDetailsDialog] = useState(false)
  const [detailsSubscription, setDetailsSubscription] = useState<Subscription | null>(null)
  
  // Dashboard filters
  const [filters, setFilters] = useState<{
    status?: string;
    delivery_slot?: string;
    billing_type?: string;
    price_type?: string;
  }>({})
  const [showFilters, setShowFilters] = useState(false)

  // Only business owners need business context - portal owners can view all subscriptions
  const requiresBusinessContext = isBusinessOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true

  // Fetch subscriptions - Include business/branch context in query key
  const { data, isLoading } = useQuery({
    queryKey: ['subscriptions', page, filterCustomerId, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getSubscriptions({ 
      page,
      customer_id: filterCustomerId || undefined
    }),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Fetch all subscriptions for count calculation - Include context in query key
  const { data: allSubscriptionsData } = useQuery({
    queryKey: ['subscriptions-all', selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getAllSubscriptions(),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Check if we should show summary cards instead of subscription list
  // Show summary when:
  // - MODE 1: Portal owner with NO business selected (portal mode)
  // - MODE 2: Portal owner with business selected but NO branch selected (business mode)
  // Only show subscription list when BOTH business AND branch are selected (MODE 3: branch mode)
  const shouldShowSummary = useAuthStore((state) => 
    (state.isPortalOwner || state.isBusinessOwner) && !state.selectedBranchId
  )
  
  // If should show summary (MODE 1 or MODE 2), render the portal summary component (after all hooks)
  // This avoids React hooks violations

  const subscriptions = (data?.data as PaginatedResponse<Subscription>)?.data || []
  const pagination = data?.data as PaginatedResponse<Subscription>
  // Handle non-paginated response from /subscriptions/all endpoint
  const allSubscriptions = Array.isArray(allSubscriptionsData?.data) 
    ? allSubscriptionsData.data 
    : (allSubscriptionsData?.data as PaginatedResponse<Subscription>)?.data || []

  // Group subscriptions by customer
  const groupedSubscriptions = subscriptions.reduce((acc, subscription) => {
    const customerId = subscription.customer_id
    if (!acc[customerId]) {
      acc[customerId] = {
        customer: subscription.customer,
        subscriptions: []
      }
    }
    acc[customerId].subscriptions.push(subscription)
    return acc
  }, {} as Record<string, { customer: any; subscriptions: Subscription[] }>)

  // Filter out groups with missing customer data (safety check)
  const customerGroups = Object.values(groupedSubscriptions).filter(group => group.customer)

  // Calculate dashboard stats using all subscriptions
  const totalSubscriptions = allSubscriptions.length
  const activeSubscriptions = allSubscriptions.filter(s => s.is_active && !s.is_paused).length
  const pausedSubscriptions = allSubscriptions.filter(s => s.is_active && s.is_paused).length
  const expiredSubscriptions = allSubscriptions.filter(s => s.end_date && new Date(s.end_date) < new Date()).length
  
  // Delivery slot stats
  const morningSubscriptions = allSubscriptions.filter(s => s.delivery_slot === 'morning').length
  const eveningSubscriptions = allSubscriptions.filter(s => s.delivery_slot === 'evening').length
  
  // Billing type stats
  const prepaidSubscriptions = allSubscriptions.filter(s => s.billing_type === 'prepaid').length
  const postpaidSubscriptions = allSubscriptions.filter(s => s.billing_type === 'postpaid').length
  
  // Price type stats
  const retailSubscriptions = allSubscriptions.filter(s => s.price_type === 'retail').length
  const wholesaleSubscriptions = allSubscriptions.filter(s => s.price_type === 'wholesale').length
  
  // Delete mutation
  const deleteMutation = useMutation({
    mutationFn: (id: string) => apiService.deleteSubscription(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
      queryClient.invalidateQueries({ queryKey: ['subscriptions-all'] })
      queryClient.invalidateQueries({ queryKey: ['customers'] })
      setDeleteConfirm(null)
      toast.success('Subscription cancelled successfully')
    },
  })

  // Resume mutation
  const resumeMutation = useMutation({
    mutationFn: (id: string) => apiService.resumeSubscription(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
      queryClient.invalidateQueries({ queryKey: ['subscriptions-all'] })
      queryClient.invalidateQueries({ queryKey: ['customers'] })
      toast.success('Subscription resumed successfully')
    },
    onError: (error: any) => {
      const errorData = error.response?.data
      if (errorData?.code === 'CUSTOMER_INACTIVE') {
        toast.error(`Cannot resume subscription. Customer "${errorData.details?.customer_name}" is deactivated. Please reactivate the customer first.`)
      } else {
        toast.error('Failed to resume subscription')
      }
    }
  })

  const handleEdit = (subscription: Subscription) => {
    setEditingSubscription(subscription)
    setShowFormDialog(true)
  }

  const handlePause = (subscription: Subscription) => {
    setPausingSubscription(subscription)
    setShowPauseDialog(true)
  }

  const handleResume = (subscription: Subscription) => {
    resumeMutation.mutate(subscription.id)
  }

  const handleDelete = (id: string) => {
    deleteMutation.mutate(id)
  }

  const handleShowHistory = (subscription: Subscription) => {
    setHistorySubscription(subscription)
    setShowHistoryDialog(true)
  }

  const handleShowDetails = (subscription: Subscription) => {
    setDetailsSubscription(subscription)
    setShowDetailsDialog(true)
  }

  const getScheduleTypeText = (scheduleType: string) => {
    const scheduleLabels: Record<string, string> = {
      daily: 'Daily',
      alternate: 'Alternate Days',
      interval: 'Interval',
      weekly_once: 'Weekly Once',
      weekly_twice: 'Weekly Twice',
      weekly_thrice: 'Weekly Thrice',
      custom: 'Custom'
    }
    return scheduleLabels[scheduleType] || scheduleType
  }

  // Format quantity display with both package count and total content
  const formatQuantityDisplay = (subscription: Subscription) => {
    const packageQty = subscription.package_quantity
    const totalContent = subscription.total_content_quantity
    const unitShort = subscription.content_unit_short
    const contentPerPackage = subscription.product_variant?.content_quantity

    if (!totalContent || !unitShort || !contentPerPackage) {
      return `${packageQty} ${packageQty === 1 ? 'package' : 'packages'}`
    }

    // Format the total content nicely
    const formattedTotal = totalContent % 1 === 0 
      ? totalContent.toFixed(0) 
      : totalContent.toFixed(1)
    
    const formattedPerPackage = contentPerPackage % 1 === 0
      ? contentPerPackage.toFixed(0)
      : contentPerPackage.toFixed(1)

    return {
      packages: packageQty,
      perPackage: `${formattedPerPackage}${unitShort}`,
      total: `${formattedTotal}${unitShort}`,
      unit: unitShort
    }
  }

  const filteredCustomerGroups = customerGroups.filter(group => {
    // Search filter
    if (searchTerm) {
      const search = searchTerm.toLowerCase()
      const matchesSearch = (
        group.customer?.name.toLowerCase().includes(search) ||
        group.customer?.phone.includes(search) ||
        group.subscriptions.some(sub => 
          sub.product_variant?.name.toLowerCase().includes(search) ||
          sub.delivery_schedule_type.toLowerCase().includes(search) ||
          getScheduleTypeText(sub.delivery_schedule_type).toLowerCase().includes(search) ||
          sub.billing_type.toLowerCase().includes(search) ||
          sub.price_type.toLowerCase().includes(search) ||
          sub.delivery_slot.toLowerCase().includes(search)
        )
      )
      if (!matchesSearch) return false
    }

    // Status filter
    if (filters.status) {
      const hasMatchingStatus = group.subscriptions.some(sub => {
        if (filters.status === 'active') return sub.is_active && !sub.is_paused
        if (filters.status === 'paused') return sub.is_active && sub.is_paused
        if (filters.status === 'expired') return sub.end_date && new Date(sub.end_date) < new Date()
        return true
      })
      if (!hasMatchingStatus) return false
    }

    // Delivery slot filter
    if (filters.delivery_slot) {
      const hasMatchingSlot = group.subscriptions.some(sub => sub.delivery_slot === filters.delivery_slot)
      if (!hasMatchingSlot) return false
    }

    // Billing type filter
    if (filters.billing_type) {
      const hasMatchingBilling = group.subscriptions.some(sub => sub.billing_type === filters.billing_type)
      if (!hasMatchingBilling) return false
    }

    // Price type filter
    if (filters.price_type) {
      const hasMatchingPrice = group.subscriptions.some(sub => sub.price_type === filters.price_type)
      if (!hasMatchingPrice) return false
    }

    return true
  })

  const getStatusBadge = (subscription: Subscription) => {
    // Check if subscription is expired
    if (subscription.end_date && new Date(subscription.end_date) < new Date()) {
      return <span className="px-2 py-1 text-xs font-medium rounded-full bg-red-100 text-red-700">Expired</span>
    }
    if (subscription.is_paused) {
      return <span className="px-2 py-1 text-xs font-medium rounded-full bg-yellow-100 text-yellow-700">Paused</span>
    }
    return <span className="px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-700">Active</span>
  }

  const resetFilters = () => {
    setFilters({})
    setSearchTerm('')
    setPage(1)
  }

  // Render portal summary if should show summary (MODE 1 or MODE 2) (after all hooks)
  // Backend wraps response in data.data, so check data.data.mode
  if (shouldShowSummary && (data as any)?.data?.mode === 'portal_summary') {
    return <PortalSubscriptionSummary data={(data as any)?.data} />
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
            <Package className="h-8 w-8 text-blue-600" />
            Subscription Management
          </h1>
          <p className="mt-2 text-gray-600">Manage customer subscription plans and delivery schedules</p>
        </div>
        <div className="flex gap-3">
          <button
            onClick={() => setShowFilters(!showFilters)}
            className={`btn-md flex items-center gap-2 ${
              showFilters 
                ? 'bg-blue-600 hover:bg-blue-700 text-white' 
                : 'bg-gray-100 hover:bg-gray-200 text-gray-700'
            }`}
          >
            <Filter className="h-5 w-5" />
            {showFilters ? 'Hide Filters' : 'Show Filters'}
          </button>
          {canActInBranch() && (
          <button
            onClick={() => {
              setEditingSubscription(undefined)
              setShowFormDialog(true)
            }}
            className="btn-primary btn-lg flex items-center gap-2"
          >
            <Plus className="h-5 w-5" />
            New Subscription
          </button>
          )}
        </div>
      </div>

      {/* Dashboard Stats */}
      <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4">
        {/* Total Subscriptions */}
        <div className="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl p-4 border border-blue-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-blue-600">Total</p>
              <p className="text-2xl font-bold text-blue-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : totalSubscriptions}
              </p>
            </div>
            <Package className="h-8 w-8 text-blue-600 opacity-50" />
          </div>
        </div>

        {/* Active Subscriptions */}
        <div className="bg-gradient-to-br from-green-50 to-green-100 rounded-xl p-4 border border-green-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-green-600">Active</p>
              <p className="text-2xl font-bold text-green-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : activeSubscriptions}
              </p>
            </div>
            <CheckCircle className="h-8 w-8 text-green-600 opacity-50" />
          </div>
        </div>

        {/* Paused Subscriptions */}
        <div className="bg-gradient-to-br from-yellow-50 to-yellow-100 rounded-xl p-4 border border-yellow-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-yellow-600">Paused</p>
              <p className="text-2xl font-bold text-yellow-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : pausedSubscriptions}
              </p>
            </div>
            <Clock className="h-8 w-8 text-yellow-600 opacity-50" />
          </div>
        </div>


        {/* Expired Subscriptions */}
        <div className="bg-gradient-to-br from-red-50 to-red-100 rounded-xl p-4 border border-red-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-red-600">Expired</p>
              <p className="text-2xl font-bold text-red-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : expiredSubscriptions}
              </p>
            </div>
            <AlertTriangle className="h-8 w-8 text-red-600 opacity-50" />
          </div>
        </div>

        {/* Morning Deliveries */}
        <div className="bg-gradient-to-br from-orange-50 to-orange-100 rounded-xl p-4 border border-orange-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-orange-600">Morning</p>
              <p className="text-2xl font-bold text-orange-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : morningSubscriptions}
              </p>
            </div>
            <TrendingUp className="h-8 w-8 text-orange-600 opacity-50" />
          </div>
        </div>

        {/* Evening Deliveries */}
        <div className="bg-gradient-to-br from-purple-50 to-purple-100 rounded-xl p-4 border border-purple-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-purple-600">Evening</p>
              <p className="text-2xl font-bold text-purple-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : eveningSubscriptions}
              </p>
            </div>
            <TrendingDown className="h-8 w-8 text-purple-600 opacity-50" />
          </div>
        </div>
      </div>

      {/* Additional Stats Row */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        {/* Billing Type Stats */}
        <div className="bg-gradient-to-br from-indigo-50 to-indigo-100 rounded-xl p-4 border border-indigo-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-indigo-600">Prepaid</p>
              <p className="text-2xl font-bold text-indigo-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : prepaidSubscriptions}
              </p>
            </div>
            <IndianRupee className="h-8 w-8 text-indigo-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-teal-50 to-teal-100 rounded-xl p-4 border border-teal-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-teal-600">Postpaid</p>
              <p className="text-2xl font-bold text-teal-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : postpaidSubscriptions}
              </p>
            </div>
            <ShoppingBag className="h-8 w-8 text-teal-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-pink-50 to-pink-100 rounded-xl p-4 border border-pink-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-pink-600">Retail</p>
              <p className="text-2xl font-bold text-pink-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : retailSubscriptions}
              </p>
            </div>
            <Users className="h-8 w-8 text-pink-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-cyan-50 to-cyan-100 rounded-xl p-4 border border-cyan-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-cyan-600">Wholesale</p>
              <p className="text-2xl font-bold text-cyan-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : wholesaleSubscriptions}
              </p>
            </div>
            <Package className="h-8 w-8 text-cyan-600 opacity-50" />
          </div>
        </div>
      </div>

      {/* Search and Filters */}
      <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div className="md:col-span-2 relative">
            <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-5 w-5 text-gray-400" />
            <input
              type="text"
              placeholder="Search by customer, product, or schedule..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className="input pl-10 pr-10"
            />
            {searchTerm && (
              <button
                onClick={() => setSearchTerm('')}
                className="absolute right-3 top-1/2 transform -translate-y-1/2 h-5 w-5 text-gray-400 hover:text-gray-600 transition-colors"
                title="Clear search"
              >
                <X className="h-4 w-4" />
              </button>
            )}
          </div>

          <select
            value={filters.status || ''}
            onChange={(e) => setFilters({ ...filters, status: e.target.value || undefined })}
            className="input"
          >
            <option value="">All Status</option>
            <option value="active">Active</option>
            <option value="paused">Paused</option>
            <option value="expired">Expired</option>
          </select>

          <select
            value={filters.delivery_slot || ''}
            onChange={(e) => setFilters({ ...filters, delivery_slot: e.target.value || undefined })}
            className="input"
          >
            <option value="">All Slots</option>
            <option value="morning">Morning</option>
            <option value="evening">Evening</option>
          </select>
        </div>

        {/* Advanced Filters */}
        {showFilters && (
          <div className="mt-4 pt-4 border-t border-gray-200">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <select
                value={filters.billing_type || ''}
                onChange={(e) => setFilters({ ...filters, billing_type: e.target.value || undefined })}
                className="input"
              >
                <option value="">All Billing Types</option>
                <option value="prepaid">Prepaid</option>
                <option value="postpaid">Postpaid</option>
              </select>

              <select
                value={filters.price_type || ''}
                onChange={(e) => setFilters({ ...filters, price_type: e.target.value || undefined })}
                className="input"
              >
                <option value="">All Price Types</option>
                <option value="retail">Retail</option>
                <option value="wholesale">Wholesale</option>
              </select>

              <div className="flex gap-2">
                <button
                  onClick={resetFilters}
                  className="btn-secondary btn-sm flex items-center gap-2"
                >
                  <RefreshCw className="h-4 w-4" />
                  Reset
                </button>
                <Link
                  to="/subscriptions/analytics"
                  className="btn-sm bg-green-600 hover:bg-green-700 text-white flex items-center gap-2"
                >
                  <BarChart3 className="h-4 w-4" />
                  Analytics
                </Link>
              </div>
            </div>
          </div>
        )}

        {(searchTerm || Object.values(filters).some(f => f)) && (
          <div className="mt-4 flex items-center gap-2">
            <span className="text-sm text-gray-600">Active filters:</span>
            {searchTerm && (
              <span className="px-2 py-1 bg-blue-100 text-blue-800 text-xs rounded-full">
                Search: "{searchTerm}"
              </span>
            )}
            {Object.entries(filters).map(([key, value]) => 
              value && (
                <span key={key} className="px-2 py-1 bg-gray-100 text-gray-800 text-xs rounded-full">
                  {key}: {value}
                </span>
              )
            )}
          </div>
        )}
      </div>

      {/* Subscriptions List */}
      <div className="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
        {isLoading ? (
          <div className="p-12 text-center">
            <Loader2 className="h-12 w-12 animate-spin text-blue-600 mx-auto mb-4" />
            <p className="text-gray-600">Loading subscriptions...</p>
          </div>
        ) : filteredCustomerGroups.length === 0 ? (
          <div className="p-12 text-center">
            <Package className="h-16 w-16 text-gray-300 mx-auto mb-4" />
            <h3 className="text-lg font-medium text-gray-900 mb-2">
              {searchTerm || Object.values(filters).some(f => f) ? 'No subscriptions found' : 'No subscriptions found'}
            </h3>
            <p className="text-gray-600 mb-6">
              {searchTerm || Object.values(filters).some(f => f) 
                ? 'Try adjusting your search or filters' 
                : 'Get started by creating your first subscription'
              }
            </p>
            {!searchTerm && !Object.values(filters).some(f => f) && (
              <button
                onClick={() => {
                  setEditingSubscription(undefined)
                  setShowFormDialog(true)
                }}
                className="btn-primary btn-md inline-flex items-center gap-2"
              >
                <Plus className="h-4 w-4" />
                Create Subscription
              </button>
            )}
          </div>
        ) : (
          <div className="space-y-6">
            {filteredCustomerGroups.map((group) => (
              <div
                key={group.customer.id}
                className="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden"
              >
                {/* Customer Header */}
                <div className="bg-gray-50 px-6 py-4 border-b border-gray-200">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-3">
                      <div className="h-10 w-10 rounded-full bg-blue-100 flex items-center justify-center">
                        <Users className="h-5 w-5 text-blue-600" />
                      </div>
                      <div>
                        <h3 className="text-xl font-semibold text-gray-900">
                          {group.customer.name}
                        </h3>
                        <div className="flex items-center gap-4 text-sm text-gray-500">
                          <span>{group.customer.phone}</span>
                          <span>•</span>
                          <span>{group.subscriptions.length} subscription{group.subscriptions.length !== 1 ? 's' : ''}</span>
                        </div>
                      </div>
                    </div>
                    
                    <div className="flex items-center gap-2">
                      <button
                        onClick={() => {
                          setEditingSubscription(undefined)
                          setPreSelectedCustomer(group.customer)
                          setShowQuickAdd(true)
                          setShowFormDialog(true)
                        }}
                        className="btn-sm bg-blue-600 hover:bg-blue-700 text-white flex items-center gap-2"
                      >
                        <Plus className="w-4 h-4" />
                        Add Product
                      </button>
                    </div>
                  </div>
                </div>
                
                {/* Subscriptions List */}
                <div className="divide-y divide-gray-200">
                  {group.subscriptions.map((subscription) => (
                    <div key={subscription.id} className="p-6">
                      <div className="flex items-start justify-between">
                        <div className="flex-1">
                          <div className="flex items-center gap-3 mb-3">
                            <div>
                              <h4 className="text-lg font-medium text-gray-900">
                                {subscription.product_variant?.name}
                              </h4>
                              {subscription.product_variant?.content_quantity && (
                                <p className="text-xs text-gray-500 mt-0.5">
                                  {subscription.product_variant.content_quantity}
                                  {subscription.content_unit_short || 'units'} per package
                                </p>
                              )}
                            </div>
                            {getStatusBadge(subscription)}
                          </div>
                          
                          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                            <div>
                              <p className="text-sm text-gray-500">Quantity per Delivery</p>
                              {(() => {
                                const qtyDisplay = formatQuantityDisplay(subscription)
                                if (typeof qtyDisplay === 'string') {
                                  return <p className="font-medium text-gray-900">{qtyDisplay}</p>
                                }
                                return (
                                  <div className="font-medium text-gray-900">
                                    <div className="flex items-baseline gap-1.5">
                                      <span className="text-lg font-semibold text-blue-600">{qtyDisplay.packages}</span>
                                      <span className="text-sm text-gray-600">×</span>
                                      <span className="text-sm text-gray-700">{qtyDisplay.perPackage}</span>
                                      <span className="text-sm text-gray-500">=</span>
                                      <span className="text-base font-bold text-green-600">{qtyDisplay.total}</span>
                                    </div>
                                    <p className="text-xs text-gray-500 mt-0.5">
                                      {qtyDisplay.packages} {qtyDisplay.packages === 1 ? 'package' : 'packages'} total
                                    </p>
                                  </div>
                                )
                              })()}
                            </div>
                            
                            <div>
                              <p className="text-sm text-gray-500">Delivery Slot</p>
                              <p className="font-medium text-gray-900 capitalize">{subscription.delivery_slot}</p>
                            </div>
                            
                            <div>
                              <p className="text-sm text-gray-500">Schedule</p>
                              <p className="font-medium text-gray-900">{getScheduleTypeText(subscription.delivery_schedule_type)}</p>
                            </div>
                            
                            <div>
                              <p className="text-sm text-gray-500">Billing Type</p>
                              <p className="font-medium text-gray-900 capitalize">{subscription.billing_type.replace('_', ' ')}</p>
                            </div>

                            <div>
                              <p className="text-sm text-gray-500">Price Type</p>
                              <p className="font-medium text-gray-900 capitalize">
                                {subscription.price_type}
                                {subscription.current_price && (
                                  <span className="ml-2 text-sm text-green-600 font-semibold">
                                    ₹{subscription.current_price.toFixed(2)}
                                  </span>
                                )}
                              </p>
                            </div>
                          </div>

                          {subscription.is_paused && subscription.pause_start_date && (
                            <div className="mt-4 p-3 bg-yellow-50 border border-yellow-200 rounded-lg">
                              <p className="text-sm text-yellow-800">
                                <strong>Paused:</strong> {formatIndianDate(subscription.pause_start_date)}
                                {subscription.pause_end_date && ` - ${formatIndianDate(subscription.pause_end_date)}`}
                              </p>
                            </div>
                          )}
                        </div>
                        
                        <div className="flex items-center gap-2 ml-4">
                          {subscription.is_active && !subscription.is_paused && (
                            <button
                              onClick={() => handlePause(subscription)}
                              className="p-2 text-yellow-600 hover:bg-yellow-50 rounded-lg transition-colors"
                              title="Pause subscription"
                            >
                              <Pause className="w-5 h-5" />
                            </button>
                          )}
                          
                          {subscription.is_active && subscription.is_paused && (
                            <button
                              onClick={() => handleResume(subscription)}
                              className="p-2 text-green-600 hover:bg-green-50 rounded-lg transition-colors"
                              title="Resume subscription"
                            >
                              <Play className="w-5 h-5" />
                            </button>
                          )}
                          
                          <button
                            onClick={() => handleEdit(subscription)}
                            className="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                            title="Edit subscription"
                          >
                            <Edit className="w-5 h-5" />
                          </button>
                          
                          <button
                            onClick={() => handleShowHistory(subscription)}
                            className="p-2 text-purple-600 hover:bg-purple-50 rounded-lg transition-colors"
                            title="View history"
                          >
                            <Calendar className="w-5 h-5" />
                          </button>
                          
                          <button
                            onClick={() => handleShowDetails(subscription)}
                            className="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                            title="View details"
                          >
                            <Eye className="w-5 h-5" />
                          </button>
                          
                          {deleteConfirm === subscription.id ? (
                            <div className="flex items-center gap-2">
                              <button
                                onClick={() => handleDelete(subscription.id)}
                                className="px-3 py-1 text-sm bg-red-600 text-white rounded hover:bg-red-700"
                              >
                                Confirm
                              </button>
                              <button
                                onClick={() => setDeleteConfirm(null)}
                                className="px-3 py-1 text-sm bg-gray-200 text-gray-700 rounded hover:bg-gray-300"
                              >
                                Cancel
                              </button>
                            </div>
                          ) : (
                            <button
                              onClick={() => setDeleteConfirm(subscription.id)}
                              className="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                              title="Cancel subscription"
                            >
                              <Trash2 className="w-5 h-5" />
                            </button>
                          )}
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* Pagination */}
      {pagination && pagination.last_page > 1 && (
        <div className="flex items-center justify-between bg-white border border-gray-200 rounded-xl p-4">
          <div className="text-sm text-gray-600">
            Showing {pagination.from} to {pagination.to} of {pagination.total} subscriptions
          </div>
          <div className="flex gap-2">
            <button
              onClick={() => setPage(page - 1)}
              disabled={page === 1}
              className="btn-secondary btn-sm disabled:opacity-50"
            >
              Previous
            </button>
            <span className="px-4 py-2 text-sm font-medium text-gray-700">
              Page {page} of {pagination.last_page}
            </span>
            <button
              onClick={() => setPage(page + 1)}
              disabled={page === pagination.last_page}
              className="btn-secondary btn-sm disabled:opacity-50"
            >
              Next
            </button>
          </div>
        </div>
      )}

      {/* Dialogs */}
      {showFormDialog && (
        <SubscriptionFormDialog
          subscription={editingSubscription}
          preSelectedCustomer={preSelectedCustomer}
          showQuickAdd={showQuickAdd}
          onClose={() => {
            setShowFormDialog(false)
            setEditingSubscription(undefined)
            setPreSelectedCustomer(null)
            setShowQuickAdd(false)
          }}
          onSuccess={() => {
            queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
            queryClient.invalidateQueries({ queryKey: ['subscriptions-all'] })
            queryClient.invalidateQueries({ queryKey: ['customers'] })
            setShowFormDialog(false)
            setEditingSubscription(undefined)
            setPreSelectedCustomer(null)
            setShowQuickAdd(false)
          }}
        />
      )}

      {showPauseDialog && pausingSubscription && (
        <PauseSubscriptionDialog
          subscription={pausingSubscription}
          onClose={() => {
            setShowPauseDialog(false)
            setPausingSubscription(null)
          }}
          onSuccess={() => {
            queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
            queryClient.invalidateQueries({ queryKey: ['subscriptions-all'] })
            queryClient.invalidateQueries({ queryKey: ['customers'] })
            setShowPauseDialog(false)
            setPausingSubscription(null)
          }}
        />
      )}

      {showHistoryDialog && historySubscription && (
        <SubscriptionHistoryDialog
          subscription={historySubscription}
          onClose={() => {
            setShowHistoryDialog(false)
            setHistorySubscription(null)
          }}
        />
      )}

      {showDetailsDialog && detailsSubscription && (
        <SubscriptionDetailsDialog
          subscription={detailsSubscription}
          onClose={() => {
            setShowDetailsDialog(false)
            setDetailsSubscription(null)
          }}
        />
      )}
    </div>
  )
}