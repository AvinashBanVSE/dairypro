import { Building2, TrendingUp, Users, CheckCircle, XCircle, ShoppingBag, IndianRupee, Wallet, TrendingDown } from 'lucide-react'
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
  total_customers: number
  active_customers: number
  inactive_customers: number
  retail_customers: number
  wholesale_customers: number
  customers_with_balance: number
  customers_with_advance: number
  total_balance: number
}

interface GrandTotal {
  total_customers: number
  active: number
  inactive: number
  retail: number
  wholesale: number
  with_balance: number
  with_advance: number
  total_balance: number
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

interface PortalCustomerSummaryProps {
  data: PortalSummaryData
}

export default function PortalCustomerSummary({ data }: PortalCustomerSummaryProps) {
  const { setBusinessContext, setBranchContext, selectedBusinessId } = useAuthStore()
  const queryClient = useQueryClient()

  const handleSelectBusiness = (businessId: string, businessName: string) => {
    setBusinessContext(businessId)
    setBranchContext(null) // Clear branch when selecting just business
    
    // Reset queries - clears cache AND sets state back to loading
    // This prevents rendering stale data until new fetch completes
    queryClient.resetQueries({ queryKey: ['customers'] })
    
    toast.success(`Viewing: ${businessName} (All Branches)`)
  }

  const handleSelectBranch = (businessId: string, branchId: string, businessName: string, branchName: string) => {
    setBusinessContext(businessId)
    setBranchContext(branchId)
    // Invalidate specific customer queries to refetch with new context
    queryClient.invalidateQueries({ queryKey: ['customers'] })
    toast.success(`Viewing: ${businessName} - ${branchName}`)
  }

  const { grand_total } = data
  
  // Determine if we're in Business Mode (single business selected) or Portal Mode (no business selected)
  const isBusinessMode = selectedBusinessId && data.data.length > 0
  const businessName = isBusinessMode ? data.data[0].business_name : null

  const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('en-IN', {
      style: 'currency',
      currency: 'INR',
      minimumFractionDigits: 2
    }).format(amount)
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div>
        <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
          {isBusinessMode ? <Building2 className="h-8 w-8 text-blue-600" /> : <Users className="h-8 w-8 text-blue-600" />}
          {isBusinessMode ? `${businessName} - Branch Overview` : 'Platform Customer Summary'}
        </h1>
        <p className="mt-2 text-gray-600">
          {isBusinessMode 
            ? `Viewing all branches in ${businessName}. Select a branch to view detailed customer list.`
            : 'Viewing aggregated customer data across all businesses. Select a business to view detailed customers.'
          }
        </p>
      </div>

      {/* Platform-Wide or Business Stats */}
      <div className="bg-gradient-to-r from-blue-50 to-indigo-50 rounded-xl p-6 border-2 border-blue-200">
        <h2 className="text-lg font-semibold text-gray-900 mb-4 flex items-center gap-2">
          <TrendingUp className="h-5 w-5 text-blue-600" />
          {isBusinessMode ? `${businessName} - Business Statistics` : 'Platform-Wide Statistics'}
        </h2>
        <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-2xl font-bold text-blue-600">{grand_total.total_customers}</p>
            <p className="text-sm text-gray-600">Total</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-2xl font-bold text-green-600">{grand_total.active}</p>
            <p className="text-sm text-gray-600">Active</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-2xl font-bold text-gray-600">{grand_total.inactive}</p>
            <p className="text-sm text-gray-600">Inactive</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-2xl font-bold text-purple-600">{grand_total.retail}</p>
            <p className="text-sm text-gray-600">Retail</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-2xl font-bold text-indigo-600">{grand_total.wholesale}</p>
            <p className="text-sm text-gray-600">Wholesale</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-2xl font-bold text-orange-600">{grand_total.with_balance}</p>
            <p className="text-sm text-gray-600">With Balance</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-2xl font-bold text-teal-600">{grand_total.with_advance}</p>
            <p className="text-sm text-gray-600">With Advance</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className={`text-2xl font-bold ${grand_total.total_balance >= 0 ? 'text-green-600' : 'text-red-600'}`}>
              {formatCurrency(grand_total.total_balance)}
            </p>
            <p className="text-sm text-gray-600">Total Balance</p>
          </div>
        </div>
      </div>

      {/* Key Metrics Row */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div className="bg-white rounded-lg p-4 border-2 border-blue-100">
          <Users className="h-6 w-6 text-blue-600 mb-2" />
          <p className="text-3xl font-bold text-gray-900">{isBusinessMode ? data.data.length : data.total_businesses}</p>
          <p className="text-sm text-gray-600">{isBusinessMode ? 'Branches' : 'Businesses'}</p>
        </div>
        {!isBusinessMode && (
          <div className="bg-white rounded-lg p-4 border-2 border-blue-100">
            <Building2 className="h-6 w-6 text-blue-600 mb-2" />
            <p className="text-3xl font-bold text-gray-900">{data.total_branches}</p>
            <p className="text-sm text-gray-600">Branches</p>
          </div>
        )}
        <div className="bg-white rounded-lg p-4 border-2 border-blue-100">
          <Users className="h-6 w-6 text-blue-600 mb-2" />
          <p className="text-3xl font-bold text-gray-900">{grand_total.total_customers}</p>
          <p className="text-sm text-gray-600">Total Customers</p>
        </div>
      </div>

      {/* Branch Cards */}
      <div>
        <h2 className="text-xl font-semibold text-gray-900 mb-4">
          {isBusinessMode ? 'Branches' : 'Business & Branch Overview'}
        </h2>
        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
          {data.data.map((branch) => (
            <div key={branch.branch_id} className="bg-white rounded-xl border-2 border-gray-200 hover:border-blue-300 transition-all shadow-sm hover:shadow-md">
              <div className="p-6">
                {/* Branch Header */}
                <div className="flex items-start justify-between mb-4">
                  <div className="flex-1">
                    <h3 className="text-lg font-semibold text-gray-900 flex items-center gap-2">
                      <Building2 className="h-5 w-5 text-blue-600" />
                      {!isBusinessMode && branch.business_name}
                      {!isBusinessMode && <span className="text-gray-400 mx-1">›</span>}
                      {branch.branch_name}
                    </h3>
                    <div className="flex gap-3 mt-2 text-xs text-gray-500">
                      {!isBusinessMode && <span className="px-2 py-1 bg-blue-50 rounded">Bus: {branch.business_code}</span>}
                      <span className="px-2 py-1 bg-gray-50 rounded">Branch: {branch.branch_code}</span>
                    </div>
                  </div>
                  <div className="flex gap-2">
                    <button
                      onClick={() => handleSelectBranch(branch.business_id, branch.branch_id, branch.business_name, branch.branch_name)}
                      className="btn-secondary btn-sm"
                    >
                      <Users className="h-4 w-4" />
                      View Branch
                    </button>
                    {!isBusinessMode && (
                      <button
                        onClick={() => handleSelectBusiness(branch.business_id, branch.business_name)}
                        className="btn-secondary btn-sm"
                      >
                        <Building2 className="h-4 w-4" />
                        All Branches
                      </button>
                    )}
                  </div>
                </div>

                {/* Branch Stats */}
                <div className="space-y-3">
                  {/* Customer Counts */}
                  <div className="grid grid-cols-4 gap-2">
                    <div className="text-center p-2 bg-blue-50 rounded">
                      <Users className="h-4 w-4 mx-auto text-blue-600 mb-1" />
                      <p className="text-lg font-bold text-blue-600">{branch.total_customers}</p>
                      <p className="text-xs text-gray-600">Total</p>
                    </div>
                    <div className="text-center p-2 bg-green-50 rounded">
                      <CheckCircle className="h-4 w-4 mx-auto text-green-600 mb-1" />
                      <p className="text-lg font-bold text-green-600">{branch.active_customers}</p>
                      <p className="text-xs text-gray-600">Active</p>
                    </div>
                    <div className="text-center p-2 bg-gray-50 rounded">
                      <XCircle className="h-4 w-4 mx-auto text-gray-600 mb-1" />
                      <p className="text-lg font-bold text-gray-600">{branch.inactive_customers}</p>
                      <p className="text-xs text-gray-600">Inactive</p>
                    </div>
                    <div className="text-center p-2 bg-purple-50 rounded">
                      <ShoppingBag className="h-4 w-4 mx-auto text-purple-600 mb-1" />
                      <p className="text-lg font-bold text-purple-600">{branch.retail_customers}</p>
                      <p className="text-xs text-gray-600">Retail</p>
                    </div>
                  </div>

                  {/* Additional Stats */}
                  <div className="grid grid-cols-2 gap-2">
                    <div className="bg-gray-50 rounded p-2">
                      <div className="flex items-center justify-between">
                        <span className="text-xs text-gray-600">Customer Types</span>
                        <IndianRupee className="h-3 w-3 text-gray-400" />
                      </div>
                      <div className="mt-1 flex justify-between text-sm">
                        <span className="text-gray-700">Wholesale: <strong>{branch.wholesale_customers}</strong></span>
                      </div>
                    </div>
                    <div className="bg-gray-50 rounded p-2">
                      <div className="flex items-center justify-between">
                        <span className="text-xs text-gray-600">Balance Status</span>
                        <Wallet className="h-3 w-3 text-gray-400" />
                      </div>
                      <div className="mt-1 space-y-0.5">
                        <div className="text-sm text-gray-700">
                          <TrendingUp className="h-3 w-3 inline text-orange-600 mr-1" />
                          Balance: <strong>{branch.customers_with_balance}</strong>
                        </div>
                        <div className="text-sm text-gray-700">
                          <TrendingDown className="h-3 w-3 inline text-teal-600 mr-1" />
                          Advance: <strong>{branch.customers_with_advance}</strong>
                        </div>
                      </div>
                    </div>
                  </div>

                  {/* Total Balance */}
                  <div className={`rounded p-3 text-center ${branch.total_balance >= 0 ? 'bg-green-50' : 'bg-red-50'}`}>
                    <p className="text-xs text-gray-600 mb-1">Total Branch Balance</p>
                    <p className={`text-xl font-bold ${branch.total_balance >= 0 ? 'text-green-600' : 'text-red-600'}`}>
                      {formatCurrency(branch.total_balance)}
                    </p>
                  </div>
                </div>
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}
