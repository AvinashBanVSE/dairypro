import React, { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'
import { useAuthStore } from '@/store/authStore'
import { formatIndianDate } from '@/lib/dateUtils'
import {
  ArrowLeft,
  Plus,
  Trash2,
  Loader,
  Truck,
  AlertTriangle,
  FileSearch,
} from 'lucide-react'

// ─────────────────────────────────────────────────────────────────────────────
// Types
// ─────────────────────────────────────────────────────────────────────────────

interface ProductVariant {
  id: string
  name: string
  sku?: string
  content_quantity?: number
  content_unit?: string
  packaging_type?: string
}

interface PurchaseOrderItem {
  id: string
  product_variant_id?: string | null
  product_variant?: ProductVariant | null
  product_variant_name?: string | null
  product_variant_sku?: string | null
  raw_material_type?: string | null
  item_description?: string | null
  quantity_ordered: number
  quantity_received: number
  unit: string
  unit_cost: number
  total_cost: number
  notes?: string | null
}

interface PurchaseOrder {
  id: string
  order_number: string
  supplier_id: string
  supplier: { id: string; name: string } | null
  order_date: string
  expected_delivery_date?: string | null
  status: 'draft' | 'sent' | 'confirmed' | 'partial' | 'received' | 'cancelled'
  total_amount: number
  received_amount?: number
  notes?: string | null
  items: PurchaseOrderItem[]
}

interface Supplier {
  id: string
  name: string
  supplier_code?: string
}

interface SubmitItem {
  product_variant_id: string
  raw_material_type: string
  item_description: string
  quantity_received: number
  unit: string
  unit_cost: number
  quality_notes: string
  notes: string
}

interface ExistingGoodsReceipt {
  id: string
  receipt_number: string
  supplier_id: string
  purchase_order_id?: string | null
  receipt_date: string
  notes?: string
  status: string
  items: SubmitItem[]
}

interface ApiResponse<T = any> {
  data: T
  success: boolean
  message?: string
  error?: any
}

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function describeItem(item: PurchaseOrderItem): string {
  if (item.product_variant?.name) return item.product_variant.name
  if (item.product_variant_name) return item.product_variant_name
  if (item.item_description) return item.item_description
  if (item.raw_material_type) return item.raw_material_type
  if (item.product_variant) {
    const spec = item.product_variant.content_quantity
      ? ` — ${item.product_variant.content_quantity} ${item.product_variant.content_unit ?? ''}`
      : ''
    return `${item.product_variant.name ?? ''}${spec}`
  }
  return 'Unnamed item'
}

function formatCurrency(amount: number): string {
  return '₹' + (amount ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const PO_STATUS_COLORS: Record<string, string> = {
  draft: 'bg-gray-100 text-gray-700',
  sent: 'bg-blue-100 text-blue-700',
  confirmed: 'bg-indigo-100 text-indigo-700',
  partial: 'bg-amber-100 text-amber-700',
}

// ─────────────────────────────────────────────────────────────────────────────
// Component
// ─────────────────────────────────────────────────────────────────────────────

const GoodsReceiptFormPage: React.FC = () => {
  const navigate = useNavigate()
  const { id } = useParams<{ id?: string }>()
  const { user, selectedBranchId } = useAuthStore()
  const queryClient = useQueryClient()

  const isEditMode = !!id
  // Staff are branch-locked via user.branch_id; owners pick via selectedBranchId.
  const branchScope = user?.branch_id ?? selectedBranchId ?? 'all'

  // ─────────── Local form state ───────────
  const [selectedPoId, setSelectedPoId] = useState<string>('')
  const [supplierId, setSupplierId] = useState<string>('')
  const [receiptDate, setReceiptDate] = useState<string>(new Date().toISOString().split('T')[0])
  const [notes, setNotes] = useState<string>('')
  const [rows, setRows] = useState<SubmitItem[]>([])
  const [existingReceipt, setExistingReceipt] = useState<ExistingGoodsReceipt | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [isLoaded, setIsLoaded] = useState(false)

  // ─────────── Queries ───────────
  const { data: suppliersData } = useQuery<ApiResponse<Supplier[]>>({
    queryKey: ['suppliers-for-grn', branchScope],
    queryFn: async () => {
      const response = await apiService.get<any>('/suppliers', { per_page: 100 })
      return { data: (response.data as any)?.data ?? [], success: true, message: '', error: null } as ApiResponse<Supplier[]>
    },
    retry: false,
  })

  const { data: pendingPOsData, isLoading: loadingPOs } = useQuery<ApiResponse<PurchaseOrder[]>>({
    queryKey: ['pending-purchase-orders', branchScope],
    queryFn: async () => {
      const response = await apiService.get<any>('/goods-receipts/pending-purchase-orders')
      const payload = (response.data as any)
      const list = Array.isArray(payload.data) ? payload.data : payload.data?.data ?? []
      return { data: list, success: true, message: '', error: null } as ApiResponse<PurchaseOrder[]>
    },
    enabled: !isEditMode, // In edit mode we load the specific GR instead.
    retry: false,
  })

  const { data: existingData, isLoading: loadingExisting } = useQuery<ApiResponse<ExistingGoodsReceipt>>({
    queryKey: ['goods-receipts', id, 'detail'],
    queryFn: async () => {
      const response = await apiService.get<any>(`/goods-receipts/${id}`)
      return response.data as ApiResponse<ExistingGoodsReceipt>
    },
    enabled: isEditMode,
    retry: false,
  })

  // ─────────── Initialize form from existing receipt (edit mode) ───────────
  useEffect(() => {
    if (existingData?.data) {
      const r = existingData.data
      setSupplierId(r.supplier_id)
      setSelectedPoId(r.purchase_order_id || '')
      setReceiptDate(r.receipt_date?.slice(0, 10) || new Date().toISOString().split('T')[0])
      setNotes(r.notes || '')
      setRows(
        r.items.map(i => ({
          product_variant_id: i.product_variant_id || '',
          raw_material_type: i.raw_material_type || '',
          item_description: i.item_description,
          quantity_received: i.quantity_received,
          unit: i.unit,
          unit_cost: i.unit_cost,
          quality_notes: i.quality_notes || '',
          notes: i.notes || '',
        })),
      )
      setExistingReceipt(r)
      setIsLoaded(true)
    }
  }, [existingData])

  // ─────────── Select a PO: auto-fill supplier, order date, item rows ───────────
  const handleSelectPO = (poId: string) => {
    setSelectedPoId(poId)
    setErrors({})

    if (!poId) {
      setSupplierId('')
      setRows([])
      return
    }

    const po = pendingPOsData?.data.find(p => p.id === poId)
    if (!po) return

    // Supplier always comes from the PO
    setSupplierId(po.supplier_id)
    // Default receipt date = today
    setReceiptDate(new Date().toISOString().split('T')[0])

    // Build row-per-PO-item; default quantity_received to remaining ordered qty
    const newRows: SubmitItem[] = po.items.map(item => {
      const remaining = Math.max(0, (item.quantity_ordered || 0) - (item.quantity_received || 0))
      return {
        product_variant_id: item.product_variant_id || '',
        raw_material_type: item.raw_material_type || '',
        item_description: describeItem(item),
        quantity_received: remaining,
        unit: item.unit,
        unit_cost: item.unit_cost,
        quality_notes: '',
        notes: item.notes || '',
      }
    })
    setRows(newRows)
  }

  // ─────────── Row handlers ───────────
  const handleRowChange = (index: number, field: keyof SubmitItem, value: any) => {
    setRows(prev => prev.map((r, i) => (i === index ? { ...r, [field]: value } : r)))
  }

  const handleRemoveRow = (index: number) => {
    setRows(prev => prev.filter((_, i) => i !== index))
  }

  const handleAddBlankRow = () => {
    setRows(prev => [
      ...prev,
      {
        product_variant_id: '',
        raw_material_type: '',
        item_description: '',
        quantity_received: 0,
        unit: 'pieces',
        unit_cost: 0,
        quality_notes: '',
        notes: '',
      },
    ])
  }

  // ─────────── Totals ───────────
  const totalAmount = useMemo(
    () => rows.reduce((sum, r) => sum + (r.quantity_received || 0) * (r.unit_cost || 0), 0),
    [rows],
  )
  const receivedCount = useMemo(() => rows.filter(r => r.quantity_received > 0).length, [rows])
  const notReceivedCount = useMemo(() => rows.filter(r => r.quantity_received === 0).length, [rows])

  // ─────────── Mutation ───────────
  const submitMutation = useMutation({
    mutationFn: async (payload: any) => {
      const response = await apiService.post('/goods-receipts/create-and-process', payload)
      return response.data
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['goods-receipts'] })
      queryClient.invalidateQueries({ queryKey: ['purchase-orders'] })
      queryClient.invalidateQueries({ queryKey: ['pending-purchase-orders'] })
      navigate('/purchase/receipts')
    },
  })

  // ─────────── Submit ───────────
  const handleSubmit = () => {
    const newErrors: Record<string, string> = {}

    if (!supplierId) newErrors.supplier = 'Supplier is required (select a PO or pick a supplier).'
    if (!receiptDate) newErrors.date = 'Receipt date is required.'
    if (rows.length === 0) newErrors.rows = 'At least one line item is required.'
    if (receivedCount === 0) newErrors.rows = 'Enter a quantity greater than 0 for at least one row.'

    setErrors(newErrors)
    if (Object.keys(newErrors).length > 0) return

    const payload = {
      supplier_id: supplierId,
      purchase_order_id: selectedPoId || null,
      receipt_date: receiptDate,
      notes: notes || null,
      items: rows.map(r => ({
        product_variant_id: r.product_variant_id || null,
        raw_material_type: r.raw_material_type || null,
        item_description: r.item_description,
        quantity_received: r.quantity_received,
        unit: r.unit,
        unit_cost: r.unit_cost,
        quality_notes: r.quality_notes || null,
        notes: r.notes || null,
      })),
    }

    submitMutation.mutate(payload)
  }

  // ─────────── Loading gate ───────────
  if (isEditMode && (loadingExisting || !isLoaded)) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-gray-50">
        <Loader className="h-10 w-10 animate-spin text-blue-600" />
      </div>
    )
  }

  // Processed receipts cannot be edited — enforce the user requirement.
  if (existingReceipt?.status === 'processed') {
    return (
      <div className="min-h-screen bg-gray-50">
        <div className="mx-auto max-w-3xl p-8">
          <div className="rounded-lg border border-amber-300 bg-amber-50 p-6">
            <div className="flex items-start gap-3">
              <AlertTriangle className="mt-0.5 h-6 w-6 text-amber-600" />
              <div>
                <h2 className="text-lg font-semibold text-amber-900">This Goods Receipt is locked</h2>
                <p className="mt-1 text-sm text-amber-800">
                  Receipt <strong>{existingReceipt?.receipt_number}</strong> has already been processed and its stock has
                  been added to inventory. Per system policy, a processed GR cannot be edited. If you need to undo this,
                  use the reverse action (from the Goods Receipts list) with an audit reason.
                </p>
                <div className="mt-4">
                  <button
                    onClick={() => navigate('/purchase/receipts')}
                    className="rounded-lg bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700"
                  >
                    Back to Goods Receipts
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    )
  }

  return (
    <div className="min-h-screen bg-gray-50">
      <div className="mx-auto max-w-6xl px-4 py-6 sm:px-6">
        {/* ── Header ── */}
        <div className="mb-6 flex items-center gap-3">
          <button
            onClick={() => navigate('/purchase/receipts')}
            className="rounded-lg border border-gray-300 bg-white p-2 hover:bg-gray-50"
            title="Back"
          >
            <ArrowLeft className="h-5 w-5 text-gray-600" />
          </button>
          <div>
            <h1 className="text-2xl font-bold text-gray-900">
              {isEditMode ? `Edit Goods Receipt ${existingReceipt?.receipt_number || ''}` : 'New Goods Receipt'}
            </h1>
            <p className="text-sm text-gray-500">
              Select a Purchase Order to auto-fill items, or enter rows manually. Items with quantity 0 are skipped.
            </p>
          </div>
        </div>

        {/* ── Header fields ── */}
        <div className="rounded-xl border border-gray-200 bg-white p-5">
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
            {/* PO selector — only in create mode */}
            {!isEditMode && (
              <div className="md:col-span-2">
                <label className="block text-sm font-medium text-gray-700">Purchase Order</label>
                <div className="relative mt-1">
                  <select
                    value={selectedPoId}
                    onChange={e => handleSelectPO(e.target.value)}
                    disabled={loadingPOs}
                    className="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:outline-none disabled:bg-gray-100"
                  >
                    <option value="">— Select a Purchase Order (recommended) —</option>
                    {(pendingPOsData?.data || []).map(po => (
                      <option key={po.id} value={po.id}>
                        {po.order_number} · {po.supplier?.name || ''} · {formatCurrency(po.total_amount)} · {po.status}
                      </option>
                    ))}
                  </select>
                  {loadingPOs && (
                    <Loader className="absolute right-3 top-2.5 h-4 w-4 animate-spin text-gray-400" />
                  )}
                </div>
                {selectedPoId && pendingPOsData?.data && (
                  <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-gray-600">
                    {(() => {
                      const po = pendingPOsData.data.find(p => p.id === selectedPoId)
                      if (!po) return null
                      return (
                        <>
                          <span>Order date: {formatIndianDate(new Date(po.order_date))}</span>
                          <span>·</span>
                          <span>
                            Expected: {po.expected_delivery_date ? formatIndianDate(new Date(po.expected_delivery_date)) : '—'}
                          </span>
                          <span>·</span>
                          <span>
                            Received so far: {formatCurrency(po.received_amount || 0)} / {formatCurrency(po.total_amount)}
                          </span>
                          <span>·</span>
                          <span
                            className={`rounded-full px-2 py-0.5 font-medium ${
                              PO_STATUS_COLORS[po.status] || 'bg-gray-100 text-gray-700'
                            }`}
                          >
                            {po.status.toUpperCase()}
                          </span>
                        </>
                      )
                    })()}
                  </div>
                )}
              </div>
            )}

            <div>
              <label className="block text-sm font-medium text-gray-700">Supplier</label>
              <select
                value={supplierId}
                onChange={e => setSupplierId(e.target.value)}
                className={`mt-1 w-full rounded-lg border bg-white px-3 py-2 text-sm focus:border-blue-500 focus:outline-none ${
                  errors.supplier ? 'border-red-400' : 'border-gray-300'
                }`}
              >
                <option value="">— Select supplier —</option>
                {(suppliersData?.data || []).map(s => (
                  <option key={s.id} value={s.id}>
                    {s.name}{s.supplier_code ? ` (${s.supplier_code})` : ''}
                  </option>
                ))}
              </select>
              {errors.supplier && <p className="mt-1 text-xs text-red-600">{errors.supplier}</p>}
            </div>

            <div>
              <label className="block text-sm font-medium text-gray-700">Receipt Date</label>
              <input
                type="date"
                value={receiptDate}
                onChange={e => setReceiptDate(e.target.value)}
                className={`mt-1 w-full rounded-lg border bg-white px-3 py-2 text-sm focus:border-blue-500 focus:outline-none ${
                  errors.date ? 'border-red-400' : 'border-gray-300'
                }`}
              />
              {errors.date && <p className="mt-1 text-xs text-red-600">{errors.date}</p>}
            </div>

            <div className="md:col-span-2">
              <label className="block text-sm font-medium text-gray-700">Notes</label>
              <textarea
                value={notes}
                onChange={e => setNotes(e.target.value)}
                rows={2}
                className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                placeholder="Optional notes (delivery conditions, invoice reference, etc.)"
              />
            </div>
          </div>
        </div>

        {/* ── Items table ── */}
        <div className="mt-4 overflow-hidden rounded-xl border border-gray-200 bg-white">
          <div className="flex items-center justify-between border-b border-gray-200 px-5 py-3">
            <div>
              <h3 className="text-base font-semibold text-gray-900">Receiving Lines</h3>
              <p className="text-xs text-gray-500">
                {rows.length} line{rows.length === 1 ? '' : 's'} · {receivedCount} to receive · {notReceivedCount} declared 0
              </p>
            </div>
            <button
              onClick={handleAddBlankRow}
              className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
              title="Add a blank line (for raw materials or manual entries)"
            >
              <Plus className="h-4 w-4" />
              Add Blank Row
            </button>
          </div>

          {errors.rows && (
            <div className="border-b border-red-200 bg-red-50 px-5 py-2 text-sm text-red-700">{errors.rows}</div>
          )}

          {rows.length === 0 ? (
            <div className="px-5 py-12 text-center">
              <FileSearch className="mx-auto h-10 w-10 text-gray-300" />
              <p className="mt-2 text-sm text-gray-500">
                No lines yet. Select a Purchase Order above to auto-fill receiving rows,
                or click "Add Blank Row" for a manual entry.
              </p>
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="min-w-full divide-y divide-gray-200">
                <thead className="bg-gray-50">
                  <tr>
                    <th className="w-10 px-2 py-3 text-center text-xs font-semibold uppercase text-gray-600">#</th>
                    <th className="px-3 py-3 text-left text-xs font-semibold uppercase text-gray-600">Product / Description</th>
                    <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-600">Qty</th>
                    <th className="px-3 py-3 text-left text-xs font-semibold uppercase text-gray-600">Unit</th>
                    <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-600">Unit Cost</th>
                    <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-600">Line Total</th>
                    <th className="w-10 px-2 py-3"></th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-200">
                  {rows.map((row, idx) => {
                    const lineTotal = (row.quantity_received || 0) * (row.unit_cost || 0)
                    const isBranded = !!row.product_variant_id
                    return (
                      <tr key={idx} className="hover:bg-gray-50">
                        <td className="px-2 py-2 text-center text-xs text-gray-400">{idx + 1}</td>
                        <td className="px-3 py-2">
                          <input
                            type="text"
                            value={row.item_description}
                            onChange={e => handleRowChange(idx, 'item_description', e.target.value)}
                            className="w-full rounded border border-gray-300 px-2 py-1.5 text-sm focus:border-blue-500 focus:outline-none"
                            placeholder="Product name or description"
                          />
                          {row.raw_material_type && (
                            <input
                              type="text"
                              value={row.raw_material_type}
                              onChange={e => handleRowChange(idx, 'raw_material_type', e.target.value)}
                              className="mt-1 w-full rounded border border-gray-300 px-2 py-1 text-xs text-gray-600 focus:border-blue-500 focus:outline-none"
                              placeholder="Raw material type (milk, cream, …)"
                            />
                          )}
                          {!isBranded && !row.raw_material_type && (
                            <div className="mt-1 text-xs text-gray-400">
                              Blank line — product_variant_id not set (raw material / manual).
                            </div>
                          )}
                        </td>
                        <td className="px-3 py-2 text-right">
                          <input
                            type="number"
                            min="0"
                            step={isBranded ? 1 : 0.001}
                            value={row.quantity_received}
                            onChange={e => handleRowChange(idx, 'quantity_received', parseFloat(e.target.value) || 0)}
                            className="w-24 rounded border border-gray-300 px-2 py-1.5 text-right text-sm focus:border-blue-500 focus:outline-none"
                          />
                        </td>
                        <td className="px-3 py-2">
                          <input
                            type="text"
                            value={row.unit}
                            onChange={e => handleRowChange(idx, 'unit', e.target.value)}
                            className="w-20 rounded border border-gray-300 px-2 py-1.5 text-sm focus:border-blue-500 focus:outline-none"
                          />
                        </td>
                        <td className="px-3 py-2 text-right">
                          <input
                            type="number"
                            min="0"
                            step="0.01"
                            value={row.unit_cost}
                            onChange={e => handleRowChange(idx, 'unit_cost', parseFloat(e.target.value) || 0)}
                            className="w-24 rounded border border-gray-300 px-2 py-1.5 text-right text-sm focus:border-blue-500 focus:outline-none"
                          />
                        </td>
                        <td className="px-3 py-2 text-right text-sm font-medium text-gray-900">
                          {formatCurrency(lineTotal)}
                        </td>
                        <td className="px-2 py-2 text-center">
                          <button
                            onClick={() => handleRemoveRow(idx)}
                            className="rounded p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600"
                            title="Remove line"
                          >
                            <Trash2 className="h-4 w-4" />
                          </button>
                        </td>
                      </tr>
                    )
                  })}
                  <tr className="bg-gray-50">
                    <td colSpan={5} className="px-3 py-3 text-right text-sm font-semibold text-gray-900">
                      Total
                    </td>
                    <td className="px-3 py-3 text-right text-sm font-bold text-gray-900">
                      {formatCurrency(totalAmount)}
                    </td>
                    <td></td>
                  </tr>
                </tbody>
              </table>
            </div>
          )}
        </div>

        {/* ── Footer summary + submit ── */}
        <div className="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-center gap-6 text-sm">
            <div>
              <div className="text-xs uppercase tracking-wide text-gray-500">Lines</div>
              <div className="text-lg font-semibold text-gray-900">{rows.length}</div>
            </div>
            <div>
              <div className="text-xs uppercase tracking-wide text-gray-500">To Receive</div>
              <div className="text-lg font-semibold text-green-600">{receivedCount}</div>
            </div>
            <div>
              <div className="text-xs uppercase tracking-wide text-gray-500">Declared 0</div>
              <div className="text-lg font-semibold text-amber-600">{notReceivedCount}</div>
            </div>
            <div>
              <div className="text-xs uppercase tracking-wide text-gray-500">Total Amount</div>
              <div className="text-lg font-bold text-gray-900">{formatCurrency(totalAmount)}</div>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <button
              onClick={() => navigate('/purchase/receipts')}
              className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
            >
              Cancel
            </button>
            <button
              onClick={handleSubmit}
              disabled={submitMutation.isPending}
              className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
            >
              {submitMutation.isPending ? (
                <Loader className="h-4 w-4 animate-spin" />
              ) : (
                <Truck className="h-4 w-4" />
              )}
              Record Receipt &amp; Update Inventory
            </button>
          </div>
        </div>

        <p className="mt-2 text-xs text-gray-500">
          <strong>Note:</strong> A processed Goods Receipt cannot be edited. Once submitted, the record is locked and
          stock movements are finalised in inventory.
        </p>
      </div>
    </div>
  )
}

export default GoodsReceiptFormPage
