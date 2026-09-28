import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { X, Users, Zap, Loader2, CheckCircle } from 'lucide-react'
import apiService from '@/services/api'
import { BulkAssignmentData } from '@/types'
import StaffSelection from './StaffSelection'
import toast from 'react-hot-toast'

interface BulkAssignmentModalProps {
  deliveryIds: string[]
  isOpen: boolean
  onClose: () => void
  onSuccess: () => void
  branchId?: string
}

export default function BulkAssignmentModal({ 
  deliveryIds, 
  isOpen, 
  onClose, 
  onSuccess,
  branchId
}: BulkAssignmentModalProps) {
  const queryClient = useQueryClient()
  const [selectedStaffId, setSelectedStaffId] = useState('')
  const [assignmentType, setAssignmentType] = useState<'auto' | 'manual'>('auto')
  
  const bulkAssignMutation = useMutation({
    mutationFn: async (data: BulkAssignmentData) => {
      if (data.assignment_type === 'auto') {
        return apiService.autoAssignDeliveries(new Date().toISOString().split('T')[0])
      } else {
        // Manual assignment - assign each delivery to selected staff
        const promises = data.delivery_ids.map(id => 
          apiService.assignDelivery(id, data.assigned_to!)
        )
        return Promise.all(promises)
      }
    },
    onSuccess: (response: any) => {
      queryClient.invalidateQueries({ queryKey: ['deliveries'] })
      onSuccess()
      onClose()
      
      if (assignmentType === 'auto') {
        const assignedCount = response.data?.assigned_count || 0
        toast.success(`Auto-assigned ${assignedCount} deliveries successfully`)
      } else {
        toast.success(`Assigned ${deliveryIds.length} deliveries successfully`)
      }
    },
    onError: (error: any) => {
      toast.error('Failed to assign deliveries: ' + (error.response?.data?.message || error.message))
    }
  })

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault()
    
    if (assignmentType === 'manual' && !selectedStaffId) {
      toast.error('Please select a staff member for manual assignment')
      return
    }
    
    bulkAssignMutation.mutate({
      delivery_ids: deliveryIds,
      assigned_to: assignmentType === 'manual' ? selectedStaffId : undefined,
      assignment_type: assignmentType
    })
  }

  const handleClose = () => {
    setSelectedStaffId('')
    setAssignmentType('auto')
    onClose()
  }

  if (!isOpen) return null

  return (
    <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div className="bg-white rounded-xl shadow-xl max-w-md w-full mx-4">
        <div className="p-6">
          <div className="flex items-center justify-between mb-6">
            <h3 className="text-lg font-semibold text-gray-900">
              Bulk Assignment
            </h3>
            <button
              onClick={handleClose}
              className="text-gray-400 hover:text-gray-600"
            >
              <X className="h-5 w-5" />
            </button>
          </div>

          {/* Assignment Info */}
          <div className="mb-6 p-4 bg-gray-50 rounded-lg">
            <div className="flex items-center mb-2">
              <Users className="h-5 w-5 text-gray-400 mr-2" />
              <span className="font-medium text-gray-900">
                {deliveryIds.length} deliveries selected
              </span>
            </div>
            <p className="text-sm text-gray-600">
              Choose how you want to assign these deliveries to staff members.
            </p>
          </div>

          {/* Assignment Form */}
          <form onSubmit={handleSubmit} className="space-y-4">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-3">
                Assignment Method
              </label>
              <div className="space-y-3">
                <label className="flex items-center">
                  <input
                    type="radio"
                    value="auto"
                    checked={assignmentType === 'auto'}
                    onChange={(e) => setAssignmentType(e.target.value as 'auto' | 'manual')}
                    className="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300"
                  />
                  <div className="ml-3">
                    <div className="flex items-center">
                      <Zap className="h-4 w-4 text-yellow-500 mr-2" />
                      <span className="font-medium text-gray-900">Auto-Assign</span>
                    </div>
                    <p className="text-sm text-gray-500">
                      Automatically assign based on delivery history and staff workload
                    </p>
                  </div>
                </label>
                
                <label className="flex items-center">
                  <input
                    type="radio"
                    value="manual"
                    checked={assignmentType === 'manual'}
                    onChange={(e) => setAssignmentType(e.target.value as 'auto' | 'manual')}
                    className="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300"
                  />
                  <div className="ml-3">
                    <div className="flex items-center">
                      <Users className="h-4 w-4 text-blue-500 mr-2" />
                      <span className="font-medium text-gray-900">Manual Assign</span>
                    </div>
                    <p className="text-sm text-gray-500">
                      Assign all deliveries to a specific staff member
                    </p>
                  </div>
                </label>
              </div>
            </div>

            {assignmentType === 'manual' && (
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">
                  Select Staff Member *
                </label>
                <StaffSelection
                  selectedStaffId={selectedStaffId}
                  onStaffSelect={setSelectedStaffId}
                  branchId={branchId}
                  placeholder="Choose a staff member..."
                />
              </div>
            )}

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
                disabled={bulkAssignMutation.isPending || (assignmentType === 'manual' && !selectedStaffId)}
                className="px-4 py-2 text-sm font-medium text-white bg-blue-600 border border-transparent rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed flex items-center"
              >
                {bulkAssignMutation.isPending ? (
                  <>
                    <Loader2 className="h-4 w-4 animate-spin mr-2" />
                    {assignmentType === 'auto' ? 'Auto-assigning...' : 'Assigning...'}
                  </>
                ) : (
                  <>
                    {assignmentType === 'auto' ? (
                      <>
                        <Zap className="h-4 w-4 mr-2" />
                        Auto-Assign
                      </>
                    ) : (
                      <>
                        <CheckCircle className="h-4 w-4 mr-2" />
                        Assign All
                      </>
                    )}
                  </>
                )}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  )
}
