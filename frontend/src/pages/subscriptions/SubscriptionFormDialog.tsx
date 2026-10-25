import { useState, useEffect } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { X } from 'lucide-react'
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip'
import apiService from '@/services/api'
import { Subscription } from '@/types'
import { getTodayLocal, getYesterdayLocal } from '@/utils/dateUtils'
import toast from 'react-hot-toast'
import { useAuthStore } from '@/store/authStore'

interface Props {
  subscription?: Subscription
  onClose: () => void
  onSuccess: () => void
  preSelectedCustomer?: any
  showQuickAdd?: boolean
}

export default function SubscriptionFormDialog({ 
  subscription, 
  onClose, 
  onSuccess, 
  preSelectedCustomer,
  showQuickAdd = false 
}: Props) {
  const isEdit = !!subscription
  const queryClient = useQueryClient()
  const { user, selectedBranchId } = useAuthStore()
  // Staff are branch-locked via user.branch_id; owners via selectedBranchId.
  const branchScope = user?.branch_id ?? selectedBranchId ?? 'all'

  const [formData, setFormData] = useState({
    customer_id: subscription?.customer_id || preSelectedCustomer?.id || '',
    product_variant_id: subscription?.product_variant_id || '',
    package_quantity: Math.max(1, Math.floor(subscription?.package_quantity || 1)),
    billing_type: subscription?.billing_type || 'postpaid',
    delivery_schedule_type: subscription?.delivery_schedule_type || 'daily',
    interval_days: subscription?.interval_days || 3,
    price_type: subscription?.price_type || 'retail',
    delivery_slot: subscription?.delivery_slot || 'morning',
    delivery_days: subscription?.delivery_days || {
      monday: true,
      tuesday: true,
      wednesday: true,
      thursday: true,
      friday: true,
      saturday: true,
      sunday: true,
    },
    start_date: subscription?.start_date || getTodayLocal(),
    end_date: subscription?.end_date || '',
    auto_renew: subscription?.auto_renew ?? true,
  })

  const [customerSearch, setCustomerSearch] = useState('')
  const [productSearch, setProductSearch] = useState('')
  const [selectedCustomer, setSelectedCustomer] = useState<any>(subscription?.customer || preSelectedCustomer || null)
  const [selectedProduct, setSelectedProduct] = useState<any>(subscription?.product_variant || null)

  // Simple debounce implementation
  const [debouncedCustomerSearch, setDebouncedCustomerSearch] = useState('')
  const [debouncedProductSearch, setDebouncedProductSearch] = useState('')

  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedCustomerSearch(customerSearch)
    }, 300)
    return () => clearTimeout(timer)
  }, [customerSearch])

  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedProductSearch(productSearch)
    }, 300)
    return () => clearTimeout(timer)
  }, [productSearch])

  // Customer search
  const { data: customersData, isLoading: isCustomerLoading } = useQuery({
    queryKey: ['customers', debouncedCustomerSearch, branchScope],
    queryFn: () => apiService.getCustomers({ search: debouncedCustomerSearch }),
    enabled: debouncedCustomerSearch.length > 2,
  })

  const customers = customersData?.data || []

  // Product search
  const { data: productsData, isLoading: isProductLoading } = useQuery({
    queryKey: ['products', debouncedProductSearch, branchScope],
    queryFn: () => apiService.getProducts({ search: debouncedProductSearch }),
    enabled: debouncedProductSearch.length > 2,
  })

  const products = productsData?.data || []

  // Set selected customer and product when component mounts or IDs change
  useEffect(() => {
    if (formData.customer_id && !selectedCustomer) {
      const customer = preSelectedCustomer || customers.find((c: any) => c.id === formData.customer_id)
      if (customer) {
        setSelectedCustomer(customer)
      }
    }
  }, [formData.customer_id, selectedCustomer, preSelectedCustomer, customers])

  useEffect(() => {
    if (formData.product_variant_id && !selectedProduct) {
      const product = products.find((p: any) => p.id === formData.product_variant_id)
      if (product) {
        setSelectedProduct(product)
      }
    }
  }, [formData.product_variant_id, selectedProduct, products])

  const mutation = useMutation({
    mutationFn: (data: any) => 
      isEdit 
        ? apiService.updateSubscription(subscription!.id, data)
        : apiService.createSubscription(data),
    onSuccess: () => {
      if (isEdit) {
        toast.success('Subscription updated successfully')
        // Invalidate subscription logs cache to refresh history immediately
        queryClient.invalidateQueries({
          queryKey: ['subscription-logs', subscription!.id]
        })
      } else {
        toast.success('Subscription created successfully')
        if (showQuickAdd) {
          toast.success('Subscription created! You can add another subscription if needed.', {
            duration: 4000
          })
        }
      }
      
      // Also invalidate the subscriptions list to refresh the main view
      queryClient.invalidateQueries({
        queryKey: ['subscriptions']
      })
      
      // Invalidate customers query to update subscription counts and filters
      queryClient.invalidateQueries({
        queryKey: ['customers']
      })
      
      onSuccess()
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'An error occurred')
    }
  })

  const validateForm = (data: any) => {
    if (!data.customer_id) return 'Please select a customer'
    if (!data.product_variant_id) return 'Please select a product'
    if (!data.package_quantity || data.package_quantity < 1) return 'Package quantity must be at least 1'
    if (!Number.isInteger(Number(data.package_quantity))) return 'Package quantity must be a whole number'
    if (data.package_quantity > 1000) return 'Package quantity cannot exceed 1000'
    if (!data.start_date) return 'Please select a start date'
    
    const startDate = new Date(data.start_date)
    const today = new Date()
    today.setHours(0, 0, 0, 0)
    
    // Only validate past dates for new subscriptions, not when editing existing ones
    if (!isEdit && startDate < today) return 'Start date cannot be in the past'
    if (data.end_date && data.end_date <= data.start_date) return 'End date must be after start date'
    
    // Auto-renewal validation: If no end date, auto-renewal must be enabled
    if (!data.end_date && !data.auto_renew) {
      return 'Auto-renewal must be enabled when no end date is provided'
    }
    
    const selectedDays = Object.values(data.delivery_days).filter(day => day).length
    
    if (data.delivery_schedule_type === 'weekly_once' && selectedDays !== 1) {
      return 'Please select exactly 1 day for weekly once delivery'
    }
    if (data.delivery_schedule_type === 'weekly_twice' && selectedDays !== 2) {
      return 'Please select exactly 2 days for weekly twice delivery'
    }
    if (data.delivery_schedule_type === 'weekly_thrice' && selectedDays !== 3) {
      return 'Please select exactly 3 days for weekly thrice delivery'
    }
    if (data.delivery_schedule_type === 'custom' && selectedDays === 0) {
      return 'Please select at least one delivery day'
    }
    
    return null
  }

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault()

    const validationError = validateForm(formData)
    if (validationError) {
      toast.error(validationError)
      return
    }

    mutation.mutate(formData)
  }

  const handleDayToggle = (day: string) => {
    const currentDays = formData.delivery_days
    const newDayState = !currentDays[day]
    const selectedCount = Object.values(currentDays).filter(d => d).length
    
    // For weekly schedules, handle smart day switching
    if (newDayState && formData.delivery_schedule_type.startsWith('weekly_')) {
      const maxDays = formData.delivery_schedule_type === 'weekly_once' ? 1 : 
                     formData.delivery_schedule_type === 'weekly_twice' ? 2 : 3;
      
      if (selectedCount >= maxDays) {
        // Auto-deselect other days to make room for the new selection
        const newDeliveryDays = { ...currentDays };
        
        // Find and deselect other selected days
        Object.keys(newDeliveryDays).forEach(dayKey => {
          if (dayKey !== day && newDeliveryDays[dayKey]) {
            newDeliveryDays[dayKey] = false;
          }
        });
        
        // Select the new day
        newDeliveryDays[day] = true;
        
        setFormData(prev => ({
          ...prev,
          delivery_days: newDeliveryDays,
        }))
        return;
      }
    }
    // Always allow removing days - users should be able to change their selection
    
    setFormData(prev => ({
      ...prev,
      delivery_days: {
        ...prev.delivery_days,
        [day]: newDayState,
      },
    }))
  }

  const handleScheduleTypeChange = (type: string) => {
    setFormData(prev => ({ ...prev, delivery_schedule_type: type as any }))
    
    // Only set all days for daily schedule, let users choose for weekly schedules
    if (type === 'daily') {
      setFormData(prev => ({
        ...prev,
        delivery_days: {
          monday: true,
          tuesday: true,
          wednesday: true,
          thursday: true,
          friday: true,
          saturday: true,
          sunday: true,
        }
      }))
    } else if (type === 'alternate') {
      // Alternate is date-based (every other day from start_date), no day selection needed
      // Set all days to false since delivery_days are not used for alternate schedule
      setFormData(prev => ({
        ...prev,
        delivery_days: {
          monday: false,
          tuesday: false,
          wednesday: false,
          thursday: false,
          friday: false,
          saturday: false,
          sunday: false,
        }
      }))
    } else {
      // For weekly schedules (once, twice, thrice) and custom - reset all to false
      // Let user choose which days they want
      setFormData(prev => ({
        ...prev,
        delivery_days: {
          monday: false,
          tuesday: false,
          wednesday: false,
          thursday: false,
          friday: false,
          saturday: false,
          sunday: false,
        }
      }))
    }
  }

  return (
    <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
      <div className="bg-white rounded-lg shadow-xl max-w-4xl w-full max-h-[90vh] overflow-y-auto">
        {/* Header */}
        <div className="flex items-center justify-between p-4 border-b border-gray-200">
          <h2 className="text-xl font-bold text-gray-900">
            {isEdit ? 'Edit Subscription' : 'New Subscription'}
          </h2>
          <button
            onClick={onClose}
            className="p-2 hover:bg-gray-100 rounded-lg transition-colors"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Form */}
        <form onSubmit={handleSubmit} className="p-4">
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Left Column */}
            <div className="space-y-4">
              <h3 className="text-base font-semibold text-gray-900 border-b border-gray-200 pb-1">Basic Information</h3>
              
              {/* Customer Selection */}
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Customer <span className="text-red-500">*</span>
                </label>
                {selectedCustomer ? (
                  <div className="p-2 bg-blue-50 border border-blue-200 rounded-lg">
                    <div className="flex items-center justify-between">
                      <div>
                        <p className="font-medium text-blue-900">{selectedCustomer.name}</p>
                        <p className="text-sm text-blue-700">{selectedCustomer.phone}</p>
                      </div>
                      {!isEdit && (
                        <button
                          type="button"
                          onClick={() => {
                            setSelectedCustomer(null)
                            setFormData(prev => ({ ...prev, customer_id: '' }))
                          }}
                          className="text-blue-600 hover:text-blue-800 text-sm font-medium"
                        >
                          Change
                        </button>
                      )}
                    </div>
                  </div>
                ) : (
                  <div className="relative">
                    <input
                      type="text"
                      value={customerSearch}
                      onChange={(e) => setCustomerSearch(e.target.value)}
                      placeholder="Search customer by name or phone..."
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                    {isCustomerLoading && (
                      <div className="absolute right-3 top-1/2 transform -translate-y-1/2">
                        <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-blue-600"></div>
                      </div>
                    )}
                    {customers.length > 0 && (
                      <div className="absolute z-10 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-lg max-h-60 overflow-y-auto">
                        {customers.map((customer: any) => (
                          <button
                            key={customer.id}
                            type="button"
                            onClick={() => {
                              setSelectedCustomer(customer)
                              setFormData(prev => ({ ...prev, customer_id: customer.id }))
                              setCustomerSearch('')
                            }}
                            className="w-full px-4 py-2 text-left hover:bg-gray-50 border-b border-gray-100 last:border-b-0"
                          >
                            <p className="font-medium">{customer.name}</p>
                            <p className="text-sm text-gray-500">{customer.phone}</p>
                          </button>
                        ))}
                      </div>
                    )}
                  </div>
                )}
              </div>

              {/* Product Selection */}
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Product <span className="text-red-500">*</span>
                </label>
                {selectedProduct ? (
                  <div className="p-2 bg-green-50 border border-green-200 rounded-lg">
                    <div className="flex items-center justify-between">
                      <div>
                        <p className="font-medium text-green-900">{selectedProduct.name}</p>
                        <p className="text-sm text-green-700">{selectedProduct.sku}</p>
                      </div>
                      {!isEdit && (
                        <button
                          type="button"
                          onClick={() => {
                            setSelectedProduct(null)
                            setFormData(prev => ({ ...prev, product_variant_id: '' }))
                          }}
                          className="text-green-600 hover:text-green-800 text-sm font-medium"
                        >
                          Change
                        </button>
                      )}
                    </div>
                  </div>
                ) : (
                  <div className="relative">
                    <input
                      type="text"
                      value={productSearch}
                      onChange={(e) => setProductSearch(e.target.value)}
                      placeholder="Search product..."
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                    {isProductLoading && (
                      <div className="absolute right-3 top-1/2 transform -translate-y-1/2">
                        <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-blue-600"></div>
                      </div>
                    )}
                    {products.length > 0 && (
                      <div className="absolute z-10 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-lg max-h-60 overflow-y-auto">
                        {products.map((product: any) => (
                          <button
                            key={product.id}
                            type="button"
                            onClick={() => {
                              setSelectedProduct(product)
                              setFormData(prev => ({ ...prev, product_variant_id: product.id }))
                              setProductSearch('')
                            }}
                            className="w-full px-4 py-2 text-left hover:bg-gray-50 border-b border-gray-100 last:border-b-0"
                          >
                            <p className="font-medium">{product.name}</p>
                            <p className="text-sm text-gray-500">{product.sku}</p>
                          </button>
                        ))}
                      </div>
                    )}
                  </div>
                )}
              </div>

              {/* Quantity and Billing Type */}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Quantity <span className="text-red-500">*</span>
                  </label>
                  <input
                    type="number"
                    step="1"
                    min="1"
                    value={formData.package_quantity}
                    onChange={(e) => setFormData(prev => ({ ...prev, package_quantity: parseInt(e.target.value) || 1 }))}
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    required
                  />
                </div>

                {/* Billing Type - Only show for new subscriptions */}
                {!subscription && (
                  <div>
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <label className="block text-sm font-medium text-gray-700 mb-1 cursor-help">
                          Billing Type <span className="text-red-500">*</span>
                        </label>
                      </TooltipTrigger>
                      <TooltipContent>Prepaid: Payment upfront | Pay Per Parcel: Per delivery | Postpaid: Monthly billing</TooltipContent>
                    </Tooltip>
                    <select
                      value={formData.billing_type}
                      onChange={(e) => setFormData(prev => ({ ...prev, billing_type: e.target.value as any }))}
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                      required
                    >
                      <option value="prepaid">Prepaid</option>
                      <option value="pay_per_parcel">Pay Per Parcel</option>
                      <option value="postpaid">Postpaid</option>
                    </select>
                  </div>
                )}
              </div>

              {/* Price Type */}
              <div>
                <Tooltip>
                  <TooltipTrigger asChild>
                    <label className="block text-sm font-medium text-gray-700 mb-1 cursor-help">
                      Price Type <span className="text-red-500">*</span>
                    </label>
                  </TooltipTrigger>
                  <TooltipContent>Retail for individual pricing or Wholesale for bulk discount pricing</TooltipContent>
                </Tooltip>
                <select
                  value={formData.price_type}
                  onChange={(e) => setFormData(prev => ({ ...prev, price_type: e.target.value as any }))}
                  className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                  required
                >
                  <option value="retail">Retail Price</option>
                  <option value="wholesale">Wholesale Price</option>
                </select>
                <p className="mt-1 text-sm text-gray-600">
                  Select the pricing tier for this subscription
                </p>
              </div>
            </div>

            {/* Right Column */}
            <div className="space-y-4">
              <h3 className="text-base font-semibold text-gray-900 border-b border-gray-200 pb-1">Delivery Configuration</h3>
              
              {/* Delivery Schedule Type */}
              <div>
                <Tooltip>
                  <TooltipTrigger asChild>
                    <label className="block text-sm font-medium text-gray-700 mb-1 cursor-help">
                      Delivery Schedule <span className="text-red-500">*</span>
                    </label>
                  </TooltipTrigger>
                  <TooltipContent>Choose the delivery frequency for this subscription</TooltipContent>
                </Tooltip>
                <select
                  value={formData.delivery_schedule_type}
                  onChange={(e) => handleScheduleTypeChange(e.target.value)}
                  className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                  required
                >
                  <option value="daily">Daily (Every day)</option>
                  <option value="alternate">Alternate Days (Every other day)</option>
                  <option value="interval">Interval (Every 3-7 days)</option>
                  <option value="weekly_once">Weekly Once (1 day per week)</option>
                  <option value="weekly_twice">Weekly Twice (2 days per week)</option>
                  <option value="weekly_thrice">Weekly Thrice (3 days per week)</option>
                  <option value="custom">Custom Schedule</option>
                </select>
                
                {formData.delivery_schedule_type === 'daily' && (
                  <p className="mt-1 text-sm text-blue-600">
                    📅 Deliveries will occur every day (Mon-Sun)
                  </p>
                )}
                {formData.delivery_schedule_type === 'alternate' && (
                  <p className="mt-1 text-sm text-blue-600">
                    📅 Deliveries will occur every other day starting from the start date (e.g., Day 1, Day 3, Day 5...)
                  </p>
                )}
                {formData.delivery_schedule_type === 'interval' && (
                  <p className="mt-1 text-sm text-blue-600">
                    📅 Deliveries will occur every {formData.interval_days} days from the start date
                  </p>
                )}
                {formData.delivery_schedule_type === 'weekly_once' && (
                  <p className="mt-1 text-sm text-blue-600">
                    📅 Choose any 1 day of the week for delivery
                  </p>
                )}
                {formData.delivery_schedule_type === 'weekly_twice' && (
                  <p className="mt-1 text-sm text-blue-600">
                    📅 Choose any 2 days of the week for delivery
                  </p>
                )}
                {formData.delivery_schedule_type === 'weekly_thrice' && (
                  <p className="mt-1 text-sm text-blue-600">
                    📅 Choose any 3 days of the week for delivery
                  </p>
                )}
                {formData.delivery_schedule_type === 'custom' && (
                  <p className="mt-1 text-sm text-blue-600">
                    📅 Choose your custom delivery days (any combination)
                  </p>
                )}
              </div>

              {/* Interval Days Selector - Show only for interval schedule */}
              {formData.delivery_schedule_type === 'interval' && (
                <div>
                  <label htmlFor="subscription-delivery-interval" className="block text-sm font-medium text-gray-700 mb-1">
                    Delivery Interval <span className="text-red-500">*</span>
                  </label>
                  <select
                    id="subscription-delivery-interval"
                    value={formData.interval_days}
                    onChange={(e) => setFormData(prev => ({ ...prev, interval_days: parseInt(e.target.value) }))}
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    required
                  >
                    <option value={3}>Every 3 days</option>
                    <option value={4}>Every 4 days</option>
                    <option value={5}>Every 5 days</option>
                    <option value={6}>Every 6 days</option>
                    <option value={7}>Every 7 days</option>
                  </select>
                  <p className="mt-1 text-sm text-gray-500">
                    Select how many days between each delivery
                  </p>
                </div>
              )}

              {/* Delivery Days - Show for weekly and custom schedules only (NOT for alternate - it's date-based) */}
              {(formData.delivery_schedule_type === 'weekly_once' || 
                formData.delivery_schedule_type === 'weekly_twice' || 
                formData.delivery_schedule_type === 'weekly_thrice' || 
                formData.delivery_schedule_type === 'custom') && (
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Select Delivery Days <span className="text-red-500">*</span>
                  </label>
                  <div className="grid grid-cols-7 gap-2">
                    {['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'].map((day) => (
                      <button
                        key={day}
                        type="button"
                        onClick={() => handleDayToggle(day)}
                        className={`p-2 text-center rounded-lg border-2 transition-colors ${
                          formData.delivery_days[day]
                            ? 'bg-blue-100 border-blue-300 text-blue-800'
                            : 'bg-gray-50 border-gray-200 text-gray-600 hover:bg-gray-100'
                        }`}
                      >
                        <div className="text-sm font-medium capitalize">{day.slice(0, 3)}</div>
                      </button>
                    ))}
                  </div>
                  {/* Dynamic validation message */}
                  {(() => {
                    const selectedCount = Object.values(formData.delivery_days).filter(d => d).length
                    const scheduleType = formData.delivery_schedule_type
                    
                    if (scheduleType === 'weekly_once') {
                      return (
                        <p className={`mt-1 text-sm ${selectedCount === 1 ? 'text-green-600' : 'text-red-600'}`}>
                          Selected: {selectedCount}/1 day(s) {selectedCount === 1 ? '✓' : '(Required: exactly 1 day)'}
                        </p>
                      )
                    } else if (scheduleType === 'weekly_twice') {
                      return (
                        <p className={`mt-1 text-sm ${selectedCount === 2 ? 'text-green-600' : 'text-red-600'}`}>
                          Selected: {selectedCount}/2 day(s) {selectedCount === 2 ? '✓' : '(Required: exactly 2 days)'}
                        </p>
                      )
                    } else if (scheduleType === 'weekly_thrice') {
                      return (
                        <p className={`mt-1 text-sm ${selectedCount === 3 ? 'text-green-600' : 'text-red-600'}`}>
                          Selected: {selectedCount}/3 day(s) {selectedCount === 3 ? '✓' : '(Required: exactly 3 days)'}
                        </p>
                      )
                    } else if (scheduleType === 'custom') {
                      return (
                        <p className={`mt-1 text-sm ${selectedCount > 0 ? 'text-green-600' : 'text-red-600'}`}>
                          Selected: {selectedCount} day(s) {selectedCount > 0 ? '✓' : '(Required: at least 1 day)'}
                        </p>
                      )
                    }
                    
                    return (
                      <p className="mt-1 text-sm text-gray-600">
                        Selected: {selectedCount} day(s)
                      </p>
                    )
                  })()}
                </div>
              )}

              {/* Delivery Slot */}
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Delivery Slot <span className="text-red-500">*</span>
                </label>
                <div className="flex gap-4">
                  <label className="flex items-center">
                    <input
                      type="radio"
                      name="delivery_slot"
                      value="morning"
                      checked={formData.delivery_slot === 'morning'}
                      onChange={(e) => setFormData(prev => ({ ...prev, delivery_slot: e.target.value as any }))}
                      className="mr-2 w-4 h-4 text-blue-600"
                    />
                    <span className="text-sm text-gray-700">Morning</span>
                  </label>
                  <label className="flex items-center">
                    <input
                      type="radio"
                      name="delivery_slot"
                      value="evening"
                      checked={formData.delivery_slot === 'evening'}
                      onChange={(e) => setFormData(prev => ({ ...prev, delivery_slot: e.target.value as any }))}
                      className="mr-2 w-4 h-4 text-blue-600"
                    />
                    <span className="text-sm text-gray-700">Evening</span>
                  </label>
                </div>
              </div>
            </div>
          </div>

          {/* Full Width Section - Dates & Settings */}
          <div className="mt-6 space-y-4">
            <h3 className="text-base font-semibold text-gray-900 border-b border-gray-200 pb-1">Dates & Settings</h3>
            
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {/* Start & End Date - Only show for new subscriptions */}
              {!subscription && (
                <>
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      Start Date <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="date"
                      value={formData.start_date}
                      onChange={(e) => setFormData(prev => ({ ...prev, start_date: e.target.value }))}
                      min={getTodayLocal()}
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                      required
                    />
                  </div>

                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">
                      End Date (Optional)
                    </label>
                    <input
                      type="date"
                      value={formData.end_date || ''}
                      onChange={(e) => setFormData(prev => ({ ...prev, end_date: e.target.value }))}
                      min={formData.start_date}
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    />
                  </div>
                </>
              )}

              {/* Subscription to Date - Only show for edit mode */}
              {subscription && (
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">
                    Subscription to Date (Optional)
                  </label>
                  <input
                    type="date"
                    value={formData.end_date || ''}
                    onChange={(e) => setFormData(prev => ({ ...prev, end_date: e.target.value }))}
                    max={getYesterdayLocal()}
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                  />
                  <p className="text-xs text-gray-500 mt-1">
                    Set when the subscription should end. Must be before today's date.
                  </p>
                </div>
              )}

              {/* Auto Renew */}
              <div className="flex items-center">
                <input
                  type="checkbox"
                  checked={formData.auto_renew}
                  onChange={(e) => setFormData(prev => ({ ...prev, auto_renew: e.target.checked }))}
                  className="mr-2 w-4 h-4 text-blue-600 rounded focus:ring-2 focus:ring-blue-500"
                />
                <span className="text-sm text-gray-700">
                  Auto-renew subscription when end date is reached
                  {!formData.end_date && (
                    <span className="text-red-600 font-medium"> (Required when no end date is set)</span>
                  )}
                </span>
              </div>
            </div>
          </div>

          {/* Actions */}
          <div className="flex justify-end gap-3 pt-4 border-t border-gray-200 mt-6">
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
              className="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {mutation.isPending 
                ? (isEdit ? 'Updating...' : 'Creating...') 
                : (isEdit ? 'Update Subscription' : 'Create Subscription')
              }
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}
