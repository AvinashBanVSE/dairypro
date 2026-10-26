import React, { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'
import { formatIndianDate } from '@/lib/dateUtils'
import {
  ArrowLeft,
  Loader,
  AlertTriangle,
  XCircle,
  RotateCcw,
  Printer,
} from 'lucide-react'

// ─────────────────────────────────────────────────────────────────────────────
// Types
// ─────────────────────────────────────────────────────────────────────────────

type GRStatus = 'pending' | 'processed' | 'cancelled' | 'reversed'

interface GRItem {
  id: string
  product_variant_id?: string | null
  product_variant?: {
    id: string
    name: string
    sku?: string
    content_quantity?: number
    content_unit?: string
    packaging_type?: string
  } | null
  raw_material_type?: string | null
  item_description?: string | null
  quantity_received: number
  unit: string
  unit_cost: number
  total_cost: number
  quality_notes?: string | null
  notes?: string | null
}

interface GoodsReceipt {
  id: string
  receipt_number: string
  purchase_order_id?: string | null
  purchase_order?: {
    id: string
    order_number: string
    status: string
  } | null
  supplier_id: string
  supplier: { id: string; name: string; supplier_code?: string } | null
  receipt_date: string
  status: GRStatus
  total_amount: number
  notes?: string | null
  items: GRItem[]
  received_by?: { id: string; name?: string } | null
  processed_at?: string | null
  created_at?: string | null
  updated_at?: string | null
}

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

const STATUS_META: Record<GRStatus, { label: string; badge: string }> = {
  pending: { label: 'PENDING', badge: 'bg-amber-100 text-amber-700 ring-amber-200' },
  processed: { label: 'PROCESSED', badge: 'bg-green-100 text-green-700 ring-green-200' },
  cancelled: { label: 'CANCELLED', badge: 'bg-red-100 text-red-700 ring-red-200' },
  reversed: { label: 'REVERSED', badge: 'bg-purple-100 text-purple-700 ring-purple-200' },
}

function describeItem(item: GRItem): string {
  if (item.product_variant?.name) return item.product_variant.name
  if (item.item_description) return item.item_description
  if (item.raw_material_type) return item.raw_material_type
  return 'Unnamed item'
}

function formatCurrency(amount: number): string {
  return '₹' + (amount ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

function formatDate(date: string | null | undefined): string {
  if (!date) return '—'
  try {
    return formatIndianDate(new Date(date))
  } catch {
    return date
  }
}

function formatDateTime(date: string | null | undefined): string {
  if (!date) return '—'
  try {
    const d = new Date(date)
    return d.toLocaleString('en-IN', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
    })
  } catch {
    return date
  }
}

// ─────────────────────────────────────────────────────────────────────────────
// Component
// ─────────────────────────────────────────────────────────────────────────────

const GoodsReceiptDetailsPage: React.FC = () => {
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const queryClient = useQueryClient()

  const [showCancelModal, setShowCancelModal] = useState(false)
  const [showReverseModal, setShowReverseModal] = useState(false)
  const [reason, setReason] = useState('')

  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['goods-receipts', id, 'detail'],
    queryFn: async () => {
      const response = await apiService.get<GoodsReceipt>(`/goods-receipts/${id}`)
      return response
    },
    enabled: !!id,
    retry: false,
  })

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['goods-receipts'] })
    queryClient.invalidateQueries({ queryKey: ['purchase-orders'] })
    queryClient.invalidateQueries({ queryKey: ['pending-purchase-orders'] })
  }

  const cancelMutation = useMutation({
    mutationFn: () => apiService.post(`/goods-receipts/${id}/cancel`, { reason: reason || null }),
    onSuccess: () => {
      invalidate()
      setShowCancelModal(false)
      setReason('')
    },
  })

  const reverseMutation = useMutation({
    mutationFn: () => apiService.post(`/goods-receipts/${id}/reverse`, { reason: reason || null }),
    onSuccess: () => {
      invalidate()
      setShowReverseModal(false)
      setReason('')
    },
  })

  const processMutation = useMutation({
    mutationFn: () => apiService.post(`/goods-receipts/${id}/process`),
    onSuccess: () => { invalidate() },
  })

  if (isLoading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-gray-50">
        <Loader className="h-10 w-10 animate-spin text-blue-600" />
      </div>
    )
  }

  if (isError || !data?.data) {
    return (
      <div className="min-h-screen bg-gray-50">
        <div className="mx-auto max-w-4xl p-8">
          <div className="rounded-lg border border-red-200 bg-red-50 p-6 text-center">
            <AlertTriangle className="mx-auto mb-2 h-10 w-10 text-red-500" />
            <h2 className="text-lg font-semibold text-red-700">Goods Receipt Not Found</h2>
            <p className="mt-1 text-sm text-red-600">
              {(error as any)?.message || 'Could not load this receipt.'}
            </p>
            <div className="mt-4 flex justify-center gap-2">
              <button onClick={() => navigate('/purchase/receipts')} className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                Back to Receipts
              </button>
              <button onClick={() => refetch()} className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50">
                Retry
              </button>
            </div>
          </div>
        </div>
      </div>
    )
  }

  const gr = data.data
  const grPurchaseOrder: { id: string; order_number: string } | null = gr.purchase_order ?? null
  const statusMeta = STATUS_META[gr.status] || STATUS_META.pending

  return (
    <div className="min-h-screen bg-gray-50">
      <div className="mx-auto max-w-6xl px-4 py-6 sm:px-6">
        {/* ── Header ── */}
        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-start gap-3">
            <button
              onClick={() => navigate('/purchase/receipts')}
              className="rounded-lg border border-gray-300 bg-white p-2 hover:bg-gray-50"
              title="Back"
            >
              <ArrowLeft className="h-5 w-5 text-gray-600" />
            </button>
            <div>
              <div className="flex items-center gap-3">
                <h1 className="text-2xl font-bold text-gray-900">{gr.receipt_number}</h1>
                <span className={`inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold ring-1 ${statusMeta.badge}`}>
                  {statusMeta.label}
                </span>
              </div>
              <p className="mt-0.5 text-sm text-gray-500">
                {gr.supplier?.name || 'Unknown supplier'} · Receipt date {formatDate(gr.receipt_date)}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <button
              onClick={() => window.open(`/api/v1/goods-receipts/${id}/pdf`, '_blank')}
              className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
              title="Print / Download PDF"
            >
              <Printer className="h-4 w-4" />
              PDF
            </button>
            {gr.status === 'pending' && (
              <button
                onClick={() => processMutation.mutate()}
                disabled={processMutation.isPending}
                className="inline-flex items-center gap-2 rounded-lg bg-green-600 px-3 py-2 text-sm font-medium text-white hover:bg-green-700 disabled:opacity-50"
              >
                {processMutation.isPending ? <Loader className="h-4 w-4 animate-spin" /> : null}
                Process Now
              </button>
            )}
            {gr.status === 'pending' && (
              <button
                onClick={() => navigate(`/purchase/receipts/${id}/edit`)}
                className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-medium text-white hover:bg-blue-700"
              >
                Edit
              </button>
            )}
            {gr.status === 'pending' && (
              <button
                onClick={() => { setShowCancelModal(true); setReason('') }}
                className="inline-flex items-center gap-2 rounded-lg border border-red-300 bg-white px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
              >
                <XCircle className="h-4 w-4" />
                Cancel
              </button>
            )}
            {gr.status === 'processed' && (
              <button
                onClick={() => { setShowReverseModal(true); setReason('') }}
                className="inline-flex items-center gap-2 rounded-lg border border-purple-300 bg-white px-3 py-2 text-sm font-medium text-purple-700 hover:bg-purple-50"
              >
                <RotateCcw className="h-4 w-4" />
                Reverse
              </button>
            )}
          </div>
        </div>

        {/* ── Summary cards ── */}
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <div className="rounded-xl border border-gray-200 bg-white p-4">
            <div className="text-xs font-medium uppercase tracking-wide text-gray-500">Total Amount</div>
            <div className="mt-1 text-xl font-bold text-gray-900">{formatCurrency(gr.total_amount)}</div>
          </div>
          <div className="rounded-xl border border-gray-200 bg-white p-4">
            <div className="text-xs font-medium uppercase tracking-wide text-gray-500">Lines</div>
            <div className="mt-1 text-xl font-bold text-gray-900">{gr.items.length}</div>
          </div>
          <div className="rounded-xl border border-gray-200 bg-white p-4">
            <div className="text-xs font-medium uppercase tracking-wide text-gray-500">Received By</div>
            <div className="mt-1 text-lg font-medium text-gray-900">
              {gr.received_by?.name || gr.received_by?.id || '—'}
            </div>
          </div>
          <div className="rounded-xl border border-gray-200 bg-white p-4">
            <div className="text-xs font-medium uppercase tracking-wide text-gray-500">Processed At</div>
            <div className="mt-1 text-sm font-medium text-gray-900">
              {formatDateTime(gr.processed_at)}
            </div>
          </div>
        </div>

        {/* ── Meta grid ── */}
        <div className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
          <div className="rounded-xl border border-gray-200 bg-white p-5">
            <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Receipt Details</h3>
            <dl className="grid grid-cols-2 gap-y-2 gap-x-4 text-sm">
              <dt className="text-gray-500">Supplier</dt>
              <dd className="font-medium text-gray-900">{gr.supplier?.name || '—'}</dd>
              <dt className="text-gray-500">Supplier Code</dt>
              <dd className="font-medium text-gray-900">{gr.supplier?.supplier_code || '—'}</dd>
              <dt className="text-gray-500">Receipt Date</dt>
              <dd className="font-medium text-gray-900">{formatDate(gr.receipt_date)}</dd>
              <dt className="text-gray-500">Purchase Order</dt>
              <dd className="font-medium">
                {grPurchaseOrder ? (
                  <button
                    onClick={() => navigate(`/purchase/orders/${grPurchaseOrder.id}`)}
                    className="text-blue-600 hover:underline"
                  >
                    {grPurchaseOrder.order_number}
                  </button>
                ) : (
                  <span className="text-gray-900">—</span>
                )}
              </dd>
              <dt className="text-gray-500">Status</dt>
              <dd>
                <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ${statusMeta.badge}`}>
                  {statusMeta.label}
                </span>
              </dd>
            </dl>
          </div>

          <div className="rounded-xl border border-gray-200 bg-white p-5">
            <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Timeline</h3>
            <dl className="space-y-2 text-sm">
              <div className="flex justify-between">
                <dt className="text-gray-500">Created</dt>
                <dd className="font-medium text-gray-900">{formatDateTime(gr.created_at)}</dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-gray-500">Processed</dt>
                <dd className="font-medium text-gray-900">{formatDateTime(gr.processed_at)}</dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-gray-500">Last Updated</dt>
                <dd className="font-medium text-gray-900">{formatDateTime(gr.updated_at)}</dd>
              </div>
            </dl>
            {gr.notes && (
              <div className="mt-4 rounded-lg bg-gray-50 p-3 text-sm">
                <span className="font-medium text-gray-700">Notes: </span>
                <span className="text-gray-600 whitespace-pre-wrap">{gr.notes}</span>
              </div>
            )}
          </div>
        </div>

        {/* ── Items table ── */}
        <div className="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white">
          <div className="border-b border-gray-200 px-5 py-3">
            <h3 className="text-base font-semibold text-gray-900">
              Received Items
              <span className="ml-2 text-sm font-normal text-gray-500">
                ({gr.items.length} line{gr.items.length === 1 ? '' : 's'})
              </span>
            </h3>
          </div>
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-gray-200">
              <thead className="bg-gray-50">
                <tr>
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Product</th>
                  <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Qty</th>
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Unit</th>
                  <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Unit Cost</th>
                  <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Line Total</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-200 bg-white">
                {gr.items.length === 0 && (
                  <tr>
                    <td colSpan={5} className="px-4 py-8 text-center text-sm text-gray-500">
                      No items on this receipt.
                    </td>
                  </tr>
                )}
                {gr.items.map(item => (
                  <tr key={item.id} className="hover:bg-gray-50">
                    <td className="px-4 py-3">
                      <div className="text-sm font-medium text-gray-900">{describeItem(item)}</div>
                      {item.product_variant?.sku && (
                        <div className="text-xs text-gray-500">SKU: {item.product_variant.sku}</div>
                      )}
                      {item.quality_notes && (
                        <div className="mt-1 text-xs text-amber-600">QC: {item.quality_notes}</div>
                      )}
                    </td>
                    <td className="px-4 py-3 text-right text-sm text-gray-700">
                      {item.quantity_received.toLocaleString('en-IN')}
                    </td>
                    <td className="px-4 py-3 text-sm text-gray-700">{item.unit}</td>
                    <td className="px-4 py-3 text-right text-sm text-gray-700">{formatCurrency(item.unit_cost)}</td>
                    <td className="px-4 py-3 text-right text-sm font-medium text-gray-900">{formatCurrency(item.total_cost)}</td>
                  </tr>
                ))}
                {gr.items.length > 0 && (
                  <tr className="bg-gray-50">
                    <td colSpan={4} className="px-4 py-3 text-right text-sm font-semibold text-gray-900">Total</td>
                    <td className="px-4 py-3 text-right text-sm font-bold text-gray-900">{formatCurrency(gr.total_amount)}</td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>

        {/* ── Lock notice ── */}
        {gr.status === 'processed' && (
          <div className="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            <strong>Locked:</strong> this Goods Receipt has been processed and cannot be edited. Stock movements
            have been finalised. To undo, use the Reverse action with an audit reason.
          </div>
        )}
      </div>

      {/* ── Cancel modal ── */}
      {showCancelModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-2xl">
            <h3 className="text-lg font-semibold text-gray-900">Cancel Goods Receipt?</h3>
            <p className="mt-1 text-sm text-gray-600">
              Receipt <strong>{gr.receipt_number}</strong> will be marked as cancelled.
            </p>
            <label className="mt-4 block text-sm font-medium text-gray-700">Reason (optional)</label>
            <textarea
              value={reason}
              onChange={e => setReason(e.target.value)}
              rows={3}
              className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
              placeholder="Reason for cancellation…"
            />
            <div className="mt-4 flex justify-end gap-2">
              <button
                onClick={() => { setShowCancelModal(false); setReason('') }}
                className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50"
              >
                Keep
              </button>
              <button
                onClick={() => cancelMutation.mutate()}
                disabled={cancelMutation.isPending}
                className="inline-flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50"
              >
                {cancelMutation.isPending ? <Loader className="h-4 w-4 animate-spin" /> : <XCircle className="h-4 w-4" />}
                Cancel Receipt
              </button>
            </div>
          </div>
        </div>
      )}

      {/* ── Reverse modal ── */}
      {showReverseModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-2xl">
            <h3 className="text-lg font-semibold text-gray-900">Reverse Goods Receipt?</h3>
            <p className="mt-1 text-sm text-gray-600">
              Reversing <strong>{gr.receipt_number}</strong> will deduct stock from inventory and record a supplier
              credit note. This action is audit-logged.
            </p>
            <label className="mt-4 block text-sm font-medium text-gray-700">
              Reason <span className="text-red-500">*</span>
            </label>
            <textarea
              value={reason}
              onChange={e => setReason(e.target.value)}
              rows={3}
              className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
              placeholder="Reason for reversal (required for audit)…"
            />
            <div className="mt-4 flex justify-end gap-2">
              <button
                onClick={() => { setShowReverseModal(false); setReason('') }}
                className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50"
              >
                Keep
              </button>
              <button
                onClick={() => reverseMutation.mutate()}
                disabled={reverseMutation.isPending || !reason.trim()}
                className="inline-flex items-center gap-2 rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700 disabled:opacity-50"
              >
                {reverseMutation.isPending ? <Loader className="h-4 w-4 animate-spin" /> : <RotateCcw className="h-4 w-4" />}
                Reverse
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}

export default GoodsReceiptDetailsPage
