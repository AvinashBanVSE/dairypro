import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { X, Clock, User, AlertCircle } from 'lucide-react'
import apiService from '@/services/api'
import { Subscription } from '@/types'
import { formatIndianDate, formatForDisplay } from '@/lib/dateUtils'


interface SubscriptionLog {
  id: string
  action: string
  old_values: any
  new_values: any
  changes: any
  reason: string | null
  user_id: string | null
  ip_address: string | null
  notes: string | null
  created_at: string
  user?: {
    name: string
    email: string
  }
}

interface Props {
  subscription: Subscription
  onClose: () => void
}

export default function SubscriptionHistoryDialog({ subscription, onClose }: Props) {
  const [selectedLog, setSelectedLog] = useState<SubscriptionLog | null>(null)

  // Fetch subscription logs
  const { data: logsData, isLoading } = useQuery({
    queryKey: ['subscription-logs', subscription.id],
    queryFn: () => apiService.get(`/subscriptions/${subscription.id}/logs`),
  })

  const logs = (logsData?.data as SubscriptionLog[]) || []

  const getActionIcon = (action: string) => {
    switch (action) {
      case 'created':
        return '🆕'
      case 'updated':
        return '✏️'
      case 'paused':
        return '⏸️'
      case 'resumed':
        return '▶️'
      case 'cancelled':
        return '❌'
      case 'auto_renewed':
        return '🔄'
      case 'quantity_changed':
        return '📊'
      case 'product_added':
        return '➕'
      case 'product_removed':
        return '➖'
      default:
        return '📝'
    }
  }

  const getActionColor = (action: string) => {
    switch (action) {
      case 'created':
        return 'bg-green-100 text-green-800'
      case 'updated':
        return 'bg-blue-100 text-blue-800'
      case 'paused':
        return 'bg-yellow-100 text-yellow-800'
      case 'resumed':
        return 'bg-green-100 text-green-800'
      case 'cancelled':
        return 'bg-red-100 text-red-800'
      case 'auto_renewed':
        return 'bg-blue-100 text-blue-800'
      case 'quantity_changed':
        return 'bg-purple-100 text-purple-800'
      case 'product_added':
        return 'bg-green-100 text-green-800'
      case 'product_removed':
        return 'bg-red-100 text-red-800'
      default:
        return 'bg-gray-100 text-gray-800'
    }
  }

  const formatAction = (action: string) => {
    return action.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())
  }

  const formatChanges = (changes: any) => {
    if (!changes) return null
    
    const formatValue = (value: any, field: string) => {
      // Format quantity values to show as integers when they are whole numbers
      if (field === 'quantity') {
        const numValue = typeof value === 'string' ? parseFloat(value) : value
        if (typeof numValue === 'number' && !isNaN(numValue)) {
          return Number.isInteger(numValue) ? numValue.toString() : numValue.toFixed(3).replace(/\.?0+$/, '')
        }
      }
      
      // Format delivery_days object to show selected days
      if (field === 'delivery_days' && typeof value === 'object' && value !== null) {
        const selectedDays = Object.entries(value)
          .filter(([, isSelected]) => isSelected)
          .map(([day]) => {
            // Handle both short (mon, tue) and full (monday, tuesday) formats
            const dayName = day.length <= 3 
              ? ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'].indexOf(day.toLowerCase()) !== -1
                ? ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'].indexOf(day.toLowerCase())]
                : day
              : day.charAt(0).toUpperCase() + day.slice(1).toLowerCase()
            return dayName
          })
        return selectedDays.length > 0 ? selectedDays.join(', ') : 'None'
      }
      
      // Format other object values as JSON string
      if (typeof value === 'object' && value !== null) {
        return JSON.stringify(value)
      }
      
      return value
    }
    
    return Object.entries(changes).map(([field, change]: [string, any]) => (
      <div key={field} className="text-sm">
        <span className="font-medium">{field.replace(/_/g, ' ')}:</span>
        <span className="text-red-600 line-through ml-2">{formatValue(change.old, field)}</span>
        <span className="text-green-600 ml-2">{formatValue(change.new, field)}</span>
      </div>
    ))
  }

  return (
    <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
      <div className="bg-white rounded-lg shadow-xl max-w-4xl w-full max-h-[90vh] overflow-hidden">
        {/* Header */}
        <div className="flex items-center justify-between p-6 border-b border-gray-200">
          <div>
            <h2 className="text-xl font-bold text-gray-900">Subscription History</h2>
            <p className="text-sm text-gray-600 mt-1">
              {subscription.customer?.name} - {subscription.product_variant?.name}
            </p>
          </div>
          <button
            onClick={onClose}
            className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Content */}
        <div className="flex h-[600px]">
          {/* Logs List */}
          <div className="w-1/2 border-r border-gray-200 overflow-y-auto">
            <div className="p-4">
              {isLoading ? (
                <div className="text-center py-8">
                  <div className="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                  <p className="mt-2 text-gray-600">Loading history...</p>
                </div>
              ) : logs.length === 0 ? (
                <div className="text-center py-8">
                  <Clock className="w-12 h-12 text-gray-400 mx-auto mb-4" />
                  <p className="text-gray-600">No history found</p>
                </div>
              ) : (
                <div className="space-y-3">
                  {logs.map((log) => (
                    <div
                      key={log.id}
                      onClick={() => setSelectedLog(log)}
                      className={`p-4 rounded-lg border cursor-pointer transition-colors ${
                        selectedLog?.id === log.id
                          ? 'border-blue-500 bg-blue-50'
                          : 'border-gray-200 hover:border-gray-300'
                      }`}
                    >
                      <div className="flex items-start gap-3">
                        <span className="text-2xl">{getActionIcon(log.action)}</span>
                        <div className="flex-1 min-w-0">
                          <div className="flex items-center gap-2 mb-1">
                            <span className={`px-2 py-1 rounded-full text-xs font-medium ${getActionColor(log.action)}`}>
                              {formatAction(log.action)}
                            </span>
                            <span className="text-xs text-gray-500">
                              {formatIndianDate(log.created_at)}
                            </span>
                          </div>
                          <p className="text-sm text-gray-600 truncate">
                            {log.notes || 'No details available'}
                          </p>
                          {log.user && (
                            <p className="text-xs text-gray-500 mt-1">
                              by {log.user.name}
                            </p>
                          )}
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>

          {/* Log Details */}
          <div className="w-1/2 p-4">
            {selectedLog ? (
              <div className="space-y-4">
                <div className="flex items-center gap-3">
                  <span className="text-3xl">{getActionIcon(selectedLog.action)}</span>
                  <div>
                    <h3 className="text-lg font-semibold text-gray-900">
                      {formatAction(selectedLog.action)}
                    </h3>
                    <p className="text-sm text-gray-600">
                      {formatForDisplay(selectedLog.created_at)}
                    </p>
                  </div>
                </div>

                {selectedLog.notes && (
                  <div className="p-3 bg-gray-50 rounded-lg">
                    <p className="text-sm text-gray-700">{selectedLog.notes}</p>
                  </div>
                )}

                {selectedLog.reason && (
                  <div className="p-3 bg-blue-50 rounded-lg">
                    <p className="text-sm text-blue-800">
                      <strong>Reason:</strong> {selectedLog.reason}
                    </p>
                  </div>
                )}

                {selectedLog.changes && (
                  <div className="p-3 bg-yellow-50 rounded-lg">
                    <h4 className="text-sm font-medium text-yellow-800 mb-2">Changes Made:</h4>
                    <div className="space-y-2">
                      {formatChanges(selectedLog.changes)}
                    </div>
                  </div>
                )}

                {selectedLog.user && (
                  <div className="p-3 bg-green-50 rounded-lg">
                    <div className="flex items-center gap-2">
                      <User className="w-4 h-4 text-green-600" />
                      <div>
                        <p className="text-sm font-medium text-green-800">
                          {selectedLog.user.name}
                        </p>
                        <p className="text-xs text-green-600">
                          {selectedLog.user.email}
                        </p>
                      </div>
                    </div>
                  </div>
                )}

                {selectedLog.ip_address && (
                  <div className="p-3 bg-gray-50 rounded-lg">
                    <p className="text-xs text-gray-600">
                      <strong>IP Address:</strong> {selectedLog.ip_address}
                    </p>
                  </div>
                )}
              </div>
            ) : (
              <div className="flex items-center justify-center h-full">
                <div className="text-center">
                  <AlertCircle className="w-12 h-12 text-gray-400 mx-auto mb-4" />
                  <p className="text-gray-600">Select a log entry to view details</p>
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  )
}
