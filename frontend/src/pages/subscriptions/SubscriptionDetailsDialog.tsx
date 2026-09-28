import { X, Calendar, Clock, Package, User, Phone } from 'lucide-react'
import { Subscription } from '@/types'
import { format } from 'date-fns'
// import { formatQuantity } from '@/utils/formatQuantity' // Removed - using direct display

interface Props {
  subscription: Subscription
  onClose: () => void
}

export default function SubscriptionDetailsDialog({ subscription, onClose }: Props) {
  // Parse JSON fields if they come as strings
  const parsedExcludedDates = (() => {
    if (!subscription.excluded_dates) return []
    if (Array.isArray(subscription.excluded_dates)) return subscription.excluded_dates
    try {
      return JSON.parse(subscription.excluded_dates as any)
    } catch {
      return []
    }
  })()

  const parsedDeliveryDays = (() => {
    if (!subscription.delivery_days) return {}
    if (typeof subscription.delivery_days === 'object' && !Array.isArray(subscription.delivery_days)) {
      return subscription.delivery_days
    }
    try {
      return JSON.parse(subscription.delivery_days as any)
    } catch {
      return {}
    }
  })()

  const getScheduleDescription = (scheduleType: string, deliveryDays: any) => {
    switch (scheduleType) {
      case 'daily':
        return 'Every day (Mon-Sun)'
      case 'alternate':
        return 'Every other day (from start date)'
      case 'weekly_once':
        return 'Once per week'
      case 'weekly_twice':
        return 'Twice per week'
      case 'weekly_thrice':
        return 'Three times per week'
      case 'custom': {
        const selectedDays = Object.entries(deliveryDays || {})
          .filter(([, selected]) => selected)
          .map(([day]) => day.charAt(0).toUpperCase() + day.slice(1))
        return selectedDays.length > 0 ? selectedDays.join(', ') : 'Custom schedule'
      }
      default:
        return 'Unknown schedule'
    }
  }

  const getBillingTypeDescription = (billingType: string) => {
    switch (billingType) {
      case 'prepaid':
        return 'Prepaid (Pay in advance)'
      case 'pay_per_parcel':
        return 'Pay Per Parcel'
      case 'postpaid':
        return 'Postpaid (Pay after delivery)'
      default:
        return billingType
    }
  }

  const getStatusColor = (isActive: boolean, isPaused: boolean) => {
    if (!isActive) return 'text-red-600 bg-red-50'
    if (isPaused) return 'text-yellow-600 bg-yellow-50'
    return 'text-green-600 bg-green-50'
  }

  const getStatusText = (isActive: boolean, isPaused: boolean) => {
    if (!isActive) return 'Inactive'
    if (isPaused) return 'Paused'
    return 'Active'
  }

  return (
    <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
      <div className="bg-white rounded-lg shadow-xl max-w-4xl w-full max-h-[90vh] overflow-hidden">
        {/* Header */}
        <div className="flex items-center justify-between p-6 border-b border-gray-200">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
              <Package className="w-5 h-5 text-blue-600" />
            </div>
            <div>
              <h2 className="text-xl font-bold text-gray-900">Subscription Details</h2>
              <p className="text-sm text-gray-600">
                {subscription.product_variant?.name}
              </p>
            </div>
          </div>
          <button
            onClick={onClose}
            className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Content */}
        <div className="overflow-y-auto max-h-[calc(90vh-140px)]">
          <div className="p-6 space-y-6">
            {/* Status */}
            <div className="flex items-center justify-between">
              <h3 className="text-lg font-semibold text-gray-900">Status</h3>
              <span className={`px-3 py-1 rounded-full text-sm font-medium ${getStatusColor(subscription.is_active, subscription.is_paused)}`}>
                {getStatusText(subscription.is_active, subscription.is_paused)}
              </span>
            </div>

            {/* Customer Information */}
            <div className="bg-gray-50 rounded-lg p-4">
              <h3 className="text-lg font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <User className="w-5 h-5" />
                Customer Information
              </h3>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="text-sm font-medium text-gray-500">Customer Name</label>
                  <p className="text-gray-900">{subscription.customer?.name}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Phone Number</label>
                  <p className="text-gray-900 flex items-center gap-1">
                    <Phone className="w-4 h-4" />
                    {subscription.customer?.phone}
                  </p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Customer Type</label>
                  <p className="text-gray-900 capitalize">{subscription.customer?.customer_type}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Customer Code</label>
                  <p className="text-gray-900 font-mono">{subscription.customer?.customer_code}</p>
                </div>
              </div>
            </div>

            {/* Product Information */}
            <div className="bg-blue-50 rounded-lg p-4">
              <h3 className="text-lg font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <Package className="w-5 h-5" />
                Product Information
              </h3>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="text-sm font-medium text-gray-500">Product Name</label>
                  <p className="text-gray-900">{subscription.product_variant?.name}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">SKU</label>
                  <p className="text-gray-900 font-mono">{subscription.product_variant?.sku}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Packaging Type</label>
                  <p className="text-gray-900">{subscription.product_variant?.packaging_type}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Content Per Package</label>
                  <p className="text-gray-900">{subscription.product_variant?.content_quantity} {subscription.product_variant?.content_unit}</p>
                </div>
              </div>
            </div>

            {/* Subscription Details */}
            <div className="bg-green-50 rounded-lg p-4">
              <h3 className="text-lg font-semibold text-gray-900 mb-3 flex items-center gap-2">
                <Calendar className="w-5 h-5" />
                Subscription Details
              </h3>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="text-sm font-medium text-gray-500">Package Quantity</label>
                  <p className="text-gray-900 text-lg font-semibold">{subscription.package_quantity} packages</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Billing Type</label>
                  <p className="text-gray-900">{getBillingTypeDescription(subscription.billing_type)}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Price Type</label>
                  <p className="text-gray-900 capitalize">{subscription.price_type}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Delivery Schedule</label>
                  <p className="text-gray-900">{getScheduleDescription(subscription.delivery_schedule_type, parsedDeliveryDays)}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Delivery Slot</label>
                  <p className="text-gray-900 capitalize">{subscription.delivery_slot}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-500">Start Date</label>
                  <p className="text-gray-900 flex items-center gap-1">
                    <Calendar className="w-4 h-4" />
                    {format(new Date(subscription.start_date), 'MMM dd, yyyy')}
                  </p>
                </div>
                {subscription.end_date && (
                  <div>
                    <label className="text-sm font-medium text-gray-500">End Date</label>
                    <p className="text-gray-900 flex items-center gap-1">
                      <Calendar className="w-4 h-4" />
                      {format(new Date(subscription.end_date), 'MMM dd, yyyy')}
                    </p>
                  </div>
                )}
                <div>
                  <label className="text-sm font-medium text-gray-500">Auto Renew</label>
                  <p className="text-gray-900">{subscription.auto_renew ? 'Yes' : 'No'}</p>
                </div>
              </div>
            </div>

            {/* Pause Information */}
            {subscription.is_paused && (
              <div className="bg-yellow-50 rounded-lg p-4">
                <h3 className="text-lg font-semibold text-gray-900 mb-3 flex items-center gap-2">
                  <Clock className="w-5 h-5" />
                  Pause Information
                </h3>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label className="text-sm font-medium text-gray-500">Pause Start Date</label>
                    <p className="text-gray-900 flex items-center gap-1">
                      <Calendar className="w-4 h-4" />
                      {subscription.pause_start_date && format(new Date(subscription.pause_start_date), 'MMM dd, yyyy')}
                    </p>
                  </div>
                  {subscription.pause_end_date && (
                    <div>
                      <label className="text-sm font-medium text-gray-500">Pause End Date</label>
                      <p className="text-gray-900 flex items-center gap-1">
                        <Calendar className="w-4 h-4" />
                        {format(new Date(subscription.pause_end_date), 'MMM dd, yyyy')}
                      </p>
                    </div>
                  )}
                </div>
              </div>
            )}

            {/* Delivery Days Details */}
            {parsedDeliveryDays && Object.keys(parsedDeliveryDays).length > 0 && (
              <div className="bg-purple-50 rounded-lg p-4">
                <h3 className="text-lg font-semibold text-gray-900 mb-3 flex items-center gap-2">
                  <Clock className="w-5 h-5" />
                  Delivery Days
                </h3>
                <div className="grid grid-cols-7 gap-2">
                  {['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'].map((day) => (
                    <div key={day} className={`p-2 rounded text-center text-sm font-medium ${
                      parsedDeliveryDays?.[day] 
                        ? 'bg-green-100 text-green-800' 
                        : 'bg-gray-100 text-gray-500'
                    }`}>
                      {day.charAt(0).toUpperCase() + day.slice(1, 3)}
                    </div>
                  ))}
                </div>
              </div>
            )}

            {/* Excluded Dates */}
            {parsedExcludedDates && parsedExcludedDates.length > 0 && (
              <div className="bg-red-50 rounded-lg p-4">
                <h3 className="text-lg font-semibold text-gray-900 mb-3 flex items-center gap-2">
                  <Calendar className="w-5 h-5" />
                  Excluded Dates
                </h3>
                <div className="flex flex-wrap gap-2">
                  {parsedExcludedDates.map((date: string, index: number) => (
                    <span key={index} className="px-3 py-1 bg-red-100 text-red-800 rounded-full text-sm">
                      {format(new Date(date), 'MMM dd, yyyy')}
                    </span>
                  ))}
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  )
}
