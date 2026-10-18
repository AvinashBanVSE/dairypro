import { useState, useEffect, useRef } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'
import { ProductVariant, Customer, CounterSale, PaginatedResponse, Invoice } from '@/types'
import toast from 'react-hot-toast'
import { useAuthStore } from '@/store/authStore'
import { ContextRequiredWarning } from '@/components/ContextRequiredWarning'
import { 
  ShoppingCart, 
  Plus, 
  Minus,
  X, 
  Search, 
  Loader2, 
  IndianRupee,
  Users,
  Trash2,
  CheckCircle,
  CreditCard,
  Banknote,
  Building,
  Scan,
  Printer,
  Info,
  AlertCircle
} from 'lucide-react'

interface CartItem {
  product_variant: ProductVariant
  quantity: number
  unit_price: number
}

export default function POSPage() {
  const qc = useQueryClient()
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner, setBusinessContext, setBranchContext } = useAuthStore()
  const [cart, setCart] = useState<CartItem[]>([])
  const [selectedCustomer, setSelectedCustomer] = useState<Customer | null>(null)
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'upi' | 'card' | 'cheque' | 'bank_transfer'>('cash')
  const [settlementMode, setSettlementMode] = useState<'paid_now' | 'add_to_invoice' | 'use_prepaid'>('paid_now')
  const [prepaidAmount, setPrepaidAmount] = useState<number>(0)
  const [productSearch, setProductSearch] = useState('')
  const [customerSearch, setCustomerSearch] = useState('')
  const [showCustomerDropdown, setShowCustomerDropdown] = useState(false)
  const [barcodeInput, setBarcodeInput] = useState('')
  const [lastSale, setLastSale] = useState<any>(null)
  const [showBalanceInfo, setShowBalanceInfo] = useState(false)
  const barcodeInputRef = useRef<HTMLInputElement>(null)

  // Tabs & Recent Sales filters
  const [activeTab, setActiveTab] = useState<'new' | 'recent'>('new')
  const [salesDate, setSalesDate] = useState<string>(new Date().toISOString().split('T')[0])
  const [salesPaymentMethod, setSalesPaymentMethod] = useState<'' | 'cash' | 'upi' | 'card' | 'cheque' | 'bank_transfer'>('')
  const [salesPaymentStatus, setSalesPaymentStatus] = useState<'' | 'paid' | 'pending'>('')
  const [salesPage, setSalesPage] = useState<number>(1)
  const [salesPerPage, setSalesPerPage] = useState<number>(10)
  const [salesCustomerSearch, setSalesCustomerSearch] = useState('')
  const [salesCustomer, setSalesCustomer] = useState<Customer | null>(null)
  const [showSalesCustomerDropdown, setShowSalesCustomerDropdown] = useState(false)

  // Portal owners and business owners need business context
  const requiresBusinessContext = isPortalOwner || isBusinessOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true

  // Fetch products
  const { data: productsData, isLoading: productsLoading } = useQuery({
    queryKey: ['products', productSearch, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get<PaginatedResponse<ProductVariant>>('/products', {
      ...(productSearch && { search: productSearch }),
      per_page: 60,
    }),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Fetch customers for search
  const { data: customersData } = useQuery({
    queryKey: ['customers-search', customerSearch, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get<PaginatedResponse<Customer>>('/customers', {
      ...(customerSearch && { search: customerSearch }),
      per_page: 10
    }),
    enabled: customerSearch.length > 2 && hasBusinessContext,
    retry: false,
  })

  // Fetch customers for Recent Sales filter
  const { data: salesCustomersData } = useQuery({
    queryKey: ['sales-customers-search', salesCustomerSearch, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get<PaginatedResponse<Customer>>('/customers', {
      ...(salesCustomerSearch && { search: salesCustomerSearch }),
      per_page: 10
    }),
    enabled: salesCustomerSearch.length > 2 && activeTab === 'recent' && hasBusinessContext,
    retry: false,
  })

  // Fetch recent sales (with filters)
  const { data: recentSales, isLoading: salesLoading } = useQuery({
    queryKey: ['pos-recent', salesDate, salesCustomer?.id, salesPaymentStatus, salesPaymentMethod, salesPage, salesPerPage, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get<PaginatedResponse<CounterSale>>('/pos', {
      date: salesDate,
      ...(salesCustomer?.id ? { customer_id: salesCustomer.id } : {}),
      ...(salesPaymentStatus ? { payment_status: salesPaymentStatus } : {}),
      ...(salesPaymentMethod ? { payment_method: salesPaymentMethod } : {}),
      page: salesPage,
      per_page: salesPerPage,
    }),
    enabled: activeTab === 'recent' && hasBusinessContext,
    retry: false,
  })

  // Fetch POS context - detects when branch selection is required.
  // POS is branch-specific: /pos returns { mode: 'context_required', available_branches } when
  // a portal/business owner has no branch selected. The /products endpoint never returns that mode.
  const { data: posContextData } = useQuery({
    queryKey: ['pos-context', selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.get<any>('/pos', { per_page: 1 }),
    enabled: hasBusinessContext,
    retry: false,
  })

  // Fetch selected customer details (subscriptions + current_balance)
  const { data: selectedCustomerDetails } = useQuery({
    queryKey: ['customer-details', selectedCustomer?.id, selectedBusinessId, selectedBranchId],
    queryFn: () => selectedCustomer ? apiService.get<any>(`/customers/${selectedCustomer.id}`) : Promise.resolve(null as any),
    enabled: !!selectedCustomer?.id && hasBusinessContext,
    retry: false,
  })

  const activeSubs = (selectedCustomerDetails?.data?.customer?.subscriptions || []).filter((s: any) => s.is_active && !s.is_paused)
  const hasPostpaid = activeSubs.some((s: any) => s.billing_type === 'postpaid')
  const hasPrepaid = activeSubs.some((s: any) => s.billing_type === 'prepaid')
  const currentBalance = Number(selectedCustomerDetails?.data?.current_balance ?? selectedCustomer?.current_balance ?? 0)
  // Prepaid available is the absolute value of negative balance (credit)
  const prepaidAvailable = currentBalance < 0 ? Math.abs(currentBalance) : 0

  // Create sale mutation
  const createSaleMutation = useMutation({
    mutationFn: (data: any) => apiService.post('/pos', data),
    onSuccess: (response) => {
      qc.invalidateQueries({ queryKey: ['pos-recent'] })
      toast.success('Sale completed successfully!')
      setLastSale(response.data)
      setCart([])
      setSelectedCustomer(null)
      setPaymentMethod('cash')
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to complete sale')
    }
  })

  // Fetch customer invoices for outstanding summary
  const { data: customerInvoicesResp } = useQuery({
    queryKey: ['customer-invoices', selectedCustomer?.id, selectedBusinessId, selectedBranchId],
    queryFn: () => selectedCustomer ? apiService.getCustomerInvoices(selectedCustomer.id) : Promise.resolve(null as any),
    enabled: !!selectedCustomer?.id && hasBusinessContext,
    retry: false,
  })

  // Unpaid invoices summary
  const invoicesList: Invoice[] = (customerInvoicesResp?.data as any)?.data || []
  const unpaidInvoices = invoicesList.filter(inv => inv.status !== 'paid')
  const unpaidCount = unpaidInvoices.length
  const unpaidAmount = unpaidInvoices.reduce((sum, inv) => sum + Number(inv.balance ?? 0), 0)

  // Barcode scanning
  useEffect(() => {
    const handleKeyPress = (e: KeyboardEvent) => {
      // Focus barcode input when user starts typing (and not in another input)
      if (
        document.activeElement?.tagName !== 'INPUT' &&
        document.activeElement?.tagName !== 'TEXTAREA' &&
        e.key.length === 1
      ) {
        barcodeInputRef.current?.focus()
      }
    }
    window.addEventListener('keypress', handleKeyPress)
    return () => window.removeEventListener('keypress', handleKeyPress)
  }, [])

  // Load last used payment method
  useEffect(() => {
    try {
      const stored = localStorage.getItem('pos_payment_method') as any
      const allowed = ['cash', 'upi', 'card', 'cheque', 'bank_transfer']
      if (stored && allowed.includes(stored)) {
        setPaymentMethod(stored)
      }
    } catch { /* localStorage may not be available */ }
  }, [])

  // Persist last used payment method
  useEffect(() => {
    try {
      if (paymentMethod) localStorage.setItem('pos_payment_method', paymentMethod)
    } catch { /* localStorage may not be available */ }
  }, [paymentMethod])

  const handleBarcodeSearch = async (barcode: string) => {
    if (!barcode.trim()) return
    const sku = barcode.trim()

    // Try local cache first (paginated data)
    const localProduct = (productsData?.data as PaginatedResponse<ProductVariant> | undefined)?.data?.find(p => p.sku === sku)
    if (localProduct) {
      addToCart(localProduct)
      setBarcodeInput('')
      toast.success(`${localProduct.name} scanned and added!`)
      return
    }

    // Fallback to API search
    try {
      const resp = await apiService.get<PaginatedResponse<ProductVariant>>('/products', { search: sku, per_page: 1 })
      const list = (resp.data as PaginatedResponse<ProductVariant> | undefined)?.data || []
      const found = list.find(p => p.sku === sku) || list[0]
      if (found) {
        addToCart(found)
        toast.success(`${found.name} scanned and added!`)
      } else {
        toast.error('Product not found for this barcode')
      }
    } catch (e) {
      toast.error('Product lookup failed')
    } finally {
      setBarcodeInput('')
    }
  }

  // Cart operations
  const toNum = (v: any) => (v === null || v === undefined || v === '' ? 0 : Number(v))
  const r2 = (n: number) => Math.round(n * 100) / 100
  const getDisplayPrice = (product: ProductVariant) => {
    const raw = selectedCustomer?.customer_type === 'wholesale'
      ? (product.wholesale_price ?? product.current_price)
      : (product.retail_price ?? product.current_price)
    return toNum(raw)
  }

  const addToCart = (product: ProductVariant) => {
    const price = getDisplayPrice(product)
    if (price <= 0) {
      toast.error('Price not configured for this product. Please set a price first.')
      return
    }
    const existingItem = cart.find(item => item.product_variant.id === product.id)
    
    if (existingItem) {
      setCart(cart.map(item =>
        item.product_variant.id === product.id
          ? { ...item, quantity: item.quantity + 1 }
          : item
      ))
    } else {
      setCart([...cart, {
        product_variant: product,
        quantity: 1,
        unit_price: price
      }])
    }
    toast.success(`${product.name} added to cart`)
  }

  const updateQuantity = (productId: string, quantity: number) => {
    if (quantity <= 0) {
      removeFromCart(productId)
      return
    }
    setCart(cart.map(item =>
      item.product_variant.id === productId
        ? { ...item, quantity }
        : item
    ))
  }

  const removeFromCart = (productId: string) => {
    setCart(cart.filter(item => item.product_variant.id !== productId))
    toast.success('Item removed from cart')
  }

  const clearCart = () => {
    setCart([])
    toast.success('Cart cleared')
  }

  // Recalculate cart item prices when customer type changes (retail vs wholesale)
  useEffect(() => {
    setCart(prev => prev.map(item => ({
      ...item,
      unit_price: getDisplayPrice(item.product_variant)
    })))
  }, [selectedCustomer?.customer_type])

  // Calculate totals
  const subtotal = cart.reduce((sum, item) => sum + (item.quantity * item.unit_price), 0)
  const tax = 0 // Can add tax calculation if needed
  const total = subtotal + tax

  // Auto-select payment method when partial prepaid requires it
  useEffect(() => {
    if (settlementMode === 'use_prepaid') {
      const remainder = total - prepaidAmount
      if (remainder > 0) {
        // Ensure we have a payment method selected (defaults to cash)
        setPaymentMethod(pm => pm || 'cash')
      }
    }
    if (settlementMode === 'paid_now') {
      setPaymentMethod(pm => pm || 'cash')
    }
  }, [settlementMode, prepaidAmount, total])

  // Update default prepaid amount when switching mode or when totals/balances change
  useEffect(() => {
    if (settlementMode === 'use_prepaid' && selectedCustomer) {
      const maxUsable = Math.min(prepaidAvailable, total)
      // Only auto-fill when previous amount is zero or exceeds new max
      setPrepaidAmount(prev => prev > 0 && prev <= maxUsable ? prev : r2(maxUsable))
    } else {
      setPrepaidAmount(0)
    }
  }, [settlementMode, total, prepaidAvailable])

  // Reset sales list page when filters change
  useEffect(() => {
    setSalesPage(1)
  }, [salesDate, salesCustomer?.id, salesPaymentStatus, salesPaymentMethod, salesPerPage])

  // Print receipt
  const printReceipt = (sale: any = lastSale) => {
    if (!sale && cart.length === 0) {
      toast.error('No sale to print')
      return
    }

    const saleData = sale || {
      items: cart,
      total_amount: total,
      customer: selectedCustomer,
      payment_status: settlementMode === 'add_to_invoice' ? 'pending' : 'paid',
      payment_method: undefined as any,
      created_at: new Date().toISOString()
    }

    // Resolve labels for status and payment method
    let statusLabel = 'PAID'
    let paymentLabel = '—'
    if (sale) {
      const st = (sale.payment_status || 'paid').toUpperCase()
      statusLabel = st
      if ((sale.payment_status || 'paid') === 'paid') {
        paymentLabel = sale.payment_method ? String(sale.payment_method).toUpperCase() : 'PREPAID'
      } else {
        paymentLabel = '—'
      }
    } else {
      if (settlementMode === 'add_to_invoice') {
        statusLabel = 'PENDING'
        paymentLabel = '—'
      } else if (settlementMode === 'use_prepaid') {
        const fullyPrepaid = prepaidAmount >= total - 0.005
        statusLabel = 'PAID'
        paymentLabel = fullyPrepaid ? 'PREPAID' : `PREPAID + ${paymentMethod.toUpperCase()}`
      } else {
        statusLabel = 'PAID'
        paymentLabel = paymentMethod.toUpperCase()
      }
    }

    const printWindow = window.open('', '', 'height=600,width=400')
    if (!printWindow) {
      toast.error('Please allow popups to print receipt')
      return
    }

    const receiptHTML = `
      <!DOCTYPE html>
      <html>
      <head>
        <title>Receipt</title>
        <style>
          body { font-family: monospace; width: 80mm; margin: 0 auto; padding: 20px; }
          .header { text-align: center; margin-bottom: 20px; border-bottom: 2px dashed #000; padding-bottom: 10px; }
          .header h1 { margin: 0; font-size: 24px; }
          .header p { margin: 5px 0; font-size: 12px; }
          .info { margin: 15px 0; font-size: 12px; }
          .items { margin: 20px 0; }
          .item { display: flex; justify-content: space-between; margin: 5px 0; font-size: 12px; }
          .totals { border-top: 2px dashed #000; margin-top: 10px; padding-top: 10px; }
          .total { display: flex; justify-content: space-between; font-size: 14px; font-weight: bold; margin: 5px 0; }
          .footer { text-align: center; margin-top: 20px; border-top: 2px dashed #000; padding-top: 10px; font-size: 12px; }
          @media print {
            body { margin: 0; padding: 10px; }
            .no-print { display: none; }
          }
        </style>
      </head>
      <body>
        <div class="header">
          <h1>Dairy Pro</h1>
          <p>Receipt</p>
          <p>Date: ${new Date(saleData.created_at).toLocaleString('en-IN')}</p>
        </div>
        
        ${saleData.customer ? `
        <div class="info">
          <strong>Customer:</strong> ${saleData.customer.name}<br/>
          <strong>Phone:</strong> ${saleData.customer.phone}
        </div>
        ` : ''}
        
        <div class="items">
          <strong>Items:</strong>
          ${(saleData.items || cart).map((item: any) => `
            <div class="item">
              <span>${item.product_variant?.name || item.productVariant?.name || item.name || ''} x ${item.quantity}</span>
              <span>₹${((item.quantity || 0) * (item.unit_price || 0)).toFixed(2)}</span>
            </div>
          `).join('')}
        </div>
        
        <div class="totals">
          <div class="total">
            <span>Total:</span>
            <span>₹${Number(saleData.total_amount ?? total).toFixed(2)}</span>
          </div>
          <div class="item">
            <span>Status:</span>
            <span>${statusLabel}</span>
          </div>
          <div class="item">
            <span>Payment Method:</span>
            <span>${paymentLabel}</span>
          </div>
        </div>
        
        <div class="footer">
          <p>Thank you for your business!</p>
          <p>Visit again!</p>
        </div>
        
        <div class="no-print" style="text-align: center; margin-top: 20px;">
          <button onclick="window.print()" style="padding: 10px 20px; font-size: 14px; cursor: pointer;">Print</button>
          <button onclick="window.close()" style="padding: 10px 20px; font-size: 14px; cursor: pointer; margin-left: 10px;">Close</button>
        </div>
      </body>
      </html>
    `

    printWindow.document.write(receiptHTML)
    printWindow.document.close()
    toast.success('Receipt opened for printing')
  }

  // Process sale
  const processSale = () => {
    if (cart.length === 0) {
      toast.error('Cart is empty')
      return
    }

    // Validate prices
    const invalid = cart.filter(item => !item.unit_price || item.unit_price < 0.01)
    if (invalid.length > 0) {
      toast.error('One or more items have no price configured. Remove them or set a price.')
      return
    }

    // Validate settlement rules
    if (selectedCustomer) {
      if (settlementMode === 'add_to_invoice' && !hasPostpaid) {
        toast.error('Customer does not have a postpaid subscription. Cannot add to invoice.')
        return
      }
      if (settlementMode === 'use_prepaid') {
        if (!hasPrepaid || prepaidAvailable <= 0) {
          toast.error('Customer does not have a prepaid subscription or no prepaid balance available.')
          return
        }
        const maxUsable = Math.min(prepaidAvailable, total)
        if (!(prepaidAmount > 0 && prepaidAmount <= maxUsable)) {
          toast.error(`Enter a valid prepaid amount (max ₹${maxUsable.toFixed(2)})`)
          return
        }
      }
    } else if (settlementMode !== 'paid_now') {
      toast.error('Select a customer to use invoice or prepaid options.')
      return
    }

    const saleData: any = {
      customer_id: selectedCustomer?.id || null,
      items: cart.map(item => ({
        product_variant_id: item.product_variant.id,
        quantity: item.quantity,
        unit_price: item.unit_price
      })),
      payment_status: settlementMode === 'add_to_invoice' ? 'pending' : 'paid'
    }

    // Only send payment method when applicable
    const isFullyPrepaid = settlementMode === 'use_prepaid' && prepaidAmount >= total - 0.005
    const shouldSendMethod = settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && !isFullyPrepaid)
    if (shouldSendMethod) {
      saleData.payment_method = paymentMethod
    }

    if (settlementMode === 'use_prepaid') {
      saleData.use_prepaid_balance = true
      saleData.prepaid_amount = r2(Math.min(prepaidAmount, Math.min(prepaidAvailable, total)))
    }

    createSaleMutation.mutate(saleData)
  }

  // Check for context required warning - /pos returns { mode: 'context_required' } when branch not selected
  const contextData = posContextData as any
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
      <div>
        <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
          <ShoppingCart className="h-8 w-8 text-green-600" />
          Point of Sale
        </h1>
        <p className="mt-2 text-gray-600">Process counter sales and manage transactions</p>
      </div>

      {/* Tabs */}
      <div className="border-b border-gray-200">
        <div className="flex gap-2 mt-4">
          <button
            className={`px-4 py-2 rounded-t-md border-b-2 ${activeTab === 'new' ? 'border-green-600 text-green-700 font-semibold' : 'border-transparent text-gray-600 hover:text-gray-800'}`}
            onClick={() => setActiveTab('new')}
          >
            New Sale
          </button>
          <button
            className={`px-4 py-2 rounded-t-md border-b-2 ${activeTab === 'recent' ? 'border-green-600 text-green-700 font-semibold' : 'border-transparent text-gray-600 hover:text-gray-800'}`}
            onClick={() => setActiveTab('recent')}
          >
            Recent Sales
          </button>
        </div>
      </div>

      {activeTab === 'new' && (
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Left Column - Products */}
        <div className="lg:col-span-2 space-y-6">
          {/* Barcode Scanner */}
          <div className="bg-gradient-to-br from-blue-50 to-blue-100 border-2 border-blue-200 rounded-xl p-6 shadow-sm">
            <div className="flex items-center gap-3 mb-3">
              <Scan className="h-6 w-6 text-blue-600" />
              <h3 className="text-lg font-bold text-blue-900">Barcode Scanner</h3>
            </div>
            <div className="relative">
              <input
                ref={barcodeInputRef}
                type="text"
                placeholder="Scan or enter barcode/SKU..."
                value={barcodeInput}
                onChange={(e) => setBarcodeInput(e.target.value)}
                onKeyPress={(e) => {
                  if (e.key === 'Enter') {
                    handleBarcodeSearch(barcodeInput)
                  }
                }}
                className="input pr-24 bg-white"
              />
              <button
                onClick={() => handleBarcodeSearch(barcodeInput)}
                className="absolute right-2 top-1/2 transform -translate-y-1/2 bg-blue-600 hover:bg-blue-700 text-white px-4 py-1.5 rounded-lg text-sm font-medium"
              >
                Scan
              </button>
            </div>
            <p className="text-xs text-blue-600 mt-2">Start typing or use barcode scanner - Enter to add product</p>
          </div>

          {/* Product Search */}
          <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
            <div className="relative">
              <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-5 w-5 text-gray-400" />
              <input
                type="text"
                placeholder="Search products by name or SKU..."
                value={productSearch}
                onChange={(e) => setProductSearch(e.target.value)}
                className="input pl-10"
              />
            </div>
          </div>

          {/* Products Grid */}
          <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
            <h3 className="text-lg font-bold text-gray-900 mb-4">Products</h3>
            {!hasBusinessContext ? (
              <div className="text-center py-12">
                <AlertCircle className="h-12 w-12 text-yellow-500 mx-auto mb-4" />
                <p className="text-gray-900 font-medium mb-2">Business Context Required</p>
                <p className="text-gray-600">Please select a business using the business switcher above to view products.</p>
              </div>
            ) : productsLoading ? (
              <div className="flex items-center justify-center py-12">
                <Loader2 className="h-8 w-8 animate-spin text-green-600" />
              </div>
            ) : (productsData?.data as PaginatedResponse<ProductVariant> | undefined)?.data?.length === 0 ? (
              <div className="text-center py-12 text-gray-500">
                No products found
              </div>
            ) : (
              <div className="grid grid-cols-2 md:grid-cols-3 gap-4 max-h-[500px] overflow-y-auto">
                {(productsData?.data as PaginatedResponse<ProductVariant> | undefined)?.data?.map((product) => (
                  <button
                    key={product.id}
                    onClick={() => addToCart(product)}
                    disabled={!product.is_active || getDisplayPrice(product) <= 0}
                    className="bg-white border-2 border-green-200 rounded-xl overflow-hidden hover:shadow-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed text-left group hover:border-green-400"
                  >
                    <div className="flex flex-col h-full">
                      {/* Product Image */}
                      <div className="relative h-32 bg-gradient-to-br from-green-50 to-green-100 flex items-center justify-center">
                        <div className="absolute top-2 right-2">
                          {!product.is_active && (
                            <span className="text-xs bg-red-500 text-white px-2 py-1 rounded-full font-medium">
                              Inactive
                            </span>
                          )}
                        </div>
                        <div className="relative">
                          <div className="w-20 h-20 rounded-full bg-white shadow-md flex items-center justify-center">
                            <ShoppingCart className="h-10 w-10 text-green-600" />
                          </div>
                        </div>
                      </div>
                      
                      {/* Product Info */}
                      <div className="p-3">
                        <h4 className="font-semibold text-gray-900 text-sm mb-1 line-clamp-2">
                          {product.name}
                        </h4>
                        <p className="text-xs text-gray-500 mb-2 font-mono">SKU: {product.sku}</p>
                        <div className="flex items-center justify-between mt-2">
                          <p className="text-xl font-bold text-green-600">
                            ₹{Number(getDisplayPrice(product)).toFixed(2)}
                          </p>
                          <div className="opacity-0 group-hover:opacity-100 transition-opacity">
                            <Plus className="h-5 w-5 text-green-600" />
                          </div>
                        </div>
                      </div>
                    </div>
                  </button>
                ))}
              </div>
            )}
          </div>
        </div>

        {/* Right Column - Cart & Checkout */}
        <div className="space-y-6">
          {/* Customer Selection */}
          <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
            <h3 className="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
              <Users className="h-5 w-5 text-purple-600" />
              Customer
            </h3>
            {selectedCustomer ? (
              <div className="bg-purple-50 border border-purple-200 rounded-lg p-4">
                <div className="flex items-center justify-between">
                  <div>
                    <p className="font-medium text-gray-900">{selectedCustomer.name}</p>
                    <p className="text-sm text-gray-600">{selectedCustomer.phone}</p>
                  </div>
                  <button
                    onClick={() => setSelectedCustomer(null)}
                    className="p-1 hover:bg-purple-200 rounded transition-colors"
                  >
                    <X className="h-4 w-4 text-gray-600" />
                  </button>
                </div>
              </div>
            ) : (
              <div className="relative">
                <input
                  type="text"
                  placeholder="Search customer (optional)..."
                  value={customerSearch}
                  onChange={(e) => {
                    setCustomerSearch(e.target.value)
                    setShowCustomerDropdown(true)
                  }}
                  onFocus={() => setShowCustomerDropdown(true)}
                  className="input"
                />
                {showCustomerDropdown && customersData?.data?.data && customersData.data.data.length > 0 && (
                  <div className="absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-y-auto">
                    {customersData.data.data.map((customer) => (
                      <button
                        key={customer.id}
                        onClick={() => {
                          setSelectedCustomer(customer)
                          setShowCustomerDropdown(false)
                          setCustomerSearch('')
                        }}
                        className="w-full text-left px-4 py-3 hover:bg-gray-50 transition-colors border-b border-gray-100 last:border-b-0"
                      >
                        <p className="font-medium text-gray-900">{customer.name}</p>
                        <p className="text-sm text-gray-600">{customer.phone}</p>
                      </button>
                    ))}
                  </div>
                )}
              </div>
            )}
          </div>

          {/* Cart */}
          <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-lg font-bold text-gray-900 flex items-center gap-2">
                <ShoppingCart className="h-5 w-5 text-green-600" />
                Cart ({cart.length})
              </h3>
              {cart.length > 0 && (
                <button
                  onClick={clearCart}
                  className="text-sm text-red-600 hover:text-red-700 font-medium"
                >
                  Clear
                </button>
              )}
            </div>

            {cart.length === 0 ? (
              <div className="text-center py-8 text-gray-500">
                <ShoppingCart className="h-12 w-12 mx-auto mb-2 text-gray-300" />
                <p>Cart is empty</p>
              </div>
            ) : (
              <div className="space-y-3 max-h-64 overflow-y-auto">
                {cart.map((item) => (
                  <div key={item.product_variant.id} className="bg-gray-50 rounded-lg p-3">
                    <div className="flex items-start justify-between mb-2">
                      <div className="flex-1">
                        <p className="font-medium text-sm text-gray-900">{item.product_variant.name}</p>
                        <p className="text-xs text-gray-500">₹{item.unit_price.toFixed(2)} each</p>
                      </div>
                      <button
                        onClick={() => removeFromCart(item.product_variant.id)}
                        className="p-1 hover:bg-gray-200 rounded transition-colors"
                      >
                        <Trash2 className="h-4 w-4 text-red-600" />
                      </button>
                    </div>
                    <div className="flex items-center gap-2">
                      <button
                        onClick={() => updateQuantity(item.product_variant.id, item.quantity - 1)}
                        className="p-1 bg-white border border-gray-300 rounded hover:bg-gray-100 transition-colors"
                      >
                        <Minus className="h-4 w-4" />
                      </button>
                      <input
                        type="number"
                        value={item.quantity}
                        onChange={(e) => updateQuantity(item.product_variant.id, parseInt(e.target.value) || 0)}
                        className="w-16 text-center border border-gray-300 rounded px-2 py-1"
                        min="1"
                      />
                      <button
                        onClick={() => updateQuantity(item.product_variant.id, item.quantity + 1)}
                        className="p-1 bg-white border border-gray-300 rounded hover:bg-gray-100 transition-colors"
                        title="Increase quantity"
                      >
                        <Plus className="h-4 w-4" />
                      </button>
                      <span className="ml-auto font-bold text-gray-900">
                        ₹{(item.quantity * item.unit_price).toFixed(2)}
                      </span>
                    </div>
                  </div>
                ))}
              </div>
            )}

            {cart.length > 0 && (
              <div className="mt-4 pt-4 border-t border-gray-200 space-y-2">
                <div className="flex justify-between text-sm">
                  <span className="text-gray-600">Subtotal</span>
                  <span className="font-medium">₹{subtotal.toFixed(2)}</span>
                </div>
                <div className="flex justify-between text-xl font-bold">
                  <span>Total</span>
                  <span className="text-green-600">₹{total.toFixed(2)}</span>
                </div>
              </div>
            )}
          </div>

          {/* Customer Summary */}
          {selectedCustomer && (
            <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
              <h3 className="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
                <Users className="h-5 w-5 text-blue-600" />
                Customer Summary
              </h3>
              <div className="space-y-2 text-sm">
                <div className="flex justify-between">
                  <span className="text-gray-600">Name</span>
                  <span className="font-medium">{selectedCustomer.name}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-gray-600">Code / Phone</span>
                  <span className="font-medium">{selectedCustomer.customer_code} / {selectedCustomer.phone}</span>
                </div>
                <div className="flex justify-between items-center" title="Positive = Outstanding due. Negative = Prepaid available (wallet).">
                  <div className="flex items-center gap-1 relative">
                    <span className="text-gray-600">Balance</span>
                    <button
                      type="button"
                      aria-label="Balance info"
                      onClick={() => setShowBalanceInfo(v => !v)}
                      className="text-gray-400 hover:text-gray-600"
                    >
                      <Info className="h-4 w-4" />
                    </button>
                    {showBalanceInfo && (
                      <div className="absolute left-0 top-6 z-20 bg-white border border-gray-200 rounded-md shadow px-2 py-1 text-xs text-gray-700 whitespace-nowrap">
                        Positive = Outstanding due. Negative = Prepaid available (wallet).
                      </div>
                    )}
                  </div>
                  {currentBalance > 0 ? (
                    <span className="font-semibold text-red-600">Outstanding: ₹{currentBalance.toFixed(2)}</span>
                  ) : currentBalance < 0 ? (
                    <span className="font-semibold text-green-600">Prepaid: ₹{Math.abs(currentBalance).toFixed(2)}</span>
                  ) : (
                    <span className="font-medium">Settled</span>
                  )}
                </div>
                <div className="flex justify-between">
                  <span className="text-gray-600">Unpaid Invoices</span>
                  <span className="font-medium">{unpaidCount} ({`₹${unpaidAmount.toFixed(2)}`})</span>
                </div>
                {unpaidInvoices.slice(0, 3).map(inv => (
                  <div key={inv.id} className="flex justify-between text-xs text-gray-600">
                    <span>{inv.invoice_month}</span>
                    <span>Bal: ₹{Number(inv.balance ?? 0).toFixed(2)}</span>
                  </div>
                ))}
              </div>
            </div>
          )}

          {/* Settlement Options */}
          {cart.length > 0 && (
            <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
              <h3 className="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
                <CheckCircle className="h-5 w-5 text-green-600" />
                Settlement
              </h3>
              {selectedCustomer ? (
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                  <button
                    onClick={() => setSettlementMode('paid_now')}
                    className={`p-3 rounded-lg border-2 transition-all flex flex-col items-start gap-1 ${
                      settlementMode === 'paid_now'
                        ? 'border-green-500 bg-green-50 text-green-700'
                        : 'border-gray-200 hover:border-gray-300'
                    }`}
                  >
                    <span className="text-sm font-medium">Paid Now</span>
                    <span className="text-xs text-gray-500">Collect cash / UPI / card</span>
                  </button>
                  <button
                    onClick={() => setSettlementMode('add_to_invoice')}
                    disabled={!hasPostpaid}
                    className={`p-3 rounded-lg border-2 transition-all flex flex-col items-start gap-1 disabled:opacity-50 disabled:cursor-not-allowed ${
                      settlementMode === 'add_to_invoice'
                        ? 'border-green-500 bg-green-50 text-green-700'
                        : 'border-gray-200 hover:border-gray-300'
                    }`}
                    title={!hasPostpaid ? 'Requires an active postpaid subscription' : 'Add remainder to monthly invoice'}
                  >
                    <span className="text-sm font-medium">Add to Invoice</span>
                    <span className="text-xs text-gray-500">Postpaid credit</span>
                  </button>
                  <button
                    onClick={() => setSettlementMode('use_prepaid')}
                    disabled={!hasPrepaid || prepaidAvailable <= 0}
                    className={`p-3 rounded-lg border-2 transition-all flex flex-col items-start gap-1 disabled:opacity-50 disabled:cursor-not-allowed ${
                      settlementMode === 'use_prepaid'
                        ? 'border-green-500 bg-green-50 text-green-700'
                        : 'border-gray-200 hover:border-gray-300'
                    }`}
                    title={!hasPrepaid ? 'Requires an active prepaid subscription' : `Use wallet balance (Available: ₹${prepaidAvailable.toFixed(2)})`}
                  >
                    <span className="text-sm font-medium">Use Prepaid</span>
                    <span className="text-xs text-gray-500">Available: ₹{prepaidAvailable.toFixed(2)}</span>
                  </button>
                </div>
              ) : (
                <div className="text-sm text-gray-500">Select a customer to enable invoice/prepaid options. Walk-in defaults to Paid Now.</div>
              )}

              {/* Partial Prepaid Controls */}
              {selectedCustomer && settlementMode === 'use_prepaid' && (
                <div className="mt-4 space-y-3">
                  <div className="flex items-center justify-between text-sm">
                    <span className="text-gray-600">Order Total</span>
                    <span className="font-semibold">₹{total.toFixed(2)}</span>
                  </div>
                  <div className="flex items-center justify-between gap-3">
                    <label className="text-sm text-gray-700">Prepaid Amount</label>
                    <input
                      type="number"
                      min={0}
                      step="0.01"
                      value={prepaidAmount}
                      onChange={e => setPrepaidAmount(r2(Math.max(0, Math.min(Number(e.target.value || 0), Math.min(prepaidAvailable, total))))) }
                      className="input input-bordered input-sm w-40 text-right"
                    />
                  </div>
                  <div className="flex items-center gap-2 text-xs text-gray-600">
                    <button className="btn btn-xs" onClick={() => setPrepaidAmount(0.25 * Math.min(prepaidAvailable, total))}>25%</button>
                    <button className="btn btn-xs" onClick={() => setPrepaidAmount(0.5 * Math.min(prepaidAvailable, total))}>50%</button>
                    <button className="btn btn-xs" onClick={() => setPrepaidAmount(Math.min(prepaidAvailable, total))}>Max</button>
                  </div>
                  <div className="flex items-center justify-between text-sm">
                    <span className="text-gray-600">Remainder to Pay</span>
                    <span className="font-semibold text-blue-700">₹{Math.max(0, total - prepaidAmount).toFixed(2)}</span>
                  </div>
                </div>
              )}
            </div>
          )}

          {/* Payment Method */}
          {cart.length > 0 && (
            <div className="bg-white border border-gray-200 rounded-xl p-6 shadow-sm">
              <h3 className="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
                <CreditCard className="h-5 w-5 text-blue-600" />
                Payment Method
              </h3>
              <div className="grid grid-cols-2 gap-2">
                <button
                  onClick={() => setPaymentMethod('cash')}
                  disabled={!(settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && prepaidAmount < total))}
                  className={`p-3 rounded-lg border-2 transition-all flex flex-col items-center gap-2 ${
                    paymentMethod === 'cash' && (settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && prepaidAmount < total))
                      ? 'border-green-500 bg-green-50 text-green-700'
                      : 'border-gray-200 hover:border-gray-300'
                  }`}
                >
                  <Banknote className="h-5 w-5" />
                  <span className="text-sm font-medium">Cash</span>
                </button>
                <button
                  onClick={() => setPaymentMethod('upi')}
                  disabled={!(settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && prepaidAmount < total))}
                  className={`p-3 rounded-lg border-2 transition-all flex flex-col items-center gap-2 ${
                    paymentMethod === 'upi' && (settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && prepaidAmount < total))
                      ? 'border-green-500 bg-green-50 text-green-700'
                      : 'border-gray-200 hover:border-gray-300'
                  }`}
                >
                  <IndianRupee className="h-5 w-5" />
                  <span className="text-sm font-medium">UPI</span>
                </button>
                <button
                  onClick={() => setPaymentMethod('card')}
                  disabled={!(settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && prepaidAmount < total))}
                  className={`p-3 rounded-lg border-2 transition-all flex flex-col items-center gap-2 ${
                    paymentMethod === 'card' && (settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && prepaidAmount < total))
                      ? 'border-green-500 bg-green-50 text-green-700'
                      : 'border-gray-200 hover:border-gray-300'
                  }`}
                >
                  <CreditCard className="h-5 w-5" />
                  <span className="text-sm font-medium">Card</span>
                </button>
                <button
                  onClick={() => setPaymentMethod('bank_transfer')}
                  disabled={!(settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && prepaidAmount < total))}
                  className={`p-3 rounded-lg border-2 transition-all flex flex-col items-center gap-2 ${
                    paymentMethod === 'bank_transfer' && (settlementMode === 'paid_now' || (settlementMode === 'use_prepaid' && prepaidAmount < total))
                      ? 'border-green-500 bg-green-50 text-green-700'
                      : 'border-gray-200 hover:border-gray-300'
                  }`}
                >
                  <Building className="h-5 w-5" />
                  <span className="text-sm font-medium">Bank</span>
                </button>
              </div>
            </div>
          )}

          {/* Checkout Buttons */}
          {cart.length > 0 && (
            <div className="space-y-2">
              <button
                onClick={processSale}
                disabled={createSaleMutation.isPending}
                className="w-full btn-primary btn-lg flex items-center justify-center gap-2"
              >
                {createSaleMutation.isPending ? (
                  <>
                    <Loader2 className="h-5 w-5 animate-spin" />
                    Processing...
                  </>
                ) : (
                  <>
                    <CheckCircle className="h-5 w-5" />
                    {settlementMode === 'add_to_invoice' ? (
                      <>Complete Sale (Invoice) - ₹{total.toFixed(2)}</>
                    ) : settlementMode === 'use_prepaid' ? (
                      prepaidAmount >= total - 0.005 ? (
                        <>Complete Sale (Prepaid) - ₹{total.toFixed(2)}</>
                      ) : (
                        <>Complete Sale (Prepaid + {paymentMethod.toUpperCase()}) - ₹{total.toFixed(2)}</>
                      )
                    ) : (
                      <>Complete Sale - ₹{total.toFixed(2)}</>
                    )}
                  </>
                )}
              </button>
            </div>
          )}

          {/* Print Last Receipt */}
          {lastSale && (
            <button
              onClick={() => printReceipt(lastSale)}
              className="w-full btn-secondary btn-md flex items-center justify-center gap-2"
            >
              <Printer className="h-5 w-5" />
              Print Last Receipt
            </button>
          )}
        </div>
      </div>
      )}

      {activeTab === 'recent' && (
      <div className="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
        <div className="p-6 border-b border-gray-200">
          <h3 className="text-lg font-bold text-gray-900">Recent Sales</h3>
          {/* Filters */}
          <div className="mt-4 grid grid-cols-1 md:grid-cols-5 gap-3">
            <div>
              <label className="text-xs text-gray-600">Date</label>
              <input type="date" value={salesDate} onChange={e => setSalesDate(e.target.value)} className="input w-full" />
            </div>
            <div className="relative">
              <label className="text-xs text-gray-600">Customer</label>
              {salesCustomer ? (
                <div className="flex items-center gap-2">
                  <span className="px-2 py-1 bg-gray-100 rounded text-sm">{salesCustomer.name}</span>
                  <button className="text-sm text-red-600" onClick={() => { setSalesCustomer(null); setSalesCustomerSearch(''); }}>Clear</button>
                </div>
              ) : (
                <>
                  <input
                    type="text"
                    placeholder="Search customer..."
                    value={salesCustomerSearch}
                    onChange={(e) => { setSalesCustomerSearch(e.target.value); setShowSalesCustomerDropdown(true); }}
                    onFocus={() => setShowSalesCustomerDropdown(true)}
                    className="input w-full"
                  />
                  {showSalesCustomerDropdown && salesCustomersData?.data?.data && salesCustomersData.data.data.length > 0 && (
                    <div className="absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow max-h-48 overflow-y-auto">
                      {salesCustomersData.data.data.map((c) => (
                        <button
                          key={c.id}
                          onClick={() => { setSalesCustomer(c); setShowSalesCustomerDropdown(false); setSalesCustomerSearch(''); }}
                          className="w-full text-left px-3 py-2 hover:bg-gray-50 border-b last:border-b-0"
                        >
                          <div className="text-sm font-medium text-gray-900">{c.name}</div>
                          <div className="text-xs text-gray-600">{c.phone}</div>
                        </button>
                      ))}
                    </div>
                  )}
                </>
              )}
            </div>
            <div>
              <label className="text-xs text-gray-600">Payment Method</label>
              <select value={salesPaymentMethod} onChange={e => setSalesPaymentMethod(e.target.value as any)} className="input w-full">
                <option value="">All</option>
                <option value="cash">Cash</option>
                <option value="upi">UPI</option>
                <option value="card">Card</option>
                <option value="cheque">Cheque</option>
                <option value="bank_transfer">Bank Transfer</option>
              </select>
            </div>
            <div>
              <label className="text-xs text-gray-600">Payment Status</label>
              <select value={salesPaymentStatus} onChange={e => setSalesPaymentStatus(e.target.value as any)} className="input w-full">
                <option value="">All</option>
                <option value="paid">Paid</option>
                <option value="pending">Pending</option>
              </select>
            </div>
            <div>
              <label className="text-xs text-gray-600">Per Page</label>
              <select value={salesPerPage} onChange={e => setSalesPerPage(Number(e.target.value))} className="input w-full">
                <option value={10}>10</option>
                <option value={20}>20</option>
                <option value={50}>50</option>
              </select>
            </div>
          </div>
        </div>
        {salesLoading ? (
          <div className="p-8 text-center">
            <Loader2 className="h-8 w-8 animate-spin text-green-600 mx-auto" />
          </div>
        ) : (recentSales?.data?.data?.length ?? 0) === 0 ? (
          <div className="p-8 text-center text-gray-500">No sales found</div>
        ) : (
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-gray-200">
              <thead className="bg-gray-50">
                <tr>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Date & Time</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Customer</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Items</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Status</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Payment Method</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-700 uppercase">Amount</th>
                  <th className="px-6 py-3 text-right text-xs font-semibold text-gray-700 uppercase">Actions</th>
                </tr>
              </thead>
              <tbody className="bg-white divide-y divide-gray-200">
                {recentSales?.data?.data?.map((sale) => (
                  <tr key={sale.id} className="hover:bg-gray-50">
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                      {new Date(sale.created_at).toLocaleString('en-IN', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{sale.customer?.name || 'Walk-in'}</td>
                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{sale.items?.length || 0} items</td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      {sale.payment_status === 'paid' ? (
                        <span className="badge badge-success uppercase">PAID</span>
                      ) : (
                        <span className="badge badge-warning uppercase">PENDING</span>
                      )}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      {sale.payment_status === 'paid' ? (
                        sale.payment_method ? (
                          <span className="badge badge-info uppercase">{sale.payment_method}</span>
                        ) : (
                          <span className="badge badge-secondary uppercase">PREPAID</span>
                        )
                      ) : (
                        <span className="text-gray-400">—</span>
                      )}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900">₹{Number(sale.total_amount).toFixed(2)}</td>
                    <td className="px-6 py-4 whitespace-nowrap text-right text-sm">
                      <button className="btn btn-xs" onClick={() => printReceipt(sale)}>Print</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {/* Pagination */}
        <div className="p-4 flex items-center justify-between border-t border-gray-200">
          <button
            className="btn btn-sm"
            disabled={(recentSales?.data?.current_page ?? 1) <= 1}
            onClick={() => setSalesPage(p => Math.max(1, p - 1))}
          >
            Previous
          </button>
          <div className="text-sm text-gray-600">
            Page {recentSales?.data?.current_page || 1} of {recentSales?.data?.last_page || 1}
          </div>
          <button
            className="btn btn-sm"
            disabled={(recentSales?.data?.current_page ?? 1) >= (recentSales?.data?.last_page ?? 1)}
            onClick={() => setSalesPage(p => (recentSales?.data?.last_page ? Math.min((recentSales.data.last_page as number), p + 1) : p + 1))}
          >
            Next
          </button>
        </div>
      </div>
      )}
    </div>
  )
}
