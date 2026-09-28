import { Building2, TrendingUp, Package, Users, Clock, CheckCircle, AlertTriangle, Sun, Wallet } from 'lucide-react'
import { useAuthStore } from '@/store/authStore'
import { useQueryClient } from '@tanstack/react-query'
import toast from 'react-hot-toast'

interface BusinessBranchSummary {
  business_id: string
  business_name: string
  business_code: string
  branch_id: string
  branch_name: string
  branch_code: string
  total_subscriptions: number
  active_subscriptions: number
  paused_subscriptions: number
  expired_subscriptions: number
  morning_subscriptions: number
  evening_subscriptions: number
  prepaid_subscriptions: number
  postpaid_subscriptions: number
}

interface GrandTotal {
  total_subscriptions: number
  active: number
  paused: number
  expired: number
  morning: number
  evening: number
  prepaid: number
  postpaid: number
}

interface PortalSummaryData {
  success: boolean
  message: string
  mode: string
  data: BusinessBranchSummary[]
  total_businesses: number
  total_branches: number
  grand_total: GrandTotal
}

interface PortalSubscriptionSummaryProps {
  data: PortalSummaryData
}

export default function PortalSubscriptionSummary({ data }: PortalSubscriptionSummaryProps) {
  const { setBusinessContext, setBranchContext, selectedBusinessId } = useAuthStore()
  const queryClient = useQueryClient()

  const handleSelectBusiness = (businessId: string, businessName: string) => {
    setBusinessContext(businessId)
    setBranchContext(null) // Clear branch when selecting just business
    
    // Reset queries - clears cache AND sets state back to loading
    // This prevents rendering stale data until new fetch completes
    queryClient.resetQueries({ queryKey: ['subscriptions'] })
    queryClient.resetQueries({ queryKey: ['subscriptions-all'] })
    
    toast.success(`Viewing: ${businessName} (All Branches)`)
  }

  const handleSelectBranch = (businessId: string, branchId: string, businessName: string, branchName: string) => {
    setBusinessContext(businessId)
    setBranchContext(branchId)
    // Invalidate specific subscription queries to refetch with new context
    queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
    queryClient.invalidateQueries({ queryKey: ['subscriptions-all'] })
    toast.success(`Viewing: ${businessName} - ${branchName}`)
  }

  const { grand_total } = data
  
  // Determine if we're in Business Mode (single business selected) or Portal Mode (no business selected)
  const isBusinessMode = selectedBusinessId && data.data.length > 0
  const businessName = isBusinessMode ? data.data[0].business_name : null

  return (
    <div className="space-y-6">
      {/* Header */}
      <div>
        <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
          {isBusinessMode ? <Building2 className="h-8 w-8 text-blue-600" /> : <Package className="h-8 w-8 text-blue-600" />}
          {isBusinessMode ? `${businessName} - Branch Overview` : 'Platform Subscription Summary'}
        </h1>
        <p className="mt-2 text-gray-600">
          {isBusinessMode 
            ? `Viewing all branches in ${businessName}. Select a branch to view detailed subscriptions.`
            : 'Viewing aggregated subscription data across all businesses. Select a business to view detailed subscriptions.'
          }
        </p>
      </div>

      {/* Platform-Wide or Business Stats */}
      <div className="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl p-6 border-2 border-blue-200">
        <h2 className="text-lg font-semibold text-gray-900 mb-4 flex items-center gap-2">
          <TrendingUp className="h-5 w-5 text-blue-600" />
          {isBusinessMode ? `${businessName} - Business Statistics` : 'Platform-Wide Statistics'}
        </h2>
        <div className="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-8 gap-4">
          {/* Total */}
          <div className="text-center">
            <p className="text-2xl font-bold text-blue-600">{grand_total.total_subscriptions}</p>
            <p className="text-xs text-gray-600 mt-1">Total</p>
          </div>
          
          {/* Active */}
          <div className="text-center">
            <p className="text-2xl font-bold text-green-600">{grand_total.active}</p>
            <p className="text-xs text-gray-600 mt-1">Active</p>
          </div>
          
          {/* Paused */}
          <div className="text-center">
            <p className="text-2xl font-bold text-yellow-600">{grand_total.paused}</p>
            <p className="text-xs text-gray-600 mt-1">Paused</p>
          </div>
          
          {/* Expired */}
          <div className="text-center">
            <p className="text-2xl font-bold text-red-600">{grand_total.expired}</p>
            <p className="text-xs text-gray-600 mt-1">Expired</p>
          </div>
          
          {/* Morning */}
          <div className="text-center">
            <p className="text-2xl font-bold text-orange-600">{grand_total.morning}</p>
            <p className="text-xs text-gray-600 mt-1">Morning</p>
          </div>
          
          {/* Evening */}
          <div className="text-center">
            <p className="text-2xl font-bold text-purple-600">{grand_total.evening}</p>
            <p className="text-xs text-gray-600 mt-1">Evening</p>
          </div>
          
          {/* Prepaid */}
          <div className="text-center">
            <p className="text-2xl font-bold text-indigo-600">{grand_total.prepaid}</p>
            <p className="text-xs text-gray-600 mt-1">Prepaid</p>
          </div>
          
          {/* Postpaid */}
          <div className="text-center">
            <p className="text-2xl font-bold text-teal-600">{grand_total.postpaid}</p>
            <p className="text-xs text-gray-600 mt-1">Postpaid</p>
          </div>
        </div>
      </div>

      {/* Summary Info */}
      <div className="bg-white rounded-lg border border-gray-200 p-4">
        <div className="flex items-center gap-6 text-sm text-gray-600">
          {!isBusinessMode && (
            <div className="flex items-center gap-2">
              <Building2 className="h-4 w-4 text-blue-600" />
              <span className="font-medium">{data.total_businesses}</span>
              <span>Business{data.total_businesses !== 1 ? 'es' : ''}</span>
            </div>
          )}
          <div className="flex items-center gap-2">
            <Users className="h-4 w-4 text-green-600" />
            <span className="font-medium">{data.total_branches}</span>
            <span>Branch{data.total_branches !== 1 ? 'es' : ''}</span>
          </div>
          <div className="flex items-center gap-2">
            <Package className="h-4 w-4 text-purple-600" />
            <span className="font-medium">{grand_total.total_subscriptions}</span>
            <span>Total Subscriptions</span>
          </div>
        </div>
      </div>

      {/* Business/Branch Cards */}
      <div>
        <h2 className="text-xl font-semibold text-gray-900 mb-4">
          {isBusinessMode ? 'Branches' : 'Business & Branch Overview'}
        </h2>
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {data.data.map((item) => (
            <div
              key={item.branch_id}
              className="bg-white rounded-xl border-2 border-gray-200 hover:border-blue-400 hover:shadow-lg transition-all duration-200"
            >
              {/* Card Header */}
              <div className="bg-gradient-to-r from-blue-50 to-indigo-50 p-4 rounded-t-xl border-b border-gray-200">
                <div className="flex items-start justify-between">
                  <div>
                    {!isBusinessMode && (
                      <h3 className="text-lg font-bold text-gray-900 flex items-center gap-2">
                        <Building2 className="h-5 w-5 text-blue-600" />
                        {item.business_name}
                      </h3>
                    )}
                    <p className={`text-gray-600 flex items-center gap-2 ${isBusinessMode ? 'text-lg font-bold text-gray-900' : 'text-sm mt-1'}`}>
                      <Users className={isBusinessMode ? "h-5 w-5 text-blue-600" : "h-4 w-4"} />
                      {item.branch_name}
                    </p>
                    <div className="flex gap-3 mt-2 text-xs text-gray-500">
                      {!isBusinessMode && <span className="bg-white px-2 py-1 rounded">Bus: {item.business_code}</span>}
                      <span className="bg-white px-2 py-1 rounded">Branch: {item.branch_code}</span>
                    </div>
                  </div>
                  <div className="flex flex-col gap-2">
                    <button
                      onClick={() => handleSelectBranch(item.business_id, item.branch_id, item.business_name, item.branch_name)}
                      className="btn-primary btn-sm flex items-center gap-2 whitespace-nowrap"
                      title="View this specific branch"
                    >
                      <Package className="h-4 w-4" />
                      View Branch
                    </button>
                    {!isBusinessMode && (
                      <button
                        onClick={() => handleSelectBusiness(item.business_id, item.business_name)}
                        className="btn-secondary btn-sm flex items-center gap-2 whitespace-nowrap"
                        title="View all branches in this business"
                      >
                        <Building2 className="h-4 w-4" />
                        All Branches
                      </button>
                    )}
                  </div>
                </div>
              </div>

              {/* Card Body - Statistics */}
              <div className="p-6">
                {/* Primary Stats */}
                <div className="grid grid-cols-4 gap-4 mb-4">
                  <div className="text-center">
                    <div className="inline-flex items-center justify-center w-12 h-12 rounded-full bg-blue-100 mb-2">
                      <Package className="h-6 w-6 text-blue-600" />
                    </div>
                    <p className="text-2xl font-bold text-gray-900">{item.total_subscriptions}</p>
                    <p className="text-xs text-gray-500 mt-1">Total</p>
                  </div>
                  
                  <div className="text-center">
                    <div className="inline-flex items-center justify-center w-12 h-12 rounded-full bg-green-100 mb-2">
                      <CheckCircle className="h-6 w-6 text-green-600" />
                    </div>
                    <p className="text-2xl font-bold text-green-600">{item.active_subscriptions}</p>
                    <p className="text-xs text-gray-500 mt-1">Active</p>
                  </div>
                  
                  <div className="text-center">
                    <div className="inline-flex items-center justify-center w-12 h-12 rounded-full bg-yellow-100 mb-2">
                      <Clock className="h-6 w-6 text-yellow-600" />
                    </div>
                    <p className="text-2xl font-bold text-yellow-600">{item.paused_subscriptions}</p>
                    <p className="text-xs text-gray-500 mt-1">Paused</p>
                  </div>
                  
                  <div className="text-center">
                    <div className="inline-flex items-center justify-center w-12 h-12 rounded-full bg-red-100 mb-2">
                      <AlertTriangle className="h-6 w-6 text-red-600" />
                    </div>
                    <p className="text-2xl font-bold text-red-600">{item.expired_subscriptions}</p>
                    <p className="text-xs text-gray-500 mt-1">Expired</p>
                  </div>
                </div>

                {/* Secondary Stats */}
                <div className="grid grid-cols-2 gap-3 pt-4 border-t border-gray-100">
                  {/* Delivery Slots */}
                  <div className="bg-orange-50 rounded-lg p-3">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-medium text-gray-600">Delivery Slots</span>
                      <Sun className="h-4 w-4 text-orange-600" />
                    </div>
                    <div className="space-y-1">
                      <div className="flex justify-between text-sm">
                        <span className="text-gray-600">Morning:</span>
                        <span className="font-semibold text-orange-600">{item.morning_subscriptions}</span>
                      </div>
                      <div className="flex justify-between text-sm">
                        <span className="text-gray-600">Evening:</span>
                        <span className="font-semibold text-purple-600">{item.evening_subscriptions}</span>
                      </div>
                    </div>
                  </div>

                  {/* Billing Types */}
                  <div className="bg-indigo-50 rounded-lg p-3">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-medium text-gray-600">Billing Types</span>
                      <Wallet className="h-4 w-4 text-indigo-600" />
                    </div>
                    <div className="space-y-1">
                      <div className="flex justify-between text-sm">
                        <span className="text-gray-600">Prepaid:</span>
                        <span className="font-semibold text-indigo-600">{item.prepaid_subscriptions}</span>
                      </div>
                      <div className="flex justify-between text-sm">
                        <span className="text-gray-600">Postpaid:</span>
                        <span className="font-semibold text-teal-600">{item.postpaid_subscriptions}</span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          ))}
        </div>
      </div>

      {/* Empty State */}
      {data.data.length === 0 && (
        <div className="text-center py-12 bg-gray-50 rounded-xl border-2 border-dashed border-gray-300">
          <Package className="h-16 w-16 text-gray-400 mx-auto mb-4" />
          <h3 className="text-lg font-medium text-gray-900 mb-2">No Subscription Data</h3>
          <p className="text-gray-600">There are no subscriptions in any business yet.</p>
        </div>
      )}
    </div>
  )
}
