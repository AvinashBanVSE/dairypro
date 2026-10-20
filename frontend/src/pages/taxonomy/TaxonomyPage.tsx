import { useState, useMemo } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import taxonomyService from '@/services/taxonomyService'
import { Brand, Category, Subcategory } from '@/types'
import { useAuthStore } from '@/store/authStore'
import { 
  Plus, Search, Edit2, Trash2, Building2, FolderOpen, Tag,
  ChevronDown, ChevronRight, Loader2, X, Save, AlertCircle
} from 'lucide-react'
import toast from 'react-hot-toast'
import PortalTaxonomySummary from './PortalTaxonomySummary'
import api from '@/services/api'

interface TreeNode {
  type: 'brand' | 'category' | 'subcategory'
  data: Brand | Category | Subcategory
  children?: TreeNode[]
}

export default function TaxonomyPageNew() {
  const qc = useQueryClient()
  const { user, selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner, canActInBranch } = useAuthStore()
  
  // Only business owners need business context - portal owners can view all taxonomy
  const requiresBusinessContext = isBusinessOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true
  
  // Check if we should show summary view (portal/business owner without branch selected)
  const shouldShowSummary = (isPortalOwner || isBusinessOwner) && !selectedBranchId

  // Create/edit/delete actions require Branch Mode - read-only in Portal/Business Mode
  const hasBranchContext = canActInBranch()
  
  const [searchTerm, setSearchTerm] = useState('')
  const [expandedNodes, setExpandedNodes] = useState<Set<string>>(new Set())
  const [editingNode, setEditingNode] = useState<{ type: string; id: string; name: string } | null>(null)
  const [deletingNode, setDeletingNode] = useState<string | null>(null)
  const [creatingNode, setCreatingNode] = useState<{ type: 'brand' | 'category' | 'subcategory'; parentId?: string } | null>(null)
  const [newItemName, setNewItemName] = useState('')
  const [editValue, setEditValue] = useState('')
  // Multi-select brands for category creation (M:N relationship)
  const [selectedBrandIdsForCategory, setSelectedBrandIdsForCategory] = useState<string[]>([])
  const [selectedBrandForSubcategory, setSelectedBrandForSubcategory] = useState('')
  const [selectedCategoryForSubcategory, setSelectedCategoryForSubcategory] = useState('')
  // Brand management modal for editing category brand associations
  const [managingBrandsForCategory, setManagingBrandsForCategory] = useState<{ id: string; name: string } | null>(null)

  // Optimized: Parallel queries for faster loading
  const brandsQuery = useQuery({
    queryKey: ['brands', user?.branch?.id, selectedBusinessId, selectedBranchId],
    queryFn: () => taxonomyService.getBrands(),
    enabled: hasBusinessContext,
    retry: false,
    staleTime: 0, // Always refetch after invalidation
  })

  const allCategoriesQuery = useQuery({
    queryKey: ['all-categories', user?.branch?.id, selectedBusinessId, selectedBranchId],
    queryFn: () => taxonomyService.getAllCategories(),
    enabled: hasBusinessContext,
    retry: false,
    staleTime: 0, // Always refetch after invalidation
  })

  const allSubcategoriesQuery = useQuery({
    queryKey: ['all-subcategories', user?.branch?.id, selectedBusinessId, selectedBranchId],
    queryFn: () => taxonomyService.getAllSubcategories(),
    enabled: hasBusinessContext,
    retry: false,
    staleTime: 0, // Always refetch after invalidation
  })

  // Taxonomy summary query for portal mode
  const taxonomySummaryQuery = useQuery({
    queryKey: ['taxonomy-summary', selectedBusinessId],
    queryFn: async () => {
      const response = await api.get('/taxonomy/summary')
      return response.data
    },
    enabled: shouldShowSummary,
    retry: false,
    staleTime: 0,
  })

  // Mutations
  const createBrandMutation = useMutation({
    mutationFn: (name: string) => taxonomyService.createBrand(name),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['brands', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Brand created')
      setCreatingNode(null)
      setNewItemName('')
    },
    onError: (error: any) => {
      toast.error(error?.response?.data?.message || 'Failed to create brand')
    },
  })

  const updateBrandMutation = useMutation({
    mutationFn: ({ id, name }: { id: string; name: string }) => taxonomyService.updateBrand(id, name),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['brands', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Brand updated')
      setEditingNode(null)
    },
  })

  const deleteBrandMutation = useMutation({
    mutationFn: (id: string) => taxonomyService.deleteBrand(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['brands', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      qc.invalidateQueries({ queryKey: ['all-categories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      qc.invalidateQueries({ queryKey: ['all-subcategories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Brand deleted')
      setDeletingNode(null)
    },
    onError: () => setDeletingNode(null),
  })

  const createCategoryMutation = useMutation({
    mutationFn: ({ brand_ids, name }: { brand_ids: string[]; name: string }) =>
      taxonomyService.createCategory(brand_ids, name),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['all-categories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Category created')
      setCreatingNode(null)
      setNewItemName('')
      setSelectedBrandIdsForCategory([]) // Reset multi-select
    },
    onError: (error: any) => {
      toast.error(error?.response?.data?.message || 'Failed to create category')
    },
  })

  const updateCategoryMutation = useMutation({
    mutationFn: ({ id, name }: { id: string; name: string }) => taxonomyService.updateCategory(id, name),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['all-categories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Category updated')
      setEditingNode(null)
    },
  })

  const deleteCategoryMutation = useMutation({
    mutationFn: (id: string) => taxonomyService.deleteCategory(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['all-categories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      qc.invalidateQueries({ queryKey: ['all-subcategories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Category deleted')
      setDeletingNode(null)
    },
    onError: () => setDeletingNode(null),
  })

  const createSubcategoryMutation = useMutation({
    mutationFn: ({ category_id, name }: { category_id: string; name: string }) => 
      taxonomyService.createSubcategory(category_id, name),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['all-subcategories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Subcategory created')
      setCreatingNode(null)
      setNewItemName('')
    },
    onError: (error: any) => {
      toast.error(error?.response?.data?.message || 'Failed to create subcategory')
    },
  })

  const updateSubcategoryMutation = useMutation({
    mutationFn: ({ id, name }: { id: string; name: string }) => taxonomyService.updateSubcategory(id, name),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['all-subcategories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Subcategory updated')
      setEditingNode(null)
    },
  })

  const deleteSubcategoryMutation = useMutation({
    mutationFn: (id: string) => taxonomyService.deleteSubcategory(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['all-subcategories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Subcategory deleted')
      setDeletingNode(null)
    },
    onError: () => setDeletingNode(null),
  })

  // Brand-Category Association Mutations
  const associateBrandMutation = useMutation({
    mutationFn: ({ brandId, categoryId }: { brandId: string; categoryId: string }) =>
      taxonomyService.associateBrandCategory(brandId, categoryId),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['all-categories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Brand associated with category')
    },
    onError: (error: any) => {
      toast.error(error?.response?.data?.message || 'Failed to associate brand')
    },
  })

  const dissociateBrandMutation = useMutation({
    mutationFn: ({ brandId, categoryId }: { brandId: string; categoryId: string }) =>
      taxonomyService.dissociateBrandCategory(brandId, categoryId),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['all-categories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
      toast.success('Brand removed from category')
    },
    onError: (error: any) => {
      toast.error(error?.response?.data?.message || 'Failed to remove brand')
    },
  })

  // Memoized tree building for performance
  // Note: Brand-Category is a Many-to-Many relationship via brand_categories junction table
  const tree = useMemo((): TreeNode[] => {
    const brands = brandsQuery.data || []
    const categories = allCategoriesQuery.data || []
    const subcategories = allSubcategoriesQuery.data || []

    return brands.map(brand => ({
      type: 'brand' as const,
      data: brand,
      children: categories
        // Filter categories that have this brand in their brands array (M:N relationship)
        .filter(cat => cat.brands && cat.brands.some(b => b.id === brand.id))
        .map(category => ({
          type: 'category' as const,
          data: category,
          children: subcategories
            .filter(sub => sub.category_id === category.id)
            .map(subcategory => ({
              type: 'subcategory' as const,
              data: subcategory,
            })),
        })),
    }))
  }, [brandsQuery.data, allCategoriesQuery.data, allSubcategoriesQuery.data])

  const toggleNode = (id: string) => {
    const newExpanded = new Set(expandedNodes)
    if (newExpanded.has(id)) {
      newExpanded.delete(id)
    } else {
      newExpanded.add(id)
    }
    setExpandedNodes(newExpanded)
  }

  const startEdit = (type: string, id: string, name: string) => {
    setEditingNode({ type, id, name })
    setEditValue(name)
  }

  const saveEdit = () => {
    if (!editingNode || !editValue.trim()) return
    
    const { type, id } = editingNode
    if (type === 'brand') {
      updateBrandMutation.mutate({ id, name: editValue.trim() })
    } else if (type === 'category') {
      updateCategoryMutation.mutate({ id, name: editValue.trim() })
    } else if (type === 'subcategory') {
      updateSubcategoryMutation.mutate({ id, name: editValue.trim() })
    }
  }

  const confirmDelete = (type: string, id: string, name: string) => {
    if (window.confirm(`Delete ${type} "${name}"? This cannot be undone.`)) {
      setDeletingNode(id)
      if (type === 'brand') deleteBrandMutation.mutate(id)
      else if (type === 'category') deleteCategoryMutation.mutate(id)
      else if (type === 'subcategory') deleteSubcategoryMutation.mutate(id)
    }
  }

  const handleCreateNew = () => {
    if (!newItemName.trim() || !creatingNode) return

    if (creatingNode.type === 'brand') {
      createBrandMutation.mutate(newItemName.trim())
    } else if (creatingNode.type === 'category') {
      // For inline creation (from tree), use parentId as single brand
      // For header button creation, use multi-select brands
      const brandIds = creatingNode.parentId
        ? [creatingNode.parentId]
        : selectedBrandIdsForCategory

      if (brandIds.length === 0) {
        toast.error('Please select at least one brand')
        return
      }
      createCategoryMutation.mutate({ brand_ids: brandIds, name: newItemName.trim() })
    } else if (creatingNode.type === 'subcategory') {
      const categoryId = creatingNode.parentId || selectedCategoryForSubcategory
      if (!categoryId) {
        toast.error('Please select a category first')
        return
      }
      createSubcategoryMutation.mutate({ category_id: categoryId, name: newItemName.trim() })
    }
  }

  const openCategoryCreation = () => {
    // Refetch brands list to ensure latest data is available
    qc.refetchQueries({ queryKey: ['brands', user?.branch?.id, selectedBusinessId, selectedBranchId] })
    setSelectedBrandIdsForCategory([])
    setCreatingNode({ type: 'category' })
  }

  const openSubcategoryCreation = () => {
    // Refetch brands and categories to ensure latest data is available
    qc.refetchQueries({ queryKey: ['brands', user?.branch?.id, selectedBusinessId, selectedBranchId] })
    qc.refetchQueries({ queryKey: ['all-categories', user?.branch?.id, selectedBusinessId, selectedBranchId] })
    setSelectedBrandForSubcategory('')
    setSelectedCategoryForSubcategory('')
    setCreatingNode({ type: 'subcategory' })
  }

  const closeCreationModal = () => {
    setCreatingNode(null)
    setNewItemName('')
    setSelectedBrandIdsForCategory([])
    setSelectedBrandForSubcategory('')
    setSelectedCategoryForSubcategory('')
  }

  // Get categories for selected brand when creating subcategory
  // Categories have a many-to-many relationship with brands via brand_categories junction table
  const categoriesForSubcategory = useMemo(() => {
    if (!selectedBrandForSubcategory || !allCategoriesQuery.data) return []
    // Filter categories that have the selected brand in their brands array
    return allCategoriesQuery.data.filter(cat =>
      cat.brands && cat.brands.some(brand => brand.id === selectedBrandForSubcategory)
    )
  }, [selectedBrandForSubcategory, allCategoriesQuery.data])

  const renderNode = (node: TreeNode, level: number = 0) => {
    const hasChildren = node.children && node.children.length > 0
    const isExpanded = expandedNodes.has(node.data.id)
    const isEditing = editingNode?.id === node.data.id
    const isDeleting = deletingNode === node.data.id
    
    const isBrand = node.type === 'brand'
    const isCategory = node.type === 'category'
    const isSubcategory = node.type === 'subcategory'

    return (
      <div key={node.data.id} style={{ marginLeft: `${level * 24}px` }}>
        <div className={`group flex items-center gap-2 p-3 rounded-lg transition-colors border-l-2 border-transparent ${
          isBrand ? 'hover:bg-blue-50 hover:border-blue-500' : 
          isCategory ? 'hover:bg-green-50 hover:border-green-500' : 
          'hover:bg-purple-50 hover:border-purple-500'
        }`}>
          {hasChildren ? (
            <button
              onClick={() => toggleNode(node.data.id)}
              className="p-1 hover:bg-gray-200 rounded"
            >
              {isExpanded ? (
                <ChevronDown className="h-4 w-4 text-gray-600" />
              ) : (
                <ChevronRight className="h-4 w-4 text-gray-600" />
              )}
            </button>
          ) : (
            <div className="w-6" />
          )}
          
          <div className={`p-2 rounded-lg ${
            isBrand ? 'bg-blue-100' : isCategory ? 'bg-green-100' : 'bg-purple-100'
          }`}>
            {isBrand && <Building2 className="h-4 w-4 text-blue-600" />}
            {isCategory && <FolderOpen className="h-4 w-4 text-green-600" />}
            {isSubcategory && <Tag className="h-4 w-4 text-purple-600" />}
          </div>
          
          {isEditing ? (
            <div className="flex items-center gap-2 flex-1">
              <input
                type="text"
                value={editValue}
                onChange={(e) => setEditValue(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') saveEdit()
                  if (e.key === 'Escape') setEditingNode(null)
                }}
                className="input flex-1"
                autoFocus
              />
              <button
                onClick={saveEdit}
                className="p-2 bg-green-500 text-white rounded-lg hover:bg-green-600"
                disabled={!editValue.trim()}
              >
                <Save className="h-4 w-4" />
              </button>
              <button
                onClick={() => setEditingNode(null)}
                className="p-2 bg-gray-200 rounded-lg hover:bg-gray-300"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
          ) : (
            <>
              <div className="flex-1 flex items-center gap-2">
                <span className="font-medium text-gray-900">{node.data.name}</span>
                {/* Business and Branch badges */}
                {(node.data as any).business && (
                  <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">
                    {(node.data as any).business.business_name}
                  </span>
                )}
                {(node.data as any).branch && (
                  <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-700">
                    {(node.data as any).branch.name}
                  </span>
                )}
              </div>
              
              <div className="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                {hasBranchContext && node.type !== 'subcategory' && (
                  <button
                    onClick={() => setCreatingNode({ 
                      type: node.type === 'brand' ? 'category' : 'subcategory', 
                      parentId: node.data.id 
                    })}
                    className={`p-2 rounded ${
                      isBrand ? 'hover:bg-blue-200' : 'hover:bg-green-200'
                    }`}
                    title={`Add ${node.type === 'brand' ? 'Category' : 'Subcategory'}`}
                  >
                    <Plus className={`h-4 w-4 ${
                      isBrand ? 'text-blue-600' : 'text-green-600'
                    }`} />
                  </button>
                )}
                {hasBranchContext && (
                <button
                  onClick={() => startEdit(node.type, node.data.id, node.data.name)}
                  className="p-2 rounded hover:bg-gray-200"
                  title="Edit"
                >
                  <Edit2 className="h-4 w-4 text-gray-600" />
                </button>
                )}
                {hasBranchContext && isCategory && (
                  <button
                    onClick={() => setManagingBrandsForCategory({ id: node.data.id, name: node.data.name })}
                    className="p-2 rounded hover:bg-green-100"
                    title="Manage Brands"
                  >
                    <Building2 className="h-4 w-4 text-green-600" />
                  </button>
                )}
                {hasBranchContext && (
                <button
                  onClick={() => confirmDelete(node.type, node.data.id, node.data.name)}
                  className="p-2 rounded hover:bg-red-100"
                  disabled={isDeleting}
                  title="Delete"
                >
                  {isDeleting ? (
                    <Loader2 className="h-4 w-4 animate-spin text-red-600" />
                  ) : (
                    <Trash2 className="h-4 w-4 text-red-600" />
                  )}
                </button>
                )}
              </div>
            </>
          )}
        </div>
        
        {isExpanded && node.children && (
          <div>
            {node.children.map(child => renderNode(child, level + 1))}
          </div>
        )}
      </div>
    )
  }

  // Memoized tree filtering for performance
  const filteredTree = useMemo(() => {
    if (!searchTerm) return tree
    
    const search = searchTerm.toLowerCase()
    const filter = (nodes: TreeNode[]): TreeNode[] => {
      return nodes.reduce((acc, node) => {
        const nameMatches = node.data.name.toLowerCase().includes(search)
        const filteredChildren = node.children ? filter(node.children) : []
        
        if (nameMatches || filteredChildren.length > 0) {
          acc.push({
            ...node,
            children: filteredChildren.length > 0 ? filteredChildren : node.children,
          })
          if (filteredChildren.length > 0) {
            expandedNodes.add(node.data.id)
          }
        }
        return acc
      }, [] as TreeNode[])
    }
    return filter(tree)
  }, [tree, searchTerm, expandedNodes])

  const stats = {
    brands: brandsQuery.data?.length || 0,
    categories: allCategoriesQuery.data?.length || 0,
    subcategories: allSubcategoriesQuery.data?.length || 0,
  }

  const isLoading = brandsQuery.isLoading || allCategoriesQuery.isLoading || allSubcategoriesQuery.isLoading

  // Render portal summary if should show summary (MODE 1 or MODE 2)
  // Backend ApiResponse trait wraps data in: { success: true, data: {...}, message: "" }
  if (shouldShowSummary) {
    if (taxonomySummaryQuery.isLoading) {
      return (
        <div className="flex items-center justify-center py-12">
          <Loader2 className="h-8 w-8 animate-spin text-blue-600" />
          <span className="ml-3 text-gray-600">Loading taxonomy summary...</span>
        </div>
      )
    }
    
    if (taxonomySummaryQuery.isSuccess && taxonomySummaryQuery.data) {
      // The API response is already unwrapped by axios interceptor
      // taxonomySummaryQuery.data = { mode: 'portal_summary', data: [...], total_businesses: 2, ... }
      const summaryData = taxonomySummaryQuery.data as any;
      
      if (summaryData.mode === 'portal_summary') {
        return <PortalTaxonomySummary data={summaryData} />
      }
    }
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900">Product Taxonomy</h1>
          <p className="text-gray-600 mt-1">
            Manage brands, categories, and subcategories for {user?.branch?.name}
          </p>
        </div>
        <div className="flex items-center gap-3">
          {hasBranchContext && (
          <button
            onClick={() => setCreatingNode({ type: 'brand' })}
            className="btn-primary btn-md flex items-center gap-2"
          >
            <Plus className="h-4 w-4" />
            Add Brand
          </button>
          )}
          {hasBranchContext && (
          <button
            onClick={openCategoryCreation}
            className="btn-secondary btn-md flex items-center gap-2 bg-green-50 hover:bg-green-100 text-green-700 border-green-200"
          >
            <Plus className="h-4 w-4" />
            Add Category
          </button>
          )}
          {hasBranchContext && (
          <button
            onClick={openSubcategoryCreation}
            className="btn-secondary btn-md flex items-center gap-2 bg-purple-50 hover:bg-purple-100 text-purple-700 border-purple-200"
          >
            <Plus className="h-4 w-4" />
            Add Subcategory
          </button>
          )}
        </div>
      </div>

      {/* Stats */}
      <div className="grid grid-cols-3 gap-4">
        <div className="bg-blue-50 rounded-xl p-4 border border-blue-200">
          <div className="flex items-center gap-3">
            <div className="p-3 bg-blue-100 rounded-lg">
              <Building2 className="h-6 w-6 text-blue-600" />
            </div>
            <div>
              <p className="text-2xl font-bold text-blue-900">{stats.brands}</p>
              <p className="text-sm text-blue-600">Brands</p>
            </div>
          </div>
        </div>
        <div className="bg-green-50 rounded-xl p-4 border border-green-200">
          <div className="flex items-center gap-3">
            <div className="p-3 bg-green-100 rounded-lg">
              <FolderOpen className="h-6 w-6 text-green-600" />
            </div>
            <div>
              <p className="text-2xl font-bold text-green-900">{stats.categories}</p>
              <p className="text-sm text-green-600">Categories</p>
            </div>
          </div>
        </div>
        <div className="bg-purple-50 rounded-xl p-4 border border-purple-200">
          <div className="flex items-center gap-3">
            <div className="p-3 bg-purple-100 rounded-lg">
              <Tag className="h-6 w-6 text-purple-600" />
            </div>
            <div>
              <p className="text-2xl font-bold text-purple-900">{stats.subcategories}</p>
              <p className="text-sm text-purple-600">Subcategories</p>
            </div>
          </div>
        </div>
      </div>

      {/* Search */}
      <div className="bg-white rounded-xl border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-5 w-5 text-gray-400" />
          <input
            type="text"
            placeholder="Search taxonomy..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            className="input pl-10"
          />
          {searchTerm && (
            <button
              onClick={() => setSearchTerm('')}
              className="absolute right-3 top-1/2 transform -translate-y-1/2"
            >
              <X className="h-5 w-5 text-gray-400" />
            </button>
          )}
        </div>
      </div>

      {/* Tree View */}
      <div className="bg-white rounded-xl border shadow-sm">
        <div className="p-6">
          {isLoading ? (
            <div className="flex items-center justify-center py-12">
              <Loader2 className="h-8 w-8 animate-spin text-gray-400" />
              <span className="ml-3 text-gray-600">Loading taxonomy...</span>
            </div>
          ) : filteredTree.length === 0 ? (
            <div className="text-center py-12">
              <AlertCircle className="h-12 w-12 text-gray-300 mx-auto mb-4" />
              <h3 className="text-lg font-medium text-gray-900 mb-2">
                {searchTerm ? 'No results found' : 'No taxonomy data'}
              </h3>
              <p className="text-gray-600 mb-4">
                {searchTerm ? 'Try adjusting your search' : 'Create your first brand to get started'}
              </p>
              {!searchTerm && (
                <button
                  onClick={() => setCreatingNode({ type: 'brand' })}
                  className="btn-primary btn-md"
                >
                  <Plus className="h-4 w-4 mr-2" />
                  Create Brand
                </button>
              )}
            </div>
          ) : (
            <div className="space-y-1">
              {filteredTree.map(node => renderNode(node))}
            </div>
          )}
        </div>
      </div>

      {/* Create Modal */}
      {creatingNode && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
          <div className="bg-white rounded-xl shadow-2xl max-w-md w-full mx-4 p-6">
            <h3 className="text-xl font-semibold mb-4">
              Create New {creatingNode.type.charAt(0).toUpperCase() + creatingNode.type.slice(1)}
            </h3>

            {/* Multi-select brands for Category creation (M:N relationship) */}
            {creatingNode.type === 'category' && !creatingNode.parentId && (
              <div className="mb-4">
                <label className="block text-sm font-medium text-gray-700 mb-2">
                  Select Brands <span className="text-red-500">*</span>
                  <span className="text-xs text-gray-500 ml-2">(Select one or more)</span>
                </label>
                <div className="border border-gray-300 rounded-lg p-3 max-h-48 overflow-y-auto bg-white">
                  {brandsQuery.data && brandsQuery.data.length > 0 ? (
                    brandsQuery.data.map((brand) => (
                      <label
                        key={brand.id}
                        className="flex items-center gap-2 p-2 hover:bg-gray-50 rounded cursor-pointer"
                      >
                        <input
                          type="checkbox"
                          checked={selectedBrandIdsForCategory.includes(brand.id)}
                          onChange={(e) => {
                            if (e.target.checked) {
                              setSelectedBrandIdsForCategory([...selectedBrandIdsForCategory, brand.id])
                            } else {
                              setSelectedBrandIdsForCategory(
                                selectedBrandIdsForCategory.filter(id => id !== brand.id)
                              )
                            }
                          }}
                          className="w-4 h-4 text-green-600 border-gray-300 rounded focus:ring-green-500"
                        />
                        <span className="text-sm text-gray-700">{brand.name}</span>
                      </label>
                    ))
                  ) : (
                    <p className="text-sm text-gray-500 p-2">No brands available. Create a brand first.</p>
                  )}
                </div>
                {selectedBrandIdsForCategory.length > 0 && (
                  <p className="text-xs text-green-600 mt-2">
                    {selectedBrandIdsForCategory.length} brand{selectedBrandIdsForCategory.length > 1 ? 's' : ''} selected
                  </p>
                )}
              </div>
            )}

            {/* Brand and Category selectors for Subcategory creation */}
            {creatingNode.type === 'subcategory' && !creatingNode.parentId && (
              <>
                <div className="mb-4">
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Select Brand <span className="text-red-500">*</span>
                  </label>
                  <select
                    value={selectedBrandForSubcategory}
                    onChange={(e) => {
                      setSelectedBrandForSubcategory(e.target.value)
                      setSelectedCategoryForSubcategory('')
                    }}
                    className="input"
                  >
                    <option value="">Choose a brand</option>
                    {brandsQuery.data?.map((brand) => (
                      <option key={brand.id} value={brand.id}>{brand.name}</option>
                    ))}
                  </select>
                </div>
                <div className="mb-4">
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Select Category <span className="text-red-500">*</span>
                  </label>
                  <select
                    value={selectedCategoryForSubcategory}
                    onChange={(e) => setSelectedCategoryForSubcategory(e.target.value)}
                    className="input"
                    disabled={!selectedBrandForSubcategory}
                  >
                    <option value="">Choose a category</option>
                    {categoriesForSubcategory.map((category) => (
                      <option key={category.id} value={category.id}>{category.name}</option>
                    ))}
                  </select>
                </div>
              </>
            )}

            <div className="mb-4">
              <label className="block text-sm font-medium text-gray-700 mb-2">
                {creatingNode.type.charAt(0).toUpperCase() + creatingNode.type.slice(1)} Name <span className="text-red-500">*</span>
              </label>
              <input
                type="text"
                value={newItemName}
                onChange={(e) => setNewItemName(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') handleCreateNew()
                  if (e.key === 'Escape') closeCreationModal()
                }}
                placeholder={`Enter ${creatingNode.type} name`}
                className="input"
                autoFocus
              />
            </div>

            <div className="flex justify-end gap-3">
              <button
                onClick={closeCreationModal}
                className="btn-secondary btn-md"
              >
                Cancel
              </button>
              <button
                onClick={handleCreateNew}
                className="btn-primary btn-md"
                disabled={!newItemName.trim()}
              >
                Create
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Manage Brands Modal for Category */}
      {managingBrandsForCategory && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-xl shadow-2xl max-w-md w-full p-6">
            <div className="flex items-center justify-between mb-6">
              <h2 className="text-xl font-bold text-gray-900">
                Manage Brands for "{managingBrandsForCategory.name}"
              </h2>
              <button
                onClick={() => setManagingBrandsForCategory(null)}
                className="p-2 hover:bg-gray-100 rounded-lg"
              >
                <X className="h-5 w-5 text-gray-500" />
              </button>
            </div>

            <div className="space-y-4">
              <p className="text-sm text-gray-600">
                Select which brands this category should appear under:
              </p>

              {brandsQuery.data && brandsQuery.data.length > 0 ? (
                <div className="border border-gray-300 rounded-lg p-3 max-h-64 overflow-y-auto bg-white">
                  {brandsQuery.data.map((brand) => {
                    const category = allCategoriesQuery.data?.find(c => c.id === managingBrandsForCategory.id)
                    const isAssociated = category?.brands?.some(b => b.id === brand.id) || false

                    return (
                      <label
                        key={brand.id}
                        className="flex items-center gap-3 p-2 hover:bg-gray-50 rounded cursor-pointer"
                      >
                        <input
                          type="checkbox"
                          checked={isAssociated}
                          onChange={(e) => {
                            if (e.target.checked) {
                              associateBrandMutation.mutate({
                                brandId: brand.id,
                                categoryId: managingBrandsForCategory.id
                              })
                            } else {
                              dissociateBrandMutation.mutate({
                                brandId: brand.id,
                                categoryId: managingBrandsForCategory.id
                              })
                            }
                          }}
                          disabled={associateBrandMutation.isPending || dissociateBrandMutation.isPending}
                          className="w-4 h-4 text-green-600 border-gray-300 rounded focus:ring-green-500"
                        />
                        <span className="text-sm text-gray-700 flex-1">{brand.name}</span>
                        {associateBrandMutation.isPending || dissociateBrandMutation.isPending ? (
                          <Loader2 className="h-4 w-4 animate-spin text-gray-400" />
                        ) : null}
                      </label>
                    )
                  })}
                </div>
              ) : (
                <p className="text-sm text-gray-500 p-4 text-center border border-gray-200 rounded-lg">
                  No brands available. Create a brand first.
                </p>
              )}

              <div className="bg-blue-50 border border-blue-200 rounded-lg p-3">
                <p className="text-xs text-blue-800">
                  <strong>Tip:</strong> A category can belong to multiple brands.
                  For example, "Milk" can appear under both "Amul" and "Mother Dairy".
                </p>
              </div>
            </div>

            <div className="flex justify-end gap-3 mt-6">
              <button
                onClick={() => setManagingBrandsForCategory(null)}
                className="btn-primary btn-md"
              >
                Done
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
