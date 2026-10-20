import { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { getTodayLocal } from '@/utils/dateUtils'
import { Link } from 'react-router-dom'
// formatQuantity removed - using Number() directly for simpler rendering
import { formatCurrency } from '@/utils'
import { useAuthStore } from '@/store/authStore'
import { PortalDeliverySummary } from '@/components/portal/PortalDeliverySummary'
import { 
  Search, 
  Clock, 
  Truck, 
  CheckCircle, 
  XCircle, 
  AlertCircle,
  Plus,
  Play,
  Sun,
  Moon,
  Loader2,
  X,
  Users,
  UserPlus,
  Zap
} from 'lucide-react'
import apiService from '@/services/api'
import { DeliveryFilters, Delivery } from '@/types'
import toast from 'react-hot-toast'
import AssignmentModal from '@/components/delivery/AssignmentModal'
import BulkAssignmentModal from '@/components/delivery/BulkAssignmentModal'

export default function DeliveriesPage() {
  const queryClient = useQueryClient()
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner, hasAnyRole, canActInBranch } = useAuthStore()
  const [filters, setFilters] = useState<DeliveryFilters>({
    date: getTodayLocal(),
  })
  
  // Portal owners can view all deliveries in Portal Mode (no business context required)
  // Business owners always need business context
  const hasBusinessContext = isBusinessOwner ? !!selectedBusinessId : true
  
  // Check if user can create/assign deliveries (only portal_owner, business_owner, manager)
  // Actions are only available in Branch Mode (branch selected) - read-only in Portal/Business Mode
  const canManageDeliveries = hasAnyRole(['portal_owner', 'business_owner', 'manager']) && canActInBranch()
  const [searchTerm, setSearchTerm] = useState('')
  const [showGenerateDialog, setShowGenerateDialog] = useState(false)
  const [generateDate, setGenerateDate] = useState(getTodayLocal())
  const [generateSlot, setGenerateSlot] = useState<'morning' | 'evening' | 'both'>('both')
  
  // Assignment state
  const [showAssignmentModal, setShowAssignmentModal] = useState(false)
  const [showBulkAssignmentModal, setShowBulkAssignmentModal] = useState(false)
  const [selectedDelivery, setSelectedDelivery] = useState<Delivery | null>(null)
  const [selectedDeliveries, setSelectedDeliveries] = useState<string[]>([])

  const { data: deliveries, isLoading, isError, error } = useQuery({
    queryKey: ['deliveries', filters, selectedBranchId],
    queryFn: () => apiService.getDeliveries(filters, selectedBranchId ?? undefined),
    enabled: hasBusinessContext, // Only fetch when business context is available
    retry: 1,
  })

  // Generate deliveries mutation
  const generateMutation = useMutation({
    mutationFn: ({ date, slot }: { date: string; slot: 'morning' | 'evening' | 'both' }) => 
      apiService.generateDeliveries(date, slot, selectedBranchId ?? undefined),
    onSuccess: (response: any) => {
      const data = response.data
      queryClient.invalidateQueries({ queryKey: ['deliveries'] })
      setShowGenerateDialog(false)
      
      const slotText = generateSlot === 'both' ? 'both slots' : `${generateSlot} slot`
      toast.success(
        `Generated ${data.deliveries_created} deliveries for ${slotText} (Morning: ${data.morning}, Evening: ${data.evening})`
      )
    },
    onError: (error: any) => {
      toast.error('Failed to generate deliveries: ' + (error.response?.data?.message || error.message))
    }
  })

  const handleGenerateDeliveries = () => {
    generateMutation.mutate({ date: generateDate, slot: generateSlot })
  }

  // Auto-assignment mutation
  const autoAssignMutation = useMutation({
    mutationFn: (date: string) => apiService.autoAssignDeliveries(date),
    onSuccess: (response: any) => {
      queryClient.invalidateQueries({ queryKey: ['deliveries'] })
      const assignedCount = response.data?.assigned_count || 0
      toast.success(`Auto-assigned ${assignedCount} deliveries successfully`)
    },
    onError: (error: any) => {
      toast.error('Failed to auto-assign deliveries: ' + (error.response?.data?.message || error.message))
    }
  })

  const handleAutoAssign = () => {
    autoAssignMutation.mutate(filters.date || getTodayLocal())
  }

  const handleAssignDelivery = (delivery: Delivery) => {
    setSelectedDelivery(delivery)
    setShowAssignmentModal(true)
  }

  const handleBulkAssign = () => {
    const pendingDeliveries = (deliveries as any)?.data?.data?.filter((d: Delivery) => d.status === 'pending') || []
    setSelectedDeliveries(pendingDeliveries.map((d: Delivery) => d.id))
    setShowBulkAssignmentModal(true)
  }

  // Removed unused functions handleDeliverySelect and handleBulkAssignSelected
  // These were declared but never used in the component

  const getStatusIcon = (status: string) => {
    switch (status) {
      case 'pending':
        return <Clock className="h-4 w-4 text-yellow-500" />
      case 'assigned':
        return <Truck className="h-4 w-4 text-blue-500" />
      case 'delivered':
        return <CheckCircle className="h-4 w-4 text-green-500" />
      case 'failed':
        return <XCircle className="h-4 w-4 text-red-500" />
      case 'cancelled':
        return <AlertCircle className="h-4 w-4 text-gray-500" />
      default:
        return null
    }
  }

  const getStatusBadge = (status: string) => {
    const baseClasses = 'badge'
    switch (status) {
      case 'pending':
        return `${baseClasses} badge-warning`
      case 'assigned':
        return `${baseClasses} badge-info`
      case 'delivered':
        return `${baseClasses} badge-success`
      case 'failed':
        return `${baseClasses} badge-danger`
      case 'cancelled':
        return `${baseClasses} bg-gray-100 text-gray-800`
      default:
        return baseClasses
    }
  }

  // Mode detection for portal/business summary
  const shouldShowSummary = (isPortalOwner || isBusinessOwner) && !selectedBranchId

  // If in summary mode, show portal summary component
  if (shouldShowSummary && (deliveries as any)?.data?.mode === 'portal_summary') {
    return (
      <div className="space-y-6">
        <div className="flex items-center justify-between mb-6">
          <div>
            <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
              <Truck className="h-8 w-8 text-primary-600" />
              Deliveries Overview
            </h1>
            <p className="text-gray-600 mt-2">Platform-wide delivery status</p>
          </div>
        </div>
        <PortalDeliverySummary data={(deliveries as any).data} />
      </div>
    )
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex justify-between items-center">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Deliveries</h1>
          <p className="text-gray-600">Manage daily deliveries and assignments</p>
        </div>
        <div className="flex gap-3">
          {canManageDeliveries && (
            <>
              <button
                onClick={handleAutoAssign}
                disabled={autoAssignMutation.isPending}
                className="btn-secondary btn-md flex items-center gap-2"
              >
                {autoAssignMutation.isPending ? (
                  <Loader2 className="h-4 w-4 animate-spin" />
                ) : (
                  <Zap className="h-4 w-4" />
                )}
                Auto-Assign
              </button>
              <button
                onClick={handleBulkAssign}
                className="btn-secondary btn-md flex items-center gap-2"
              >
                <Users className="h-4 w-4" />
                Bulk Assign
              </button>
              <button
                onClick={() => {
                  // Sync dialog date with page filter date
                  setGenerateDate(filters.date || getTodayLocal())
                  setShowGenerateDialog(true)
                }}
                className="btn-secondary btn-md flex items-center gap-2"
              >
                <Play className="h-4 w-4" />
                Generate Deliveries
              </button>
              <Link to="/deliveries/new" className="btn-primary btn-md">
                <Plus className="h-4 w-4 mr-2" />
                New Delivery
              </Link>
            </>
          )}
        </div>
      </div>

      {/* Filters */}
      <div className="card">
        <div className="card-content p-4">
          <div className="flex flex-col sm:flex-row gap-4">
            <div className="flex-1">
              <div className="relative">
                <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-gray-400" />
                <input
                  type="text"
                  name="search"
                  id="search"
                  placeholder="Search customers..."
                  className="input pl-10"
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                />
              </div>
            </div>
            <div className="flex gap-2">
              <input
                type="date"
                className="input"
                value={filters.date}
                onChange={(e) => setFilters({ ...filters, date: e.target.value })}
              />
              <select
                className="input"
                value={filters.status || ''}
                onChange={(e) => setFilters({ ...filters, status: e.target.value || undefined })}
              >
                <option value="">All Status</option>
                <option value="pending">Pending</option>
                <option value="assigned">Assigned</option>
                <option value="delivered">Delivered</option>
                <option value="failed">Failed</option>
                <option value="cancelled">Cancelled</option>
              </select>
              <select
                className="input"
                value={filters.delivery_slot || ''}
                onChange={(e) => setFilters({ ...filters, delivery_slot: e.target.value || undefined })}
              >
                <option value="">All Slots</option>
                <option value="morning">Morning</option>
                <option value="evening">Evening</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      {/* Deliveries List */}
      <div className="card">
        <div className="card-content p-0">
          {!hasBusinessContext ? (
            <div className="p-8 text-center">
              <AlertCircle className="h-12 w-12 text-yellow-500 mx-auto mb-4" />
              <p className="text-gray-900 font-medium mb-2">Business Context Required</p>
              <p className="text-gray-600">Please select a business using the business switcher above to view deliveries.</p>
            </div>
          ) : isLoading ? (
            <div className="p-12 text-center">
              <div className="animate-spin rounded-full h-16 w-16 border-b-4 border-primary-600 mx-auto mb-4"></div>
              <p className="text-lg text-gray-600">Loading deliveries...</p>
            </div>
          ) : isError ? (
            <div className="p-8 text-center">
              <AlertCircle className="h-16 w-16 text-red-500 mx-auto mb-4" />
              <p className="text-gray-900 font-semibold mb-2 text-xl">Failed to Load Deliveries</p>
              <p className="text-red-600 mb-4">
                {(error as any)?.response?.data?.message || (error as Error)?.message || 'An error occurred'}
              </p>
              <button
                onClick={() => queryClient.invalidateQueries({ queryKey: ['deliveries'] })}
                className="btn-primary btn-md"
              >
                Retry
              </button>
            </div>
          ) : (deliveries as any)?.data?.data?.length === 0 ? (
            <div className="p-12 text-center">
              <Truck className="h-20 w-20 text-gray-300 mx-auto mb-6" />
              <p className="text-xl font-semibold text-gray-900 mb-2">No Deliveries Found</p>
              <p className="text-gray-600 mb-6">No deliveries match your current filters for {filters.date || 'today'}.</p>
              {canManageDeliveries && (
                <button
                  onClick={() => {
                    // Sync dialog date with page filter date
                    setGenerateDate(filters.date || getTodayLocal())
                    setShowGenerateDialog(true)
                  }}
                  className="btn-primary btn-md inline-flex items-center gap-2"
                >
                  <Play className="h-4 w-4" />
                  Generate Deliveries
                </button>
              )}
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="min-w-full divide-y divide-gray-200">
                <thead className="bg-gray-50">
                  <tr>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                      Customer
                    </th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                      Product
                    </th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                      Quantity
                    </th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                      Amount
                    </th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                      Slot
                    </th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                      Status
                    </th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                      Assigned To
                    </th>
                    <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                      Actions
                    </th>
                  </tr>
                </thead>
                <tbody className="bg-white divide-y divide-gray-200">
                  {(deliveries as any)?.data?.data?.map((delivery: any, index: number) => (
                    <tr key={delivery.id || `delivery-${index}`} className="hover:bg-gray-50">
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div>
                          <div className="text-sm font-medium text-gray-900">
                            {delivery.customer?.name || delivery.customer?.data?.name || (
                              <span className="text-gray-400 italic">No customer data</span>
                            )}
                          </div>
                          <div className="text-sm text-gray-500">
                            {delivery.customer?.phone || delivery.customer?.data?.phone || ''}
                          </div>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="text-sm text-gray-900">
                          {delivery.product_variant?.name || delivery.product_variant?.data?.name || (
                            <span className="text-gray-400 italic">No product data</span>
                          )}
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="text-sm text-gray-900">
                          {delivery.package_quantity}
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="text-sm text-gray-900">
                          {formatCurrency(delivery.total_amount || 0)}
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        {delivery.delivery_slot ? (
                          <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                            delivery.delivery_slot === 'morning' 
                              ? 'bg-yellow-100 text-yellow-800' 
                              : 'bg-indigo-100 text-indigo-800'
                          }`}>
                            {delivery.delivery_slot === 'morning' ? (
                              <Sun className="h-3 w-3 mr-1" />
                            ) : (
                              <Moon className="h-3 w-3 mr-1" />
                            )}
                            {delivery.delivery_slot.charAt(0).toUpperCase() + delivery.delivery_slot.slice(1)}
                          </span>
                        ) : (
                          <span className="text-gray-400 italic text-xs">No slot</span>
                        )}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="flex items-center">
                          {getStatusIcon(delivery.status)}
                          <span className={`ml-2 ${getStatusBadge(delivery.status)} capitalize`}>
                            {delivery.status}
                          </span>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="text-sm text-gray-900">
                          {delivery.assigned_to?.name || (
                            <span className="text-gray-400 italic">Unassigned</span>
                          )}
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                        <div className="flex items-center justify-end space-x-2">
                          <Link
                            to={`/deliveries/${delivery.id}`}
                            className="text-primary-600 hover:text-primary-900"
                          >
                            View
                          </Link>
                          {canManageDeliveries && delivery.status === 'pending' && (
                            <button
                              onClick={() => handleAssignDelivery(delivery)}
                              className="text-blue-600 hover:text-blue-900 flex items-center"
                            >
                              <UserPlus className="h-4 w-4 mr-1" />
                              Assign
                            </button>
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
      </div>

      {/* Pagination would go here */}

      {/* Generate Deliveries Dialog */}
      {showGenerateDialog && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
          <div className="bg-white rounded-xl shadow-xl max-w-md w-full mx-4">
            <div className="p-6">
              <div className="flex items-center justify-between mb-6">
                <h3 className="text-lg font-semibold text-gray-900">Generate Deliveries</h3>
                <button
                  onClick={() => setShowGenerateDialog(false)}
                  className="text-gray-400 hover:text-gray-600"
                >
                  <X className="h-5 w-5" />
                </button>
              </div>

              <div className="space-y-4">
                {/* Date Selection */}
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Delivery Date
                  </label>
                  <input
                    type="date"
                    value={generateDate}
                    onChange={(e) => setGenerateDate(e.target.value)}
                    className="input w-full"
                    min={getTodayLocal()}
                  />
                </div>

                {/* Slot Selection */}
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Delivery Slot
                  </label>
                  <div className="grid grid-cols-3 gap-2">
                    <button
                      onClick={() => setGenerateSlot('morning')}
                      className={`p-3 rounded-lg border-2 flex items-center justify-center gap-2 ${
                        generateSlot === 'morning'
                          ? 'border-blue-500 bg-blue-50 text-blue-700'
                          : 'border-gray-200 hover:border-gray-300'
                      }`}
                    >
                      <Sun className="h-4 w-4" />
                      <span className="text-sm font-medium">Morning</span>
                    </button>
                    <button
                      onClick={() => setGenerateSlot('evening')}
                      className={`p-3 rounded-lg border-2 flex items-center justify-center gap-2 ${
                        generateSlot === 'evening'
                          ? 'border-blue-500 bg-blue-50 text-blue-700'
                          : 'border-gray-200 hover:border-gray-300'
                      }`}
                    >
                      <Moon className="h-4 w-4" />
                      <span className="text-sm font-medium">Evening</span>
                    </button>
                    <button
                      onClick={() => setGenerateSlot('both')}
                      className={`p-3 rounded-lg border-2 flex items-center justify-center gap-2 ${
                        generateSlot === 'both'
                          ? 'border-blue-500 bg-blue-50 text-blue-700'
                          : 'border-gray-200 hover:border-gray-300'
                      }`}
                    >
                      <Truck className="h-4 w-4" />
                      <span className="text-sm font-medium">Both</span>
                    </button>
                  </div>
                </div>

                {/* Info Text */}
                <div className="bg-blue-50 border border-blue-200 rounded-lg p-3">
                  <p className="text-sm text-blue-700">
                    This will generate deliveries from active subscriptions for the selected date and slot(s).
                    Existing deliveries will be skipped to prevent duplicates.
                  </p>
                </div>
              </div>

              {/* Action Buttons */}
              <div className="flex justify-end gap-3 mt-6">
                <button
                  onClick={() => setShowGenerateDialog(false)}
                  className="btn-secondary btn-md"
                  disabled={generateMutation.isPending}
                >
                  Cancel
                </button>
                <button
                  onClick={handleGenerateDeliveries}
                  disabled={generateMutation.isPending}
                  className="btn-primary btn-md flex items-center gap-2"
                >
                  {generateMutation.isPending ? (
                    <Loader2 className="h-4 w-4 animate-spin" />
                  ) : (
                    <Play className="h-4 w-4" />
                  )}
                  {generateMutation.isPending ? 'Generating...' : 'Generate Deliveries'}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Assignment Modal */}
      {selectedDelivery && (
        <AssignmentModal
          delivery={selectedDelivery}
          isOpen={showAssignmentModal}
          onClose={() => {
            setShowAssignmentModal(false)
            setSelectedDelivery(null)
          }}
          onSuccess={() => {
            queryClient.invalidateQueries({ queryKey: ['deliveries'] })
          }}
        />
      )}

      {/* Bulk Assignment Modal */}
      <BulkAssignmentModal
        deliveryIds={selectedDeliveries}
        isOpen={showBulkAssignmentModal}
        onClose={() => {
          setShowBulkAssignmentModal(false)
          setSelectedDeliveries([])
        }}
        onSuccess={() => {
          queryClient.invalidateQueries({ queryKey: ['deliveries'] })
        }}
        branchId={selectedBranchId ?? undefined}
      />
    </div>
  )
}
