import { useState, useEffect } from 'react'
import { useForm, useFieldArray } from 'react-hook-form'
import { yupResolver } from '@hookform/resolvers/yup'
import * as yup from 'yup'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'
import { Brand, Category, Subcategory, ProductVariant } from '@/types'
import { useAuthStore } from '@/store/authStore'
import { getTodayLocal } from '@/utils/dateUtils'
import toast from 'react-hot-toast'
import { Plus, Trash2, Package, IndianRupee, Building2, FolderOpen, Layers, ShoppingCart, Loader2, Edit2, X, Search, Filter, Power, PowerOff, Eye, ChevronLeft, ChevronRight, History, User, ArrowRight, AlertCircle, RotateCcw } from 'lucide-react'
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip'
import { PortalProductSummary } from '@/components/portal/PortalProductSummary'
import { formatIndianDate, formatForDisplay } from '@/lib/dateUtils'


const variantSchema = yup.object({
  sku: yup.string().trim().max(100).nullable(),
  name: yup.string().required('Variant name is required').max(255),
  packaging_type: yup.string().nullable(),
  content_unit: yup.string().oneOf(['liter','milliliter','kilogram','gram']).required('Content unit is required'),
  content_quantity: yup.number().typeError('Content quantity must be a number').positive().required('Content quantity is required'),
  retail_price: yup.number().typeError('Retail price must be a number').min(0).required('Retail price is required'),
  wholesale_price: yup.number().typeError('Wholesale price must be a number').min(0).required('Wholesale price is required'),
  purchase_price: yup.number().typeError('Purchase price must be a number').min(0).nullable().default(0),
})

const schema = yup.object({
  brand_id: yup.string().required('Brand is required'),
  category_id: yup.string().required('Category is required'),
  subcategory_id: yup.string().required('Subcategory is required'),
  variants: yup.array().of(variantSchema).min(1, 'At least one variant is required'),
})

const editSchema = yup.object({
  subcategory_id: yup.string().required('Subcategory is required'),
  sku: yup.string().trim().max(100).nullable(),
  name: yup.string().required('Product name is required').max(255),
  packaging_type: yup.string().nullable(),
  content_unit: yup.string().oneOf(['liter','milliliter','kilogram','gram']).required('Content unit is required'),
  content_quantity: yup.number().typeError('Content quantity must be a number').positive().required('Content quantity is required'),
  retail_price: yup.number().typeError('Retail price must be a number').min(0.01, 'Price must be greater than 0').required('Retail price is required'),
  wholesale_price: yup.number().typeError('Wholesale price must be a number').min(0.01, 'Price must be greater than 0').required('Wholesale price is required'),
  purchase_price: yup.number().typeError('Purchase price must be a number').min(0).nullable(),
  effective_from: yup.string().required('Effective from date is required').test('not-past', 'Cannot set prices for past dates', function(value) {
    if (!value) return true;
    const today = getTodayLocal();
    return value >= today;
  }),
})

type FormValues = yup.InferType<typeof schema>
type EditFormValues = yup.InferType<typeof editSchema>

interface Product extends ProductVariant {
  retail_price?: number
  wholesale_price?: number
  purchase_price?: number
}

export default function ProductsPage() {
  const queryClient = useQueryClient()
  const { user: currentUser, selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner, canActInBranch, hasAnyRole } = useAuthStore()
  
  // Portal owners can view all products in Portal Mode (no business selected)
  // Business owners always need business context
  const hasBusinessContext = isBusinessOwner ? !!selectedBusinessId : true
  
  // All creation actions require branch context
  const hasBranchContext = canActInBranch()
  
  // Only roles ProductVariantPolicy::create allows may create products.
  // The backend stays authoritative; this just hides an action it would 403.
  const canCreateProducts = hasAnyRole(['portal_owner', 'business_owner', 'manager'])
  
  const [showCreateForm, setShowCreateForm] = useState(false)
  const [editingProduct, setEditingProduct] = useState<Product | null>(null)
  const [searchQuery, setSearchQuery] = useState('')
  const [filters, setFilters] = useState({
    brand_id: '',
    category_id: '',
    subcategory_id: '',
    status: 'active', // 'active', 'inactive', 'all'
  })
  const [currentPage, setCurrentPage] = useState(1)
  const [selectedProducts, setSelectedProducts] = useState<string[]>([])
  const [viewingProduct, setViewingProduct] = useState<Product | null>(null)
  const [showPriceHistory, setShowPriceHistory] = useState(false)
  const [selectedPriceType, setSelectedPriceType] = useState<'retail' | 'wholesale' | 'purchase'>('retail')
  const [priceHistoryData, setPriceHistoryData] = useState<any[]>([])
  const [showChangeHistory, setShowChangeHistory] = useState(false)
  const [changeHistoryData, setChangeHistoryData] = useState<any[]>([])

  const {
    register,
    handleSubmit,
    watch,
    setValue,
    reset,
    control,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({
    resolver: yupResolver(schema),
    defaultValues: {
      brand_id: '',
      category_id: '',
      subcategory_id: '',
      variants: [{
        sku: '',
        name: '',
        packaging_type: '',
        content_unit: 'liter',
        content_quantity: 1,
        retail_price: 0,
        wholesale_price: 0,
        purchase_price: 0,
      }],
    },
  })
  const { fields, append, remove } = useFieldArray({
    control,
    name: 'variants',
  })

  const {
    register: registerEdit,
    handleSubmit: handleSubmitEdit,
    reset: resetEdit,
    formState: { errors: errorsEdit, isSubmitting: isSubmittingEdit },
  } = useForm<EditFormValues>({
    resolver: yupResolver(editSchema),
  })

  const brandId = watch('brand_id')
  const categoryId = watch('category_id')
  const subcategoryId = watch('subcategory_id')

  // Reset local state and invalidate queries when branch changes
  useEffect(() => {
    if (currentUser?.branch?.id) {
      // Reset local selections when branch changes
      setFilters({ brand_id: '', category_id: '', subcategory_id: '', status: 'active' })
      setSearchQuery('')
      setCurrentPage(1)
      setShowCreateForm(false)
      setEditingProduct(null)
      
      // Force refresh all queries for the new branch
      queryClient.invalidateQueries({ queryKey: ['products'] })
      queryClient.invalidateQueries({ queryKey: ['brands'] })
      queryClient.invalidateQueries({ queryKey: ['categories'] })
      queryClient.invalidateQueries({ queryKey: ['subcategories'] })
      queryClient.invalidateQueries({ queryKey: ['filter-brands'] })
      queryClient.invalidateQueries({ queryKey: ['filter-categories'] })
      queryClient.invalidateQueries({ queryKey: ['filter-subcategories'] })
    }
  }, [currentUser?.branch?.id, queryClient])

  // Also listen for selectedBranchId changes from context switcher
  useEffect(() => {
    // Reset local selections when branch context changes
    setFilters({ brand_id: '', category_id: '', subcategory_id: '', status: 'active' })
    setSearchQuery('')
    setCurrentPage(1)
    setShowCreateForm(false)
    setEditingProduct(null)
    
    // Force refresh all queries when branch context changes
    queryClient.invalidateQueries({ queryKey: ['products'] })
    queryClient.invalidateQueries({ queryKey: ['brands'] })
    queryClient.invalidateQueries({ queryKey: ['categories'] })
    queryClient.invalidateQueries({ queryKey: ['subcategories'] })
    queryClient.invalidateQueries({ queryKey: ['filter-brands'] })
    queryClient.invalidateQueries({ queryKey: ['filter-categories'] })
    queryClient.invalidateQueries({ queryKey: ['filter-subcategories'] })
  }, [selectedBranchId, queryClient])

  // Check if user can view product history
  const permissionsQuery = useQuery<{ can_view_history: boolean }>({
    queryKey: ['products-permissions'],
    queryFn: async () => {
      try {
        // apiService.get returns ApiResponse<T> which has { success, data, message }
        const response = await apiService.get<{ can_view_history: boolean }>('/products-permissions/can-view-history')
        // Access the data property which contains our permissions
        return response.data || { can_view_history: false }
      } catch (error) {
        console.error('Error fetching permissions:', error)
        return { can_view_history: false }
      }
    },
    retry: false,
    staleTime: 5 * 60 * 1000, // 5 minutes
    initialData: { can_view_history: false }, // Provide initial data to avoid undefined
  })

  // Check if user is business_owner or portal_owner based on their roles
  const userRoles = currentUser?.roles || [];
  const hasBusinessOwnerRole = userRoles.some(role => 
    (typeof role === 'string' ? role : role.role) === 'business_owner'
  );
  const hasPortalOwnerRole = userRoles.some(role => 
    (typeof role === 'string' ? role : role.role) === 'portal_owner'
  );
  const canViewHistory = hasBusinessOwnerRole || hasPortalOwnerRole || 
                         permissionsQuery.data?.can_view_history === true

  // Query for products list
  const productsQuery = useQuery({
    queryKey: ['products', currentPage, searchQuery, filters],
    enabled: hasBusinessContext, // Only fetch when business context is available
    queryFn: async () => {
      const params = new URLSearchParams()
      params.append('page', currentPage.toString())
      if (searchQuery) params.append('search', searchQuery)
      if (filters.brand_id) params.append('brand_id', filters.brand_id)
      if (filters.category_id) params.append('category_id', filters.category_id)
      if (filters.subcategory_id) params.append('subcategory_id', filters.subcategory_id)
      if (filters.status === 'active') params.append('is_active', 'true')
      if (filters.status === 'inactive') params.append('is_active', 'false')
      // If status is 'all', don't add is_active parameter
      
      const response = await apiService.get<any>(`/products?${params.toString()}`)
      
      // Calculate stats from the response data
      const responseData = response.data;
      
      // Add product statistics if they don't exist
      if (!responseData.stats) {
        // Count active and inactive products
        const activeCount = responseData.data?.filter((p: any) => p.is_active)?.length || 0;
        const inactiveCount = responseData.data?.filter((p: any) => !p.is_active)?.length || 0;
        
        // Add stats to the response data
        responseData.stats = {
          active_count: activeCount,
          inactive_count: inactiveCount,
          total_count: activeCount + inactiveCount
        };
      }
      
      return responseData;
    },
  })

  // Queries for filter dropdowns
  const brandsForFilter = useQuery({
    queryKey: ['filter-brands'],
    enabled: hasBusinessContext,
    queryFn: async () => (await apiService.get<Brand[]>('/brands')).data,
  })

  const categoriesForFilter = useQuery({
    queryKey: ['filter-categories', filters.brand_id],
    enabled: hasBusinessContext && !!filters.brand_id,
    queryFn: async () => (await apiService.get<Category[]>('/categories', { brand_id: filters.brand_id })).data,
  })

  const subcategoriesForFilter = useQuery({
    queryKey: ['filter-subcategories', filters.category_id],
    enabled: !!filters.category_id,
    queryFn: async () => (await apiService.get<Subcategory[]>('/subcategories', { category_id: filters.category_id })).data,
  })

  // Queries for create form
  const brandsQuery = useQuery({
    queryKey: ['brands'],
    enabled: hasBusinessContext,
    queryFn: async () => (await apiService.get<Brand[]>('/brands')).data,
  })

  const categoriesQuery = useQuery({
    queryKey: ['categories', brandId],
    enabled: !!brandId,
    queryFn: async () => (await apiService.get<Category[]>('/categories', { brand_id: brandId })).data,
  })

  const subcategoriesQuery = useQuery({
    queryKey: ['subcategories', categoryId],
    enabled: !!categoryId,
    queryFn: async () => (await apiService.get<Subcategory[]>('/subcategories', { category_id: categoryId })).data,
  })

  // Helper function to generate SKU suggestions
  const generateSku = (variantIndex: number) => {
    if (!categoryId || !subcategoryId) return ''
    const categoryName = categoriesQuery.data?.find((c) => c.id === categoryId)?.name ?? ''
    const subName = subcategoriesQuery.data?.find((s) => s.id === subcategoryId)?.name ?? ''
    if (!categoryName || !subName) return ''

    const variant = watch(`variants.${variantIndex}`)
    if (!variant?.content_unit || !variant?.content_quantity) return ''

    const skuPart = (text: string) => {
      const upper = text.toUpperCase()
      return upper.replace(/[^A-Z0-9]/g, '').substring(0, 8)
    }
    const unitMap: Record<string, string> = { liter: 'L', milliliter: 'ML', kilogram: 'KG', gram: 'G' }
    const unitShort = unitMap[variant.content_unit] ?? variant.content_unit.toUpperCase()
    const qty = Number(variant.content_quantity)
    if (!qty || Number.isNaN(qty)) return ''
    const qtyStr = (Math.round(qty * 1000) / 1000).toString()
      .replace(/\.0+$/, '')
      .replace(/(\.[0-9]*?)0+$/, '$1')
      .replace(/\.$/, '')
    return `${skuPart(categoryName)}-${skuPart(subName)}-${qtyStr}${unitShort}`
  }

  // Mutations
  const createProduct = useMutation({
    mutationFn: async (data: any) => (await apiService.post<ProductVariant>('/products', data)).data,
  })

  const setPrice = useMutation({
    mutationFn: async ({ productId, price_type, price }: { productId: string; price_type: string; price: number }) => (
      await apiService.post(`/products/${productId}/prices`, { price_type, price, effective_from: getTodayLocal() })
    ).data,
  })

  const updateProduct = useMutation({
    mutationFn: async ({ id, data }: { id: string, data: any }) => (
      await apiService.put(`/products/${id}`, data)
    ).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['products'] })
      toast.success('Product updated successfully')
      setEditingProduct(null)
    },
  })

  const toggleProductStatus = useMutation({
    mutationFn: async ({ id, is_active }: { id: string, is_active: boolean }) => (
      await apiService.put(`/products/${id}`, { is_active })
    ).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['products'] })
      toast.success('Product status updated')
    },
  })

  const deleteProduct = useMutation({
    mutationFn: async (id: string) => await apiService.delete(`/products/${id}`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['products'] })
      toast.success('Product deleted successfully')
    },
  })

  const bulkActivateProducts = useMutation({
    mutationFn: async (ids: string[]) => {
      const promises = ids.map(id => apiService.put(`/products/${id}`, { is_active: true }))
      await Promise.all(promises)
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['products'] })
      toast.success(`${selectedProducts.length} products activated successfully`)
      setSelectedProducts([])
    },
  })

  const bulkDeactivateProducts = useMutation({
    mutationFn: async (ids: string[]) => {
      const promises = ids.map(id => apiService.put(`/products/${id}`, { is_active: false }))
      await Promise.all(promises)
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['products'] })
      toast.success(`${selectedProducts.length} products deactivated successfully`)
      setSelectedProducts([])
    },
  })

  const bulkDeleteProducts = useMutation({
    mutationFn: async (ids: string[]) => {
      const promises = ids.map(id => apiService.delete(`/products/${id}`))
      await Promise.all(promises)
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['products'] })
      toast.success(`${selectedProducts.length} products deleted successfully`)
      setSelectedProducts([])
    },
  })

  const onSubmit = async (values: FormValues) => {
    try {
      let successCount = 0
      
      for (const variant of values.variants || []) {
        // Create the product variant
        const product = await createProduct.mutateAsync({
          subcategory_id: values.subcategory_id,
          sku: variant.sku?.trim() || undefined,
          name: variant.name,
          packaging_type: variant.packaging_type || undefined,
          content_unit: variant.content_unit,
          content_quantity: variant.content_quantity,
        })

        // Set retail and wholesale prices
        await setPrice.mutateAsync({
          productId: (product as any).id,
          price_type: 'retail',
          price: variant.retail_price,
        })

        await setPrice.mutateAsync({
          productId: (product as any).id,
          price_type: 'wholesale',
          price: variant.wholesale_price,
        })

        // Maintain the Default Purchase Price when one is provided.
        if (variant.purchase_price && variant.purchase_price > 0) {
          await setPrice.mutateAsync({
            productId: (product as any).id,
            price_type: 'purchase',
            price: variant.purchase_price,
          })
        }

        successCount++
      }

      toast.success(`${successCount} product variant${successCount > 1 ? 's' : ''} created successfully`)
      
      // Reset form but keep taxonomy selections
      reset({
        brand_id: values.brand_id,
        category_id: values.category_id,
        subcategory_id: values.subcategory_id,
        variants: [{
          sku: '',
          name: '',
          packaging_type: '',
          content_unit: 'liter',
          content_quantity: 1,
          retail_price: 0,
          wholesale_price: 0,
          purchase_price: 0,
        }],
      })

      queryClient.invalidateQueries({ queryKey: ['products'] })
      setShowCreateForm(false)
    } catch (e) {
      // Errors are handled by ApiService interceptor toasts
    }
  }

  const onEditSubmit = async (values: EditFormValues) => {
    if (!editingProduct) return
    try {
      // Update basic product information
      await updateProduct.mutateAsync({
        id: editingProduct.id,
        data: {
          subcategory_id: values.subcategory_id,
          sku: values.sku,
          name: values.name,
          packaging_type: values.packaging_type,
          content_unit: values.content_unit,
          content_quantity: values.content_quantity,
        },
      })

      // Update prices if they have changed
      if (values.retail_price && values.wholesale_price && values.effective_from) {
        // Update retail price
        await apiService.post(`/products/${editingProduct.id}/prices`, {
          price_type: 'retail',
          price: values.retail_price,
          effective_from: values.effective_from,
        })

        // Update wholesale price
        await apiService.post(`/products/${editingProduct.id}/prices`, {
          price_type: 'wholesale',
          price: values.wholesale_price,
          effective_from: values.effective_from,
        })

        // Maintain the Default Purchase Price only when it actually changed,
        // to avoid a redundant price-history entry on every product edit
        // (Decision 2). Unchanged retail/wholesale behaviour is preserved.
        const currentPurchase = editingProduct?.purchase_price
          ? Number(editingProduct.purchase_price)
          : null;
        const newPurchase = values.purchase_price ? Number(values.purchase_price) : null;
        if (newPurchase && newPurchase > 0 && newPurchase !== currentPurchase) {
          await apiService.post(`/products/${editingProduct.id}/prices`, {
            price_type: 'purchase',
            price: values.purchase_price,
            effective_from: values.effective_from,
          })
        }

        toast.success('Product and prices updated successfully')
      } else {
        toast.success('Product updated successfully')
      }

      // Invalidate queries to refresh the UI with updated prices
      queryClient.invalidateQueries({ queryKey: ['products', currentUser?.branch?.id] })
      queryClient.invalidateQueries({ queryKey: ['products'] })

      resetEdit()
    } catch (e) {
      // Error handled
    }
  }

  const handleEdit = (product: Product) => {
    setEditingProduct(product)
    resetEdit({
      subcategory_id: product.subcategory_id,
      sku: product.sku || '',
      name: product.name,
      packaging_type: product.packaging_type || '',
      content_unit: product.content_unit as 'liter' | 'milliliter' | 'kilogram' | 'gram',
      content_quantity: product.content_quantity,
      retail_price: product.retail_price || 0,
      wholesale_price: product.wholesale_price || 0,
      purchase_price: product.purchase_price || 0,
      effective_from: getTodayLocal(), // Today's date (allows same-day price updates)
    })
  }

  const handleDelete = async (id: string) => {
    await deleteProduct.mutateAsync(id)
  }

  const handleToggleStatus = async (product: Product) => {
    await toggleProductStatus.mutateAsync({
      id: product.id,
      is_active: !product.is_active,
    })
  }

  const resetFilters = () => {
    setFilters({ brand_id: '', category_id: '', subcategory_id: '', status: 'active' })
    setSearchQuery('')
    setCurrentPage(1)
  }

  const handleSelectProduct = (productId: string) => {
    setSelectedProducts(prev => 
      prev.includes(productId) 
        ? prev.filter(id => id !== productId)
        : [...prev, productId]
    )
  }

  const handleSelectAll = () => {
    if (selectedProducts.length === products.length) {
      setSelectedProducts([])
    } else {
      setSelectedProducts(products.map((p: Product) => p.id))
    }
  }

  const handleBulkAction = (action: string) => {
    if (selectedProducts.length === 0) return
    
    switch (action) {
      case 'activate':
        bulkActivateProducts.mutate(selectedProducts)
        break
      case 'deactivate':
        bulkDeactivateProducts.mutate(selectedProducts)
        break
      case 'delete':
        if (confirm(`Are you sure you want to delete ${selectedProducts.length} products?`)) {
          bulkDeleteProducts.mutate(selectedProducts)
        }
        break
    }
  }

  const handleView = (product: Product) => {
    setViewingProduct(product)
  }

  const handleViewPriceHistory = (product: Product) => {
    setViewingProduct(product)
    setShowPriceHistory(true)
  }

  const handleViewChangeHistory = (product: Product) => {
    setViewingProduct(product)
    setShowChangeHistory(true)
  }

  // Fetch price history when modal opens or price type changes
  useEffect(() => {
    if (showPriceHistory && viewingProduct) {
      const fetchPriceHistory = async () => {
        try {
          const response = await apiService.get(`/products/${viewingProduct.id}/price-history?price_type=${selectedPriceType}`)
          setPriceHistoryData((response.data as any) || [])
        } catch (error) {
          console.error('Error fetching price history:', error)
          setPriceHistoryData([])
        }
      }
      fetchPriceHistory()
    }
  }, [showPriceHistory, viewingProduct, selectedPriceType])

  // Fetch change history when modal opens
  useEffect(() => {
    if (showChangeHistory && viewingProduct) {
      const fetchChangeHistory = async () => {
        try {
          // apiService.get already returns the data, which should have a 'data' property
          const response = await apiService.get(`/products/${viewingProduct.id}/history`)
          setChangeHistoryData((response as any).data || [])
        } catch (error) {
          console.error('Error fetching change history:', error)
          setChangeHistoryData([])
        }
      }
      fetchChangeHistory()
    }
  }, [showChangeHistory, viewingProduct])

  const products = productsQuery.data?.data || []
  const pagination = productsQuery.data?.meta || {}

  // Mode detection for portal/business summary
  const shouldShowSummary = (isPortalOwner || isBusinessOwner) && !selectedBranchId

  // If in summary mode, show portal summary component
  if (shouldShowSummary && productsQuery.data?.mode === 'portal_summary') {
    return (
      <div className="space-y-6">
        <div className="flex items-center justify-between mb-6">
          <div>
            <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
              <ShoppingCart className="h-8 w-8 text-primary-600" />
              Products Overview
            </h1>
            <p className="text-gray-600 mt-2">Platform-wide product summary</p>
          </div>
        </div>
        <PortalProductSummary data={productsQuery.data} />
      </div>
    )
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
            <ShoppingCart className="h-8 w-8 text-primary-600" />
            Products Dashboard
          </h1>
          <p className="text-gray-600 mt-2">Manage your product variants, pricing, and availability</p>
          <div className="mt-2 text-sm text-gray-500">
            Showing products for: <span className="font-semibold text-blue-600">{currentUser?.branch?.name || 'Current Branch'}</span>
          </div>
        </div>
        <button 
          onClick={() => setShowCreateForm(!showCreateForm)} 
          disabled={!hasBranchContext || !canCreateProducts}
          title={
            !hasBranchContext
              ? 'Please select a branch to create products'
              : !canCreateProducts
                ? 'You do not have permission to create products'
                : ''
          }
          className={`btn-primary btn-lg flex items-center gap-2 ${
            !hasBranchContext || !canCreateProducts
              ? 'bg-gray-300 hover:bg-gray-300 text-gray-500 cursor-not-allowed opacity-60' 
              : ''
          }`}
        >
          {showCreateForm ? (
            <>
              <X className="h-5 w-5" />
              Cancel
            </>
          ) : (
            <>
              <Plus className="h-5 w-5" />
              Create Products
            </>
          )}
        </button>
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
        <div className="bg-white rounded-lg border border-gray-200 shadow-sm p-4 flex items-center justify-between">
          <div>
            <p className="text-sm font-medium text-gray-500">Total Products</p>
            <p className="text-2xl font-bold">
              {productsQuery.isLoading ? (
                <img src="/assets/images/spinner.svg" alt="Loading" className="h-6 w-6" />
              ) : (
                productsQuery.data?.meta?.total || '0'
              )}
            </p>
          </div>
          <div className="h-10 w-10 rounded-full bg-blue-100 flex items-center justify-center">
            <Package className="h-6 w-6 text-blue-600" />
          </div>
        </div>

        <div className="bg-white rounded-lg border border-gray-200 shadow-sm p-4 flex items-center justify-between">
          <div>
            <p className="text-sm font-medium text-gray-500">Active Products</p>
            <p className="text-2xl font-bold">
              {productsQuery.isLoading ? (
                <img src="/assets/images/spinner.svg" alt="Loading" className="h-6 w-6" />
              ) : (
                productsQuery.data?.stats?.active_count || '0'
              )}
            </p>
          </div>
          <div className="h-10 w-10 rounded-full bg-green-100 flex items-center justify-center">
            <Power className="h-6 w-6 text-green-600" />
          </div>
        </div>

        <div className="bg-white rounded-lg border border-gray-200 shadow-sm p-4 flex items-center justify-between">
          <div>
            <p className="text-sm font-medium text-gray-500">Inactive Products</p>
            <p className="text-2xl font-bold">
              {productsQuery.isLoading ? (
                <img src="/assets/images/spinner.svg" alt="Loading" className="h-6 w-6" />
              ) : (
                productsQuery.data?.stats?.inactive_count || '0'
              )}
            </p>
          </div>
          <div className="h-10 w-10 rounded-full bg-gray-100 flex items-center justify-center">
            <PowerOff className="h-6 w-6 text-gray-600" />
          </div>
        </div>

        <div className="bg-white rounded-lg border border-gray-200 shadow-sm p-4 flex items-center justify-between">
          <div>
            <p className="text-sm font-medium text-gray-500">Brands</p>
            <p className="text-2xl font-bold">
              {brandsForFilter.isLoading ? (
                <img src="/assets/images/spinner.svg" alt="Loading" className="h-6 w-6" />
              ) : (
                brandsForFilter.data?.length || '0'
              )}
            </p>
          </div>
          <div className="h-10 w-10 rounded-full bg-purple-100 flex items-center justify-center">
            <Building2 className="h-6 w-6 text-purple-600" />
          </div>
        </div>
      </div>

      {/* Create Form */}
      {showCreateForm && (
        <div className="bg-white rounded-lg border border-gray-200 shadow-sm">
        <div className="border-b border-gray-200 px-6 py-4">
          <h2 className="text-xl font-semibold text-gray-900 flex items-center gap-2">
            <Package className="h-5 w-5 text-primary-600" />
            Create Product Variants
          </h2>
          <p className="text-sm text-gray-600 mt-1">Add multiple variants with different specifications and pricing</p>
        </div>
        <div className="p-6">
          <form onSubmit={handleSubmit(onSubmit)} className="space-y-8" data-testid="product-form">
            {/* Taxonomy Selection */}
            <div className="bg-gray-50 rounded-lg p-6 border border-gray-200">
              <h3 className="text-lg font-medium text-gray-900 mb-4 flex items-center gap-2">
                <Layers className="h-5 w-5 text-primary-600" />
                Product Classification
              </h3>
              <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2 flex items-center gap-2">
                    <Building2 className="h-4 w-4" />
                    Brand
                  </label>
                  <select className="input" {...register('brand_id')} data-testid="brand-select">
                    <option value="">Select brand</option>
                    {brandsQuery.data?.map((b) => (
                      <option key={b.id} value={b.id}>{b.name}</option>
                    ))}
                  </select>
                  {errors.brand_id && <p className="mt-1 text-sm text-red-600">{errors.brand_id.message}</p>}
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2 flex items-center gap-2">
                    <FolderOpen className="h-4 w-4" />
                    Category
                  </label>
                  <select className="input" {...register('category_id')} data-testid="category-select" disabled={!brandId}>
                    <option value="">Select category</option>
                    {categoriesQuery.data?.map((c) => (
                      <option key={c.id} value={c.id}>{c.name}</option>
                    ))}
                  </select>
                  {errors.category_id && <p className="mt-1 text-sm text-red-600">{errors.category_id.message}</p>}
                </div>

                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2 flex items-center gap-2">
                    <Package className="h-4 w-4" />
                    Subcategory
                  </label>
                  <select className="input" {...register('subcategory_id')} data-testid="subcategory-select" disabled={!categoryId}>
                    <option value="">Select subcategory</option>
                    {subcategoriesQuery.data?.map((s) => (
                      <option key={s.id} value={s.id}>{s.name}</option>
                    ))}
                  </select>
                  {errors.subcategory_id && <p className="mt-1 text-sm text-red-600">{errors.subcategory_id.message}</p>}
                </div>
              </div>
            </div>

            {/* Product Variants */}
            <div className="space-y-6">
              <div className="flex items-center justify-between">
                <h3 className="text-lg font-medium text-gray-900 flex items-center gap-2">
                  <Package className="h-5 w-5 text-primary-600" />
                  Product Variants
                </h3>
                <button
                  type="button"
                  onClick={() => append({
                    sku: '',
                    name: '',
                    packaging_type: '',
                    content_unit: 'liter',
                    content_quantity: 1,
                    retail_price: 0,
                    wholesale_price: 0,
                    purchase_price: 0,
                  })}
                  className="btn-secondary btn-sm flex items-center gap-2"
                  disabled={!subcategoryId}
                >
                  <Plus className="h-4 w-4" />
                  Add Variant
                </button>
              </div>

              {fields.map((field, index) => {
                const suggestedSku = generateSku(index)
                return (
                  <div key={field.id} className="bg-white border border-gray-200 rounded-lg p-6 relative">
                    <div className="flex items-center justify-between mb-4">
                      <h4 className="text-md font-medium text-gray-900">
                        Variant {index + 1}
                      </h4>
                      {fields.length > 1 && (
                        <button
                          type="button"
                          onClick={() => remove(index)}
                          className="btn-secondary btn-sm text-red-600 hover:text-red-700 hover:bg-red-50"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      )}
                    </div>

                    <div className="space-y-6">
                      {/* Basic Info */}
                      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                          <label className="block text-sm font-medium text-gray-700 mb-2">SKU (Optional)</label>
                          <input
                            className="input"
                            {...register(`variants.${index}.sku`)}
                            placeholder="e.g., AMUL-MILK-2L"
                          />
                          {suggestedSku && (
                            <div className="mt-2 flex items-center gap-2 text-sm text-gray-600">
                              <span>Suggested: <span className="font-semibold">{suggestedSku}</span></span>
                              <button
                                type="button"
                                className="btn-secondary btn-xs"
                                onClick={() => setValue(`variants.${index}.sku`, suggestedSku)}
                              >
                                Use
                              </button>
                            </div>
                          )}
                        </div>
                        <div>
                          <label className="block text-sm font-medium text-gray-700 mb-2">Variant Name *</label>
                          <input
                            className="input"
                            {...register(`variants.${index}.name`)}
                            placeholder="e.g., Amul Gold Milk 1L"
                          />
                          {errors.variants?.[index]?.name && (
                            <p className="mt-1 text-sm text-red-600">{errors.variants[index]?.name?.message}</p>
                          )}
                        </div>
                      </div>

                      {/* Specifications */}
                      <div className="grid grid-cols-1 md:grid-cols-4 gap-6">
                        <div>
                          <label className="block text-sm font-medium text-gray-700 mb-2">Packaging</label>
                          <select className="input" {...register(`variants.${index}.packaging_type`)}>
                            <option value="">Select packaging</option>
                            <option value="pouch">Pouch</option>
                            <option value="bottle">Bottle</option>
                            <option value="can">Can</option>
                            <option value="cup">Cup</option>
                            <option value="block">Block</option>
                            <option value="tub">Tub</option>
                            <option value="carton">Carton</option>
                          </select>
                        </div>
                        <div>
                          <Tooltip>
                            <TooltipTrigger asChild>
                              <label className="block text-sm font-medium text-gray-700 mb-2 cursor-help">Content Unit *</label>
                            </TooltipTrigger>
                            <TooltipContent>Choose the measurement unit for product packaging</TooltipContent>
                          </Tooltip>
                          <select className="input" {...register(`variants.${index}.content_unit`)}>
                            <option value="liter">Liter</option>
                            <option value="milliliter">Milliliter</option>
                            <option value="kilogram">Kilogram</option>
                            <option value="gram">Gram</option>
                          </select>
                          {errors.variants?.[index]?.content_unit && (
                            <p className="mt-1 text-sm text-red-600">{errors.variants[index]?.content_unit?.message}</p>
                          )}
                        </div>
                        <div>
                          <label className="block text-sm font-medium text-gray-700 mb-2">Content Quantity *</label>
                          <input
                            className="input"
                            type="number"
                            step="0.001"
                            {...register(`variants.${index}.content_quantity`)}
                          />
                          {errors.variants?.[index]?.content_quantity && (
                            <p className="mt-1 text-sm text-red-600">{errors.variants[index]?.content_quantity?.message}</p>
                          )}
                        </div>
                      </div>

                      {/* Pricing */}
                      <div className="bg-green-50 rounded-lg p-4 border border-green-200">
                        <h5 className="text-sm font-medium text-green-900 mb-3 flex items-center gap-2">
                          <IndianRupee className="h-4 w-4" />
                          Pricing
                        </h5>
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                          <div>
                            <Tooltip>
                              <TooltipTrigger asChild>
                                <label className="block text-sm font-medium text-gray-700 mb-2 cursor-help">Retail Price *</label>
                              </TooltipTrigger>
                              <TooltipContent>Price for individual customers or counter sales</TooltipContent>
                            </Tooltip>
                            <input
                              className="input"
                              type="number"
                              step="0.01"
                              {...register(`variants.${index}.retail_price`)}
                              placeholder="0.00"
                            />
                            {errors.variants?.[index]?.retail_price && (
                              <p className="mt-1 text-sm text-red-600">{errors.variants[index]?.retail_price?.message}</p>
                            )}
                          </div>
                          <div>
                            <Tooltip>
                              <TooltipTrigger asChild>
                                <label className="block text-sm font-medium text-gray-700 mb-2 cursor-help">Wholesale Price *</label>
                              </TooltipTrigger>
                              <TooltipContent>Bulk price for wholesale orders and subscriptions</TooltipContent>
                            </Tooltip>
                            <input
                              className="input"
                              type="number"
                              step="0.01"
                              {...register(`variants.${index}.wholesale_price`)}
                              placeholder="0.00"
                            />
                            {errors.variants?.[index]?.wholesale_price && (
                              <p className="mt-1 text-sm text-red-600">{errors.variants[index]?.wholesale_price?.message}</p>
                            )}
                          </div>
                          <div>
                            <Tooltip>
                              <TooltipTrigger asChild>
                                <label className="block text-sm font-medium text-gray-700 mb-2 cursor-help">Purchase Price</label>
                              </TooltipTrigger>
                              <TooltipContent>Default cost used as the suggested unit price in new purchase orders</TooltipContent>
                            </Tooltip>
                            <input
                              className="input"
                              type="number"
                              step="0.01"
                              min="0"
                              {...register(`variants.${index}.purchase_price`)}
                              placeholder="0.00"
                            />
                            {errors.variants?.[index]?.purchase_price && (
                              <p className="mt-1 text-sm text-red-600">{errors.variants[index]?.purchase_price?.message}</p>
                            )}
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                )
              })}

              {errors.variants && (
                <p className="text-sm text-red-600">{errors.variants.message}</p>
              )}
            </div>

            {/* Submit Button */}
            <div className="flex items-center justify-between pt-6 border-t border-gray-200">
              <div className="text-sm text-gray-600">
                {fields.length} variant{fields.length !== 1 ? 's' : ''} ready to create
              </div>
              <button 
                type="submit" 
                className="btn-primary btn-lg flex items-center gap-2" 
                disabled={isSubmitting || !subcategoryId}
              >
                {isSubmitting ? (
                  <>
                    <Loader2 className="h-4 w-4 animate-spin" />
                    Creating Products...
                  </>
                ) : (
                  <>
                    <Package className="h-4 w-4" />
                    Create {fields.length} Product{fields.length !== 1 ? 's' : ''}
                  </>
                )}
              </button>
            </div>
          </form>
        </div>
        </div>
      )}

      {/* Filters and Search */}
      <div className="bg-white rounded-lg border border-gray-200 shadow-sm p-6">
        <div className="flex items-center gap-2 mb-4">
          <Filter className="h-5 w-5 text-gray-600" />
          <h3 className="text-lg font-semibold text-gray-900">Filters & Search</h3>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div className="relative">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" />
            <input
              type="text"
              placeholder="Search products..."
              className="input pl-10"
              value={searchQuery}
              onChange={(e) => {
                setSearchQuery(e.target.value)
                setCurrentPage(1)
              }}
            />
          </div>

          <select
            className="input"
            value={filters.brand_id}
            onChange={(e) => {
              setFilters({ ...filters, brand_id: e.target.value, category_id: '', subcategory_id: '' })
              setCurrentPage(1)
            }}
          >
            <option value="">All Brands</option>
            {brandsForFilter.data?.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name}
              </option>
            ))}
          </select>

          <select
            className="input"
            value={filters.category_id}
            onChange={(e) => {
              setFilters({ ...filters, category_id: e.target.value, subcategory_id: '' })
              setCurrentPage(1)
            }}
            disabled={!filters.brand_id}
          >
            <option value="">All Categories</option>
            {categoriesForFilter.data?.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>

          <select
            className="input"
            value={filters.subcategory_id}
            onChange={(e) => {
              setFilters({ ...filters, subcategory_id: e.target.value })
              setCurrentPage(1)
            }}
            disabled={!filters.category_id}
          >
            <option value="">All Subcategories</option>
            {subcategoriesForFilter.data?.map((s) => (
              <option key={s.id} value={s.id}>
                {s.name}
              </option>
            ))}
          </select>

          <select
            className="input"
            value={filters.status}
            onChange={(e) => {
              setFilters({ ...filters, status: e.target.value as 'active' | 'inactive' | 'all' })
              setCurrentPage(1)
            }}
          >
            <option value="active">Active Products</option>
            <option value="inactive">Inactive Products</option>
            <option value="all">All Products</option>
          </select>
        </div>

        {(searchQuery || filters.brand_id || filters.category_id || filters.subcategory_id) && (
          <div className="mt-4">
            <button onClick={resetFilters} className="btn-secondary btn-sm">
              <X className="h-4 w-4 mr-2" />
              Clear Filters
            </button>
          </div>
        )}
      </div>

      {/* Products Table */}
      <div className="bg-white rounded-lg border border-gray-200 shadow-sm">
        <div className="px-6 py-4 border-b border-gray-200">
          <div className="flex items-center justify-between">
            <div>
              <h2 className="text-xl font-semibold text-gray-900">Products List</h2>
              <p className="text-sm text-gray-600 mt-1">
                {productsQuery.isLoading ? 'Loading...' : `${pagination.total || 0} products found`}
              </p>
            </div>
            {selectedProducts.length > 0 && (
              <div className="flex items-center gap-3">
                <span className="text-sm text-gray-600">{selectedProducts.length} selected</span>
                <div className="flex items-center gap-2">
                  <button
                    onClick={() => handleBulkAction('activate')}
                    className="btn-secondary btn-sm flex items-center gap-2"
                    disabled={bulkActivateProducts.isPending}
                  >
                    <Power className="h-4 w-4" />
                    Activate
                  </button>
                  <button
                    onClick={() => handleBulkAction('deactivate')}
                    className="btn-secondary btn-sm flex items-center gap-2"
                    disabled={bulkDeactivateProducts.isPending}
                  >
                    <PowerOff className="h-4 w-4" />
                    Deactivate
                  </button>
                  <button
                    onClick={() => handleBulkAction('delete')}
                    className="btn-secondary btn-sm text-red-600 hover:text-red-700 flex items-center gap-2"
                    disabled={bulkDeleteProducts.isPending}
                  >
                    <Trash2 className="h-4 w-4" />
                    Delete
                  </button>
                  <button
                    onClick={() => setSelectedProducts([])}
                    className="btn-secondary btn-sm"
                  >
                    Cancel
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>

        {productsQuery.isLoading ? (
          <div className="flex items-center justify-center py-12">
            <Loader2 className="h-8 w-8 animate-spin text-primary-600" />
          </div>
        ) : products.length === 0 ? (
          <div className="text-center py-12">
            <Package className="h-12 w-12 text-gray-400 mx-auto mb-4" />
            <p className="text-gray-600 text-lg font-medium">No products found</p>
            <p className="text-gray-500 text-sm mt-2">
              {searchQuery || filters.brand_id || filters.category_id || filters.subcategory_id
                ? 'Try adjusting your filters'
                : 'Create your first product to get started'}
            </p>
          </div>
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full">
                <thead className="bg-gray-50 border-b border-gray-200">
                  <tr>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                      <input
                        type="checkbox"
                        checked={selectedProducts.length === products.length && products.length > 0}
                        onChange={handleSelectAll}
                        className="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                      />
                    </th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Product</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Brand/Category</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Specifications</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Pricing</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                  </tr>
                </thead>
                <tbody className="bg-white divide-y divide-gray-200">
                  {products.map((product: Product) => (
                    <tr key={product.id} className="hover:bg-gray-50">
                      <td className="px-6 py-4 whitespace-nowrap">
                        <input
                          type="checkbox"
                          checked={selectedProducts.includes(product.id)}
                          onChange={() => handleSelectProduct(product.id)}
                          className="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                        />
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="flex items-center">
                          <Package className="h-5 w-5 text-gray-400 mr-3" />
                          <div>
                            <div className="text-sm font-medium text-gray-900">{product.name}</div>
                            <div className="text-sm text-gray-500">SKU: {product.sku || 'N/A'}</div>
                          </div>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="text-sm text-gray-900">{(product.subcategory?.category as any)?.brand?.name}</div>
                        <div className="text-sm text-gray-500">{product.subcategory?.category?.name} / {product.subcategory?.name}</div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="text-sm text-gray-900">{product.content_quantity} {product.content_unit}</div>
                        <div className="text-sm text-gray-500">{product.packaging_type || 'No packaging'}</div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="flex items-center justify-between">
                          <div>
                            <div className="text-sm text-gray-900">₹{product.retail_price ? parseFloat(String(product.retail_price)).toFixed(2) : 'N/A'} (Retail)</div>
                            <div className="text-sm text-gray-500">₹{product.wholesale_price ? parseFloat(String(product.wholesale_price)).toFixed(2) : 'N/A'} (Wholesale)</div>
                            <div className="text-sm text-gray-500">₹{product.purchase_price ? parseFloat(String(product.purchase_price)).toFixed(2) : 'N/A'} (Purchase)</div>
                          </div>
                          <button
                            onClick={() => handleViewPriceHistory(product)}
                            className="ml-2 p-1 text-gray-400 hover:text-gray-600 transition-colors"
                            title="View price history"
                          >
                            <History className="h-4 w-4" />
                          </button>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <button
                          onClick={() => handleToggleStatus(product)}
                          className={`inline-flex items-center px-2.5 py-1.5 rounded-md text-xs font-medium ${
                            product.is_active
                              ? 'bg-green-100 text-green-800 hover:bg-green-200'
                              : 'bg-red-100 text-red-800 hover:bg-red-200'
                          }`}
                        >
                          {product.is_active ? <Power className="h-3 w-3 mr-1" /> : <PowerOff className="h-3 w-3 mr-1" />}
                          {product.is_active ? 'Active' : 'Inactive'}
                        </button>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                        <div className="flex items-center justify-end gap-2">
                          <button
                            onClick={() => handleView(product)}
                            className="text-green-600 hover:text-green-900"
                            title="View product details"
                          >
                            <Eye className="h-4 w-4" />
                          </button>
                          {hasBranchContext && (
                          <button
                            onClick={() => handleEdit(product)}
                            className="text-primary-600 hover:text-primary-900"
                            title="Edit"
                          >
                            <Edit2 className="h-4 w-4" />
                          </button>
                          )}
                          {canViewHistory && (
                            <button
                              onClick={() => handleViewChangeHistory(product)}
                              className="text-blue-600 hover:text-blue-900"
                              title="View change history"
                            >
                              <History className="h-4 w-4" />
                            </button>
                          )}
                          <button
                            onClick={() => {
                              if (confirm('Are you sure you want to delete this product?')) {
                                handleDelete(product.id)
                              }
                            }}
                            className="text-red-600 hover:text-red-900"
                            title="Delete"
                          >
                            <Trash2 className="h-4 w-4" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {/* Pagination */}
            {pagination.last_page > 1 && (
              <div className="px-6 py-4 border-t border-gray-200 flex items-center justify-between">
                <div className="text-sm text-gray-700">
                  Showing {pagination.from || 0} to {pagination.to || 0} of {pagination.total || 0} results
                </div>
                <div className="flex items-center gap-2">
                  <button
                    onClick={() => setCurrentPage(currentPage - 1)}
                    disabled={currentPage === 1}
                    className="btn-secondary btn-sm"
                  >
                    <ChevronLeft className="h-4 w-4" />
                  </button>
                  <span className="text-sm text-gray-700">
                    Page {currentPage} of {pagination.last_page || 1}
                  </span>
                  <button
                    onClick={() => setCurrentPage(currentPage + 1)}
                    disabled={currentPage >= (pagination.last_page || 1)}
                    className="btn-secondary btn-sm"
                  >
                    <ChevronRight className="h-4 w-4" />
                  </button>
                </div>
              </div>
            )}
          </>
        )}
      </div>

      {/* Edit Modal */}
      {editingProduct && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div className="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
              <h3 className="text-xl font-semibold text-gray-900">Edit Product</h3>
              <button onClick={() => setEditingProduct(null)} className="text-gray-400 hover:text-gray-600">
                <X className="h-5 w-5" />
              </button>
            </div>
            <form onSubmit={handleSubmitEdit(onEditSubmit)} className="p-6 space-y-6">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-2">Product Name *</label>
                <input className="input" {...registerEdit('name')} />
                {errorsEdit.name && <p className="mt-1 text-sm text-red-600">{errorsEdit.name.message}</p>}
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2">SKU</label>
                  <input className="input" {...registerEdit('sku')} />
                </div>
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2">Packaging</label>
                  <select className="input" {...registerEdit('packaging_type')}>
                    <option value="">Select packaging</option>
                    <option value="pouch">Pouch</option>
                    <option value="bottle">Bottle</option>
                    <option value="can">Can</option>
                    <option value="cup">Cup</option>
                    <option value="block">Block</option>
                    <option value="tub">Tub</option>
                    <option value="carton">Carton</option>
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <label className="block text-sm font-medium text-gray-700 mb-2 cursor-help">Content Unit *</label>
                    </TooltipTrigger>
                    <TooltipContent>Choose the measurement unit for product packaging</TooltipContent>
                  </Tooltip>
                  <select className="input" {...registerEdit('content_unit')}>
                    <option value="liter">Liter</option>
                    <option value="milliliter">Milliliter</option>
                    <option value="kilogram">Kilogram</option>
                    <option value="gram">Gram</option>
                  </select>
                </div>
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2">Content Quantity *</label>
                  <input className="input" type="number" step="0.001" {...registerEdit('content_quantity')} />
                  {errorsEdit.content_quantity && <p className="mt-1 text-sm text-red-600">{errorsEdit.content_quantity.message}</p>}
                </div>
              </div>

              {/* Price Management Section */}
              <div className="border-t border-gray-200 pt-6">
                <h4 className="text-lg font-medium text-gray-900 mb-4 flex items-center gap-2">
                  <IndianRupee className="h-5 w-5" />
                  Price Management
                </h4>
                
                <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                  <div>
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <label className="block text-sm font-medium text-gray-700 mb-2 cursor-help">Retail Price *</label>
                      </TooltipTrigger>
                      <TooltipContent>Price for individual customers or counter sales</TooltipContent>
                    </Tooltip>
                    <input 
                      className="input" 
                      type="number" 
                      step="0.01" 
                      min="0"
                      {...registerEdit('retail_price')} 
                    />
                    {errorsEdit.retail_price && <p className="mt-1 text-sm text-red-600">{errorsEdit.retail_price.message}</p>}
                  </div>
                  <div>
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <label className="block text-sm font-medium text-gray-700 mb-2 cursor-help">Wholesale Price *</label>
                      </TooltipTrigger>
                      <TooltipContent>Bulk price for wholesale orders and subscriptions</TooltipContent>
                    </Tooltip>
                    <input 
                      className="input" 
                      type="number" 
                      step="0.01" 
                      min="0"
                      {...registerEdit('wholesale_price')} 
                    />
                    {errorsEdit.wholesale_price && <p className="mt-1 text-sm text-red-600">{errorsEdit.wholesale_price.message}</p>}
                  </div>
                  <div>
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <label className="block text-sm font-medium text-gray-700 mb-2 cursor-help">Purchase Price</label>
                      </TooltipTrigger>
                      <TooltipContent>Default cost used as the suggested unit price in new purchase orders</TooltipContent>
                    </Tooltip>
                    <input 
                      className="input" 
                      type="number" 
                      step="0.01" 
                      min="0"
                      {...registerEdit('purchase_price')} 
                    />
                    {errorsEdit.purchase_price && <p className="mt-1 text-sm text-red-600">{errorsEdit.purchase_price.message}</p>}
                  </div>
                </div>

                <div className="mt-4">
                  <label className="block text-sm font-medium text-gray-700 mb-2">Effective From *</label>
                  <input 
                    className="input" 
                    type="date" 
                    {...registerEdit('effective_from')} 
                  />
                  {errorsEdit.effective_from && <p className="mt-1 text-sm text-red-600">{errorsEdit.effective_from.message}</p>}
                </div>

                <div className="mt-4 bg-blue-50 border border-blue-200 rounded-lg p-4">
                  <div className="flex items-start gap-2">
                    <History className="h-5 w-5 text-blue-600 mt-0.5 flex-shrink-0" />
                    <div className="text-sm text-blue-800">
                      <p className="font-medium mb-2">Price Management Rules:</p>
                      <ul className="list-disc list-inside space-y-1 text-blue-700">
                        <li><strong>Same-day update:</strong> Set effective date to today to update current price</li>
                        <li><strong>Future price:</strong> Set a future date to schedule a price change</li>
                        <li><strong>Immutability:</strong> All price changes create new records for audit trail</li>
                        <li><strong>No past dates:</strong> Cannot set prices for dates in the past</li>
                      </ul>
                    </div>
                  </div>
                </div>

                <div className="mt-4">
                  <button 
                    type="button" 
                    onClick={() => setShowPriceHistory(true)}
                    className="btn-secondary btn-sm flex items-center gap-2"
                  >
                    <History className="h-4 w-4" />
                    View Price History
                  </button>
                </div>
              </div>

              <div className="flex items-center justify-end gap-3 pt-6 border-t border-gray-200">
                <button type="button" onClick={() => setEditingProduct(null)} className="btn-secondary">
                  Cancel
                </button>
                <button type="submit" className="btn-primary" disabled={isSubmittingEdit}>
                  {isSubmittingEdit ? (
                    <>
                      <Loader2 className="h-4 w-4 animate-spin mr-2" />
                      Saving...
                    </>
                  ) : (
                    'Save Changes'
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* View Product Modal */}
      {viewingProduct && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div className="p-6">
              <div className="flex items-center justify-between mb-6">
                <h3 className="text-2xl font-semibold text-gray-900 flex items-center gap-3">
                  <Package className="h-6 w-6 text-primary-600" />
                  Product Details
                </h3>
                <button 
                  onClick={() => setViewingProduct(null)} 
                  className="text-gray-400 hover:text-gray-600 transition-colors"
                >
                  <X className="h-6 w-6" />
                </button>
              </div>
              
              <div className="space-y-6">
                {/* Basic Information */}
                <div className="bg-gray-50 rounded-lg p-4">
                  <h4 className="text-lg font-medium text-gray-900 mb-4">Basic Information</h4>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Product Name</label>
                      <p className="text-lg font-semibold text-gray-900">{viewingProduct.name}</p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">SKU</label>
                      <p className="text-sm text-gray-600 font-mono">{viewingProduct.sku || 'N/A'}</p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Status</label>
                      <span className={`inline-flex items-center px-2.5 py-1.5 rounded-md text-xs font-medium ${
                        viewingProduct.is_active
                          ? 'bg-green-100 text-green-800'
                          : 'bg-red-100 text-red-800'
                      }`}>
                        {viewingProduct.is_active ? 'Active' : 'Inactive'}
                      </span>
                    </div>
                  </div>
                </div>

                {/* Taxonomy Information */}
                <div className="bg-blue-50 rounded-lg p-4">
                  <h4 className="text-lg font-medium text-gray-900 mb-4">Classification</h4>
                  <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Brand</label>
                      <p className="text-sm text-gray-900">{(viewingProduct.subcategory?.category as any)?.brand?.name || 'N/A'}</p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Category</label>
                      <p className="text-sm text-gray-900">{viewingProduct.subcategory?.category?.name || 'N/A'}</p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Subcategory</label>
                      <p className="text-sm text-gray-900">{viewingProduct.subcategory?.name || 'N/A'}</p>
                    </div>
                  </div>
                </div>

                {/* Specifications */}
                <div className="bg-green-50 rounded-lg p-4">
                  <h4 className="text-lg font-medium text-gray-900 mb-4">Specifications</h4>
                  <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Content Quantity</label>
                      <p className="text-sm text-gray-900">{viewingProduct.content_quantity} {viewingProduct.content_unit}</p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Packaging</label>
                      <p className="text-sm text-gray-900">{viewingProduct.packaging_type || 'No packaging'}</p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">SKU</label>
                      <p className="text-sm text-gray-900">{viewingProduct.sku || 'N/A'}</p>
                    </div>
                  </div>
                </div>

                {/* Pricing */}
                <div className="bg-yellow-50 rounded-lg p-4">
                  <h4 className="text-lg font-medium text-gray-900 mb-4">Pricing</h4>
                  <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Retail Price</label>
                      <p className="text-lg font-semibold text-gray-900">
                        ₹{viewingProduct.retail_price ? parseFloat(String(viewingProduct.retail_price)).toFixed(2) : 'N/A'}
                      </p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Wholesale Price</label>
                      <p className="text-lg font-semibold text-gray-900">
                        ₹{viewingProduct.wholesale_price ? parseFloat(String(viewingProduct.wholesale_price)).toFixed(2) : 'N/A'}
                      </p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Purchase Price</label>
                      <p className="text-lg font-semibold text-gray-900">
                        ₹{viewingProduct.purchase_price ? parseFloat(String(viewingProduct.purchase_price)).toFixed(2) : 'N/A'}
                      </p>
                    </div>
                  </div>
                </div>

                {/* Timestamps */}
                <div className="bg-gray-50 rounded-lg p-4">
                  <h4 className="text-lg font-medium text-gray-900 mb-4">Timestamps</h4>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Created At</label>
                      <p className="text-sm text-gray-600">
                        {formatForDisplay(viewingProduct.created_at)}
                      </p>
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-1">Updated At</label>
                      <p className="text-sm text-gray-600">
                        {formatForDisplay(viewingProduct.updated_at)}
                      </p>
                    </div>
                  </div>
                </div>
              </div>

              <div className="flex justify-end mt-6 pt-6 border-t border-gray-200">
                <button
                  onClick={() => setViewingProduct(null)}
                  className="btn-secondary"
                >
                  Close
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Price History Modal */}
      {showPriceHistory && viewingProduct && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-xl shadow-2xl max-w-4xl w-full max-h-[90vh] overflow-y-auto">
            <div className="p-6">
              <div className="flex items-center justify-between mb-6">
                <h3 className="text-2xl font-semibold text-gray-900 flex items-center gap-3">
                  <History className="h-6 w-6 text-primary-600" />
                  Price History - {viewingProduct.name}
                </h3>
                <button 
                  onClick={() => setShowPriceHistory(false)} 
                  className="text-gray-400 hover:text-gray-600 transition-colors"
                >
                  <X className="h-6 w-6" />
                </button>
              </div>
              
              <div className="space-y-6">
                {/* Price Type Tabs */}
                <div className="border-b border-gray-200">
                  <nav className="-mb-px flex space-x-8">
                    <button 
                      onClick={() => setSelectedPriceType('retail')}
                      className={`py-2 px-1 text-sm font-medium border-b-2 ${
                        selectedPriceType === 'retail' 
                          ? 'border-primary-500 text-primary-600' 
                          : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
                      }`}
                    >
                      Retail Price History
                    </button>
                    <button 
                      onClick={() => setSelectedPriceType('wholesale')}
                      className={`py-2 px-1 text-sm font-medium border-b-2 ${
                        selectedPriceType === 'wholesale' 
                          ? 'border-primary-500 text-primary-600' 
                          : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
                      }`}
                    >
                      Wholesale Price History
                    </button>
                    <button
                      onClick={() => setSelectedPriceType('purchase')}
                      className={`py-2 px-1 text-sm font-medium border-b-2 ${
                        selectedPriceType === 'purchase'
                          ? 'border-primary-500 text-primary-600'
                          : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
                      }`}
                    >
                      Purchase Price History
                    </button>
                  </nav>
                </div>

                {/* Price History Table */}
                <div className="bg-white border border-gray-200 rounded-lg overflow-hidden">
                  <table className="min-w-full divide-y divide-gray-200">
                    <thead className="bg-gray-50">
                      <tr>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                          Effective From
                        </th>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                          Effective To
                        </th>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                          Price
                        </th>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                          Status
                        </th>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                          Auto Closed
                        </th>
                      </tr>
                    </thead>
                    <tbody className="bg-white divide-y divide-gray-200">
                      {priceHistoryData?.map((price, index) => (
                        <tr key={index}>
                          <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            {formatIndianDate(price.effective_from)}
                          </td>
                          <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            {price.effective_to ? formatIndianDate(price.effective_to) : '-'}
                          </td>
                          <td className="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            ₹{typeof price.price === 'number' ? price.price.toFixed(2) : parseFloat(price.price).toFixed(2)}
                          </td>
                          <td className="px-6 py-4 whitespace-nowrap">
                            {(() => {
                              const status = price.status || 'Unknown';
                              let statusClass = '';
                              
                              switch (status) {
                                case 'Active':
                                  statusClass = 'bg-green-100 text-green-800';
                                  break;
                                case 'Scheduled':
                                  statusClass = 'bg-blue-100 text-blue-800';
                                  break;
                                case 'Closed':
                                  statusClass = 'bg-red-100 text-red-800';
                                  break;
                                default:
                                  statusClass = 'bg-gray-100 text-gray-800';
                              }
                              
                              return (
                                <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${statusClass}`}>
                                  {status}
                                </span>
                              );
                            })()}
                          </td>
                          <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            {price.auto_closed ? 'Yes' : 'No'}
                          </td>
                        </tr>
                      ))}
                      {(!priceHistoryData || priceHistoryData.length === 0) && (
                        <tr>
                          <td colSpan={5} className="px-6 py-4 text-center text-sm text-gray-500">
                            No price history available for {selectedPriceType} prices
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>

                <div className="bg-blue-50 border border-blue-200 rounded-lg p-4">
                  <div className="flex">
                    <div className="flex-shrink-0">
                      <History className="h-5 w-5 text-blue-400" />
                    </div>
                    <div className="ml-3">
                      <h3 className="text-sm font-medium text-blue-800">
                        Price History Information
                      </h3>
                      <div className="mt-2 text-sm text-blue-700">
                        <ul className="list-disc list-inside space-y-1">
                          <li>Price changes create new records with effective dates</li>
                          <li>Previous prices are automatically closed when new prices are set</li>
                          <li>Active prices have no end date and are currently in effect</li>
                          <li>Price history is maintained for audit and reporting purposes</li>
                        </ul>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div className="flex justify-end mt-6 pt-6 border-t border-gray-200">
                <button
                  onClick={() => setShowPriceHistory(false)}
                  className="btn-secondary"
                >
                  Close
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Change History Modal - Compact Design */}
      {showChangeHistory && viewingProduct && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50 overflow-y-auto">
          <div className="bg-white rounded-lg shadow-2xl max-w-5xl w-full my-8">
            {/* Compact Header */}
            <div className="flex items-center justify-between px-4 py-3 border-b border-gray-200 bg-gray-50">
              <div className="flex items-center gap-2">
                <History className="h-5 w-5 text-amber-600" />
                <div>
                  <h3 className="font-bold text-gray-900">Product Change History</h3>
                  <p className="text-xs text-gray-600">{viewingProduct.name}</p>
                </div>
              </div>
              <button
                onClick={() => setShowChangeHistory(false)}
                className="p-1.5 hover:bg-gray-200 rounded transition-colors"
              >
                <X className="h-4 w-4 text-gray-500" />
              </button>
            </div>

            {/* History Content - Table Format */}
            <div className="max-h-[70vh] overflow-y-auto">
              {changeHistoryData && changeHistoryData.length > 0 ? (
                <div className="overflow-x-auto">
                  <table className="w-full text-sm">
                    <thead className="bg-gray-50 border-b border-gray-200 sticky top-0">
                      <tr>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700 w-32">Date & Time</th>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700 w-36">Changed By</th>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700 w-24">Action</th>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700">Changes</th>
                        <th className="px-3 py-2 text-left text-xs font-semibold text-gray-700 w-28">IP Address</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200">
                      {changeHistoryData.map((entry: any) => (
                        <tr key={entry.id} className="hover:bg-gray-50 transition-colors">
                          {/* Date & Time */}
                          <td className="px-3 py-2 align-top">
                            <div className="text-xs">
                              <div className="font-medium text-gray-900" title={entry.created_at}>
                                {formatIndianDate(entry.created_at)}
                              </div>
                              <div className="text-gray-500">
                                {new Date(entry.created_at).toLocaleTimeString('en-US', { 
                                  hour: '2-digit', 
                                  minute: '2-digit'
                                })}
                              </div>
                              <div className="text-gray-400 text-[10px] mt-0.5">
                                {entry.created_at_human || 'Just now'}
                              </div>
                            </div>
                          </td>
                          
                          {/* Changed By */}
                          <td className="px-3 py-2 align-top">
                            <div className="flex items-start gap-1.5">
                              <User className="h-3.5 w-3.5 text-gray-400 mt-0.5 flex-shrink-0" />
                              <div className="text-xs">
                                <div className="font-medium text-gray-900">{entry.changed_by?.name || 'System'}</div>
                                {entry.changed_by?.phone && (
                                  <div className="text-gray-500 text-[10px]">{entry.changed_by.phone}</div>
                                )}
                              </div>
                            </div>
                          </td>
                          
                          {/* Action */}
                          <td className="px-3 py-2 align-top">
                            <div className="flex items-center gap-1.5">
                              <div className={`flex-shrink-0 w-6 h-6 rounded flex items-center justify-center ${
                                entry.action === 'created' ? 'bg-green-100' :
                                entry.action === 'updated' ? 'bg-blue-100' :
                                entry.action === 'deleted' ? 'bg-red-100' :
                                entry.action === 'restored' ? 'bg-purple-100' :
                                'bg-amber-100'
                              }`}>
                                {entry.action === 'created' ? <Plus className="h-3.5 w-3.5 text-green-600" /> :
                                 entry.action === 'updated' ? <Edit2 className="h-3.5 w-3.5 text-blue-600" /> :
                                 entry.action === 'deleted' ? <Trash2 className="h-3.5 w-3.5 text-red-600" /> :
                                 entry.action === 'restored' ? <RotateCcw className="h-3.5 w-3.5 text-purple-600" /> :
                                 <AlertCircle className="h-3.5 w-3.5 text-amber-600" />}
                              </div>
                              <span className={`text-xs font-medium capitalize ${
                                entry.action === 'created' ? 'text-green-700' :
                                entry.action === 'updated' ? 'text-blue-700' :
                                entry.action === 'deleted' ? 'text-red-700' :
                                entry.action === 'restored' ? 'text-purple-700' :
                                'text-amber-700'
                              }`}>
                                {entry.action}
                              </span>
                            </div>
                          </td>
                          
                          {/* Changes */}
                          <td className="px-3 py-2 align-top">
                            {entry.formatted_changes && entry.formatted_changes.length > 0 ? (
                              <div className="space-y-1.5">
                                {entry.formatted_changes.map((change: any, changeIndex: number) => (
                                  <div key={changeIndex} className="text-xs">
                                    <span className="font-medium text-gray-700">{change.label}:</span>
                                    <div className="flex items-center gap-1.5 mt-0.5">
                                      <span className="text-red-600 line-through text-[11px]">
                                        {change.old_value !== null && change.old_value !== undefined ? String(change.old_value) : '(empty)'}
                                      </span>
                                      <ArrowRight className="h-3 w-3 text-gray-400 flex-shrink-0" />
                                      <span className="text-green-600 font-medium text-[11px]">
                                        {change.new_value !== null && change.new_value !== undefined ? String(change.new_value) : '(empty)'}
                                      </span>
                                    </div>
                                  </div>
                                ))}
                              </div>
                            ) : (
                              <span className="text-xs text-gray-400 italic">No field changes recorded</span>
                            )}
                          </td>
                          
                          {/* IP Address */}
                          <td className="px-3 py-2 align-top">
                            <span className="text-xs text-gray-500 font-mono">
                              {entry.ip_address || '-'}
                            </span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ) : (
                <div className="text-center py-12">
                  <History className="h-12 w-12 text-gray-300 mx-auto mb-3" />
                  <p className="text-gray-500">No change history found</p>
                  <p className="text-xs text-gray-400 mt-1">Changes will appear here once the product data is modified</p>
                </div>
              )}
            </div>

            {/* Compact Footer */}
            <div className="px-4 py-2.5 border-t border-gray-200 bg-gray-50 flex items-center justify-between">
              <div className="text-xs text-gray-600">
                {changeHistoryData?.length || 0} {changeHistoryData?.length === 1 ? 'change' : 'changes'} recorded
              </div>
              <button
                onClick={() => setShowChangeHistory(false)}
                className="px-3 py-1.5 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded text-sm font-medium transition-colors"
              >
                Close
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
