import { useState, useEffect } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { ArrowLeft, Save, Search } from 'lucide-react'
import apiService from '@/services/api'
import toast from 'react-hot-toast'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Customer, ProductVariant } from '@/types'
import { getTodayLocal } from '@/utils/dateUtils'
import { useAuthStore } from '@/store/authStore'

export default function DeliveryCreatePage() {
  const navigate = useNavigate()
  const qc = useQueryClient()
  const { user, selectedBranchId } = useAuthStore()
  // Staff are branch-locked via user.branch_id; owners via selectedBranchId.
  const branchScope = user?.branch_id ?? selectedBranchId ?? 'all'
  const [form, setForm] = useState({
    customer_id: '',
    product_variant_id: '',
    subscription_id: '',
    quantity: 1,
    unit_price: 0,
    discount_amount: 0,
    delivery_date: getTodayLocal(),
    delivery_slot: 'morning',
    delivery_note: ''
  })

  // Searchable selectors state
  const [customerSearch, setCustomerSearch] = useState('')
  const [productSearch, setProductSearch] = useState('')

  const { data: customerResults } = useQuery({
    queryKey: ['customers', 'search', customerSearch, branchScope],
    queryFn: () => apiService.getCustomers({ search: customerSearch, page: 1 }),
    enabled: customerSearch.trim().length >= 2,
  })

  const { data: productResults } = useQuery({
    queryKey: ['products', 'search', productSearch, branchScope],
    queryFn: () => apiService.getProducts({ search: productSearch }),
    enabled: productSearch.trim().length >= 2,
  })

  // Normalize paginated responses to arrays
  const customerOptions: Customer[] = (customerResults as any)?.data?.data || []
  const productOptions: ProductVariant[] = (productResults as any)?.data?.data || []

  // Auto-fill unit price when product is selected
  useEffect(() => {
    if (form.product_variant_id) {
      // First try to find in current productOptions
      const selectedProduct = productOptions.find(p => p.id === form.product_variant_id)
      if (selectedProduct) {
        const price = (selectedProduct as any).retail_price || selectedProduct.current_price
        if (price) {
          setForm(prev => ({ ...prev, unit_price: price }))
        }
      } else {
        // If not found in current options, fetch the product details
        apiService.getProduct(form.product_variant_id)
          .then((response: any) => {
            const data = response.data
            // The show API returns different structure: data.current_retail_price
            const price = data.current_retail_price || data.product?.current_price
            if (price) {
              setForm(prev => ({ ...prev, unit_price: price }))
            }
          })
          .catch((error) => {
            console.error('Error fetching product details:', error)
          })
      }
    }
  }, [form.product_variant_id])

  const mutation = useMutation({
    mutationFn: () => apiService.createDelivery(form),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['deliveries'] })
      toast.success('Delivery created successfully')
      // Navigate to the created delivery if API returns it
      const id = (res as any)?.data?.id
      if (id) navigate(`/deliveries/${id}`)
    }
  })

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div className="flex items-center space-x-4">
          <Link to="/deliveries" className="btn-secondary">
            <ArrowLeft className="h-4 w-4 mr-2" />
            Back to Deliveries
          </Link>
          <div>
            <h1 className="text-2xl font-bold text-gray-900">New Delivery</h1>
            <p className="text-gray-600">Create a one-off delivery</p>
          </div>
        </div>
        <button
          className="btn-primary"
          onClick={() => mutation.mutate()}
          disabled={mutation.isPending}
        >
          <Save className="h-4 w-4 mr-2" />
          {mutation.isPending ? 'Creating...' : 'Create Delivery'}
        </button>
      </div>

      <div className="card">
        <div className="card-content grid grid-cols-1 md:grid-cols-2 gap-4">
          {/* Customer selector */}
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Customer</label>
            <div className="relative">
              <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" />
              <input
                className="input pl-10"
                placeholder={form.customer_id ? 'Change customer...' : 'Search by name or phone...'}
                value={customerSearch}
                onChange={(e) => setCustomerSearch(e.target.value)}
                onFocus={() => {
                  if (form.customer_id) {
                    setForm({ ...form, customer_id: '' })
                    setCustomerSearch('')
                  }
                }}
              />
              {customerSearch.trim().length >= 2 && !form.customer_id && (
                <div className="absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-md shadow max-h-56 overflow-auto">
                  {customerOptions.length > 0 ? (
                    customerOptions.map((c: Customer) => (
                      <button
                        key={c.id}
                        type="button"
                        className="w-full text-left px-3 py-2 hover:bg-gray-50"
                        onClick={() => {
                          setForm({ ...form, customer_id: c.id })
                          setCustomerSearch(`${c.name} • ${c.phone}`)
                        }}
                      >
                        <div className="font-medium text-gray-900">{c.name}</div>
                        <div className="text-sm text-gray-600">{c.phone}</div>
                      </button>
                    ))
                  ) : (
                    <div className="px-3 py-2 text-sm text-gray-500">No matches</div>
                  )}
                </div>
              )}
            </div>
            {form.customer_id && (
              <p className="mt-1 text-xs text-gray-500">Selected ID: {form.customer_id}</p>
            )}
          </div>

          {/* Product variant selector */}
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Product Variant</label>
            <div className="relative">
              <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" />
              <input
                className="input pl-10"
                placeholder={form.product_variant_id ? 'Change product...' : 'Search by name or SKU...'}
                value={productSearch}
                onChange={(e) => setProductSearch(e.target.value)}
                onFocus={() => {
                  if (form.product_variant_id) {
                    setForm({ ...form, product_variant_id: '' })
                    setProductSearch('')
                  }
                }}
              />
              {productSearch.trim().length >= 2 && !form.product_variant_id && (
                <div className="absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-md shadow max-h-56 overflow-auto">
                  {productOptions.length > 0 ? (
                    productOptions.map((p: ProductVariant) => (
                      <button
                        key={p.id}
                        type="button"
                        className="w-full text-left px-3 py-2 hover:bg-gray-50"
                        onClick={() => {
                          setForm({ ...form, product_variant_id: p.id })
                          setProductSearch(`${p.name} • ${p.sku}`)
                        }}
                      >
                        <div className="font-medium text-gray-900">{p.name}</div>
                        <div className="text-sm text-gray-600">{p.sku}</div>
                      </button>
                    ))
                  ) : (
                    <div className="px-3 py-2 text-sm text-gray-500">No matches</div>
                  )}
                </div>
              )}
            </div>
            {form.product_variant_id && (
              <p className="mt-1 text-xs text-gray-500">Selected ID: {form.product_variant_id}</p>
            )}
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Subscription ID (optional)</label>
            <input className="input" value={form.subscription_id} onChange={e => setForm({ ...form, subscription_id: e.target.value })} />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Quantity</label>
            <input type="number" min={1} step={1} className="input" value={form.quantity} onChange={e => setForm({ ...form, quantity: parseInt(e.target.value) || 0 })} />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Unit Price</label>
            <input type="number" min={0.01} step={0.01} className="input" value={form.unit_price} readOnly />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Discount Amount</label>
            <input type="number" min={0} step={0.01} className="input" value={form.discount_amount} onChange={e => setForm({ ...form, discount_amount: parseFloat(e.target.value) || 0 })} />
          </div>
          <div className="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Delivery Date</label>
              <input type="date" className="input" value={form.delivery_date} onChange={e => setForm({ ...form, delivery_date: e.target.value })} />
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Delivery Slot</label>
              <select className="input" value={form.delivery_slot} onChange={e => setForm({ ...form, delivery_slot: e.target.value })}>
                <option value="morning">Morning</option>
                <option value="evening">Evening</option>
              </select>
            </div>
          </div>
          <div className="md:col-span-2">
            <label className="block text-sm font-medium text-gray-700 mb-1">Delivery Note</label>
            <textarea className="input" rows={3} value={form.delivery_note} onChange={e => setForm({ ...form, delivery_note: e.target.value })} />
          </div>
        </div>
      </div>
    </div>
  )
}


