// import { useMemo } from 'react'
import { useForm, useFieldArray } from 'react-hook-form'
import { yupResolver } from '@hookform/resolvers/yup'
import * as yup from 'yup'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'
import { Brand, Category, Subcategory, ProductVariant } from '@/types'
import toast from 'react-hot-toast'
import { Plus, Trash2, Package, IndianRupee, Tag, Building2, FolderOpen, Layers, ShoppingCart, Loader2 } from 'lucide-react'

const variantSchema = yup.object({
  sku: yup.string().trim().max(100).nullable(),
  name: yup.string().required('Variant name is required').max(255),
  packaging_type: yup.string().nullable(),
  unit: yup.string().oneOf(['liter','milliliter','kilogram','gram','piece']).required('Unit is required'),
  quantity_per_unit: yup.number().typeError('Quantity per unit must be a number').positive().required('Quantity per unit is required'),
  hsn_code: yup.string().nullable().max(20),
  retail_price: yup.number().typeError('Retail price must be a number').min(0).required('Retail price is required'),
  wholesale_price: yup.number().typeError('Wholesale price must be a number').min(0).required('Wholesale price is required'),
})

const schema = yup.object({
  brand_id: yup.string().required('Brand is required'),
  category_id: yup.string().required('Category is required'),
  subcategory_id: yup.string().required('Subcategory is required'),
  variants: yup.array().of(variantSchema).min(1, 'At least one variant is required'),
})

type FormValues = yup.InferType<typeof schema>

export default function ProductsPage() {
  const queryClient = useQueryClient()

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
        unit: 'liter',
        quantity_per_unit: 1,
        hsn_code: '',
        retail_price: 0,
        wholesale_price: 0,
      }],
    },
  })

  const { fields, append, remove } = useFieldArray({
    control,
    name: 'variants',
  })

  const brandId = watch('brand_id')
  const categoryId = watch('category_id')
  const subcategoryId = watch('subcategory_id')

  // Queries
  const brandsQuery = useQuery({
    queryKey: ['brands'],
    queryFn: async () => (await apiService.get<Brand[]>('/brands')).data,
    staleTime: 5 * 60 * 1000,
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
    if (!brandId || !subcategoryId) return ''
    const brandName = brandsQuery.data?.find((b) => b.id === brandId)?.name ?? ''
    const subName = subcategoriesQuery.data?.find((s) => s.id === subcategoryId)?.name ?? ''
    if (!brandName || !subName) return ''

    const variant = watch(`variants.${variantIndex}`)
    if (!variant?.unit || !variant?.quantity_per_unit) return ''

    const skuPart = (text: string) => {
      const upper = text.toUpperCase()
      return upper.replace(/[^A-Z0-9]+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '')
    }
    const unitMap: Record<string, string> = { liter: 'L', milliliter: 'ML', kilogram: 'KG', gram: 'G', piece: 'PCS' }
    const unitShort = unitMap[variant.unit] ?? variant.unit.toUpperCase()
    const qty = Number(variant.quantity_per_unit)
    if (!qty || Number.isNaN(qty)) return ''
    const qtyStr = (Math.round(qty * 1000) / 1000).toString()
      .replace(/\.0+$/, '')
      .replace(/(\.[0-9]*?)0+$/, '$1')
      .replace(/\.$/, '')
    return `${skuPart(brandName)}-${skuPart(subName)}-${qtyStr}${unitShort}`
  }

  // Mutations
  const createProduct = useMutation({
    mutationFn: async (data: any) => (await apiService.post<ProductVariant>('/products', data)).data,
  })

  const setPrice = useMutation({
    mutationFn: async ({ productId, price_type, price }: { productId: string; price_type: string; price: number }) => (
      await apiService.post(`/products/${productId}/prices`, { price_type, price, effective_from: new Date().toISOString().split('T')[0] })
    ).data,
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
          unit: variant.unit,
          quantity_per_unit: variant.quantity_per_unit,
          hsn_code: variant.hsn_code || undefined,
        })

        // Set both retail and wholesale prices
        await setPrice.mutateAsync({
          productId: (product as any).data.id,
          price_type: 'retail',
          price: variant.retail_price,
        })

        await setPrice.mutateAsync({
          productId: (product as any).data.id,
          price_type: 'wholesale',
          price: variant.wholesale_price,
        })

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
          unit: 'liter',
          quantity_per_unit: 1,
          hsn_code: '',
          retail_price: 0,
          wholesale_price: 0,
        }],
      })

      queryClient.invalidateQueries({ queryKey: ['products'] })
    } catch (e) {
      // Errors are handled by ApiService interceptor toasts
    }
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
            <ShoppingCart className="h-8 w-8 text-primary-600" />
            Products
          </h1>
          <p className="text-gray-600 mt-2">Create product variants with retail and wholesale pricing</p>
        </div>
      </div>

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
                    <Tag className="h-4 w-4" />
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
                    unit: 'liter',
                    quantity_per_unit: 1,
                    hsn_code: '',
                    retail_price: 0,
                    wholesale_price: 0,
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
                          <label className="block text-sm font-medium text-gray-700 mb-2">Unit *</label>
                          <select className="input" {...register(`variants.${index}.unit`)}>
                            <option value="liter">Liter</option>
                            <option value="milliliter">Milliliter</option>
                            <option value="kilogram">Kilogram</option>
                            <option value="gram">Gram</option>
                            <option value="piece">Piece</option>
                          </select>
                          {errors.variants?.[index]?.unit && (
                            <p className="mt-1 text-sm text-red-600">{errors.variants[index]?.unit?.message}</p>
                          )}
                        </div>
                        <div>
                          <label className="block text-sm font-medium text-gray-700 mb-2">Quantity *</label>
                          <input
                            className="input"
                            type="number"
                            step="0.001"
                            {...register(`variants.${index}.quantity_per_unit`)}
                          />
                          {errors.variants?.[index]?.quantity_per_unit && (
                            <p className="mt-1 text-sm text-red-600">{errors.variants[index]?.quantity_per_unit?.message}</p>
                          )}
                        </div>
                        <div>
                          <label className="block text-sm font-medium text-gray-700 mb-2">HSN Code</label>
                          <input
                            className="input"
                            {...register(`variants.${index}.hsn_code`)}
                            placeholder="Optional"
                          />
                        </div>
                      </div>

                      {/* Pricing */}
                      <div className="bg-green-50 rounded-lg p-4 border border-green-200">
                        <h5 className="text-sm font-medium text-green-900 mb-3 flex items-center gap-2">
                          <IndianRupee className="h-4 w-4" />
                          Pricing (Both Required)
                        </h5>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                          <div>
                            <label className="block text-sm font-medium text-gray-700 mb-2">Retail Price *</label>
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
                            <label className="block text-sm font-medium text-gray-700 mb-2">Wholesale Price *</label>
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
    </div>
  )
}
