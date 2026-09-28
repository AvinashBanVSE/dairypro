import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { X } from 'lucide-react'
import apiService from '@/services/api'
import { Subscription } from '@/types'
import toast from 'react-hot-toast'

interface Props {
  subscription: Subscription
  onClose: () => void
  onSuccess: () => void
}

export default function PauseSubscriptionDialog({ subscription, onClose, onSuccess }: Props) {
  const [pauseStartDate, setPauseStartDate] = useState(() => {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
  })
  const [pauseEndDate, setPauseEndDate] = useState('')
  const [endDateCleared, setEndDateCleared] = useState(false)

  // Handle start date change with automatic end date clearing
  const handleStartDateChange = (newStartDate: string) => {
    setPauseStartDate(newStartDate)
    
    // If end date exists and is before or equal to the new start date, clear it
    if (pauseEndDate && new Date(pauseEndDate) <= new Date(newStartDate)) {
      setPauseEndDate('')
      setEndDateCleared(true)
      // Clear the indicator after 3 seconds
      setTimeout(() => setEndDateCleared(false), 3000)
    }
  }
  const [showWarning, setShowWarning] = useState(false)

  const mutation = useMutation({
    mutationFn: (data: { pause_start_date: string; pause_end_date: string }) =>
      apiService.pauseSubscription(subscription.id, data),
    onSuccess: () => {
      toast.success('Subscription paused successfully')
      onSuccess()
    },
  })

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault()

    // Validate pause start date is not in the past
    const today = new Date();
    const selectedDate = new Date(pauseStartDate);
    today.setHours(0, 0, 0, 0);
    selectedDate.setHours(0, 0, 0, 0);
    
    if (selectedDate < today) {
      toast.error('Pause start date cannot be in the past')
      return
    }

    // If no end date provided, show warning
    if (!pauseEndDate) {
      setShowWarning(true)
      return
    }

    if (new Date(pauseEndDate) <= new Date(pauseStartDate)) {
      toast.error('End date must be after start date')
      return
    }

    mutation.mutate({
      pause_start_date: pauseStartDate,
      pause_end_date: pauseEndDate,
    })
  }

  const handlePauseWithoutEndDate = () => {
    // Validate pause start date is not in the past
    const today = new Date();
    const selectedDate = new Date(pauseStartDate);
    today.setHours(0, 0, 0, 0);
    selectedDate.setHours(0, 0, 0, 0);
    
    if (selectedDate < today) {
      toast.error('Pause start date cannot be in the past')
      return
    }

    mutation.mutate({
      pause_start_date: pauseStartDate,
      pause_end_date: pauseEndDate || '',
    })
  }

  return (
    <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
      <div className="bg-white rounded-lg shadow-xl max-w-md w-full">
        {/* Header */}
        <div className="flex items-center justify-between p-6 border-b border-gray-200">
          <h2 className="text-xl font-bold text-gray-900">Pause Subscription</h2>
          <button
            onClick={onClose}
            className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Form */}
        <form onSubmit={handleSubmit} className="p-6 space-y-4">
          <div className="p-4 bg-blue-50 border border-blue-200 rounded-lg">
            <p className="text-sm text-blue-800">
              <strong>Customer:</strong> {subscription.customer?.name}
            </p>
            <p className="text-sm text-blue-800 mt-1">
              <strong>Product:</strong> {subscription.product_variant?.name}
            </p>
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-2">
              Pause Start Date <span className="text-red-500">*</span>
            </label>
            <input
              type="date"
              value={pauseStartDate}
              onChange={(e) => handleStartDateChange(e.target.value)}
              min={(() => {
                const now = new Date();
                const year = now.getFullYear();
                const month = String(now.getMonth() + 1).padStart(2, '0');
                const day = String(now.getDate()).padStart(2, '0');
                return `${year}-${month}-${day}`;
              })()}
              className={`w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                pauseStartDate && new Date(pauseStartDate) < new Date(new Date().setHours(0, 0, 0, 0))
                  ? 'border-red-500 bg-red-50'
                  : 'border-gray-300'
              }`}
              required
            />
            {pauseStartDate && new Date(pauseStartDate) < new Date(new Date().setHours(0, 0, 0, 0)) && (
              <p className="mt-1 text-sm text-red-600">Pause start date cannot be in the past</p>
            )}
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-2">
              Pause End Date <span className="text-gray-500">(Optional)</span>
            </label>
            <input
              type="date"
              value={pauseEndDate}
              onChange={(e) => setPauseEndDate(e.target.value)}
              min={pauseStartDate}
              className={`w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
                endDateCleared ? 'border-blue-500 bg-blue-50' : 'border-gray-300'
              }`}
            />
            {endDateCleared && (
              <p className="mt-1 text-sm text-blue-600">End date cleared because it was before the new start date</p>
            )}
            <p className="text-xs text-gray-500 mt-1">
              Leave empty for indefinite pause. You can resume manually later.
            </p>
          </div>

          <p className="text-sm text-gray-600">
            No deliveries will be generated during the pause period. 
            {pauseEndDate ? 'The subscription will automatically resume after the end date.' : 'You will need to manually resume the subscription.'}
          </p>

          {/* Actions */}
          <div className="flex justify-end gap-3 pt-4 border-t border-gray-200">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={mutation.isPending}
              className="px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {mutation.isPending ? 'Pausing...' : 'Pause Subscription'}
            </button>
          </div>
        </form>
      </div>

      {/* Warning Dialog */}
      {showWarning && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-60">
          <div className="bg-white rounded-lg shadow-xl max-w-md w-full">
            <div className="p-6">
              <div className="flex items-center gap-3 mb-4">
                <div className="w-10 h-10 bg-yellow-100 rounded-full flex items-center justify-center">
                  <span className="text-yellow-600 text-xl">⚠️</span>
                </div>
                <h3 className="text-lg font-semibold text-gray-900">Indefinite Pause</h3>
              </div>
              
              <p className="text-gray-600 mb-6">
                You are about to pause this subscription without an end date. This means:
              </p>
              
              <ul className="text-sm text-gray-600 mb-6 space-y-2">
                <li>• No deliveries will be generated until manually resumed</li>
                <li>• You will need to manually resume the subscription later</li>
                <li>• The subscription will remain paused indefinitely</li>
              </ul>
              
              <div className="flex justify-end gap-3">
                <button
                  onClick={() => setShowWarning(false)}
                  className="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors"
                >
                  Cancel
                </button>
                <button
                  onClick={handlePauseWithoutEndDate}
                  disabled={mutation.isPending}
                  className="px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors disabled:opacity-50"
                >
                  {mutation.isPending ? 'Pausing...' : 'Pause Indefinitely'}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
