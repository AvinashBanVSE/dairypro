import { useState, useEffect } from 'react'
import { useForm } from 'react-hook-form'
import { yupResolver } from '@hookform/resolvers/yup'
import * as yup from 'yup'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'
import { Inventory, ProductVariant } from '@/types'
import { useAuthStore } from '@/store/authStore'
import toast from 'react-hot-toast'
import { ContextRequiredWarning } from '@/components/ContextRequiredWarning'
import { 
  Package, 
  Plus, 
  Minus,
  X, 
  Search, 
  Loader2, 
  AlertTriangle,
  TrendingDown,
  // TrendingUp,
  Archive,
  CheckCircle,
  Bell,
  BellRing
} from 'lucide-react'
import { formatForDisplay } from '@/lib/dateUtils'


interface StockAdjustmentForm {
  product_variant_id: string
  quantity: number
  movement_type: 'purchase' | 'adjustment'
  reason: string
}

export default function InventoryPage() {
  const qc = useQueryClient()
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner, setBusinessContext, setBranchContext, canActInBranch } = useAuthStore()
  
  // Portal owners and business owners need business context
  const requiresBusinessContext = isPortalOwner || isBusinessOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true
  
  // Stock add/adjust actions require branch context (Branch Mode for owners;
  // non-owner roles are inherently bound to their own branch)
  const hasBranchContext = canActInBranch()
  
  const [showAdjustmentForm, setShowAdjustmentForm] = useState(false)
  const [adjustmentType, setAdjustmentType] = useState<'add' | 'remove'>('add')
  const [searchTerm, setSearchTerm] = useState('')
  const [statusFilter, setStatusFilter] = useState<string>('')
  // Inventory list is not paginated by backend; no currentPage needed
  const [showAlerts, setShowAlerts] = useState(false)
  const [hasShownAlert, setHasShownAlert] = useState(false)

  // Fetch inventory
  const { data: inventoryData, isLoading } = useQuery({
    queryKey: ['inventory', statusFilter, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get<Inventory[]>('/inventory', (
      statusFilter ? { status: statusFilter } : undefined
    )),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Fetch products for dropdown
  const { data: productsData } = useQuery({
    queryKey: ['products-all', selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get<any>('/products', { per_page: 1000 }),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Form schema
  const adjustmentSchema = yup.object({
    product_variant_id: yup.string().required('Product is required'),
    quantity: yup.number().typeError('Quantity must be a number').integer('Quantity must be a whole number').positive('Quantity must be positive').required('Quantity is required'),
    movement_type: yup.string().oneOf(['purchase', 'adjustment']).required(),
    reason: yup.string().required('Reason is required'),
  })

  const { register, handleSubmit, reset, formState: { errors } } = useForm<StockAdjustmentForm>({
    resolver: yupResolver(adjustmentSchema),
    defaultValues: {
      movement_type: 'purchase'
    }
  })

  // Mutations
  const adjustStockMutation = useMutation({
    mutationFn: (data: StockAdjustmentForm) => {
      if (data.movement_type === 'purchase') {
        return apiService.post('/inventory/add-stock', {
          product_variant_id: data.product_variant_id,
          quantity: Math.abs(data.quantity),
          movement_type: 'purchase',
          reason: data.reason,
        })
      } else {
        const adjustment_quantity = adjustmentType === 'remove' ? -Math.abs(data.quantity) : Math.abs(data.quantity)
        return apiService.post('/inventory/adjust-stock', {
          product_variant_id: data.product_variant_id,
          adjustment_quantity,
          reason: data.reason,
        })
      }
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['inventory'] })
      toast.success('Stock adjusted successfully')
      reset()
      setShowAdjustmentForm(false)
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to adjust stock')
    }
  })

  // Handlers
  const onAdjustmentSubmit = (data: StockAdjustmentForm) => {
    adjustStockMutation.mutate(data)
  }

  const getStockStatus = (packageCount: number): { status: string; color: string; icon: any } => {
    if (packageCount === 0) {
      return { status: 'Out of Stock', color: 'text-red-600 bg-red-100', icon: AlertTriangle }
    } else if (packageCount < 50) {
      return { status: 'Low Stock', color: 'text-orange-600 bg-orange-100', icon: TrendingDown }
    } else if (packageCount < 100) {
      return { status: 'Medium', color: 'text-yellow-600 bg-yellow-100', icon: Archive }
    } else {
      return { status: 'Good Stock', color: 'text-green-600 bg-green-100', icon: CheckCircle }
    }
  }

  const resetFilters = () => {
    setStatusFilter('')
    setSearchTerm('')
  }

  // Calculate stats (ensure numeric package counts)
  // Safely extract inventory list - handle both array and nested data structures
  const inventoryList = Array.isArray(inventoryData?.data) 
    ? (inventoryData.data as Inventory[]) 
    : Array.isArray(inventoryData) 
    ? (inventoryData as Inventory[])
    : []
  
  const toQty = (x: any) => Number(x ?? 0)
  const totalProducts = inventoryList.length
  const lowStockItems = inventoryList.filter(i => {
    const q = toQty(i.package_count)
    return q > 0 && q < 50
  })
  const outOfStockItems = inventoryList.filter(i => toQty(i.package_count) === 0)
  const lowStockCount = lowStockItems.length
  const outOfStockCount = outOfStockItems.length
  const goodStockCount = inventoryList.filter(i => toQty(i.package_count) >= 100).length || 0
  const criticalAlerts = [...outOfStockItems, ...lowStockItems]

  // Stock alert notifications - must run before any early return to preserve hook order
  useEffect(() => {
    if (!hasShownAlert && criticalAlerts.length > 0 && inventoryList.length > 0) {
      const alertMessage = `⚠️ ${outOfStockCount} out of stock, ${lowStockCount} low stock items!`
      toast.error(alertMessage, {
        duration: 5000,
        icon: '📦',
      })
      setHasShownAlert(true)
    }
  }, [criticalAlerts.length, outOfStockCount, lowStockCount, hasShownAlert, inventoryList.length])

  // Check for context required warning AFTER all hooks are called (preserves hook order)
  const contextData = inventoryData as any
  if (contextData?.data?.mode === 'context_required') {
    return (
      <ContextRequiredWarning
        message={contextData.data.message || ''}
        reason={contextData.data.reason}
        availableBranches={contextData.data.available_branches}
        onBranchSelect={(branchId, businessId) => {
          setBusinessContext(businessId)
          setBranchContext(branchId)
        }}
      />
    )
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
            <Package className="h-8 w-8 text-blue-600" />
            Inventory Management
          </h1>
          <p className="mt-2 text-gray-600">Track and manage stock levels</p>
        </div>
        <div className="flex items-center gap-3">
          {criticalAlerts.length > 0 && (
            <button
              onClick={() => setShowAlerts(!showAlerts)}
              className="btn-secondary btn-lg flex items-center gap-2 relative"
            >
              <BellRing className="h-5 w-5 text-orange-600 animate-pulse" />
              <span className="font-bold">{criticalAlerts.length} Alerts</span>
              <span className="absolute -top-1 -right-1 h-6 w-6 bg-red-500 text-white text-xs font-bold rounded-full flex items-center justify-center">
                {criticalAlerts.length}
              </span>
            </button>
          )}
          <button
            onClick={() => setShowAdjustmentForm(!showAdjustmentForm)}
            disabled={!hasBranchContext}
            title={!hasBranchContext ? 'Please select a branch to adjust stock' : ''}
            className={`btn-primary btn-lg flex items-center gap-2 ${showAdjustmentForm ? 'bg-gray-500 hover:bg-gray-600' : ''} ${
              !hasBranchContext
                ? 'bg-gray-300 hover:bg-gray-300 text-gray-500 cursor-not-allowed opacity-60'
                : ''
            }`}
          >
            {showAdjustmentForm ? <X className="h-5 w-5" /> : <Plus className="h-5 w-5" />}
            {showAdjustmentForm ? 'Cancel' : 'Adjust Stock'}
          </button>
        </div>
      </div>

      {/* Stock Alerts Panel */}
      {showAlerts && criticalAlerts.length > 0 && (
        <div className="bg-orange-50 border-2 border-orange-300 rounded-xl p-6 animate-in fade-in slide-in-from-top-4">
          <div className="flex items-center justify-between mb-4">
            <div className="flex items-center gap-3">
              <Bell className="h-6 w-6 text-orange-600" />
              <h3 className="text-xl font-bold text-orange-900">Stock Alerts</h3>
            </div>
            <button
              onClick={() => setShowAlerts(false)}
              className="text-orange-600 hover:text-orange-800"
            >
              <X className="h-5 w-5" />
            </button>
          </div>
          <div className="space-y-2 max-h-64 overflow-y-auto">
            {criticalAlerts.map((item) => {
              const packageCount = Number(item.package_count ?? 0)
              const contentUnit = item.product_variant?.content_unit || 'unit'
              const contentQuantity = item.product_variant?.content_quantity || 0
              const totalContent = packageCount * contentQuantity
              return (
              <div
                key={item.id}
                className={`p-4 rounded-lg border-2 ${
                  packageCount === 0 ? 'bg-red-50 border-red-300' : 'bg-yellow-50 border-yellow-300'
                }`}
              >
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-3">
                    <AlertTriangle
                      className={`h-5 w-5 ${packageCount === 0 ? 'text-red-600' : 'text-yellow-600'}`}
                    />
                    <div>
                      <p className="font-semibold text-gray-900">
                        {item.product_variant?.name || 'Unknown Product'}
                      </p>
                      <p className="text-sm text-gray-600">
                        SKU: {item.product_variant?.sku || 'N/A'}
                      </p>
                    </div>
                  </div>
                  <div className="text-right">
                    <p className={`text-2xl font-bold ${packageCount === 0 ? 'text-red-600' : 'text-yellow-600'}`}>
                      {packageCount}
                    </p>
                    <p className="text-xs text-gray-600">packages ({totalContent.toFixed(2)} {contentUnit})</p>
                  </div>
                </div>
              </div>
            )})}
          </div>
        </div>
      )}

      {/* Stats Dashboard */}
      <div className="grid grid-cols-1 md:grid-cols-4 gap-6">
        <div className="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl p-6 border border-blue-200 hover:shadow-lg transition-shadow">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-blue-600">Total Products</p>
              <p className="text-3xl font-bold text-blue-900 mt-2">
                {isLoading ? <Loader2 className="h-8 w-8 animate-spin" /> : totalProducts}
              </p>
              <p className="text-xs text-blue-600 mt-1">In inventory</p>
            </div>
            <div className="bg-blue-200 p-3 rounded-lg">
              <Package className="h-8 w-8 text-blue-700" />
            </div>
          </div>
        </div>

        <div className="bg-gradient-to-br from-green-50 to-green-100 rounded-xl p-6 border border-green-200 hover:shadow-lg transition-shadow">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-green-600">Good Stock</p>
              <p className="text-3xl font-bold text-green-900 mt-2">
                {isLoading ? <Loader2 className="h-8 w-8 animate-spin" /> : goodStockCount}
              </p>
              <p className="text-xs text-green-600 mt-1">Sufficient levels</p>
            </div>
            <div className="bg-green-200 p-3 rounded-lg">
              <CheckCircle className="h-8 w-8 text-green-700" />
            </div>
          </div>
        </div>

        <div className="bg-gradient-to-br from-orange-50 to-orange-100 rounded-xl p-6 border border-orange-200 hover:shadow-lg transition-shadow">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-orange-600">Low Stock</p>
              <p className="text-3xl font-bold text-orange-900 mt-2">
                {isLoading ? <Loader2 className="h-8 w-8 animate-spin" /> : lowStockCount}
              </p>
              <p className="text-xs text-orange-600 mt-1">Need restock</p>
            </div>
            <div className="bg-orange-200 p-3 rounded-lg">
              <TrendingDown className="h-8 w-8 text-orange-700" />
            </div>
          </div>
        </div>

        <div className="bg-gradient-to-br from-red-50 to-red-100 rounded-xl p-6 border border-red-200 hover:shadow-lg transition-shadow">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-red-600">Out of Stock</p>
              <p className="text-3xl font-bold text-red-900 mt-2">
                {isLoading ? <Loader2 className="h-8 w-8 animate-spin" /> : outOfStockCount}
              </p>
              <p className="text-xs text-red-600 mt-1">Critical</p>
            </div>
            <div className="bg-red-200 p-3 rounded-lg">
              <AlertTriangle className="h-8 w-8 text-red-700" />
            </div>
          </div>
        </div>
      </div>

      {/* Stock Adjustment Form */}
      {showAdjustmentForm && (
        <div className="bg-blue-50 border-2 border-blue-200 rounded-xl p-6">
          <h3 className="text-xl font-bold text-blue-900 mb-4">Stock Adjustment</h3>
          
          {/* Add/Remove Toggle */}
          <div className="flex gap-2 mb-4">
            <button
              type="button"
              onClick={() => setAdjustmentType('add')}
              className={`flex-1 py-3 px-4 rounded-lg font-medium transition-colors flex items-center justify-center gap-2 ${
                adjustmentType === 'add'
                  ? 'bg-green-500 text-white'
                  : 'bg-gray-200 text-gray-700 hover:bg-gray-300'
              }`}
            >
              <Plus className="h-5 w-5" />
              Add Stock
            </button>
            <button
              type="button"
              onClick={() => setAdjustmentType('remove')}
              className={`flex-1 py-3 px-4 rounded-lg font-medium transition-colors flex items-center justify-center gap-2 ${
                adjustmentType === 'remove'
                  ? 'bg-red-500 text-white'
                  : 'bg-gray-200 text-gray-700 hover:bg-gray-300'
              }`}
            >
              <Minus className="h-5 w-5" />
              Remove Stock
            </button>
          </div>

          <form onSubmit={handleSubmit(onAdjustmentSubmit)} className="space-y-4">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Product *
                </label>
                <select {...register('product_variant_id')} className="input">
                  <option value="">Select product</option>
                  {(productsData?.data as any)?.data?.map((product: ProductVariant) => (
                    <option key={product.id} value={product.id}>
                      {product.name} ({product.sku})
                    </option>
                  ))}
                </select>
                {errors.product_variant_id && (
                  <p className="text-red-600 text-sm mt-1">{errors.product_variant_id.message}</p>
                )}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Quantity *
                </label>
                <input
                  {...register('quantity')}
                  type="number"
                  className="input"
                  placeholder="Enter quantity"
                  min="1"
                  step="1"
                />
                {errors.quantity && (
                  <p className="text-red-600 text-sm mt-1">{errors.quantity.message}</p>
                )}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Movement Type *
                </label>
                <select {...register('movement_type')} className="input">
                  <option value="purchase">Purchase</option>
                  <option value="adjustment">Adjustment</option>
                </select>
                {errors.movement_type && (
                  <p className="text-red-600 text-sm mt-1">{errors.movement_type.message}</p>
                )}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Reason
                </label>
                <input
                  {...register('reason')}
                  type="text"
                  className="input"
                  placeholder="Enter reason (required for adjustments)"
                />
                {errors.reason && (
                  <p className="text-red-600 text-sm mt-1">{errors.reason.message}</p>
                )}
              </div>
            </div>

            <div className="flex gap-3 justify-end">
              <button
                type="button"
                onClick={() => {
                  setShowAdjustmentForm(false)
                  reset()
                }}
                className="btn-secondary btn-md"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={adjustStockMutation.isPending}
                className={`btn-md flex items-center gap-2 ${
                  adjustmentType === 'add'
                    ? 'bg-green-500 hover:bg-green-600 text-white'
                    : 'bg-red-500 hover:bg-red-600 text-white'
                }`}
              >
                {adjustStockMutation.isPending ? (
                  <>
                    <Loader2 className="h-4 w-4 animate-spin" />
                    Processing...
                  </>
                ) : (
                  <>
                    {adjustmentType === 'add' ? <Plus className="h-4 w-4" /> : <Minus className="h-4 w-4" />}
                    {adjustmentType === 'add' ? 'Add' : 'Remove'} Stock
                  </>
                )}
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Search and Filters */}
      <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div className="md:col-span-2 relative">
            <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-5 w-5 text-gray-400" />
            <input
              type="text"
              placeholder="Search by product name or SKU..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className="input pl-10"
            />
          </div>

          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="input"
          >
            <option value="">All Stock Levels</option>
            <option value="out_of_stock">Out of Stock</option>
            <option value="low">Low Stock</option>
            <option value="medium">Medium Stock</option>
            <option value="high">Good Stock</option>
          </select>
        </div>
        {(searchTerm || statusFilter) && (
          <button
            onClick={resetFilters}
            className="mt-4 text-sm text-primary-600 hover:text-primary-700 font-medium"
          >
            Clear Filters
          </button>
        )}
      </div>

      {/* Inventory List */}
      <div className="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
        {isLoading ? (
          <div className="p-12 text-center">
            <Loader2 className="h-12 w-12 animate-spin text-blue-600 mx-auto mb-4" />
            <p className="text-gray-600">Loading inventory...</p>
          </div>
        ) : inventoryList.length === 0 ? (
          <div className="p-12 text-center">
            <Package className="h-16 w-16 text-gray-300 mx-auto mb-4" />
            <h3 className="text-lg font-medium text-gray-900 mb-2">No inventory records found</h3>
            <p className="text-gray-600 mb-6">Add stock to get started</p>
            <button
              onClick={() => setShowAdjustmentForm(true)}
              className="btn-primary btn-md inline-flex items-center gap-2"
            >
              <Plus className="h-4 w-4" />
              Add Stock
            </button>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-gray-200">
              <thead className="bg-gray-50">
                <tr>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Product
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    SKU
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Package Count
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Per Package
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Status
                  </th>
                  <th className="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">
                    Last Updated
                  </th>
                </tr>
              </thead>
              <tbody className="bg-white divide-y divide-gray-200">
                {inventoryList.map((item) => {
                  const packageCount = Number(item.package_count ?? 0)
                  const stockInfo = getStockStatus(packageCount)
                  const StatusIcon = stockInfo.icon
                  const contentUnit = item.product_variant?.content_unit || 'unit'
                  const contentQuantity = item.product_variant?.content_quantity || 0
                  const totalContent = packageCount * contentQuantity
                  
                  return (
                    <tr key={item.id} className="hover:bg-gray-50 transition-colors">
                      <td className="px-6 py-4">
                        <div className="flex items-center gap-3">
                          <div className="h-10 w-10 rounded-full bg-blue-100 flex items-center justify-center">
                            <Package className="h-5 w-5 text-blue-600" />
                          </div>
                          <div>
                            <div className="text-sm font-medium text-gray-900">
                              {item.product_variant?.name || 'N/A'}
                            </div>
                          </div>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <span className="text-sm font-mono text-gray-700">
                          {item.product_variant?.sku || 'N/A'}
                        </span>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="text-lg font-bold text-gray-900">
                          {packageCount} packages
                        </div>
                        <div className="text-xs text-gray-500">
                          ({totalContent.toFixed(2)} {contentUnit} total)
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <span className="text-sm text-gray-600">
                          {contentQuantity} {contentUnit}
                        </span>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <span className={`inline-flex items-center gap-1 px-3 py-1 rounded-lg text-sm font-medium ${stockInfo.color}`}>
                          <StatusIcon className="h-4 w-4" />
                          {stockInfo.status}
                        </span>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                        {formatForDisplay(item.last_updated_at)}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Pagination removed: backend returns non-paginated inventory */}
    </div>
  )
}
