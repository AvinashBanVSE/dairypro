import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { X, User, Package, Calendar, MapPin, Loader2 } from 'lucide-react'
import apiService from '@/services/api'
import { Delivery, AssignmentFormData } from '@/types'
import StaffSelection from './StaffSelection'
import toast from 'react-hot-toast'
import { formatIndianDate } from '@/lib/dateUtils'


interface AssignmentModalProps {
  delivery: Delivery
  isOpen: boolean
  onClose: () => void
  onSuccess: () => void
  isReassignment?: boolean
}

export default function AssignmentModal({ 
  delivery, 
  isOpen, 
  onClose, 
  onSuccess,
  isReassignment = false
}: AssignmentModalProps) {
  const queryClient = useQueryClient()
  const [selectedStaffId, setSelectedStaffId] = useState('')
  const [reason, setReason] = useState('')
  
  const assignMutation = useMutation({
    mutationFn: (data: AssignmentFormData) => {
      if (isReassignment) {
        return apiService.reassignDelivery(delivery.id, data.assigned_to)
      } else {
        return apiService.assignDelivery(delivery.id, data.assigned_to)
      }
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['delivery', delivery.id] })
      queryClient.invalidateQueries({ queryKey: ['deliveries'] })
      onSuccess()
      onClose()
      toast.success(isReassignment ? 'Delivery reassigned successfully' : 'Delivery assigned successfully')
    },
    onError: (error: any) => {
      toast.error('Failed to assign delivery: ' + (error.response?.data?.message || error.message))
    }
  })

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault()
    if (!selectedStaffId) {
      toast.error('Please select a staff member')
      return
    }
    
    assignMutation.mutate({
      delivery_id: delivery.id,
      assigned_to: selectedStaffId,
      reason: reason || undefined
    })
  }

  const handleClose = () => {
    setSelectedStaffId('')
    setReason('')
    onClose()
  }

  if (!isOpen) return null

  return (
    <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div className="bg-white rounded-xl shadow-xl max-w-md w-full mx-4">
        <div className="p-6">
          <div className="flex items-center justify-between mb-6">
            <h3 className="text-lg font-semibold text-gray-900">
              {isReassignment ? 'Reassign Delivery' : 'Assign Delivery'}
            </h3>
            <button
              onClick={handleClose}
              className="text-gray-400 hover:text-gray-600"
            >
              <X className="h-5 w-5" />
            </button>
          </div>

          {/* Delivery Info */}
          <div className="mb-6 p-4 bg-gray-50 rounded-lg">
            <h4 className="font-medium text-gray-900 mb-3">Delivery Details</h4>
            <div className="space-y-2 text-sm">
              <div className="flex items-center">
                <User className="h-4 w-4 text-gray-400 mr-2" />
                <span className="text-gray-600">Customer:</span>
                <span className="ml-2 font-medium">{delivery.customer?.name}</span>
              </div>
              <div className="flex items-center">
                <Package className="h-4 w-4 text-gray-400 mr-2" />
                <span className="text-gray-600">Product:</span>
                <span className="ml-2 font-medium">{delivery.product_variant?.name}</span>
              </div>
              <div className="flex items-center">
                <Calendar className="h-4 w-4 text-gray-400 mr-2" />
                <span className="text-gray-600">Date:</span>
                <span className="ml-2 font-medium">
                  {formatIndianDate(delivery.delivery_date)}
                </span>
              </div>
              <div className="flex items-center">
                <MapPin className="h-4 w-4 text-gray-400 mr-2" />
                <span className="text-gray-600">Slot:</span>
                <span className="ml-2 font-medium capitalize">{delivery.delivery_slot}</span>
              </div>
            </div>
          </div>

          {/* Assignment Form */}
          <form onSubmit={handleSubmit} className="space-y-4">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-2">
                Select Staff Member *
              </label>
              <StaffSelection
                selectedStaffId={selectedStaffId}
                onStaffSelect={setSelectedStaffId}
                branchId={delivery.branch_id}
                placeholder="Choose a staff member..."
              />
            </div>

            <div>
              <label className="block text-sm font-medium text-gray-700 mb-2">
                Reason (Optional)
              </label>
              <textarea
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                placeholder="Add a reason for this assignment..."
                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                rows={3}
              />
            </div>

            <div className="flex items-center justify-end space-x-3 pt-4">
              <button
                type="button"
                onClick={handleClose}
                className="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={assignMutation.isPending || !selectedStaffId}
                className="px-4 py-2 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed flex items-center"
              >
                {assignMutation.isPending ? (
                  <>
                    <Loader2 className="h-4 w-4 animate-spin mr-2" />
                    {isReassignment ? 'Reassigning...' : 'Assigning...'}
                  </>
                ) : (
                  isReassignment ? 'Reassign Delivery' : 'Assign Delivery'
                )}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  )
}
