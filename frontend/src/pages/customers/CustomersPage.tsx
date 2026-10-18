import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { yupResolver } from '@hookform/resolvers/yup'
import * as yup from 'yup'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'
import { Customer, CustomerFormData, PaginatedResponse } from '@/types'
import { useAuthStore } from '@/store/authStore'
import { formatDateLocal } from '@/utils/dateUtils'
import toast from 'react-hot-toast'
import { 
  Users, 
  Plus, 
  X, 
  Edit2, 
  Trash2, 
  Search, 
  Loader2, 
  CheckCircle, 
  XCircle,
  ShoppingBag,
  Building2,
  ChevronLeft,
  ChevronRight,
  Save,
  Trash,
  Check,
  Ban,
  TrendingUp,
  TrendingDown,
  // RefreshCw,
  RotateCcw,
  AlertCircle,
  IndianRupee,
  Eye,
  Calendar,
  History,
  User,
  ArrowRight
} from 'lucide-react'
import { Link } from 'react-router-dom'
import PortalCustomerSummary from './PortalCustomerSummary'

export default function CustomersPage() {
  const qc = useQueryClient()
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner, hasAnyRole } = useAuthStore()
  const isOwner = hasAnyRole(['portal_owner', 'business_owner'])
  
  // Portal owners can view all customers in Portal Mode (no business selected)
  // Business owners always need business context
  const hasBusinessContext = isBusinessOwner ? !!selectedBusinessId : true
  
  // All creation actions require branch context
  const hasBranchContext = !!selectedBranchId
  
  const [showCreateForm, setShowCreateForm] = useState(false)
  const [editingCustomer, setEditingCustomer] = useState<Customer | null>(null)
  const [viewingCustomer, setViewingCustomer] = useState<Customer | null>(null)
  const [searchTerm, setSearchTerm] = useState('')
  // Default to showing all customers (no filter)
  const [filters, setFilters] = useState<{ customer_type?: string; is_active?: boolean; has_subscriptions?: boolean }>({})
  const [currentPage, setCurrentPage] = useState(1)
  const [selectedCustomers, setSelectedCustomers] = useState<string[]>([])
  const [deletingId, setDeletingId] = useState<string | null>(null)
  const [showDeleted, setShowDeleted] = useState(false)
  const [deletionError, setDeletionError] = useState<any>(null)
  const [restoringId, setRestoringId] = useState<string | null>(null)
  const [confirmDialog, setConfirmDialog] = useState<{
    isOpen: boolean
    title: string
    message: string
    onConfirm: () => void
    type: 'delete' | 'restore'
  } | null>(null)
  const [viewingHistory, setViewingHistory] = useState<Customer | null>(null)
  const [historyData, setHistoryData] = useState<Array<any>>([])
  const [loadingHistory, setLoadingHistory] = useState(false)

  // Fetch customers (active or deleted based on tab) - Include business/branch context in query key
  const { data: customersData, isLoading } = useQuery({
    queryKey: ['customers', currentPage, searchTerm, filters, showDeleted, selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      if (showDeleted) {
        // Fetch ONLY soft-deleted customers
        return apiService.get<PaginatedResponse<Customer>>('/customers', {
          page: currentPage,
          per_page: 100, // Show all customers (max allowed by backend)
          ...(searchTerm && { search: searchTerm }),
          only_trashed: true
        })
      } else {
        return apiService.get<PaginatedResponse<Customer>>('/customers', {
          page: currentPage,
          per_page: 100, // Show all customers (max allowed by backend)
          ...(searchTerm && { search: searchTerm }),
          ...filters
        })
      }
    },
    enabled: hasBusinessContext,
    retry: false,
  })

  // Fetch ALL customers for accurate dashboard counts (no filters) - Include context in query key
  const { data: allCustomersData } = useQuery({
    queryKey: ['customers', 'all', selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get<PaginatedResponse<Customer>>('/customers', {
      page: 1,
      per_page: 100, // Maximum allowed by backend
    }),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Check if we should show summary cards instead of customer list
  // Show summary when:
  // - MODE 1: Portal owner with NO business selected (portal mode)
  // - MODE 2: Portal/business owner with business selected but NO branch selected (business mode)
  // Only show customer list when BOTH business AND branch are selected (MODE 3: branch mode)
  const shouldShowSummary = (isPortalOwner || isBusinessOwner) && !selectedBranchId

  // Calculate stats from the main customers data (for display)
  // const customers = customersData?.data?.data || []
  
  // Calculate dashboard stats using all customers data (not filtered)
  const allCustomers = (allCustomersData?.data as PaginatedResponse<Customer>)?.data || []
  const totalCustomers = allCustomers.length
  const activeCustomers = allCustomers.filter(c => c.is_active && !c.deleted_at).length
  const inactiveCustomers = allCustomers.filter(c => !c.is_active && !c.deleted_at).length
  const retailCustomers = allCustomers.filter(c => c.customer_type === 'retail').length
  const wholesaleCustomers = allCustomers.filter(c => c.customer_type === 'wholesale').length
  const customersWithBalance = allCustomers.filter(c => (c.current_balance || 0) > 0).length
  const customersWithAdvance = allCustomers.filter(c => (c.current_balance || 0) < 0).length

  // Form schemas
  const createSchema = yup.object({
    name: yup.string().required('Name is required').max(255),
    phone: yup.string().required('Phone is required').matches(/^[0-9]{10}$/, 'Phone must be 10 digits'),
    alternate_phone: yup.string().nullable().transform((value) => value === '' ? null : value).matches(/^[0-9]{10}$/, 'Alternate phone must be 10 digits'),
    address: yup.string().required('Address is required'),
    customer_type: yup.string().oneOf(['retail', 'wholesale']).required('Customer type is required'),
    customer_age_days: yup.number().nullable().transform((value) => (isNaN(value) ? null : value)).min(0, 'Age must be positive').max(36500, 'Age cannot exceed 100 years'),
  })

  const { register: registerCreate, handleSubmit: handleSubmitCreate, reset: resetCreate, formState: { errors: errorsCreate } } = useForm({
    resolver: yupResolver(createSchema),
    defaultValues: {
      customer_type: 'retail'
    }
  })

  const { register: registerEdit, handleSubmit: handleSubmitEdit, reset: resetEdit, setValue, formState: { errors: errorsEdit } } = useForm({
    resolver: yupResolver(createSchema),
  })

  // Mutations
  const createMutation = useMutation({
    mutationFn: (data: CustomerFormData) => apiService.post('/customers', data),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers'] })
      qc.invalidateQueries({ queryKey: ['customers', 'all'] })
      toast.success('Customer created successfully')
      resetCreate()
      setShowCreateForm(false)
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to create customer')
    }
  })

  const updateMutation = useMutation({
    mutationFn: ({ id, data }: { id: string; data: CustomerFormData }) => 
      apiService.put(`/customers/${id}`, data),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers'] })
      qc.invalidateQueries({ queryKey: ['customers', 'all'] })
      toast.success('Customer updated successfully')
      setEditingCustomer(null)
      resetEdit()
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to update customer')
    }
  })

  const deleteMutation = useMutation({
    mutationFn: (id: string) => apiService.delete(`/customers/${id}`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers'] })
      qc.invalidateQueries({ queryKey: ['customers', 'all'] })
      toast.success('Customer deleted successfully')
      setDeletingId(null)
      setDeletionError(null)
    },
    onError: (error: any) => {
      const errorData = error.response?.data
      setDeletionError(errorData)
      setDeletingId(null)
      
      // Don't show toast for structured errors (we'll show modal)
      if (!errorData?.code) {
        toast.error(errorData?.message || 'Failed to delete customer')
      }
    }
  })

  const restoreMutation = useMutation({
    mutationFn: (id: string) => apiService.post(`/customers/${id}/restore`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers'] })
      qc.invalidateQueries({ queryKey: ['customers', 'all'] })
      toast.success('Customer restored successfully')
      setRestoringId(null)
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to restore customer')
      setRestoringId(null)
    }
  })

  const toggleStatusMutation = useMutation({
    mutationFn: ({ id, is_active }: { id: string; is_active: boolean }) =>
      apiService.put(`/customers/${id}`, { is_active }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers'] })
      qc.invalidateQueries({ queryKey: ['customers', 'all'] })
      toast.success('Customer status updated')
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to update status')
    }
  })

  // Bulk Operations Mutations (FIXED)
  const bulkDeleteMutation = useMutation({
    mutationFn: (ids: string[]) => 
      Promise.all(ids.map(id => apiService.delete(`/customers/${id}`))),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers'] })
      qc.invalidateQueries({ queryKey: ['customers', 'all'] })
      toast.success(`${selectedCustomers.length} customers deleted successfully`)
      setSelectedCustomers([])
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to delete customers')
    }
  })

  const bulkActivateMutation = useMutation({
    mutationFn: (ids: string[]) =>
      Promise.all(ids.map(id => apiService.put(`/customers/${id}`, { is_active: true }))),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers'] })
      qc.invalidateQueries({ queryKey: ['customers', 'all'] })
      toast.success(`${selectedCustomers.length} customers activated successfully`)
      setSelectedCustomers([])
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to activate customers')
    }
  })

  const bulkDeactivateMutation = useMutation({
    mutationFn: (ids: string[]) =>
      Promise.all(ids.map(id => apiService.put(`/customers/${id}`, { is_active: false }))),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customers'] })
      qc.invalidateQueries({ queryKey: ['customers', 'all'] })
      toast.success(`${selectedCustomers.length} customers deactivated successfully`)
      setSelectedCustomers([])
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to deactivate customers')
    }
  })

  // Handlers
  const onCreateSubmit = (data: any) => {
    const formData = { ...data }
    
    // Calculate join_date based on customer_age_days
    const ageDays = Number(formData.customer_age_days)
    if (!isNaN(ageDays) && ageDays >= 0) {
      const joinDate = new Date()
      joinDate.setDate(joinDate.getDate() - ageDays)
      formData.join_date = formatDateLocal(joinDate)
    }
    
    // Remove customer_age_days before sending to API
    delete formData.customer_age_days
    
    createMutation.mutate(formData as CustomerFormData)
  }

  const onEditSubmit = (data: any) => {
    if (editingCustomer) {
      const formData = { ...data }
      
      // Calculate join_date based on customer_age_days
      const ageDays = Number(formData.customer_age_days)
      if (!isNaN(ageDays) && ageDays >= 0) {
        const joinDate = new Date()
        joinDate.setDate(joinDate.getDate() - ageDays)
        formData.join_date = formatDateLocal(joinDate)
      }
      
      // Remove customer_age_days before sending to API
      delete formData.customer_age_days
      
      updateMutation.mutate({ id: editingCustomer.id, data: formData as CustomerFormData })
    }
  }

  const handleEdit = (customer: Customer) => {
    setEditingCustomer(customer)
    setValue('name', customer.name)
    setValue('phone', customer.phone)
    setValue('alternate_phone', customer.alternate_phone || '')
    setValue('address', customer.address)
    setValue('customer_type', customer.customer_type)
    // Don't pre-fill customer_age_days - let user enter if they want to change join date
  }

  const handleDelete = (id: string) => {
    setConfirmDialog({
      isOpen: true,
      title: 'Delete Customer',
      message: 'Are you sure you want to delete this customer? This action can be reversed by restoring later.',
      type: 'delete',
      onConfirm: () => {
        setDeletingId(id)
        setDeletionError(null)
        deleteMutation.mutate(id)
        setConfirmDialog(null)
      }
    })
  }

  const handleRestore = (id: string) => {
    if (!isOwner) {
      toast.error('Only owners can restore deleted customers')
      return
    }
    setConfirmDialog({
      isOpen: true,
      title: 'Restore Customer',
      message: 'Are you sure you want to restore this customer? They will be reactivated and visible in the active customers list.',
      type: 'restore',
      onConfirm: () => {
        setRestoringId(id)
        restoreMutation.mutate(id)
        setConfirmDialog(null)
      }
    })
  }

  const handleToggleStatus = (customer: Customer) => {
    toggleStatusMutation.mutate({ id: customer.id, is_active: !customer.is_active })
  }

  const handleViewHistory = async (customer: Customer) => {
    setViewingHistory(customer)
    setLoadingHistory(true)
    setHistoryData([])
    
    try {
      const response = await apiService.get(`/customers/${customer.id}/history`)
      if (response.success && Array.isArray(response.data)) {
        setHistoryData(response.data)
      }
    } catch (error: any) {
      toast.error(error.message || 'Failed to load history')
    } finally {
      setLoadingHistory(false)
    }
  }

  const resetFilters = () => {
    setFilters({ is_active: true }) // Reset to default: show active customers
    setSearchTerm('')
    setCurrentPage(1)
  }

  // Bulk operation handlers
  const handleSelectAll = () => {
    if (selectedCustomers.length === customersData?.data?.data?.length) {
      setSelectedCustomers([])
    } else {
      setSelectedCustomers(customersData?.data?.data?.map(c => c.id) || [])
    }
  }

  const handleSelectCustomer = (id: string) => {
    if (selectedCustomers.includes(id)) {
      setSelectedCustomers(selectedCustomers.filter(cid => cid !== id))
    } else {
      setSelectedCustomers([...selectedCustomers, id])
    }
  }

  const handleBulkDelete = () => {
    if (confirm(`Are you sure you want to delete ${selectedCustomers.length} customers?`)) {
      bulkDeleteMutation.mutate(selectedCustomers)
    }
  }

  const handleBulkActivate = () => {
    bulkActivateMutation.mutate(selectedCustomers)
  }

  const handleBulkDeactivate = () => {
    bulkDeactivateMutation.mutate(selectedCustomers)
  }

  // Format currency
  const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('en-IN', {
      style: 'currency',
      currency: 'INR',
      minimumFractionDigits: 2
    }).format(amount)
  }

  // Get balance color
  const getBalanceColor = (balance: number) => {
    if (balance > 0) return 'text-red-600' // Owes money
    if (balance < 0) return 'text-green-600' // Has advance
    return 'text-gray-600' // Zero balance
  }

  // Calculate customer age in days
  const getCustomerAgeDays = (joinDate: string) => {
    const join = new Date(joinDate)
    const today = new Date()
    const diffTime = Math.abs(today.getTime() - join.getTime())
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24))
    return diffDays
  }

  // Render portal summary if should show summary (MODE 1 or MODE 2) (after all hooks)
  // Backend returns { mode: 'portal_summary', data: [...], grand_total: {...} } in envelope
  if (shouldShowSummary && (customersData as any)?.data?.mode === 'portal_summary') {
    return <PortalCustomerSummary data={(customersData as any).data} />
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
            <Users className="h-8 w-8 text-purple-600" />
            Customer Management
          </h1>
          <p className="mt-2 text-gray-600">Manage your customer database</p>
        </div>
        <div className="flex gap-3">
          {isOwner && (
            <button
              onClick={() => {
                setShowDeleted(!showDeleted)
                setCurrentPage(1)
                setSelectedCustomers([])
              }}
              className={`btn-md flex items-center gap-2 ${
                showDeleted 
                  ? 'bg-gray-600 hover:bg-gray-700 text-white' 
                  : 'bg-gray-100 hover:bg-gray-200 text-gray-700'
              }`}
            >
              <Trash2 className="h-5 w-5" />
              {showDeleted ? 'Show Active' : 'Show Deleted'}
            </button>
          )}
          <button
            onClick={() => setShowCreateForm(!showCreateForm)}
            disabled={!hasBranchContext}
            title={!hasBranchContext ? 'Please select a branch to create customers' : ''}
            className={`btn-primary btn-lg flex items-center gap-2 ${
              !hasBranchContext 
                ? 'bg-gray-300 hover:bg-gray-300 text-gray-500 cursor-not-allowed opacity-60' 
                : showCreateForm 
                  ? 'bg-gray-500 hover:bg-gray-600' 
                  : ''
            }`}
          >
            {showCreateForm ? <X className="h-5 w-5" /> : <Plus className="h-5 w-5" />}
            {showCreateForm ? 'Cancel' : 'Add Customer'}
          </button>
        </div>
      </div>

      {/* Stats Dashboard */}
      <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-7 gap-4">
        <div className="bg-gradient-to-br from-purple-50 to-purple-100 rounded-xl p-4 border border-purple-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-purple-600">Total</p>
              <p className="text-2xl font-bold text-purple-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : totalCustomers}
              </p>
            </div>
            <Users className="h-8 w-8 text-purple-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-green-50 to-green-100 rounded-xl p-4 border border-green-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-green-600">Active</p>
              <p className="text-2xl font-bold text-green-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : activeCustomers}
              </p>
            </div>
            <CheckCircle className="h-8 w-8 text-green-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-gray-50 to-gray-100 rounded-xl p-4 border border-gray-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-gray-600">Inactive</p>
              <p className="text-2xl font-bold text-gray-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : inactiveCustomers}
              </p>
            </div>
            <XCircle className="h-8 w-8 text-gray-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl p-4 border border-blue-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-blue-600">Retail</p>
              <p className="text-2xl font-bold text-blue-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : retailCustomers}
              </p>
            </div>
            <ShoppingBag className="h-8 w-8 text-blue-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-orange-50 to-orange-100 rounded-xl p-4 border border-orange-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-orange-600">Wholesale</p>
              <p className="text-2xl font-bold text-orange-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : wholesaleCustomers}
              </p>
            </div>
            <Building2 className="h-8 w-8 text-orange-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-red-50 to-red-100 rounded-xl p-4 border border-red-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-red-600">Outstanding</p>
              <p className="text-2xl font-bold text-red-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : customersWithBalance}
              </p>
            </div>
            <TrendingUp className="h-8 w-8 text-red-600 opacity-50" />
          </div>
        </div>

        <div className="bg-gradient-to-br from-emerald-50 to-emerald-100 rounded-xl p-4 border border-emerald-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-xs font-medium text-emerald-600">Advance</p>
              <p className="text-2xl font-bold text-emerald-900 mt-1">
                {isLoading ? <Loader2 className="h-6 w-6 animate-spin" /> : customersWithAdvance}
              </p>
            </div>
            <TrendingDown className="h-8 w-8 text-emerald-600 opacity-50" />
          </div>
        </div>
      </div>

      {/* Create Form */}
      {showCreateForm && (
        <div className="bg-purple-50 border-2 border-purple-200 rounded-xl p-6">
          <h3 className="text-xl font-bold text-purple-900 mb-4">Add New Customer</h3>
          <form onSubmit={handleSubmitCreate(onCreateSubmit)} className="space-y-4">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Customer Name *
                </label>
                <input
                  {...registerCreate('name')}
                  type="text"
                  className="input"
                  placeholder="Enter customer name"
                />
                {errorsCreate.name && (
                  <p className="text-red-600 text-sm mt-1">{errorsCreate.name.message}</p>
                )}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Phone Number *
                </label>
                <input
                  {...registerCreate('phone')}
                  type="text"
                  className="input"
                  placeholder="10-digit phone number"
                  maxLength={10}
                />
                {errorsCreate.phone && (
                  <p className="text-red-600 text-sm mt-1">{errorsCreate.phone.message}</p>
                )}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Alternate Phone
                </label>
                <input
                  {...registerCreate('alternate_phone')}
                  type="text"
                  className="input"
                  placeholder="10-digit phone number"
                  maxLength={10}
                />
                {errorsCreate.alternate_phone && (
                  <p className="text-red-600 text-sm mt-1">{errorsCreate.alternate_phone.message}</p>
                )}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Customer Type *
                </label>
                <select {...registerCreate('customer_type')} className="input">
                  <option value="retail">Retail</option>
                  <option value="wholesale">Wholesale</option>
                </select>
                {errorsCreate.customer_type && (
                  <p className="text-red-600 text-sm mt-1">{errorsCreate.customer_type.message}</p>
                )}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Customer Age (Days)
                </label>
                <input
                  {...registerCreate('customer_age_days')}
                  type="number"
                  className="input"
                  placeholder="e.g., 70 (optional)"
                  min="0"
                />
                {errorsCreate.customer_age_days && (
                  <p className="text-red-600 text-sm mt-1">{errorsCreate.customer_age_days.message}</p>
                )}
                <p className="text-xs text-gray-500 mt-1">
                  Leave empty for today's date, or enter days to backdate join date
                </p>
              </div>

              <div className="md:col-span-2">
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Address *
                </label>
                <textarea
                  {...registerCreate('address')}
                  className="input"
                  rows={3}
                  placeholder="Enter complete address"
                />
                {errorsCreate.address && (
                  <p className="text-red-600 text-sm mt-1">{errorsCreate.address.message}</p>
                )}
              </div>
            </div>

            <div className="flex gap-3 justify-end">
              <button
                type="button"
                onClick={() => {
                  setShowCreateForm(false)
                  resetCreate()
                }}
                className="btn-secondary btn-md"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={createMutation.isPending}
                className="btn-primary btn-md flex items-center gap-2"
              >
                {createMutation.isPending ? (
                  <>
                    <Loader2 className="h-4 w-4 animate-spin" />
                    Creating...
                  </>
                ) : (
                  <>
                    <Plus className="h-4 w-4" />
                    Create Customer
                  </>
                )}
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Search and Filters */}
      {!showDeleted && (
        <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
          <div className="grid grid-cols-1 md:grid-cols-5 gap-4">
            <div className="md:col-span-2 relative">
              <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-5 w-5 text-gray-400" />
              <input
                type="text"
                placeholder="Search by name, phone, or code..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                className="input pl-10"
              />
            </div>

            <select
              value={filters.customer_type || ''}
              onChange={(e) => setFilters({ ...filters, customer_type: e.target.value || undefined })}
              className="input"
            >
              <option value="">All Types</option>
              <option value="retail">Retail</option>
              <option value="wholesale">Wholesale</option>
            </select>

            <select
              value={filters.is_active === undefined ? 'all' : filters.is_active ? 'active' : 'inactive'}
              onChange={(e) => {
                const value = e.target.value
                setFilters({ 
                  ...filters, 
                  is_active: value === 'all' ? undefined : value === 'active' 
                })
              }}
              className="input"
            >
              <option value="all">All Status</option>
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </select>

            <select
              value={filters.has_subscriptions === undefined ? 'all' : filters.has_subscriptions ? 'with' : 'without'}
              onChange={(e) => {
                const value = e.target.value
                setFilters({ 
                  ...filters, 
                  has_subscriptions: value === 'all' ? undefined : value === 'with' 
                })
              }}
              className="input"
            >
              <option value="all">All Customers</option>
              <option value="with">With Subscriptions</option>
              <option value="without">Without Subscriptions</option>
            </select>
          </div>
          {(searchTerm || filters.customer_type || filters.is_active !== undefined || filters.has_subscriptions !== undefined) && (
            <button
              onClick={resetFilters}
              className="mt-4 text-sm text-primary-600 hover:text-primary-700 font-medium"
            >
              Clear Filters
            </button>
          )}
        </div>
      )}

      {/* Bulk Actions Toolbar */}
      {selectedCustomers.length > 0 && !showDeleted && (
        <div className="bg-indigo-50 border border-indigo-200 rounded-xl p-4">
          <div className="flex items-center justify-between">
            <span className="text-indigo-900 font-medium">
              {selectedCustomers.length} customer{selectedCustomers.length > 1 ? 's' : ''} selected
            </span>
            <div className="flex items-center gap-2">
              <button
                onClick={handleBulkActivate}
                disabled={bulkActivateMutation.isPending}
                className="btn-sm bg-green-500 hover:bg-green-600 text-white flex items-center gap-2"
              >
                <Check className="h-4 w-4" />
                Activate
              </button>
              <button
                onClick={handleBulkDeactivate}
                disabled={bulkDeactivateMutation.isPending}
                className="btn-sm bg-orange-500 hover:bg-orange-600 text-white flex items-center gap-2"
              >
                <Ban className="h-4 w-4" />
                Deactivate
              </button>
              <button
                onClick={handleBulkDelete}
                disabled={bulkDeleteMutation.isPending}
                className="btn-sm bg-red-500 hover:bg-red-600 text-white flex items-center gap-2"
              >
                <Trash className="h-4 w-4" />
                Delete
              </button>
              <button
                onClick={() => setSelectedCustomers([])}
                className="btn-sm bg-gray-500 hover:bg-gray-600 text-white"
              >
                Cancel
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Customers List */}
      <div className="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
        {isLoading ? (
          <div className="p-12 text-center">
            <Loader2 className="h-12 w-12 animate-spin text-purple-600 mx-auto mb-4" />
            <p className="text-gray-600">Loading customers...</p>
          </div>
        ) : customersData?.data?.data?.length === 0 ? (
          <div className="p-12 text-center">
            <Users className="h-16 w-16 text-gray-300 mx-auto mb-4" />
            <h3 className="text-lg font-medium text-gray-900 mb-2">
              {showDeleted ? 'No deleted customers found' : 'No customers found'}
            </h3>
            <p className="text-gray-600 mb-6">
              {showDeleted ? 'All customers are active' : 'Get started by adding your first customer'}
            </p>
            {!showDeleted && (
              <button
                onClick={() => setShowCreateForm(true)}
                className="btn-primary btn-md inline-flex items-center gap-2"
              >
                <Plus className="h-4 w-4" />
                Add Customer
              </button>
            )}
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-gray-200">
              <thead className="bg-gray-50">
                <tr>
                  {!showDeleted && (
                    <th className="px-6 py-4 w-12">
                      <input
                        type="checkbox"
                        checked={selectedCustomers.length === customersData?.data?.data?.length}
                        onChange={handleSelectAll}
                        className="w-4 h-4 text-purple-600 border-gray-300 rounded focus:ring-purple-500"
                      />
                    </th>
                  )}
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Customer
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Contact & Age
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Type & Join Date
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Balance
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Subscriptions
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Status
                  </th>
                  <th className="px-6 py-4 text-right text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Actions
                  </th>
                </tr>
              </thead>
              <tbody className="bg-white divide-y divide-gray-200">
                {customersData?.data?.data?.map((customer) => (
                  <tr key={customer.id} className="hover:bg-gray-50 transition-colors">
                    {!showDeleted && (
                      <td className="px-6 py-4 whitespace-nowrap">
                        <input
                          type="checkbox"
                          checked={selectedCustomers.includes(customer.id)}
                          onChange={() => handleSelectCustomer(customer.id)}
                          className="w-4 h-4 text-purple-600 border-gray-300 rounded focus:ring-purple-500"
                        />
                      </td>
                    )}
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-3">
                        <div className="h-10 w-10 rounded-full bg-purple-100 flex items-center justify-center">
                          <Users className="h-5 w-5 text-purple-600" />
                        </div>
                        <div>
                          <div className="text-sm font-medium text-gray-900">{customer.name}</div>
                          <div className="text-sm text-gray-500">Code: {customer.customer_code}</div>
                        </div>
                      </div>
                    </td>
                    <td className="px-6 py-4">
                      <div className="text-sm text-gray-900">{customer.phone}</div>
                      {customer.alternate_phone && (
                        <div className="text-sm text-gray-500">{customer.alternate_phone}</div>
                      )}
                      <div className="flex items-center gap-1 mt-1 text-xs text-gray-500">
                        <Calendar className="h-3 w-3" />
                        {getCustomerAgeDays(customer.join_date)} days old
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <span className={`badge ${customer.customer_type === 'retail' ? 'badge-info' : 'badge-warning'}`}>
                        {customer.customer_type}
                      </span>
                      <div className="text-xs text-gray-500 mt-1">
                        Joined: {new Date(customer.join_date).toLocaleDateString('en-IN')}
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-1">
                        <IndianRupee className="h-4 w-4 text-gray-400" />
                        <span className={`text-sm font-medium ${getBalanceColor(customer.current_balance || 0)}`}>
                          {formatCurrency(Math.abs(customer.current_balance || 0))}
                        </span>
                      </div>
                      {(customer.current_balance || 0) > 0 && (
                        <div className="text-xs text-red-600">Outstanding</div>
                      )}
                      {(customer.current_balance || 0) < 0 && (
                        <div className="text-xs text-green-600">Advance</div>
                      )}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-2">
                        <Calendar className="h-4 w-4 text-blue-500" />
                        <span className="text-sm font-medium text-gray-900">
                          {customer.subscriptions_count || 0}
                        </span>
                      </div>
                      <div className="text-xs text-gray-500">
                        {customer.subscriptions_count === 0 ? 'No subscriptions' : 
                         customer.subscriptions_count === 1 ? '1 subscription' : 
                         `${customer.subscriptions_count} subscriptions`}
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      {!showDeleted ? (
                        <button
                          onClick={() => handleToggleStatus(customer)}
                          disabled={toggleStatusMutation.isPending}
                          className={`inline-flex items-center gap-1 px-3 py-1 rounded-lg text-sm font-medium transition-colors ${
                            customer.is_active
                              ? 'bg-green-100 text-green-700 hover:bg-green-200'
                              : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
                          }`}
                        >
                          {customer.is_active ? (
                            <>
                              <CheckCircle className="h-4 w-4" />
                              Active
                            </>
                          ) : (
                            <>
                              <XCircle className="h-4 w-4" />
                              Inactive
                            </>
                          )}
                        </button>
                      ) : (
                        <span className="inline-flex items-center gap-1 px-3 py-1 rounded-lg text-sm font-medium bg-red-100 text-red-700">
                          <Trash2 className="h-4 w-4" />
                          Deleted
                        </span>
                      )}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                      <div className="flex items-center justify-end gap-2">
                        {showDeleted ? (
                          <button
                            onClick={() => handleRestore(customer.id)}
                            disabled={restoringId === customer.id}
                            className="p-2 text-green-600 hover:bg-green-50 rounded-lg transition-colors disabled:opacity-50"
                            title="Restore customer"
                          >
                            {restoringId === customer.id ? (
                              <Loader2 className="h-4 w-4 animate-spin" />
                            ) : (
                              <RotateCcw className="h-4 w-4" />
                            )}
                          </button>
                        ) : (
                          <>
                            <Link
                              to={`/customers/${customer.id}`}
                              className="p-2 text-purple-600 hover:bg-purple-50 rounded-lg transition-colors"
                              title="View customer details"
                            >
                              <Eye className="h-4 w-4" />
                            </Link>
                            <button
                              onClick={() => handleViewHistory(customer)}
                              className="p-2 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors"
                              title="View change history"
                            >
                              <History className="h-4 w-4" />
                            </button>
                            {hasBranchContext && (
                            <button
                              onClick={() => handleEdit(customer)}
                              className="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                              title="Edit customer"
                            >
                              <Edit2 className="h-4 w-4" />
                            </button>
                            )}
                            {hasBranchContext && (
                            <button
                              onClick={() => handleDelete(customer.id)}
                              disabled={deletingId === customer.id}
                              className="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors disabled:opacity-50"
                              title="Delete customer"
                            >
                              {deletingId === customer.id ? (
                                <Loader2 className="h-4 w-4 animate-spin" />
                              ) : (
                                <Trash2 className="h-4 w-4" />
                              )}
                            </button>
                            )}
                          </>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Pagination */}
      {customersData?.data && customersData.data.last_page > 1 && (
        <div className="flex items-center justify-between bg-white border border-gray-200 rounded-xl p-4">
          <div className="text-sm text-gray-600">
            Showing {customersData.data.from} to {customersData.data.to} of {customersData.data.total} customers
          </div>
          <div className="flex gap-2">
            <button
              onClick={() => setCurrentPage(p => Math.max(1, p - 1))}
              disabled={currentPage === 1}
              className="btn-secondary btn-sm disabled:opacity-50"
            >
              <ChevronLeft className="h-4 w-4" />
              Previous
            </button>
            <span className="px-4 py-2 text-sm font-medium text-gray-700">
              Page {currentPage} of {customersData.data.last_page}
            </span>
            <button
              onClick={() => setCurrentPage(p => Math.min(customersData.data.last_page, p + 1))}
              disabled={currentPage === customersData.data.last_page}
              className="btn-secondary btn-sm disabled:opacity-50"
            >
              Next
              <ChevronRight className="h-4 w-4" />
            </button>
          </div>
        </div>
      )}

      {/* Edit Modal */}
      {editingCustomer && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50 pointer-events-none">
          <div className="bg-white rounded-xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto pointer-events-auto">
            <div className="p-6 border-b border-gray-200">
              <div className="flex items-center justify-between">
                <div>
                  <h3 className="text-xl font-bold text-gray-900">Edit Customer</h3>
                  {editingCustomer.current_balance !== undefined && editingCustomer.current_balance !== 0 && (
                    <div className="mt-2 flex items-center gap-2">
                      <span className="text-sm text-gray-600">Current Balance:</span>
                      <span className={`text-sm font-semibold ${getBalanceColor(editingCustomer.current_balance)}`}>
                        {formatCurrency(Math.abs(editingCustomer.current_balance))}
                        {editingCustomer.current_balance > 0 && ' (Outstanding)'}
                        {editingCustomer.current_balance < 0 && ' (Advance)'}
                      </span>
                    </div>
                  )}
                </div>
                <button
                  onClick={() => {
                    setEditingCustomer(null)
                    resetEdit()
                  }}
                  className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
                >
                  <X className="h-5 w-5 text-gray-500" />
                </button>
              </div>
            </div>
            <form onSubmit={handleSubmitEdit(onEditSubmit)} className="p-6 space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Customer Name *
                  </label>
                  <input
                    {...registerEdit('name')}
                    type="text"
                    className="input"
                    placeholder="Enter customer name"
                  />
                  {errorsEdit.name && (
                    <p className="text-red-600 text-sm mt-1">{errorsEdit.name.message}</p>
                  )}
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Phone Number *
                  </label>
                  <input
                    {...registerEdit('phone')}
                    type="text"
                    className="input"
                    placeholder="10-digit phone number"
                    maxLength={10}
                  />
                  {errorsEdit.phone && (
                    <p className="text-red-600 text-sm mt-1">{errorsEdit.phone.message}</p>
                  )}
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Alternate Phone
                  </label>
                  <input
                    {...registerEdit('alternate_phone')}
                    type="text"
                    className="input"
                    placeholder="10-digit phone number"
                    maxLength={10}
                  />
                  {errorsEdit.alternate_phone && (
                    <p className="text-red-600 text-sm mt-1">{errorsEdit.alternate_phone.message}</p>
                  )}
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Customer Type *
                  </label>
                  <select {...registerEdit('customer_type')} className="input">
                    <option value="retail">Retail</option>
                    <option value="wholesale">Wholesale</option>
                  </select>
                  {errorsEdit.customer_type && (
                    <p className="text-red-600 text-sm mt-1">{errorsEdit.customer_type.message}</p>
                  )}
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Customer Age (Days)
                  </label>
                  <input
                    {...registerEdit('customer_age_days')}
                    type="number"
                    className="input"
                    placeholder="e.g., 70 (optional)"
                    min="0"
                  />
                  {errorsEdit.customer_age_days && (
                    <p className="text-red-600 text-sm mt-1">{errorsEdit.customer_age_days.message}</p>
                  )}
                  <p className="text-xs text-gray-500 mt-1">
                    Enter days to update join date, or leave empty to keep current
                  </p>
                </div>

                <div className="md:col-span-2">
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Address *
                  </label>
                  <textarea
                    {...registerEdit('address')}
                    className="input"
                    rows={3}
                    placeholder="Enter complete address"
                  />
                  {errorsEdit.address && (
                    <p className="text-red-600 text-sm mt-1">{errorsEdit.address.message}</p>
                  )}
                </div>
              </div>

              <div className="flex gap-3 justify-end pt-4 border-t border-gray-200">
                <button
                  type="button"
                  onClick={() => {
                    setEditingCustomer(null)
                    resetEdit()
                  }}
                  className="btn-secondary btn-md"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={updateMutation.isPending}
                  className="btn-primary btn-md flex items-center gap-2"
                >
                  {updateMutation.isPending ? (
                    <>
                      <Loader2 className="h-4 w-4 animate-spin" />
                      Updating...
                    </>
                  ) : (
                    <>
                      <Save className="h-4 w-4" />
                      Update Customer
                    </>
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* View Customer Modal */}
      {viewingCustomer && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
          <div className="bg-white rounded-xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div className="p-6 border-b border-gray-200">
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-3">
                  <div className="h-12 w-12 rounded-full bg-purple-100 flex items-center justify-center">
                    <Users className="h-6 w-6 text-purple-600" />
                  </div>
                  <div>
                    <h3 className="text-xl font-bold text-gray-900">{viewingCustomer.name}</h3>
                    <p className="text-sm text-gray-500">Code: {viewingCustomer.customer_code}</p>
                  </div>
                </div>
                <button
                  onClick={() => setViewingCustomer(null)}
                  className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
                >
                  <X className="h-5 w-5 text-gray-500" />
                </button>
              </div>
            </div>
            
            <div className="p-6 space-y-6">
              {/* Basic Information */}
              <div>
                <h4 className="text-sm font-semibold text-gray-700 uppercase tracking-wider mb-3">Basic Information</h4>
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <p className="text-xs text-gray-500 mb-1">Customer Type</p>
                    <span className={`badge ${viewingCustomer.customer_type === 'retail' ? 'badge-info' : 'badge-warning'}`}>
                      {viewingCustomer.customer_type}
                    </span>
                  </div>
                  <div>
                    <p className="text-xs text-gray-500 mb-1">Status</p>
                    <span className={`badge ${viewingCustomer.is_active ? 'badge-success' : 'badge-secondary'}`}>
                      {viewingCustomer.is_active ? 'Active' : 'Inactive'}
                    </span>
                  </div>
                </div>
              </div>

              {/* Contact Information */}
              <div>
                <h4 className="text-sm font-semibold text-gray-700 uppercase tracking-wider mb-3">Contact Information</h4>
                <div className="space-y-3">
                  <div>
                    <p className="text-xs text-gray-500 mb-1">Primary Phone</p>
                    <p className="text-sm font-medium text-gray-900">{viewingCustomer.phone}</p>
                  </div>
                  {viewingCustomer.alternate_phone && (
                    <div>
                      <p className="text-xs text-gray-500 mb-1">Alternate Phone</p>
                      <p className="text-sm font-medium text-gray-900">{viewingCustomer.alternate_phone}</p>
                    </div>
                  )}
                  <div>
                    <p className="text-xs text-gray-500 mb-1">Address</p>
                    <p className="text-sm text-gray-900">{viewingCustomer.address}</p>
                  </div>
                </div>
              </div>

              {/* Account Information */}
              <div>
                <h4 className="text-sm font-semibold text-gray-700 uppercase tracking-wider mb-3">Account Information</h4>
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <p className="text-xs text-gray-500 mb-1">Join Date</p>
                    <div className="flex items-center gap-2">
                      <Calendar className="h-4 w-4 text-gray-400" />
                      <p className="text-sm font-medium text-gray-900">
                        {new Date(viewingCustomer.join_date).toLocaleDateString('en-IN', { 
                          day: 'numeric', 
                          month: 'long', 
                          year: 'numeric' 
                        })}
                      </p>
                    </div>
                  </div>
                  <div>
                    <p className="text-xs text-gray-500 mb-1">Customer Age</p>
                    <p className="text-sm font-medium text-gray-900">
                      {getCustomerAgeDays(viewingCustomer.join_date)} days
                    </p>
                  </div>
                  <div>
                    <p className="text-xs text-gray-500 mb-1">Account Created</p>
                    <p className="text-sm text-gray-900">
                      {new Date(viewingCustomer.created_at).toLocaleDateString('en-IN')}
                    </p>
                  </div>
                  <div>
                    <p className="text-xs text-gray-500 mb-1">Last Updated</p>
                    <p className="text-sm text-gray-900">
                      {new Date(viewingCustomer.updated_at).toLocaleDateString('en-IN')}
                    </p>
                  </div>
                </div>
              </div>

              {/* Balance Information */}
              {viewingCustomer.current_balance !== undefined && (
                <div>
                  <h4 className="text-sm font-semibold text-gray-700 uppercase tracking-wider mb-3">Balance Information</h4>
                  <div className="bg-gray-50 rounded-lg p-4">
                    <div className="flex items-center justify-between">
                      <span className="text-sm text-gray-600">Current Balance</span>
                      <div className="flex items-center gap-2">
                        <IndianRupee className="h-5 w-5 text-gray-400" />
                        <span className={`text-lg font-bold ${getBalanceColor(viewingCustomer.current_balance)}`}>
                          {formatCurrency(Math.abs(viewingCustomer.current_balance))}
                        </span>
                      </div>
                    </div>
                    {viewingCustomer.current_balance > 0 && (
                      <p className="text-xs text-red-600 mt-2">Outstanding amount to be collected</p>
                    )}
                    {viewingCustomer.current_balance < 0 && (
                      <p className="text-xs text-green-600 mt-2">Advance payment received</p>
                    )}
                    {viewingCustomer.current_balance === 0 && (
                      <p className="text-xs text-gray-500 mt-2">No outstanding balance</p>
                    )}
                  </div>
                </div>
              )}

              {/* Branch Information */}
              {viewingCustomer.branch && (
                <div>
                  <h4 className="text-sm font-semibold text-gray-700 uppercase tracking-wider mb-3">Branch</h4>
                  <div className="flex items-center gap-2">
                    <Building2 className="h-4 w-4 text-gray-400" />
                    <p className="text-sm font-medium text-gray-900">{viewingCustomer.branch.name}</p>
                  </div>
                </div>
              )}
            </div>

            <div className="p-6 border-t border-gray-200 flex justify-end gap-3">
              <button
                onClick={() => setViewingCustomer(null)}
                className="btn-secondary btn-md"
              >
                Close
              </button>
              {viewingCustomer && (
                <Link
                  to={`/customers/${viewingCustomer.id}/ledger`}
                  className="btn-secondary btn-md"
                  onClick={() => setViewingCustomer(null)}
                >
                  Open Ledger
                </Link>
              )}
              <button
                onClick={() => {
                  handleEdit(viewingCustomer)
                  setViewingCustomer(null)
                }}
                className="btn-primary btn-md flex items-center gap-2"
              >
                <Edit2 className="h-4 w-4" />
                Edit Customer
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Deletion Error Modal */}
      {deletionError && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
          <div className="bg-white rounded-xl shadow-2xl max-w-lg w-full">
            <div className="p-6 border-b border-gray-200">
              <div className="flex items-center gap-3">
                <div className="p-3 bg-red-100 rounded-lg">
                  <AlertCircle className="h-6 w-6 text-red-600" />
                </div>
                <div>
                  <h3 className="text-xl font-bold text-gray-900">Cannot Delete Customer</h3>
                  <p className="text-sm text-gray-600 mt-1">{deletionError.message}</p>
                </div>
              </div>
            </div>
            <div className="p-6">
              {deletionError.code === 'HAS_ACTIVE_SUBSCRIPTIONS' && (
                <div className="space-y-3">
                  <p className="text-sm text-gray-700">
                    This customer has <strong>{deletionError.details?.active_subscriptions}</strong> active subscription(s).
                  </p>
                  <p className="text-sm text-gray-600">
                    Please deactivate all subscriptions before deleting this customer.
                  </p>
                </div>
              )}
              {deletionError.code === 'HAS_PENDING_DELIVERIES' && (
                <div className="space-y-3">
                  <p className="text-sm text-gray-700">
                    This customer has <strong>{deletionError.details?.pending_deliveries}</strong> pending or assigned delivery(ies).
                  </p>
                  <p className="text-sm text-gray-600">
                    Please complete or cancel all pending deliveries before deleting this customer.
                  </p>
                </div>
              )}
              {deletionError.code === 'HAS_OUTSTANDING_BALANCE' && (
                <div className="space-y-3">
                  <p className="text-sm text-gray-700">
                    This customer has an outstanding balance of <strong className="text-red-600">{formatCurrency(deletionError.details?.outstanding_balance)}</strong>.
                  </p>
                  <p className="text-sm text-gray-600">
                    Please settle the balance before deleting this customer.
                  </p>
                </div>
              )}
              {deletionError.code === 'HAS_ADVANCE_BALANCE' && (
                <div className="space-y-3">
                  <p className="text-sm text-gray-700">
                    This customer has an advance balance of <strong className="text-green-600">{formatCurrency(deletionError.details?.advance_balance)}</strong>.
                  </p>
                  <p className="text-sm text-gray-600">
                    Please refund or adjust the balance before deleting this customer.
                  </p>
                </div>
              )}
              {deletionError.code === 'HAS_UNPAID_INVOICES' && (
                <div className="space-y-3">
                  <p className="text-sm text-gray-700">
                    This customer has <strong>{deletionError.details?.unpaid_invoices}</strong> unpaid invoice(s).
                  </p>
                  <p className="text-sm text-gray-600">
                    Please settle or cancel all unpaid invoices before deleting this customer.
                  </p>
                </div>
              )}
            </div>
            <div className="p-6 border-t border-gray-200 flex justify-end">
              <button
                onClick={() => setDeletionError(null)}
                className="btn-primary btn-md"
              >
                Got it
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Confirmation Dialog Modal */}
      {confirmDialog?.isOpen && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
          <div className="bg-white rounded-xl shadow-2xl max-w-md w-full">
            <div className="p-6">
              <div className="flex items-start gap-4">
                <div className={`flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center ${
                  confirmDialog.type === 'delete' 
                    ? 'bg-red-100' 
                    : 'bg-green-100'
                }`}>
                  {confirmDialog.type === 'delete' ? (
                    <AlertCircle className="h-6 w-6 text-red-600" />
                  ) : (
                    <RotateCcw className="h-6 w-6 text-green-600" />
                  )}
                </div>
                <div className="flex-1">
                  <h3 className="text-lg font-bold text-gray-900 mb-2">
                    {confirmDialog.title}
                  </h3>
                  <p className="text-gray-600">
                    {confirmDialog.message}
                  </p>
                </div>
              </div>
            </div>
            <div className="px-6 pb-6 flex gap-3 justify-end">
              <button
                onClick={() => setConfirmDialog(null)}
                className="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors font-medium"
              >
                Cancel
              </button>
              <button
                onClick={confirmDialog.onConfirm}
                className={`px-4 py-2 rounded-lg text-white font-medium transition-colors ${
                  confirmDialog.type === 'delete'
                    ? 'bg-red-600 hover:bg-red-700'
                    : 'bg-green-600 hover:bg-green-700'
                }`}
              >
                {confirmDialog.type === 'delete' ? 'Delete' : 'Restore'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Customer History Modal - Compact Design */}
      {viewingHistory && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50 overflow-y-auto">
          <div className="bg-white rounded-lg shadow-2xl max-w-5xl w-full my-8">
            {/* Compact Header */}
            <div className="flex items-center justify-between px-4 py-3 border-b border-gray-200 bg-gray-50">
              <div className="flex items-center gap-2">
                <History className="h-5 w-5 text-amber-600" />
                <div>
                  <h3 className="font-bold text-gray-900">Change History</h3>
                  <p className="text-xs text-gray-600">{viewingHistory.name}</p>
                </div>
              </div>
              <button
                onClick={() => {
                  setViewingHistory(null)
                  setHistoryData([])
                }}
                className="p-1.5 hover:bg-gray-200 rounded transition-colors"
              >
                <X className="h-4 w-4 text-gray-500" />
              </button>
            </div>

            {/* History Content - Table Format */}
            <div className="max-h-[70vh] overflow-y-auto">
              {loadingHistory ? (
                <div className="flex items-center justify-center py-12">
                  <Loader2 className="h-8 w-8 animate-spin text-amber-600" />
                </div>
              ) : historyData.length === 0 ? (
                <div className="text-center py-12">
                  <History className="h-12 w-12 text-gray-300 mx-auto mb-3" />
                  <p className="text-gray-500">No change history found</p>
                  <p className="text-xs text-gray-400 mt-1">Changes will appear here once the customer data is modified</p>
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-sm">
                    <thead className="bg-gray-50 border-b border-gray-200 sticky top-0">
                      <tr>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700 w-32">Date & Time</th>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700 w-36">Changed By</th>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700 w-24">Action</th>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700">Changes</th>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700 w-28">IP Address</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200">
                      {historyData.map((entry) => (
                        <tr key={entry.id} className="hover:bg-gray-50 transition-colors">
                          {/* Date & Time */}
                          <td className="px-3 py-2 align-top">
                            <div className="text-xs">
                              <div className="font-medium text-gray-900" title={entry.created_at}>
                                {new Date(entry.created_at).toLocaleDateString('en-US', { 
                                  month: 'short', 
                                  day: 'numeric',
                                  year: 'numeric'
                                })}
                              </div>
                              <div className="text-gray-500">
                                {new Date(entry.created_at).toLocaleTimeString('en-US', { 
                                  hour: '2-digit', 
                                  minute: '2-digit'
                                })}
                              </div>
                              <div className="text-gray-400 text-[10px] mt-0.5">
                                {entry.created_at_human}
                              </div>
                            </div>
                          </td>
                          
                          {/* Changed By */}
                          <td className="px-3 py-2 align-top">
                            <div className="flex items-start gap-1.5">
                              <User className="h-3.5 w-3.5 text-gray-400 mt-0.5 flex-shrink-0" />
                              <div className="text-xs">
                                <div className="font-medium text-gray-900">{entry.changed_by?.name || 'System'}</div>
                                {entry.changed_by?.phone && (
                                  <div className="text-gray-500 text-[10px]">{entry.changed_by.phone}</div>
                                )}
                              </div>
                            </div>
                          </td>
                          
                          {/* Action */}
                          <td className="px-3 py-2 align-top">
                            <div className="flex items-center gap-1.5">
                              <div className={`flex-shrink-0 w-6 h-6 rounded flex items-center justify-center ${
                                entry.action === 'created' ? 'bg-green-100' :
                                entry.action === 'updated' ? 'bg-blue-100' :
                                entry.action === 'deleted' ? 'bg-red-100' :
                                entry.action === 'restored' ? 'bg-purple-100' :
                                'bg-amber-100'
                              }`}>
                                {entry.action === 'created' ? <Plus className="h-3.5 w-3.5 text-green-600" /> :
                                 entry.action === 'updated' ? <Edit2 className="h-3.5 w-3.5 text-blue-600" /> :
                                 entry.action === 'deleted' ? <Trash2 className="h-3.5 w-3.5 text-red-600" /> :
                                 entry.action === 'restored' ? <RotateCcw className="h-3.5 w-3.5 text-purple-600" /> :
                                 <AlertCircle className="h-3.5 w-3.5 text-amber-600" />}
                              </div>
                              <span className={`text-xs font-medium capitalize ${
                                entry.action === 'created' ? 'text-green-700' :
                                entry.action === 'updated' ? 'text-blue-700' :
                                entry.action === 'deleted' ? 'text-red-700' :
                                entry.action === 'restored' ? 'text-purple-700' :
                                'text-amber-700'
                              }`}>
                                {entry.action}
                              </span>
                            </div>
                          </td>
                          
                          {/* Changes */}
                          <td className="px-3 py-2 align-top">
                            {entry.formatted_changes && entry.formatted_changes.length > 0 ? (
                              <div className="space-y-1.5">
                                {entry.formatted_changes.map((change: any, changeIndex: number) => (
                                  <div key={changeIndex} className="text-xs">
                                    <span className="font-medium text-gray-700">{change.label}:</span>
                                    <div className="flex items-center gap-1.5 mt-0.5">
                                      <span className="text-red-600 line-through text-[11px]">
                                        {change.old_value !== null && change.old_value !== undefined ? String(change.old_value) : '(empty)'}
                                      </span>
                                      <ArrowRight className="h-3 w-3 text-gray-400 flex-shrink-0" />
                                      <span className="text-green-600 font-medium text-[11px]">
                                        {change.new_value !== null && change.new_value !== undefined ? String(change.new_value) : '(empty)'}
                                      </span>
                                    </div>
                                  </div>
                                ))}
                              </div>
                            ) : (
                              <span className="text-xs text-gray-400 italic">No field changes recorded</span>
                            )}
                          </td>
                          
                          {/* IP Address */}
                          <td className="px-3 py-2 align-top">
                            <span className="text-xs text-gray-500 font-mono">
                              {entry.ip_address || '-'}
                            </span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>

            {/* Compact Footer */}
            <div className="px-4 py-2.5 border-t border-gray-200 bg-gray-50 flex items-center justify-between">
              <div className="text-xs text-gray-600">
                {historyData.length} {historyData.length === 1 ? 'change' : 'changes'} recorded
              </div>
              <button
                onClick={() => {
                  setViewingHistory(null)
                  setHistoryData([])
                }}
                className="px-3 py-1.5 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded text-sm font-medium transition-colors"
              >
                Close
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
