import React, { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { useAuthStore } from '@/store/authStore'
import branchService from '@/services/branchService'
import { Branch, BranchFormData } from '@/types'
import { 
  Building, 
  Plus, 
  Edit, 
  Trash2, 
  // Eye, 
  BarChart3,
  MapPin,
  Phone,
  Clock,
  Users,
  ShoppingCart,
  Package,
  CheckCircle,
  XCircle,
  IndianRupee,
  Truck,
  TrendingUp,
  Search,
  SortAsc,
  AlertCircle,
  Activity,
  Zap,
  Target,
  // Activity
} from 'lucide-react'
import toast from 'react-hot-toast'

export default function BranchDashboard() {
  const { hasAnyRole, selectedBranchId, isBusinessOwner, selectedBusinessId, isPortalOwner } = useAuthStore()
  const queryClient = useQueryClient()
  
  // Only business owners in business mode need business context
  // Portal owners can view all branches without business context
  const requiresBusinessContext = isBusinessOwner && !isPortalOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true
  const [showForm, setShowForm] = useState(false)
  const [editingBranch, setEditingBranch] = useState<Branch | null>(null)
  const [viewingStats, setViewingStats] = useState<Branch | null>(null)
  const [searchTerm, setSearchTerm] = useState('')
  const [sortBy, setSortBy] = useState<'name' | 'users' | 'customers' | 'products' | 'subscriptions'>('name')
  const [sortOrder, setSortOrder] = useState<'asc' | 'desc'>('asc')
  const [viewMode, setViewMode] = useState<'grid' | 'list'>('grid')
  const [formData, setFormData] = useState<BranchFormData>({
    name: '',
    code: '',
    address: '',
    phone: '',
    timezone: 'Asia/Kolkata',
    is_active: true,
  })

  // Determine current mode for business owners
  const getCurrentMode = () => {
    if (isBusinessOwner) {
      if (selectedBranchId) {
        return 'branch' // Branch Mode: specific branch selected
      } else {
        return 'business' // Business Mode: all branches in business
      }
    }
    return 'default' // Other roles see only their branch
  }

  const currentMode = getCurrentMode()

  // Fetch branches with context
  const { data: branches = [], isLoading, isError, error } = useQuery({
    queryKey: ['branches', selectedBranchId, selectedBusinessId],
    queryFn: () => branchService.getBranches(),
    enabled: hasBusinessContext,
    retry: 1,
  })

  // Filter and sort branches
  const filteredAndSortedBranches = React.useMemo(() => {
    const filtered = branches.filter(branch => 
      branch.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      branch.code.toLowerCase().includes(searchTerm.toLowerCase()) ||
      branch.address?.toLowerCase().includes(searchTerm.toLowerCase())
    )

    filtered.sort((a, b) => {
      let aValue: number | string
      let bValue: number | string

      switch (sortBy) {
        case 'users':
          aValue = a.users_count || 0
          bValue = b.users_count || 0
          break
        case 'customers':
          aValue = a.customers_count || 0
          bValue = b.customers_count || 0
          break
        case 'products':
          aValue = a.product_variants_count || 0
          bValue = b.product_variants_count || 0
          break
        case 'subscriptions':
          aValue = a.subscriptions_count || 0
          bValue = b.subscriptions_count || 0
          break
        default:
          aValue = a.name
          bValue = b.name
      }

      if (typeof aValue === 'string' && typeof bValue === 'string') {
        return sortOrder === 'asc' 
          ? aValue.localeCompare(bValue)
          : bValue.localeCompare(aValue)
      } else {
        return sortOrder === 'asc' 
          ? (aValue as number) - (bValue as number)
          : (bValue as number) - (aValue as number)
      }
    })

    return filtered
  }, [branches, searchTerm, sortBy, sortOrder])

  // Create branch mutation
  const createMutation = useMutation({
    mutationFn: (data: BranchFormData) => branchService.createBranch(data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['branches'] })
      toast.success('Branch created successfully!')
      setShowForm(false)
      resetForm()
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to create branch')
    },
  })

  // Update branch mutation
  const updateMutation = useMutation({
    mutationFn: ({ id, data }: { id: string; data: BranchFormData }) => 
      branchService.updateBranch(id, data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['branches'] })
      toast.success('Branch updated successfully!')
      setEditingBranch(null)
      resetForm()
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to update branch')
    },
  })

  // Delete branch mutation
  const deleteMutation = useMutation({
    mutationFn: (id: string) => branchService.deleteBranch(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['branches'] })
      toast.success('Branch deleted successfully!')
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to delete branch')
    },
  })

  const resetForm = () => {
    setFormData({
      name: '',
      code: '',
      address: '',
      phone: '',
      timezone: 'Asia/Kolkata',
      is_active: true,
    })
  }

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault()
    if (editingBranch) {
      updateMutation.mutate({ id: editingBranch.id, data: formData })
    } else {
      createMutation.mutate(formData)
    }
  }

  const handleEdit = (branch: Branch) => {
    setEditingBranch(branch)
    setFormData({
      name: branch.name,
      code: branch.code,
      address: branch.address || '',
      phone: branch.phone || '',
      timezone: branch.timezone || 'Asia/Kolkata',
      is_active: branch.is_active,
    })
    setShowForm(true)
  }

  const handleDelete = (branch: Branch) => {
    if (window.confirm(`Are you sure you want to delete "${branch.name}"?`)) {
      deleteMutation.mutate(branch.id)
    }
  }

  const isOwner = hasAnyRole(['portal_owner', 'business_owner'])

  if (!isOwner) {
    return (
      <div className="text-center py-12">
        <XCircle className="h-12 w-12 text-red-500 mx-auto mb-4" />
        <h3 className="text-lg font-medium text-gray-900 mb-2">Access Denied</h3>
        <p className="text-gray-500">Only owners can access branch management.</p>
      </div>
    )
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
          <h1 className="text-3xl font-bold text-gray-900">
            Branch Dashboard
            {isBusinessOwner && (
              <span className="ml-3 text-sm font-normal text-gray-500">
                {currentMode === 'branch' ? (
                  <span className="bg-green-100 text-green-800 px-2 py-1 rounded-full">Branch Mode</span>
                ) : currentMode === 'business' ? (
                  <span className="bg-blue-100 text-blue-800 px-2 py-1 rounded-full">Business Mode</span>
                ) : null}
              </span>
            )}
          </h1>
          <p className="text-gray-600 mt-1">
            {currentMode === 'branch' 
              ? 'Viewing specific branch details and statistics'
              : currentMode === 'business'
              ? 'Managing all branches in your business'
              : 'Manage and monitor all your business branches'
            }
          </p>
        </div>
        
        {/* Search and Controls */}
        <div className="flex flex-col sm:flex-row gap-3">
          {/* Search */}
          <div className="relative">
            <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 h-4 w-4" />
            <input
              type="text"
              placeholder="Search branches..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className="pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 w-full sm:w-64"
            />
          </div>
          
          {/* Sort */}
          <div className="flex gap-2">
            <select
              value={sortBy}
              onChange={(e) => setSortBy(e.target.value as any)}
              className="px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
              <option value="name">Sort by Name</option>
              <option value="users">Sort by Users</option>
              <option value="customers">Sort by Customers</option>
              <option value="products">Sort by Products</option>
              <option value="subscriptions">Sort by Subscriptions</option>
            </select>
            
            <button
              onClick={() => setSortOrder(sortOrder === 'asc' ? 'desc' : 'asc')}
              className="px-3 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 focus:ring-2 focus:ring-primary-500"
            >
              <SortAsc className={`h-4 w-4 ${sortOrder === 'desc' ? 'rotate-180' : ''}`} />
            </button>
          </div>
          
          {/* View Mode */}
          <div className="flex border border-gray-300 rounded-lg overflow-hidden">
            <button
              onClick={() => setViewMode('grid')}
              className={`px-3 py-2 ${viewMode === 'grid' ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'}`}
            >
              <BarChart3 className="h-4 w-4" />
            </button>
            <button
              onClick={() => setViewMode('list')}
              className={`px-3 py-2 ${viewMode === 'list' ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'}`}
            >
              <Activity className="h-4 w-4" />
            </button>
          </div>
          
          {/* Add Branch */}
          <button
            onClick={() => {
              setEditingBranch(null)
              setShowForm(true)
              resetForm()
            }}
            className="inline-flex items-center px-4 py-2 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500"
          >
            <Plus className="h-4 w-4 mr-2" />
            Add Branch
          </button>
        </div>
      </div>

      {/* Statistics Overview */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6">
        {/* Total Branches */}
        <div className="bg-gradient-to-br from-blue-50 to-blue-100 border border-blue-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-blue-600">Total Branches</p>
              <p className="text-3xl font-bold text-blue-900">{branches.length}</p>
            </div>
            <div className="bg-blue-500 p-3 rounded-lg">
              <Building className="h-6 w-6 text-white" />
            </div>
          </div>
        </div>

        {/* Total Users */}
        <div className="bg-gradient-to-br from-green-50 to-green-100 border border-green-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-green-600">Total Users</p>
              <p className="text-3xl font-bold text-green-900">
                {branches.reduce((sum, branch) => sum + (branch.users_count || 0), 0)}
              </p>
            </div>
            <div className="bg-green-500 p-3 rounded-lg">
              <Users className="h-6 w-6 text-white" />
            </div>
          </div>
        </div>

        {/* Total Customers */}
        <div className="bg-gradient-to-br from-purple-50 to-purple-100 border border-purple-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-purple-600">Total Customers</p>
              <p className="text-3xl font-bold text-purple-900">
                {branches.reduce((sum, branch) => sum + (branch.customers_count || 0), 0)}
              </p>
            </div>
            <div className="bg-purple-500 p-3 rounded-lg">
              <ShoppingCart className="h-6 w-6 text-white" />
            </div>
          </div>
        </div>

        {/* Total Products */}
        <div className="bg-gradient-to-br from-orange-50 to-orange-100 border border-orange-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-orange-600">Total Products</p>
              <p className="text-3xl font-bold text-orange-900">
                {branches.reduce((sum, branch) => sum + (branch.product_variants_count || 0), 0)}
              </p>
            </div>
            <div className="bg-orange-500 p-3 rounded-lg">
              <Package className="h-6 w-6 text-white" />
            </div>
          </div>
        </div>

        {/* Total Subscriptions */}
        <div className="bg-gradient-to-br from-emerald-50 to-emerald-100 border border-emerald-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-emerald-600">Total Subscriptions</p>
              <p className="text-3xl font-bold text-emerald-900">
                {branches.reduce((sum, branch) => sum + (branch.subscriptions_count || 0), 0)}
              </p>
            </div>
            <div className="bg-emerald-500 p-3 rounded-lg">
              <TrendingUp className="h-6 w-6 text-white" />
            </div>
          </div>
        </div>
      </div>

      {/* Branches Grid */}
      {isLoading ? (
        <div className="flex flex-col items-center justify-center py-20">
          <div className="animate-spin rounded-full h-16 w-16 border-b-4 border-primary-600 mb-4"></div>
          <p className="text-gray-600 text-lg">Loading branches...</p>
        </div>
      ) : isError ? (
        <div className="bg-red-50 border-2 border-red-200 rounded-xl p-8 text-center">
          <AlertCircle className="h-16 w-16 text-red-500 mx-auto mb-4" />
          <h3 className="text-xl font-semibold text-red-900 mb-2">Failed to Load Branches</h3>
          <p className="text-red-700 mb-4">
            {(error as any)?.response?.data?.message || (error as Error)?.message || 'An error occurred while fetching branches'}
          </p>
          <button
            onClick={() => queryClient.invalidateQueries({ queryKey: ['branches'] })}
            className="inline-flex items-center px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700"
          >
            <Activity className="h-4 w-4 mr-2" />
            Retry
          </button>
        </div>
      ) : filteredAndSortedBranches.length === 0 ? (
        <div className="bg-gradient-to-br from-blue-50 to-indigo-50 border-2 border-blue-200 rounded-xl p-12 text-center">
          <Building className="h-20 w-20 text-blue-400 mx-auto mb-6" />
          <h3 className="text-2xl font-bold text-gray-900 mb-3">No Branches Found</h3>
          {searchTerm ? (
            <>
              <p className="text-gray-600 mb-6 max-w-md mx-auto">
                No branches match your search criteria: <span className="font-semibold">"{searchTerm}"</span>
              </p>
              <button
                onClick={() => setSearchTerm('')}
                className="inline-flex items-center px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
              >
                <XCircle className="h-5 w-5 mr-2" />
                Clear Search
              </button>
            </>
          ) : (
            <>
              <p className="text-gray-600 mb-6 max-w-md mx-auto">
                {currentMode === 'branch'
                  ? 'You are viewing a specific branch. Switch to Business Mode to see all branches.'
                  : 'Get started by creating your first branch location. Branches help you manage multiple locations efficiently.'}
              </p>
              {currentMode !== 'branch' && (
                <button
                  onClick={() => {
                    setEditingBranch(null)
                    setShowForm(true)
                    resetForm()
                  }}
                  className="inline-flex items-center px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors shadow-lg"
                >
                  <Plus className="h-5 w-5 mr-2" />
                  Create Your First Branch
                </button>
              )}
            </>
          )}
        </div>
      ) : (
        <div className={`grid gap-6 ${viewMode === 'grid' ? 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3' : 'grid-cols-1'}`}>
          {filteredAndSortedBranches.map((branch) => (
            <BranchCard
              key={branch.id}
              branch={branch}
              onEdit={handleEdit}
              onDelete={handleDelete}
              onViewStats={setViewingStats}
            />
          ))}
        </div>
      )}

      {/* Add/Edit Branch Form Modal */}
      {showForm && (
        <BranchFormModal
          formData={formData}
          setFormData={setFormData}
          onSubmit={handleSubmit}
          onClose={() => {
            setShowForm(false)
            setEditingBranch(null)
            resetForm()
          }}
          isEditing={!!editingBranch}
          isLoading={createMutation.isPending || updateMutation.isPending}
        />
      )}

      {/* Branch Statistics Modal */}
      {viewingStats && (
        <BranchStatsModal
          branch={viewingStats}
          onClose={() => setViewingStats(null)}
        />
      )}
    </div>
  )
}

// Branch Card Component
function BranchCard({ 
  branch, 
  onEdit, 
  onDelete, 
  onViewStats 
}: { 
  branch: Branch
  onEdit: (branch: Branch) => void
  onDelete: (branch: Branch) => void
  onViewStats: (branch: Branch) => void
}) {
  // Calculate performance indicators
  const totalActivity = (branch.users_count || 0) + (branch.customers_count || 0) + (branch.subscriptions_count || 0)
  const performanceLevel = totalActivity > 50 ? 'high' : totalActivity > 20 ? 'medium' : 'low'
  
  const getPerformanceColor = (level: string) => {
    switch (level) {
      case 'high': return 'text-green-600 bg-green-50 border-green-200'
      case 'medium': return 'text-yellow-600 bg-yellow-50 border-yellow-200'
      case 'low': return 'text-red-600 bg-red-50 border-red-200'
      default: return 'text-gray-600 bg-gray-50 border-gray-200'
    }
  }

  const getPerformanceIcon = (level: string) => {
    switch (level) {
      case 'high': return <Zap className="h-4 w-4" />
      case 'medium': return <Target className="h-4 w-4" />
      case 'low': return <AlertCircle className="h-4 w-4" />
      default: return <Activity className="h-4 w-4" />
    }
  }

  return (
    <div className="bg-white border border-gray-200 rounded-xl shadow-sm hover:shadow-lg transition-all duration-200 overflow-hidden">
      {/* Header */}
      <div className="bg-gradient-to-r from-gray-50 to-gray-100 px-6 py-4 border-b border-gray-200">
        <div className="flex items-center justify-between">
          <div className="flex items-center space-x-3">
            <div className="bg-primary-500 p-2 rounded-lg">
              <Building className="h-6 w-6 text-white" />
            </div>
            <div>
              <h3 className="text-lg font-semibold text-gray-900">{branch.name}</h3>
              <p className="text-sm text-gray-600">Code: {branch.code}</p>
            </div>
          </div>
          <div className="flex items-center space-x-2">
            <div className={`px-3 py-1 rounded-full text-xs font-medium border ${getPerformanceColor(performanceLevel)}`}>
              <div className="flex items-center space-x-1">
                {getPerformanceIcon(performanceLevel)}
                <span className="capitalize">{performanceLevel} Activity</span>
              </div>
            </div>
            {branch.is_active ? (
              <div className="flex items-center text-green-600">
                <CheckCircle className="h-5 w-5 mr-1" />
                <span className="text-xs font-medium">Active</span>
              </div>
            ) : (
              <div className="flex items-center text-red-600">
                <XCircle className="h-5 w-5 mr-1" />
                <span className="text-xs font-medium">Inactive</span>
              </div>
            )}
          </div>
        </div>
      </div>

      {/* Content */}
      <div className="p-6">
        {/* Contact Information */}
        <div className="space-y-3 mb-6">
          {branch.address && (
            <div className="flex items-start text-sm text-gray-600">
              <MapPin className="h-4 w-4 mr-2 mt-0.5 flex-shrink-0" />
              <span className="line-clamp-2">{branch.address}</span>
            </div>
          )}
          {branch.phone && (
            <div className="flex items-center text-sm text-gray-600">
              <Phone className="h-4 w-4 mr-2 flex-shrink-0" />
              <span>{branch.phone}</span>
            </div>
          )}
          {branch.timezone && (
            <div className="flex items-center text-sm text-gray-600">
              <Clock className="h-4 w-4 mr-2 flex-shrink-0" />
              <span>{branch.timezone}</span>
            </div>
          )}
        </div>

        {/* Primary Statistics */}
        <div className="grid grid-cols-2 gap-4 mb-4">
          <div className="bg-blue-50 rounded-lg p-4 text-center">
            <div className="text-2xl font-bold text-blue-900">{branch.users_count || 0}</div>
            <div className="text-sm text-blue-600 font-medium">Users</div>
          </div>
          <div className="bg-green-50 rounded-lg p-4 text-center">
            <div className="text-2xl font-bold text-green-900">{branch.customers_count || 0}</div>
            <div className="text-sm text-green-600 font-medium">Customers</div>
          </div>
          <div className="bg-purple-50 rounded-lg p-4 text-center">
            <div className="text-2xl font-bold text-purple-900">{branch.product_variants_count || 0}</div>
            <div className="text-sm text-purple-600 font-medium">Products</div>
          </div>
          <div className="bg-orange-50 rounded-lg p-4 text-center">
            <div className="text-2xl font-bold text-orange-900">{branch.subscriptions_count || 0}</div>
            <div className="text-sm text-orange-600 font-medium">Subscriptions</div>
          </div>
        </div>
        
        {/* Secondary Statistics */}
        <div className="grid grid-cols-4 gap-2 mb-6">
          <div className="text-center">
            <div className="text-lg font-semibold text-gray-800">{branch.brands_count || 0}</div>
            <div className="text-xs text-gray-500">Brands</div>
          </div>
          <div className="text-center">
            <div className="text-lg font-semibold text-gray-800">{branch.categories_count || 0}</div>
            <div className="text-xs text-gray-500">Categories</div>
          </div>
          <div className="text-center">
            <div className="text-lg font-semibold text-gray-800">{branch.deliveries_count || 0}</div>
            <div className="text-xs text-gray-500">Deliveries</div>
          </div>
          <div className="text-center">
            <div className="text-lg font-semibold text-gray-800">{branch.suppliers_count || 0}</div>
            <div className="text-xs text-gray-500">Suppliers</div>
          </div>
        </div>

        {/* Action Buttons */}
        <div className="flex space-x-2">
          <button
            onClick={() => onViewStats(branch)}
            className="flex-1 inline-flex items-center justify-center px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 transition-colors"
          >
            <BarChart3 className="h-4 w-4 mr-2" />
            Analytics
          </button>
          <button
            onClick={() => onEdit(branch)}
            className="flex-1 inline-flex items-center justify-center px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-primary-500 transition-colors"
          >
            <Edit className="h-4 w-4 mr-2" />
            Edit
          </button>
          <button
            onClick={() => onDelete(branch)}
            className="inline-flex items-center justify-center px-4 py-2 border border-red-300 text-red-700 rounded-lg hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500 transition-colors"
          >
            <Trash2 className="h-4 w-4" />
          </button>
        </div>
      </div>
    </div>
  )
}

// Branch Form Modal Component
function BranchFormModal({
  formData,
  setFormData,
  onSubmit,
  onClose,
  isEditing,
  isLoading
}: {
  formData: BranchFormData
  setFormData: (data: BranchFormData) => void
  onSubmit: (e: React.FormEvent) => void
  onClose: () => void
  isEditing: boolean
  isLoading: boolean
}) {
  return (
    <div className="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
      <div className="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
        <div className="mt-3">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-medium text-gray-900">
              {isEditing ? 'Edit Branch' : 'Create New Branch'}
            </h3>
            <button
              onClick={onClose}
              className="text-gray-400 hover:text-gray-600"
            >
              <XCircle className="h-6 w-6" />
            </button>
          </div>

          <form onSubmit={onSubmit} className="space-y-4">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Branch Name *
              </label>
              <input
                type="text"
                required
                value={formData.name}
                onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500"
                placeholder="Enter branch name"
              />
            </div>

            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Branch Code
              </label>
              <input
                type="text"
                value={formData.code}
                onChange={(e) => setFormData({ ...formData, code: e.target.value.toUpperCase() })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500"
                placeholder="Enter branch code (auto-generates if left blank)"
              />
              <p className="text-xs text-gray-500 mt-1">Leave blank to auto-generate a unique code.</p>
            </div>

            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Address
              </label>
              <textarea
                value={formData.address}
                onChange={(e) => setFormData({ ...formData, address: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500"
                placeholder="Enter branch address"
                rows={3}
              />
            </div>

            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Phone
              </label>
              <input
                type="tel"
                value={formData.phone}
                onChange={(e) => setFormData({ ...formData, phone: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500"
                placeholder="Enter phone number"
              />
            </div>

            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Timezone
              </label>
              <select
                value={formData.timezone}
                onChange={(e) => setFormData({ ...formData, timezone: e.target.value })}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500"
              >
                <option value="Asia/Kolkata">Asia/Kolkata</option>
                <option value="Asia/Dubai">Asia/Dubai</option>
                <option value="America/New_York">America/New_York</option>
                <option value="Europe/London">Europe/London</option>
              </select>
            </div>

            <div className="flex items-center">
              <input
                type="checkbox"
                id="is_active"
                checked={formData.is_active}
                onChange={(e) => setFormData({ ...formData, is_active: e.target.checked })}
                className="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded"
              />
              <label htmlFor="is_active" className="ml-2 block text-sm text-gray-900">
                Active
              </label>
            </div>

            <div className="flex justify-end space-x-3 pt-4">
              <button
                type="button"
                onClick={onClose}
                className="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={isLoading}
                className="px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 disabled:opacity-50"
              >
                {isLoading ? 'Saving...' : isEditing ? 'Update Branch' : 'Create Branch'}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  )
}

// Branch Statistics Modal Component
function BranchStatsModal({
  branch,
  onClose
}: {
  branch: Branch
  onClose: () => void
}) {
  const { data: stats, isLoading } = useQuery({
    queryKey: ['branch-stats', branch.id],
    queryFn: () => branchService.getBranchStatistics(branch.id),
  })

  return (
    <div className="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
      <div className="relative top-20 mx-auto p-5 border w-full max-w-4xl shadow-lg rounded-md bg-white">
        <div className="mt-3">
          <div className="flex items-center justify-between mb-6">
            <h3 className="text-lg font-medium text-gray-900">
              Statistics for {branch.name}
            </h3>
            <button
              onClick={onClose}
              className="text-gray-400 hover:text-gray-600"
            >
              <XCircle className="h-6 w-6" />
            </button>
          </div>

          {isLoading ? (
            <div className="flex justify-center py-8">
              <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-primary-600"></div>
            </div>
          ) : stats ? (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
              <div className="bg-blue-50 p-4 rounded-lg">
                <div className="flex items-center">
                  <Users className="h-8 w-8 text-blue-600" />
                  <div className="ml-3">
                    <p className="text-sm font-medium text-blue-800">Total Users</p>
                    <p className="text-2xl font-bold text-blue-900">{stats.users_count}</p>
                    <p className="text-xs text-blue-600">{stats.active_users_count} active</p>
                  </div>
                </div>
              </div>

              <div className="bg-green-50 p-4 rounded-lg">
                <div className="flex items-center">
                  <ShoppingCart className="h-8 w-8 text-green-600" />
                  <div className="ml-3">
                    <p className="text-sm font-medium text-green-800">Total Customers</p>
                    <p className="text-2xl font-bold text-green-900">{stats.customers_count}</p>
                    <p className="text-xs text-green-600">{stats.active_customers_count} active</p>
                  </div>
                </div>
              </div>

              <div className="bg-purple-50 p-4 rounded-lg">
                <div className="flex items-center">
                  <Package className="h-8 w-8 text-purple-600" />
                  <div className="ml-3">
                    <p className="text-sm font-medium text-purple-800">Inventory Items</p>
                    <p className="text-2xl font-bold text-purple-900">{stats.inventory_items_count}</p>
                  </div>
                </div>
              </div>

              <div className="bg-yellow-50 p-4 rounded-lg">
                <div className="flex items-center">
                  <IndianRupee className="h-8 w-8 text-yellow-600" />
                  <div className="ml-3">
                    <p className="text-sm font-medium text-yellow-800">Today's Sales</p>
                    <p className="text-2xl font-bold text-yellow-900">₹{stats.total_sales_today.toLocaleString()}</p>
                  </div>
                </div>
              </div>

              <div className="bg-red-50 p-4 rounded-lg">
                <div className="flex items-center">
                  <Truck className="h-8 w-8 text-red-600" />
                  <div className="ml-3">
                    <p className="text-sm font-medium text-red-800">Today's Deliveries</p>
                    <p className="text-2xl font-bold text-red-900">{stats.total_deliveries_today}</p>
                  </div>
                </div>
              </div>

              <div className="bg-indigo-50 p-4 rounded-lg">
                <div className="flex items-center">
                  <TrendingUp className="h-8 w-8 text-indigo-600" />
                  <div className="ml-3">
                    <p className="text-sm font-medium text-indigo-800">Activity Score</p>
                    <p className="text-2xl font-bold text-indigo-900">
                      {Math.round((stats.active_users_count + stats.active_customers_count + stats.total_deliveries_today) / 3)}
                    </p>
                  </div>
                </div>
              </div>
            </div>
          ) : (
            <div className="text-center py-8">
              <p className="text-gray-500">No statistics available</p>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}
