import { Building2, Users, Package, FolderOpen, Tag } from 'lucide-react'
import { useAuthStore } from '@/store/authStore'
import { useQueryClient } from '@tanstack/react-query'
import toast from 'react-hot-toast'

interface TaxonomyBranchSummary {
  business_id: string
  business_name: string
  business_code: string
  branch_id: string
  branch_name: string
  branch_code: string
  total_brands: number
  total_categories: number
  total_subcategories: number
}

interface PortalTaxonomySummaryData {
  mode: 'portal_summary'
  data: TaxonomyBranchSummary[]
  total_businesses: number
  total_branches: number
  grand_total: {
    total_brands: number
    total_categories: number
    total_subcategories: number
  }
}

interface Props {
  data: PortalTaxonomySummaryData
}

export default function PortalTaxonomySummary({ data }: Props) {
  const queryClient = useQueryClient()
  const { setBusinessContext, setBranchContext, selectedBusinessId } = useAuthStore()

  const isBusinessMode = !!selectedBusinessId
  const grand_total = data.grand_total || {
    total_brands: 0,
    total_categories: 0,
    total_subcategories: 0,
  }

  const handleSelectBranch = (businessId: string, branchId: string, businessName: string, branchName: string) => {
    setBusinessContext(businessId)
    setBranchContext(branchId)
    queryClient.invalidateQueries({ queryKey: ['brands'] })
    queryClient.invalidateQueries({ queryKey: ['all-categories'] })
    queryClient.invalidateQueries({ queryKey: ['all-subcategories'] })
    toast.success(`Viewing: ${businessName} - ${branchName}`)
  }

  const handleSelectBusiness = (businessId: string, businessName: string) => {
    setBusinessContext(businessId)
    setBranchContext(null)
    queryClient.invalidateQueries({ queryKey: ['brands'] })
    queryClient.invalidateQueries({ queryKey: ['all-categories'] })
    queryClient.invalidateQueries({ queryKey: ['all-subcategories'] })
    toast.success(`Viewing: ${businessName} (All Branches)`)
  }

  return (
    <div className="space-y-6">
      {/* Page Header */}
      <div>
        <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
          <Package className="h-8 w-8 text-blue-600" />
          {isBusinessMode ? 'Business Taxonomy Overview' : 'Platform Taxonomy Summary'}
        </h1>
        <p className="text-gray-600 mt-2">
          {isBusinessMode
            ? 'Viewing taxonomy data for selected business. Select a branch to manage detailed taxonomy.'
            : 'Viewing aggregated taxonomy data across all businesses. Select a business to view detailed taxonomy.'}
        </p>
      </div>

      {/* Platform-Wide Statistics */}
      <div>
        <h2 className="text-xl font-semibold text-gray-900 mb-4 flex items-center gap-2">
          <Building2 className="h-5 w-5 text-blue-600" />
          Platform-Wide Statistics
        </h2>
        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          {/* Brands */}
          <div className="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl p-6 border-2 border-blue-200">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-4xl font-bold text-blue-900">{grand_total.total_brands}</p>
                <p className="text-sm font-medium text-blue-700 mt-1">Brands</p>
              </div>
              <div className="p-4 bg-white rounded-lg shadow-sm">
                <Building2 className="h-8 w-8 text-blue-600" />
              </div>
            </div>
          </div>

          {/* Categories */}
          <div className="bg-gradient-to-br from-green-50 to-green-100 rounded-xl p-6 border-2 border-green-200">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-4xl font-bold text-green-900">{grand_total.total_categories}</p>
                <p className="text-sm font-medium text-green-700 mt-1">Categories</p>
              </div>
              <div className="p-4 bg-white rounded-lg shadow-sm">
                <FolderOpen className="h-8 w-8 text-green-600" />
              </div>
            </div>
          </div>

          {/* Subcategories */}
          <div className="bg-gradient-to-br from-purple-50 to-purple-100 rounded-xl p-6 border-2 border-purple-200">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-4xl font-bold text-purple-900">{grand_total.total_subcategories}</p>
                <p className="text-sm font-medium text-purple-700 mt-1">Subcategories</p>
              </div>
              <div className="p-4 bg-white rounded-lg shadow-sm">
                <Tag className="h-8 w-8 text-purple-600" />
              </div>
            </div>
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
            <span className="font-medium">
              {grand_total.total_brands + grand_total.total_categories + grand_total.total_subcategories}
            </span>
            <span>Total Taxonomy Items</span>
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
                      title="View and manage taxonomy for this branch"
                    >
                      <Package className="h-4 w-4" />
                      Manage Taxonomy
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
                <div className="grid grid-cols-3 gap-4">
                  <div className="text-center">
                    <div className="inline-flex items-center justify-center w-12 h-12 rounded-full bg-blue-100 mb-2">
                      <Building2 className="h-6 w-6 text-blue-600" />
                    </div>
                    <p className="text-2xl font-bold text-gray-900">{item.total_brands}</p>
                    <p className="text-xs text-gray-500 mt-1">Brands</p>
                  </div>
                  
                  <div className="text-center">
                    <div className="inline-flex items-center justify-center w-12 h-12 rounded-full bg-green-100 mb-2">
                      <FolderOpen className="h-6 w-6 text-green-600" />
                    </div>
                    <p className="text-2xl font-bold text-gray-900">{item.total_categories}</p>
                    <p className="text-xs text-gray-500 mt-1">Categories</p>
                  </div>
                  
                  <div className="text-center">
                    <div className="inline-flex items-center justify-center w-12 h-12 rounded-full bg-purple-100 mb-2">
                      <Tag className="h-6 w-6 text-purple-600" />
                    </div>
                    <p className="text-2xl font-bold text-gray-900">{item.total_subcategories}</p>
                    <p className="text-xs text-gray-500 mt-1">Subcategories</p>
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
