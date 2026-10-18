import { useState, useMemo } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { formatQuantity } from '@/utils/formatQuantity'
import { 
  ArrowLeft, 
  Edit2, 
  Trash2, 
  Plus, 
  Calendar, 
  Search,
  Package, 
  IndianRupee,
  Phone,
  MapPin,
  User,
  Building2,
  // ShoppingBag,
  // TrendingUp,
  Eye,
  Pause,
  Play,
  Edit,
  Trash2 as TrashIcon,
  FileDown
} from 'lucide-react'
import apiService from '@/services/api'
import { Customer, Subscription, PaginatedResponse, LedgerEntry } from '@/types'
import toast from 'react-hot-toast'
import SubscriptionFormDialog from '../subscriptions/SubscriptionFormDialog'
import PauseSubscriptionDialog from '../subscriptions/PauseSubscriptionDialog'
import SubscriptionHistoryDialog from '../subscriptions/SubscriptionHistoryDialog'
import SubscriptionDetailsDialog from '../subscriptions/SubscriptionDetailsDialog'
import { formatIndianDate } from '@/lib/dateUtils'


export default function CustomerDetailsPage() {
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  
  const [showFormDialog, setShowFormDialog] = useState(false)
  const [showPauseDialog, setShowPauseDialog] = useState(false)
  const [editingSubscription, setEditingSubscription] = useState<Subscription | null>(null)
  const [pausingSubscription, setPausingSubscription] = useState<Subscription | null>(null)
  const [showHistoryDialog, setShowHistoryDialog] = useState(false)
  const [historySubscription, setHistorySubscription] = useState<Subscription | null>(null)
  const [showDetailsDialog, setShowDetailsDialog] = useState(false)
  const [detailsSubscription, setDetailsSubscription] = useState<Subscription | null>(null)
  const [deleteConfirm, setDeleteConfirm] = useState<string | null>(null)
  const [activeTab, setActiveTab] = useState<'subscriptions' | 'transactions'>('subscriptions')
  const [fromDate, setFromDate] = useState('')
  const [toDate, setToDate] = useState('')
  const [txSearch, setTxSearch] = useState('')
  const [showAdjDialog, setShowAdjDialog] = useState(false)
  const [adjType, setAdjType] = useState<'credit' | 'debit'>('credit')
  const [adjAmount, setAdjAmount] = useState('')
  const [adjReason, setAdjReason] = useState('')
  const [adjDate, setAdjDate] = useState('')

  // Fetch customer details
  const { data: customerData, isLoading: customerLoading } = useQuery({
    queryKey: ['customer', id],
    queryFn: () => apiService.getCustomer(id!),
    enabled: !!id,
  })

  // apiService.getCustomer returns the inner data object: { customer, current_balance }
  const customer = customerData?.customer as Customer
  const currentBalance = customerData?.current_balance || 0

  // Fetch customer subscriptions
  const { data: subscriptionsData, isLoading: subscriptionsLoading } = useQuery({
    queryKey: ['subscriptions', 'customer', id],
    queryFn: () => apiService.getSubscriptions({ customer_id: id }),
    enabled: !!id,
  })

  const subscriptions = (subscriptionsData?.data as PaginatedResponse<Subscription>)?.data || []

  // Fetch ledger only when transactions tab active
  const { data: ledgerResp, isLoading: ledgerLoading } = useQuery({
    queryKey: ['customer-ledger', id, fromDate, toDate, activeTab],
    queryFn: () => apiService.getCustomerLedger(id!, {
      ...(fromDate && { from_date: fromDate }),
      ...(toDate && { to_date: toDate }),
    }),
    enabled: !!id && activeTab === 'transactions',
  })

  const ledgerData: any = ledgerResp?.data || {}
  const ledgerEntries: LedgerEntry[] = (ledgerData.statement?.entries as any) || []
  const filteredEntries = useMemo(() => {
    const q = txSearch.trim().toLowerCase()
    if (!q) return ledgerEntries
    return ledgerEntries.filter(e =>
      (e.description || '').toLowerCase().includes(q) ||
      (e.transaction_type || '').toLowerCase().includes(q) ||
      (e.reference_type || '').toLowerCase().includes(q)
    )
  }, [ledgerEntries, txSearch])

  // Create adjustment mutation
  const createAdjustmentMutation = useMutation({
    mutationFn: (payload: { type: 'credit' | 'debit'; amount: number; reason: string; date?: string }) =>
      apiService.createCustomerAdjustment(id!, payload),
    onSuccess: () => {
      setShowAdjDialog(false)
      setAdjAmount('')
      setAdjReason('')
      setAdjDate('')
      queryClient.invalidateQueries({ queryKey: ['customer-ledger', id] })
      toast.success('Adjustment saved')
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to create adjustment')
    }
  })

  // Delete subscription mutation
  const deleteSubscriptionMutation = useMutation({
    mutationFn: (subscriptionId: string) => apiService.deleteSubscription(subscriptionId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['subscriptions', 'customer', id] })
      toast.success('Subscription cancelled successfully')
      setDeleteConfirm(null)
    }
    ,
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to cancel subscription')
    }
  })

  const getTxnTypePill = (t?: string) => {
    const map: Record<string, { label: string; cls: string }> = {
      delivery: { label: 'Delivery', cls: 'bg-blue-100 text-blue-700' },
      payment: { label: 'Payment', cls: 'bg-green-100 text-green-700' },
      prepaid_advance: { label: 'Prepaid', cls: 'bg-teal-100 text-teal-700' },
      credit_note: { label: 'Credit Note', cls: 'bg-indigo-100 text-indigo-700' },
      debit_note: { label: 'Debit Note', cls: 'bg-orange-100 text-orange-700' },
      counter_sale: { label: 'Counter Sale', cls: 'bg-purple-100 text-purple-700' },
    }
    const info = (t && map[t]) || { label: t || 'Other', cls: 'bg-gray-100 text-gray-700' }
    return <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${info.cls}`}>{info.label}</span>
  }

  // Pause subscription mutation - commented out as unused
  // const pauseSubscriptionMutation = useMutation({
  //   mutationFn: ({ id, data }: { id: string; data: any }) => apiService.pauseSubscription(id, data),
  //   onSuccess: () => {
  //     queryClient.invalidateQueries({ queryKey: ['subscriptions', 'customer', id] })
  //     toast.success('Subscription paused successfully')
  //     setShowPauseDialog(false)
  //     setPausingSubscription(null)
  //   },
  //   onError: (error: any) => {
  //     const errorData = error.response?.data
  //     if (errorData?.code === 'CUSTOMER_INACTIVE') {
  //       toast.error(`Cannot pause subscription. Customer "${errorData.details?.customer_name}" is deactivated. Please reactivate the customer first.`)
  //     } else {
  //       toast.error(errorData?.message || 'Failed to pause subscription')
  //     }
  //   }
  // })

  // Resume subscription mutation
  const resumeSubscriptionMutation = useMutation({
    mutationFn: (subscriptionId: string) => apiService.resumeSubscription(subscriptionId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['subscriptions', 'customer', id] })
      toast.success('Subscription resumed successfully')
    },
    onError: (error: any) => {
      const errorData = error.response?.data
      if (errorData?.code === 'CUSTOMER_INACTIVE') {
        toast.error(`Cannot resume subscription. Customer "${errorData.details?.customer_name}" is deactivated. Please reactivate the customer first.`)
      } else {
        toast.error(errorData?.message || 'Failed to resume subscription')
      }
    }
  })

  const handleEditSubscription = (subscription: Subscription) => {
    setEditingSubscription(subscription)
    setShowFormDialog(true)
  }

  const handlePauseSubscription = (subscription: Subscription) => {
    setPausingSubscription(subscription)
    setShowPauseDialog(true)
  }

  const handleResumeSubscription = (subscription: Subscription) => {
    resumeSubscriptionMutation.mutate(subscription.id)
  }

  const handleDeleteSubscription = (subscription: Subscription) => {
    deleteSubscriptionMutation.mutate(subscription.id)
  }

  const handleShowHistory = (subscription: Subscription) => {
    setHistorySubscription(subscription)
    setShowHistoryDialog(true)
  }

  // PDF download function for customer statement
  const handleDownloadStatement = async () => {
    try {
      const startDate = new Date()
      startDate.setMonth(startDate.getMonth() - 3) // Last 3 months
      const endDate = new Date()

      const start = startDate.toISOString().split('T')[0]
      const end = endDate.toISOString().split('T')[0]

      // Use API helper that sets responseType: 'blob' and hits the correct route
      const res = await apiService.downloadCustomerStatementPDF(id!, start, end)
      const blob = res.data as Blob
      const url = window.URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `customer-statement-${customer?.customer_code || id}.pdf`
      link.click()
      window.URL.revokeObjectURL(url)
      toast.success('Customer statement PDF downloaded successfully')
    } catch (error: any) {
      toast.error('Failed to download PDF: ' + (error.response?.data?.message || error.message))
    }
  }

  const handleShowDetails = (subscription: Subscription) => {
    setDetailsSubscription(subscription)
    setShowDetailsDialog(true)
  }

  const getStatusBadge = (subscription: Subscription) => {
    if (!subscription.is_active) {
      return <span className="px-2 py-1 text-xs font-medium rounded-full bg-gray-100 text-gray-700">Inactive</span>
    }
    if (subscription.is_paused) {
      return <span className="px-2 py-1 text-xs font-medium rounded-full bg-yellow-100 text-yellow-700">Paused</span>
    }
    return <span className="px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-700">Active</span>
  }

  const getScheduleTypeText = (scheduleType: string) => {
    const scheduleLabels: Record<string, string> = {
      daily: 'Daily',
      alternate: 'Alternate Days',
      weekly_once: 'Weekly Once',
      weekly_twice: 'Weekly Twice',
      weekly_thrice: 'Weekly Thrice',
      custom: 'Custom'
    }
    return scheduleLabels[scheduleType] || scheduleType
  }

  const getDeliveryDaysText = (subscription: Subscription) => {
    if (subscription.delivery_schedule_type === 'daily') {
      return 'Every day'
    }
    if (subscription.delivery_schedule_type === 'alternate') {
      return 'Every other day'
    }
    
    const days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']
    const dayLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
    const selectedDays = days
      .map((day, index) => subscription.delivery_days[day] ? dayLabels[index] : null)
      .filter(Boolean)
    
    return selectedDays.join(', ')
  }

  const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('en-IN', {
      style: 'currency',
      currency: 'INR',
      minimumFractionDigits: 0,
      maximumFractionDigits: 0,
    }).format(amount)
  }

  if (customerLoading) {
    return (
      <div className="p-6">
        <div className="flex items-center justify-center h-64">
          <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
        </div>
      </div>
    )
  }

  if (!customer) {
    return (
      <div className="p-6">
        <div className="bg-red-50 border border-red-200 rounded-lg p-4">
          <p className="text-red-800">Customer not found</p>
        </div>
      </div>
    )
  }

  return (
    <div className="p-6 space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div className="flex items-center space-x-4">
          <button
            onClick={() => navigate('/customers')}
            className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
          >
            <ArrowLeft className="w-5 h-5" />
          </button>
          <div>
            <h1 className="text-2xl font-bold text-gray-900">{customer.name}</h1>
            <p className="text-gray-600">Customer Details & Subscriptions</p>
          </div>
        </div>
        <div className="flex items-center space-x-3">
          <button 
            onClick={handleDownloadStatement}
            className="flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
          >
            <FileDown className="h-4 w-4" />
            Download Statement
          </button>
          <button className="p-2 hover:bg-gray-100 rounded-lg transition-colors">
            <Edit2 className="w-5 h-5" />
          </button>
          <button className="p-2 hover:bg-gray-100 rounded-lg transition-colors text-red-600">
            <Trash2 className="w-5 h-5" />
          </button>
        </div>
      </div>

      {/* Customer Information */}
      <div className="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <h2 className="text-lg font-semibold text-gray-900 mb-4">Customer Information</h2>
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          <div className="space-y-4">
            <div className="flex items-center space-x-3">
              <User className="w-5 h-5 text-gray-400" />
              <div>
                <p className="text-sm text-gray-500">Name</p>
                <p className="font-medium text-gray-900">{customer.name}</p>
              </div>
            </div>
            <div className="flex items-center space-x-3">
              <Phone className="w-5 h-5 text-gray-400" />
              <div>
                <p className="text-sm text-gray-500">Phone</p>
                <p className="font-medium text-gray-900">{customer.phone}</p>
              </div>
            </div>
            {customer.alternate_phone && (
              <div className="flex items-center space-x-3">
                <Phone className="w-5 h-5 text-gray-400" />
                <div>
                  <p className="text-sm text-gray-500">Alternate Phone</p>
                  <p className="font-medium text-gray-900">{customer.alternate_phone}</p>
                </div>
              </div>
            )}
          </div>
          <div className="space-y-4">
            <div className="flex items-center space-x-3">
              <Building2 className="w-5 h-5 text-gray-400" />
              <div>
                <p className="text-sm text-gray-500">Customer Type</p>
                <p className="font-medium text-gray-900 capitalize">{customer.customer_type}</p>
              </div>
            </div>
            <div className="flex items-center space-x-3">
              <IndianRupee className="w-5 h-5 text-gray-400" />
              <div>
                <p className="text-sm text-gray-500">Current Balance</p>
                <p className="font-medium text-gray-900">{formatCurrency(currentBalance)}</p>
              </div>
            </div>
            <div className="flex items-center space-x-3">
              <Calendar className="w-5 h-5 text-gray-400" />
              <div>
                <p className="text-sm text-gray-500">Join Date</p>
                <p className="font-medium text-gray-900">
                  {formatIndianDate(customer.join_date)}
                </p>
              </div>
            </div>
          </div>
          <div className="space-y-4">
            {customer.address && (
              <div className="flex items-start space-x-3">
                <MapPin className="w-5 h-5 text-gray-400 mt-0.5" />
                <div>
                  <p className="text-sm text-gray-500">Address</p>
                  <p className="font-medium text-gray-900">{customer.address}</p>
                </div>
              </div>
            )}
            <div className="flex items-center space-x-3">
              <div className="w-5 h-5 flex items-center justify-center">
                <div className={`w-3 h-3 rounded-full ${customer.is_active ? 'bg-green-500' : 'bg-red-500'}`}></div>
              </div>
              <div>
                <p className="text-sm text-gray-500">Status</p>
                <p className="font-medium text-gray-900">{customer.is_active ? 'Active' : 'Inactive'}</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Tabs */}
      <div className="border-b border-gray-200">
        <nav className="flex items-center gap-2 p-2">
          <button
            onClick={() => setActiveTab('subscriptions')}
            className={`px-3 py-2 rounded ${activeTab === 'subscriptions' ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50'}`}
          >
            Subscriptions
          </button>
          <button
            onClick={() => setActiveTab('transactions')}
            className={`px-3 py-2 rounded ${activeTab === 'transactions' ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50'}`}
          >
            Transaction History
          </button>
          <button
            onClick={() => navigate(`/customers/${id}/ledger`)}
            className="ml-auto btn-secondary btn-sm"
          >
            Open Ledger
          </button>
        </nav>
      </div>

      {/* Transactions Section */}
      {activeTab === 'transactions' && (
        <div className="bg-white rounded-lg shadow-sm border border-gray-200">
          <div className="p-6 border-b border-gray-200">
            <div className="flex items-center justify-between">
              <div>
                <h2 className="text-lg font-semibold text-gray-900">Transaction History</h2>
                <p className="text-sm text-gray-600 mt-1">Search and filter customer ledger transactions</p>
              </div>
              <div className="flex items-center gap-2">
                <button
                  onClick={() => setShowAdjDialog(true)}
                  className="px-3 py-1.5 rounded-md bg-blue-600 text-white text-sm hover:bg-blue-700"
                >
                  Create Adjustment
                </button>
              </div>
            </div>
          </div>
          <div className="p-4 border-b border-gray-200 grid grid-cols-1 md:grid-cols-5 gap-3">
            <div className="flex items-center gap-2">
              <Calendar className="h-4 w-4 text-gray-500" />
              <input type="date" className="input input-bordered input-sm w-full" value={fromDate} onChange={e => setFromDate(e.target.value)} />
            </div>
            <div className="flex items-center gap-2">
              <Calendar className="h-4 w-4 text-gray-500" />
              <input type="date" className="input input-bordered input-sm w-full" value={toDate} onChange={e => setToDate(e.target.value)} />
            </div>
            <div className="md:col-span-3 flex items-center gap-2">
              <Search className="h-4 w-4 text-gray-500" />
              <input type="text" className="input input-bordered input-sm w-full" placeholder="Search description/type..." value={txSearch} onChange={e => setTxSearch(e.target.value)} />
            </div>
          </div>
          <div className="p-6">
            {ledgerLoading ? (
              <div className="py-12 text-center text-gray-500">Loading transactions...</div>
            ) : filteredEntries.length === 0 ? (
              <div className="py-12 text-center text-gray-500">No transactions found</div>
            ) : (
              <div className="overflow-x-auto">
                <table className="min-w-full divide-y divide-gray-200">
                  <thead className="bg-gray-50">
                    <tr>
                      <th className="px-4 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Date</th>
                      <th className="px-4 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Type</th>
                      <th className="px-4 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Ref Type</th>
                      <th className="px-4 py-2 text-left text-xs font-semibold text-gray-700 uppercase">Description</th>
                      <th className="px-4 py-2 text-right text-xs font-semibold text-gray-700 uppercase">Debit</th>
                      <th className="px-4 py-2 text-right text-xs font-semibold text-gray-700 uppercase">Credit</th>
                      <th className="px-4 py-2 text-right text-xs font-semibold text-gray-700 uppercase">Balance</th>
                    </tr>
                  </thead>
                  <tbody className="bg-white divide-y divide-gray-200">
                    {filteredEntries.map((e, idx) => (
                      <tr key={e.id || idx} className="hover:bg-gray-50">
                        <td className="px-4 py-2 text-sm text-gray-900">{formatIndianDate(e.transaction_date)}</td>
                        <td className="px-4 py-2 text-sm text-gray-900 capitalize">{getTxnTypePill((e as any).transaction_type)}</td>
                        <td className="px-4 py-2 text-sm text-gray-900">{e.reference_type || '-'}</td>
                        <td className="px-4 py-2 text-sm text-gray-900">{e.description}</td>
                        <td className="px-4 py-2 text-sm text-right text-gray-900">{Number(e.debit_amount || 0).toFixed(2)}</td>
                        <td className="px-4 py-2 text-sm text-right text-gray-900">{Number(e.credit_amount || 0).toFixed(2)}</td>
                        <td className="px-4 py-2 text-sm text-right text-gray-900">{Number(e.balance || 0).toFixed(2)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Delete Confirmation */}
      {deleteConfirm && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
          <div className="bg-white rounded-lg shadow-xl max-w-md w-full p-6">
            <h3 className="text-lg font-semibold text-gray-900 mb-4">Cancel Subscription</h3>
            <p className="text-gray-600 mb-6">
              Are you sure you want to cancel this subscription? This action cannot be undone.
            </p>
            <div className="flex items-center justify-end space-x-3">
              <button
                onClick={() => setDeleteConfirm(null)}
                className="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors"
              >
                Cancel
              </button>
              <button
                onClick={() => handleDeleteSubscription(subscriptions.find(s => s.id === deleteConfirm)!)}
                className="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors"
              >
                Cancel Subscription
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Subscriptions Section */}
      {activeTab === 'subscriptions' && (
      <div className="bg-white rounded-lg shadow-sm border border-gray-200">
        <div className="p-6 border-b border-gray-200">
          <div className="flex items-center justify-between">
            <div>
              <h2 className="text-lg font-semibold text-gray-900">Subscriptions</h2>
              <p className="text-sm text-gray-600 mt-1">
                {subscriptions.length} active subscription{subscriptions.length !== 1 ? 's' : ''}
              </p>
            </div>
            <button
              onClick={() => {
                setEditingSubscription(null)
                setShowFormDialog(true)
              }}
              className="flex items-center gap-2 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
            >
              <Plus className="w-4 h-4" />
              <span>New Subscription</span>
            </button>
          </div>
        </div>

        <div className="p-6">
          {subscriptionsLoading ? (
            <div className="flex items-center justify-center py-8">
              <div className="animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600"></div>
            </div>
          ) : subscriptions.length === 0 ? (
            <div className="text-center py-8">
              <Package className="w-12 h-12 mx-auto text-gray-300 mb-4" />
              <p className="text-gray-500">No subscriptions found for this customer</p>
              <button
                onClick={() => {
                  setEditingSubscription(null)
                  setShowFormDialog(true)
                }}
                className="mt-4 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
              >
                Create First Subscription
              </button>
            </div>
          ) : (
            <div className="space-y-4">
              {subscriptions.map((subscription) => (
                <div key={subscription.id} className="border border-gray-200 rounded-lg p-4 hover:shadow-sm transition-shadow">
                  <div className="flex items-center justify-between">
                    <div className="flex-1">
                      <div className="flex items-center space-x-3 mb-2">
                        <h3 className="font-medium text-gray-900">{subscription.product_variant?.name}</h3>
                        {getStatusBadge(subscription)}
                      </div>
                      <div className="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm text-gray-600">
                        <div>
                          <span className="font-medium">Quantity:</span> {formatQuantity(subscription.package_quantity)}
                        </div>
                        <div>
                          <span className="font-medium">Schedule:</span> {getScheduleTypeText(subscription.delivery_schedule_type)}
                        </div>
                        <div>
                          <span className="font-medium">Days:</span> {getDeliveryDaysText(subscription)}
                        </div>
                        <div>
                          <span className="font-medium">Slot:</span> {subscription.delivery_slot}
                        </div>
                        <div>
                          <span className="font-medium">Billing:</span> {subscription.billing_type}
                        </div>
                        <div>
                          <span className="font-medium">Start:</span> {formatIndianDate(subscription.start_date)}
                        </div>
                      </div>
                    </div>
                    <div className="flex items-center space-x-2 ml-4">
                      <button
                        onClick={() => handleShowDetails(subscription)}
                        className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
                        title="View Details"
                      >
                        <Eye className="w-4 h-4" />
                      </button>
                      <button
                        onClick={() => handleShowHistory(subscription)}
                        className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
                        title="View History"
                      >
                        <Calendar className="w-4 h-4" />
                      </button>
                      <button
                        onClick={() => handleEditSubscription(subscription)}
                        className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
                        title="Edit"
                      >
                        <Edit className="w-4 h-4" />
                      </button>
                      {subscription.is_active && !subscription.is_paused && (
                        <button
                          onClick={() => handlePauseSubscription(subscription)}
                          className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
                          title="Pause"
                        >
                          <Pause className="w-4 h-4" />
                        </button>
                      )}
                      {subscription.is_paused && (
                        <button
                          onClick={() => handleResumeSubscription(subscription)}
                          className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
                          title="Resume"
                        >
                          <Play className="w-4 h-4" />
                        </button>
                      )}
                      <button
                        onClick={() => setDeleteConfirm(subscription.id)}
                        className="p-2 hover:bg-gray-100 rounded-lg transition-colors text-red-600"
                        title="Cancel"
                      >
                        <TrashIcon className="w-4 h-4" />
                      </button>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
      )}

      {/* Dialogs */}
      {showFormDialog && (
        <SubscriptionFormDialog
          subscription={editingSubscription || undefined}
          onClose={() => {
            setShowFormDialog(false)
            setEditingSubscription(null)
          }}
          onSuccess={() => {
            setShowFormDialog(false)
            setEditingSubscription(null)
            queryClient.invalidateQueries({ queryKey: ['subscriptions', 'customer', id] })
          }}
          preSelectedCustomer={customer}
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
            setShowPauseDialog(false)
            setPausingSubscription(null)
            queryClient.invalidateQueries({ queryKey: ['subscriptions', 'customer', id] })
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

      {/* Adjustment Dialog */}
      {showAdjDialog && (
        <div className="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
          <div className="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div className="p-5 border-b border-gray-200">
              <h3 className="text-lg font-semibold text-gray-900">Create Adjustment</h3>
              <p className="text-sm text-gray-600 mt-1">Record a credit/debit note for this customer</p>
            </div>
            <div className="p-5 space-y-4">
              <div className="flex gap-4">
                <label className="flex items-center gap-2 text-sm">
                  <input type="radio" name="adjType" value="credit" checked={adjType==='credit'} onChange={()=>setAdjType('credit')} />
                  Credit
                </label>
                <label className="flex items-center gap-2 text-sm">
                  <input type="radio" name="adjType" value="debit" checked={adjType==='debit'} onChange={()=>setAdjType('debit')} />
                  Debit
                </label>
              </div>
              <div>
                <label className="block text-sm text-gray-700 mb-1">Amount</label>
                <input type="number" step="0.01" className="input input-bordered w-full" value={adjAmount} onChange={e=>setAdjAmount(e.target.value)} />
              </div>
              <div>
                <label className="block text-sm text-gray-700 mb-1">Reason</label>
                <input type="text" className="input input-bordered w-full" value={adjReason} onChange={e=>setAdjReason(e.target.value)} placeholder="e.g. Round-off adjustment" />
              </div>
              <div>
                <label className="block text-sm text-gray-700 mb-1">Date (optional)</label>
                <input type="date" className="input input-bordered w-full" value={adjDate} onChange={e=>setAdjDate(e.target.value)} />
              </div>
            </div>
            <div className="p-5 border-t border-gray-200 flex justify-end gap-3">
              <button onClick={()=> setShowAdjDialog(false)} className="btn-secondary btn-md">Cancel</button>
              <button
                onClick={() => {
                  const amount = parseFloat(adjAmount)
                  if (!adjReason.trim() || !amount || amount <= 0) { toast.error('Enter valid amount and reason'); return }
                  createAdjustmentMutation.mutate({ type: adjType, amount, reason: adjReason.trim(), date: adjDate || undefined })
                }}
                disabled={createAdjustmentMutation.isPending}
                className="btn-primary btn-md"
              >
                {createAdjustmentMutation.isPending ? 'Saving...' : 'Save Adjustment'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
