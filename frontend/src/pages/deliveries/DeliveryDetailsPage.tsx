import { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { useParams, Link } from 'react-router-dom'
import { formatQuantity } from '@/utils/formatQuantity'
import { 
  ArrowLeft, 
  Clock, 
  Truck, 
  CheckCircle, 
  XCircle, 
  AlertCircle,
  User,
  Package,
  Calendar,
  Edit,
  Save,
  X,
  FileDown,
  UserPlus,
  UserCheck
} from 'lucide-react'
import apiService from '@/services/api'
import { Delivery } from '@/types'
import toast from 'react-hot-toast'
import { useAuthStore } from '@/store/authStore'
import AssignmentModal from '@/components/delivery/AssignmentModal'
import { formatIndianDate } from '@/lib/dateUtils'


export default function DeliveryDetailsPage() {
  const { id } = useParams<{ id: string }>()
  const queryClient = useQueryClient()
  const { hasAnyRole } = useAuthStore()
  const canManageDeliveries = hasAnyRole(['portal_owner', 'business_owner', 'manager'])
  const [isEditing, setIsEditing] = useState(false)
  const [editData, setEditData] = useState({
    status: '',
    delivered_quantity: 0,
    gps_latitude: '',
    gps_longitude: '',
    delivery_note: ''
  })
  
  // Assignment state
  const [showAssignmentModal, setShowAssignmentModal] = useState(false)
  const [showReassignmentModal, setShowReassignmentModal] = useState(false)

  // Fetch delivery details
  const { data: delivery, isLoading } = useQuery<Delivery>({
    queryKey: ['delivery', id],
    queryFn: () => apiService.getDelivery(id!),
    enabled: !!id,
  })

  // Update delivery mutation
  const updateMutation = useMutation({
    mutationFn: (data: any) => apiService.updateDelivery(id!, data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['delivery', id] })
      queryClient.invalidateQueries({ queryKey: ['deliveries'] })
      setIsEditing(false)
      toast.success('Delivery updated successfully')
    },
  })

  // Remove unused assign mutation

  const handleStatusChange = (newStatus: string) => {
    updateMutation.mutate({ status: newStatus })
  }

  const handleSave = () => {
    updateMutation.mutate(editData)
  }

  const handleCancel = () => {
    setIsEditing(false)
    setEditData({
      status: delivery?.status || '',
      delivered_quantity: delivery?.delivered_package_count || delivery?.package_quantity || 0,
      gps_latitude: delivery?.gps_latitude?.toString() || '',
      gps_longitude: delivery?.gps_longitude?.toString() || '',
      delivery_note: delivery?.delivery_note || ''
    })
  }

  // PDF download function
  const handleDownloadPDF = async () => {
    try {
      const response = await apiService.getDeliveryPDF(id!)
      const blob = new Blob([response.data], { type: 'application/pdf' })
      const url = window.URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `delivery-receipt-${id}.pdf`
      link.click()
      window.URL.revokeObjectURL(url)
      toast.success('Delivery receipt PDF downloaded successfully')
    } catch (error: any) {
      toast.error('Failed to download PDF: ' + (error.response?.data?.message || error.message))
    }
  }

  const getStatusIcon = (status: string) => {
    switch (status) {
      case 'pending':
        return <Clock className="h-5 w-5 text-yellow-500" />
      case 'assigned':
        return <Truck className="h-5 w-5 text-blue-500" />
      case 'delivered':
        return <CheckCircle className="h-5 w-5 text-green-500" />
      case 'failed':
        return <XCircle className="h-5 w-5 text-red-500" />
      case 'cancelled':
        return <AlertCircle className="h-5 w-5 text-gray-500" />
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

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-primary-600"></div>
      </div>
    )
  }

  if (!delivery) {
    return (
      <div className="text-center py-12">
        <AlertCircle className="h-12 w-12 text-gray-400 mx-auto mb-4" />
        <h3 className="text-lg font-medium text-gray-900 mb-2">Delivery not found</h3>
        <p className="text-gray-600 mb-4">The delivery you're looking for doesn't exist.</p>
        <Link to="/deliveries" className="btn-primary">
          <ArrowLeft className="h-4 w-4 mr-2" />
          Back to Deliveries
        </Link>
      </div>
    )
  }

  const deliveryData = delivery

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div className="flex items-center space-x-4">
          <Link to="/deliveries" className="btn-secondary">
            <ArrowLeft className="h-4 w-4 mr-2" />
            Back to Deliveries
          </Link>
          <div>
            <h1 className="text-2xl font-bold text-gray-900">Delivery Details</h1>
            <p className="text-gray-600">Manage delivery status and details</p>
          </div>
        </div>
        <div className="flex items-center space-x-2">
          <button
            onClick={handleDownloadPDF}
            className="btn-secondary"
          >
            <FileDown className="h-4 w-4 mr-2" />
            Download Receipt
          </button>
          {!isEditing ? (
            <button
              onClick={() => setIsEditing(true)}
              className="btn-primary"
            >
              <Edit className="h-4 w-4 mr-2" />
              Edit Delivery
            </button>
          ) : (
            <div className="flex space-x-2">
              <button
                onClick={handleSave}
                disabled={updateMutation.isPending}
                className="btn-primary"
              >
                <Save className="h-4 w-4 mr-2" />
                {updateMutation.isPending ? 'Saving...' : 'Save'}
              </button>
              <button
                onClick={handleCancel}
                className="btn-secondary"
              >
                <X className="h-4 w-4 mr-2" />
                Cancel
              </button>
            </div>
          )}
        </div>
      </div>

      {/* Delivery Information */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Customer Information */}
        <div className="card">
          <div className="card-header">
            <h3 className="card-title">
              <User className="h-5 w-5 mr-2" />
              Customer Information
            </h3>
          </div>
          <div className="card-content">
            <div className="space-y-4">
              <div>
                <label className="text-sm font-medium text-gray-500">Customer Name</label>
                <p className="text-gray-900">{deliveryData.customer?.name}</p>
              </div>
              <div>
                <label className="text-sm font-medium text-gray-500">Phone Number</label>
                <p className="text-gray-900">{deliveryData.customer?.phone}</p>
              </div>
              <div>
                <label className="text-sm font-medium text-gray-500">Address</label>
                <p className="text-gray-900">{deliveryData.customer?.address}</p>
              </div>
            </div>
          </div>
        </div>

        {/* Product Information */}
        <div className="card">
          <div className="card-header">
            <h3 className="card-title">
              <Package className="h-5 w-5 mr-2" />
              Product Information
            </h3>
          </div>
          <div className="card-content">
            <div className="space-y-4">
              <div>
                <label className="text-sm font-medium text-gray-500">Product</label>
                <p className="text-gray-900">{deliveryData.product_variant?.name}</p>
                {deliveryData.product_variant?.content_quantity && (
                  <p className="text-xs text-gray-500 mt-1">
                    {deliveryData.product_variant.content_quantity}{deliveryData.content_unit_short || 'units'} per package
                  </p>
                )}
              </div>
              <div>
                <label className="text-sm font-medium text-gray-500">Delivery Quantity</label>
                {deliveryData.total_content_quantity && deliveryData.content_unit_short && deliveryData.product_variant?.content_quantity ? (
                  <div className="text-gray-900">
                    <div className="flex items-baseline gap-2">
                      <span className="text-lg font-semibold text-blue-600">{deliveryData.package_quantity}</span>
                      <span className="text-sm text-gray-600">×</span>
                      <span className="text-sm text-gray-700">
                        {deliveryData.product_variant.content_quantity}{deliveryData.content_unit_short}
                      </span>
                      <span className="text-sm text-gray-500">=</span>
                      <span className="text-base font-bold text-green-600">
                        {deliveryData.total_content_quantity}{deliveryData.content_unit_short}
                      </span>
                    </div>
                    <p className="text-xs text-gray-500 mt-1">
                      {deliveryData.package_quantity} {deliveryData.package_quantity === 1 ? 'package' : 'packages'} total
                    </p>
                  </div>
                ) : (
                  <p className="text-gray-900">{formatQuantity(deliveryData.package_quantity)}</p>
                )}
              </div>
              <div>
                <label className="text-sm font-medium text-gray-500">Unit Price</label>
                <p className="text-gray-900">₹{deliveryData.unit_price}</p>
              </div>
              <div>
                <label className="text-sm font-medium text-gray-500">Total Amount</label>
                <p className="text-gray-900 font-semibold">₹{deliveryData.total_amount}</p>
              </div>
            </div>
          </div>
        </div>

        {/* Delivery Information */}
        <div className="card">
          <div className="card-header">
            <h3 className="card-title">
              <Calendar className="h-5 w-5 mr-2" />
              Delivery Information
            </h3>
          </div>
          <div className="card-content">
            <div className="space-y-4">
              <div>
                <label className="text-sm font-medium text-gray-500">Delivery Date</label>
                <p className="text-gray-900">{formatIndianDate(deliveryData.delivery_date)}</p>
              </div>
              <div>
                <label className="text-sm font-medium text-gray-500">Delivery Slot</label>
                <span className="badge badge-info capitalize">
                  {deliveryData.delivery_slot}
                </span>
              </div>
              <div>
                <label className="text-sm font-medium text-gray-500">Status</label>
                <div className="flex items-center">
                  {getStatusIcon(deliveryData.status)}
                  <span className={`ml-2 ${getStatusBadge(deliveryData.status)} capitalize`}>
                    {deliveryData.status}
                  </span>
                </div>
              </div>
              <div>
                <label className="text-sm font-medium text-gray-500">Assigned To</label>
                <p className="text-gray-900">
                  {deliveryData.assigned_to ? deliveryData.assigned_staff?.name : 'Unassigned'}
                </p>
              </div>
            </div>
          </div>
        </div>

        {/* Status Actions */}
        <div className="card">
          <div className="card-header">
            <h3 className="card-title">
              <Truck className="h-5 w-5 mr-2" />
              Status Actions
            </h3>
          </div>
          <div className="card-content">
            <div className="space-y-3">
              {deliveryData.status === 'pending' && (
                <>
                  {canManageDeliveries && (
                    <button
                      onClick={() => setShowAssignmentModal(true)}
                      className="btn-primary w-full flex items-center justify-center"
                    >
                      <UserPlus className="h-4 w-4 mr-2" />
                      Assign to Staff
                    </button>
                  )}
                  <button
                    onClick={() => handleStatusChange('cancelled')}
                    className="btn-secondary w-full"
                  >
                    Cancel Delivery
                  </button>
                </>
              )}
              {deliveryData.status === 'assigned' && (
                <>
                  {canManageDeliveries && (
                    <button
                      onClick={() => setShowReassignmentModal(true)}
                      className="btn-secondary w-full flex items-center justify-center"
                    >
                      <UserCheck className="h-4 w-4 mr-2" />
                      Reassign Staff
                    </button>
                  )}
                  <button
                    onClick={() => handleStatusChange('delivered')}
                    className="btn-success w-full"
                  >
                    Mark as Delivered
                  </button>
                  <button
                    onClick={() => handleStatusChange('failed')}
                    className="btn-danger w-full"
                  >
                    Mark as Failed
                  </button>
                </>
              )}
            </div>
          </div>
        </div>
      </div>

      {/* Edit Form */}
      {isEditing && (
        <div className="card">
          <div className="card-header">
            <h3 className="card-title">Edit Delivery Details</h3>
          </div>
          <div className="card-content">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Status
                </label>
                <select
                  value={editData.status}
                  onChange={(e) => setEditData({ ...editData, status: e.target.value })}
                  className="input"
                >
                  <option value="pending">Pending</option>
                  <option value="assigned">Assigned</option>
                  <option value="delivered">Delivered</option>
                  <option value="failed">Failed</option>
                  <option value="cancelled">Cancelled</option>
                </select>
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Delivered Quantity
                </label>
                <input
                  type="number"
                  step="1"
                  min="0"
                  max={deliveryData.package_quantity}
                  value={editData.delivered_quantity}
                  onChange={(e) => setEditData({ ...editData, delivered_quantity: parseInt(e.target.value) || 0 })}
                  className="input"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  GPS Latitude
                </label>
                <input
                  type="number"
                  step="any"
                  value={editData.gps_latitude}
                  onChange={(e) => setEditData({ ...editData, gps_latitude: e.target.value })}
                  className="input"
                  placeholder="e.g., 28.6139"
                />
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  GPS Longitude
                </label>
                <input
                  type="number"
                  step="any"
                  value={editData.gps_longitude}
                  onChange={(e) => setEditData({ ...editData, gps_longitude: e.target.value })}
                  className="input"
                  placeholder="e.g., 77.2090"
                />
              </div>
              <div className="md:col-span-2">
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Delivery Note
                </label>
                <textarea
                  value={editData.delivery_note}
                  onChange={(e) => setEditData({ ...editData, delivery_note: e.target.value })}
                  className="input"
                  rows={3}
                  placeholder="Add delivery notes..."
                />
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Assignment Modal */}
      {deliveryData && (
        <AssignmentModal
          delivery={deliveryData}
          isOpen={showAssignmentModal}
          onClose={() => setShowAssignmentModal(false)}
          onSuccess={() => {
            queryClient.invalidateQueries({ queryKey: ['delivery', id] })
            queryClient.invalidateQueries({ queryKey: ['deliveries'] })
          }}
        />
      )}

      {/* Reassignment Modal */}
      {deliveryData && (
        <AssignmentModal
          delivery={deliveryData}
          isOpen={showReassignmentModal}
          onClose={() => setShowReassignmentModal(false)}
          onSuccess={() => {
            queryClient.invalidateQueries({ queryKey: ['delivery', id] })
            queryClient.invalidateQueries({ queryKey: ['deliveries'] })
          }}
          isReassignment={true}
        />
      )}
    </div>
  )
}
