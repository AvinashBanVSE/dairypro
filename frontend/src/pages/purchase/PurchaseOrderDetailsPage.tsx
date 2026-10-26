import React, { useState } from 'react'
import { useNavigate, useParams, Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'
import { formatIndianDate } from '@/lib/dateUtils'
import {
  ArrowLeft,
  Printer,
  Send,
  CheckCircle,
  XCircle,
  Package,
  Truck,
  FileText,
  Loader,
  AlertTriangle,
} from 'lucide-react'

// ─────────────────────────────────────────────────────────────────────────────
// Types
// ─────────────────────────────────────────────────────────────────────────────

type POStatus = 'draft' | 'sent' | 'confirmed' | 'partial' | 'received' | 'cancelled'

interface POItem {
  id: string
  product_variant_id?: string | null
  product_variant?: { id: string; name: string; sku?: string; content_quantity?: number; content_unit?: string; packaging_type?: string } | null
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
  supplier: { id: string; name: string; supplier_code?: string; phone?: string } | null
  order_date: string
  expected_delivery_date?: string | null
  status: POStatus
  total_amount: number
  received_amount?: number
  notes?: string | null
  items: POItem[]
  created_by: { id: string; name?: string } | null
  sent_at?: string | null
  confirmed_at?: string | null
  cancelled_at?: string | null
  created_at?: string | null
  updated_at?: string | null
}

interface RelatedGoodsReceipt {
  id: string
  receipt_number: string
  receipt_date: string
  status: 'pending' | 'processed' | 'cancelled' | 'reversed'
  total_amount: number
  processed_at?: string | null
  created_at?: string | null
}

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

const STATUS_META: Record<POStatus, { label: string; badge: string; icon: React.ReactNode }> = {
  draft: {
    label: 'DRAFT',
    badge: 'bg-gray-100 text-gray-700 ring-gray-200',
    icon: <FileText className="h-3.5 w-3.5" />,
  },
  sent: {
    label: 'SENT TO SUPPLIER',
    badge: 'bg-blue-100 text-blue-700 ring-blue-200',
    icon: <Send className="h-3.5 w-3.5" />,
  },
  confirmed: {
    label: 'CONFIRMED',
    badge: 'bg-indigo-100 text-indigo-700 ring-indigo-200',
    icon: <CheckCircle className="h-3.5 w-3.5" />,
  },
  partial: {
    label: 'PARTIALLY RECEIVED',
    badge: 'bg-amber-100 text-amber-700 ring-amber-200',
    icon: <Package className="h-3.5 w-3.5" />,
  },
  received: {
    label: 'RECEIVED',
    badge: 'bg-green-100 text-green-700 ring-green-200',
    icon: <Truck className="h-3.5 w-3.5" />,
  },
  cancelled: {
    label: 'CANCELLED',
    badge: 'bg-red-100 text-red-700 ring-red-200',
    icon: <XCircle className="h-3.5 w-3.5" />,
  },
}

/**
 * Compose a human-readable product label for a PO item. Uses whichever
 * description the API exposed — product_variant_name (new), item_description
 * (fallback), raw_material_type (for raw-material lines), or a composed
 * "name — qty unit" string as a last resort.
 */
function describeItem(item: POItem): string {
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

const PurchaseOrderDetailsPage: React.FC = () => {
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const queryClient = useQueryClient()

  // Local state for the optional cancellation reason.
  const [showCancelModal, setShowCancelModal] = useState(false)
  const [cancelReason, setCancelReason] = useState('')

  // ─────────── Fetch ───────────
  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['purchase-orders', id, 'detail'],
    queryFn: async () => {
      const response = await apiService.get<PurchaseOrder>(`/purchase-orders/${id}`)
      return response
    },
    enabled: !!id,
    retry: false,
  })

  // Related goods receipts (only useful for received/partial POs).
  const isReceivable = data?.data.status === 'partial' || data?.data.status === 'received'
  const { data: receiptsData } = useQuery({
    queryKey: ['goods-receipts', 'for-po', id],
    queryFn: async () => {
      // Filter the receipts list by PO. No dedicated endpoint yet; the backend
      // list endpoint does not expose a PO filter, so we fetch the branch's
      // receipts and filter client-side. Bounded by per_page.
      const response = await apiService.get<any>('/goods-receipts', { per_page: 100 })
      const all = (response.data as any)?.data ?? []
      const matched = (all as any[]).filter(r => r.purchase_order?.id === id)
      return { data: matched, success: true, message: '', error: null } as ApiResponse<RelatedGoodsReceipt[]>
    },
    enabled: isReceivable,
    retry: false,
  })

  // ─────────── Action mutations ───────────
  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['purchase-orders'] })
    queryClient.invalidateQueries({ queryKey: ['goods-receipts'] })
    queryClient.invalidateQueries({ queryKey: ['purchase-orders', id, 'detail'] })
  }

  const sendMutation = useMutation({
    mutationFn: () => apiService.post(`/purchase-orders/${id}/send`),
    onSuccess: () => { invalidate() },
  })

  const confirmMutation = useMutation({
    mutationFn: () => apiService.post(`/purchase-orders/${id}/confirm`),
    onSuccess: () => { invalidate() },
  })

  const cancelMutation = useMutation({
    mutationFn: () => apiService.post(`/purchase-orders/${id}/cancel`, { reason: cancelReason || null }),
    onSuccess: () => {
      invalidate()
      setShowCancelModal(false)
      setCancelReason('')
    },
  })

  // ─────────── Derived ───────────
  const order = data?.data
  const items = order?.items ?? []
  const totalReceived = items.reduce((sum, i) => sum + (i.quantity_received || 0), 0)
  const totalOrdered = items.reduce((sum, i) => sum + (i.quantity_ordered || 0), 0)

  // ─────────── Loading / error states ───────────
  if (isLoading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-gray-50">
        <Loader className="h-10 w-10 animate-spin text-blue-600" />
      </div>
    )
  }

  if (isError || !order) {
    return (
      <div className="min-h-screen bg-gray-50">
        <div className="mx-auto max-w-4xl p-8">
          <div className="rounded-lg border border-red-200 bg-red-50 p-6 text-center">
            <AlertTriangle className="mx-auto mb-2 h-10 w-10 text-red-500" />
            <h2 className="text-lg font-semibold text-red-700">Purchase Order Not Found</h2>
            <p className="mt-1 text-sm text-red-600">
              {(error as any)?.message || 'Could not load this order. It may have been deleted.'}
            </p>
            <div className="mt-4 flex justify-center gap-2">
              <button onClick={() => navigate('/purchase/orders')} className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                Back to Orders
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

  const statusMeta = STATUS_META[order.status] || STATUS_META.draft
  const isEditable = order.status === 'draft'

  return (
    <div className="min-h-screen bg-gray-50">
      <div className="mx-auto max-w-6xl px-4 py-6 sm:px-6">
        {/* ── Header ── */}
        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-start gap-3">
            <button
              onClick={() => navigate('/purchase/orders')}
              className="rounded-lg border border-gray-300 bg-white p-2 hover:bg-gray-50"
              title="Back to Orders"
            >
              <ArrowLeft className="h-5 w-5 text-gray-600" />
            </button>
            <div>
              <div className="flex items-center gap-3">
                <h1 className="text-2xl font-bold text-gray-900">{order.order_number}</h1>
                <span className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1 ${statusMeta.badge}`}>
                  {statusMeta.icon}
                  {statusMeta.label}
                </span>
              </div>
              <p className="mt-0.5 text-sm text-gray-500">
                {order.supplier?.name || 'Unknown supplier'} · Order date {formatDate(order.order_date)}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <button
              onClick={() => window.open(`/api/v1/purchase-orders/${id}/pdf`, '_blank')}
              className="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
              title="Print / Download PDF"
            >
              <Printer className="h-4 w-4" />
              PDF
            </button>
            {isEditable && (
              <Link
                to={`/purchase/orders/${id}/edit`}
                className="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-medium text-white hover:bg-blue-700"
              >
                Edit Order
              </Link>
            )}
            {order.status === 'draft' && (
              <button
                onClick={() => sendMutation.mutate()}
                disabled={sendMutation.isPending}
                className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
              >
                {sendMutation.isPending ? <Loader className="h-4 w-4 animate-spin" /> : <Send className="h-4 w-4" />}
                Send to Supplier
              </button>
            )}
            {order.status === 'sent' && (
              <button
                onClick={() => confirmMutation.mutate()}
                disabled={confirmMutation.isPending}
                className="inline-flex items-center gap-2 rounded-lg bg-green-600 px-3 py-2 text-sm font-medium text-white hover:bg-green-700 disabled:opacity-50"
              >
                {confirmMutation.isPending ? <Loader className="h-4 w-4 animate-spin" /> : <CheckCircle className="h-4 w-4" />}
                Confirm Order
              </button>
            )}
            {(order.status === 'draft' || order.status === 'sent' || order.status === 'confirmed') && (
              <button
                onClick={() => setShowCancelModal(true)}
                className="inline-flex items-center gap-2 rounded-lg border border-red-300 bg-white px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
              >
                <XCircle className="h-4 w-4" />
                Cancel
              </button>
            )}
          </div>
        </div>

        {/* ── Summary cards ── */}
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <SummaryCard label="Order Total" value={formatCurrency(order.total_amount)} />
          <SummaryCard
            label="Received Amount"
            value={formatCurrency(order.received_amount || 0)}
            accent={order.received_amount && order.total_amount ? 'text-green-600' : undefined}
          />
          <SummaryCard
            label="Ordered (units)"
            value={totalOrdered.toLocaleString('en-IN')}
          />
          <SummaryCard
            label="Received (units)"
            value={`${totalReceived.toLocaleString('en-IN')}`}
            accent={totalReceived > 0 ? 'text-green-600' : undefined}
          />
        </div>

        {/* ── Meta grid ── */}
        <div className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
          <div className="rounded-xl border border-gray-200 bg-white p-5">
            <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Order Details</h3>
            <dl className="grid grid-cols-2 gap-y-2 gap-x-4 text-sm">
              <dt className="text-gray-500">Supplier</dt>
              <dd className="font-medium text-gray-900">{order.supplier?.name || '—'}</dd>
              <dt className="text-gray-500">Supplier Code</dt>
              <dd className="font-medium text-gray-900">{order.supplier?.supplier_code || '—'}</dd>
              <dt className="text-gray-500">Order Date</dt>
              <dd className="font-medium text-gray-900">{formatDate(order.order_date)}</dd>
              <dt className="text-gray-500">Expected Delivery</dt>
              <dd className="font-medium text-gray-900">{formatDate(order.expected_delivery_date)}</dd>
              <dt className="text-gray-500">Status</dt>
              <dd>
                <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ${statusMeta.badge}`}>
                  {statusMeta.label}
                </span>
              </dd>
              <dt className="text-gray-500">Created By</dt>
              <dd className="font-medium text-gray-900">{order.created_by?.name || order.created_by?.id || '—'}</dd>
            </dl>
          </div>

          <div className="rounded-xl border border-gray-200 bg-white p-5">
            <h3 className="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Timeline</h3>
            <dl className="space-y-2 text-sm">
              <TimelineRow label="Created" time={formatDateTime(order.created_at)} />
              <TimelineRow label="Sent to Supplier" time={formatDateTime(order.sent_at)} />
              <TimelineRow label="Confirmed" time={formatDateTime(order.confirmed_at)} />
              <TimelineRow label="Cancelled" time={formatDateTime(order.cancelled_at)} />
              <TimelineRow label="Last Updated" time={formatDateTime(order.updated_at)} />
            </dl>
            {order.notes && (
              <div className="mt-4 rounded-lg bg-gray-50 p-3 text-sm">
                <span className="font-medium text-gray-700">Notes: </span>
                <span className="text-gray-600 whitespace-pre-wrap">{order.notes}</span>
              </div>
            )}
          </div>
        </div>

        {/* ── Items table ── */}
        <div className="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white">
          <div className="border-b border-gray-200 px-5 py-3">
            <h3 className="text-base font-semibold text-gray-900">
              Order Items
              <span className="ml-2 text-sm font-normal text-gray-500">
                ({items.length} line{items.length === 1 ? '' : 's'})
              </span>
            </h3>
          </div>
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-gray-200">
              <thead className="bg-gray-50">
                <tr>
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Product</th>
                  <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Ordered</th>
                  <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Received</th>
                  <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Unit Cost</th>
                  <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Line Total</th>
                  <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-200 bg-white">
                {items.length === 0 && (
                  <tr>
                    <td colSpan={6} className="px-4 py-8 text-center text-sm text-gray-500">
                      No items on this order.
                    </td>
                  </tr>
                )}
                {items.map(item => {
                  const received = item.quantity_received || 0
                  const ordered = item.quantity_ordered || 0
                  const progress = ordered > 0 ? Math.min(100, (received / ordered) * 100) : 0
                  const fullyReceived = received >= ordered && ordered > 0
                  return (
                    <tr key={item.id} className="hover:bg-gray-50">
                      <td className="px-4 py-3">
                        <div className="text-sm font-medium text-gray-900">{describeItem(item)}</div>
                        <div className="text-xs text-gray-500">
                          {item.product_variant_sku || item.raw_material_type || item.unit || ''}
                        </div>
                      </td>
                      <td className="px-4 py-3 text-right text-sm text-gray-700">
                        {ordered.toLocaleString('en-IN')}
                        {item.unit ? <span className="ml-1 text-xs text-gray-400">{item.unit}</span> : null}
                      </td>
                      <td className="px-4 py-3 text-right text-sm text-gray-700">
                        {received.toLocaleString('en-IN')}
                      </td>
                      <td className="px-4 py-3 text-right text-sm text-gray-700">{formatCurrency(item.unit_cost)}</td>
                      <td className="px-4 py-3 text-right text-sm font-medium text-gray-900">{formatCurrency(item.total_cost)}</td>
                      <td className="px-4 py-3">
                        {ordered === 0 ? (
                          <span className="text-xs text-gray-400">—</span>
                        ) : fullyReceived ? (
                          <span className="inline-flex items-center rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">
                            Received
                          </span>
                        ) : received > 0 ? (
                          <span className="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">
                            {progress.toFixed(0)}%
                          </span>
                        ) : (
                          <span className="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">
                            Pending
                          </span>
                        )}
                      </td>
                    </tr>
                  )
                })}
                {items.length > 0 && (
                  <tr className="bg-gray-50">
                    <td className="px-4 py-3 text-right text-sm font-semibold text-gray-900">Totals</td>
                    <td className="px-4 py-3 text-right text-sm font-semibold text-gray-900">{totalOrdered.toLocaleString('en-IN')}</td>
                    <td className="px-4 py-3 text-right text-sm font-semibold text-gray-900">{totalReceived.toLocaleString('en-IN')}</td>
                    <td className="px-4 py-3"></td>
                    <td className="px-4 py-3 text-right text-sm font-bold text-gray-900">{formatCurrency(order.total_amount)}</td>
                    <td className="px-4 py-3"></td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>

        {/* ── Related Goods Receipts ── */}
        {(order.status === 'partial' || order.status === 'received') && receiptsData && (
          <div className="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white">
            <div className="border-b border-gray-200 px-5 py-3">
              <h3 className="text-base font-semibold text-gray-900">Goods Receipts Against This Order</h3>
            </div>
            {receiptsData.data.length === 0 ? (
              <div className="px-5 py-6 text-center text-sm text-gray-500">No goods receipts yet.</div>
            ) : (
              <table className="min-w-full divide-y divide-gray-200">
                <thead className="bg-gray-50">
                  <tr>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Receipt #</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Receipt Date</th>
                    <th className="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Amount</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Status</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Processed At</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-200">
                  {receiptsData.data.map(r => (
                    <tr key={r.id}>
                      <td className="px-4 py-3 text-sm font-medium text-gray-900">{r.receipt_number}</td>
                      <td className="px-4 py-3 text-sm text-gray-700">{formatDate(r.receipt_date)}</td>
                      <td className="px-4 py-3 text-right text-sm text-gray-900">{formatCurrency(r.total_amount)}</td>
                      <td className="px-4 py-3 text-sm capitalize text-gray-700">{r.status}</td>
                      <td className="px-4 py-3 text-sm text-gray-500">{formatDateTime(r.processed_at)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        )}

        {/* ── Edit guardrail ── */}
        {!isEditable && (
          <div className="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            <strong>Locked:</strong> this purchase order has been {order.status === 'draft' ? 'created as draft' : 'submitted'} and cannot be edited.
            {order.status === 'partial' || order.status === 'received' ? ' Receiving is handled via the Goods Receipt form.' : null}
          </div>
        )}
      </div>

      {/* ── Cancel modal ── */}
      {showCancelModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
          <div className="w-full max-w-md rounded-xl bg-white p-6 shadow-2xl">
            <h3 className="text-lg font-semibold text-gray-900">Cancel Purchase Order?</h3>
            <p className="mt-1 text-sm text-gray-600">
              This action cannot be undone. The order <strong>{order.order_number}</strong> will be marked as cancelled.
            </p>
            <label className="mt-4 block text-sm font-medium text-gray-700">Reason (optional)</label>
            <textarea
              value={cancelReason}
              onChange={e => setCancelReason(e.target.value)}
              rows={3}
              className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
              placeholder="Reason for cancellation…"
            />
            <div className="mt-4 flex justify-end gap-2">
              <button
                onClick={() => { setShowCancelModal(false); setCancelReason('') }}
                className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50"
              >
                Keep Order
              </button>
              <button
                onClick={() => cancelMutation.mutate()}
                disabled={cancelMutation.isPending}
                className="inline-flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50"
              >
                {cancelMutation.isPending ? <Loader className="h-4 w-4 animate-spin" /> : <XCircle className="h-4 w-4" />}
                Cancel Order
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}

// ─────────────────────────────────────────────────────────────────────────────
// Small components
// ─────────────────────────────────────────────────────────────────────────────

const SummaryCard: React.FC<{ label: string; value: string; accent?: string }> = ({ label, value, accent }) => (
  <div className="rounded-xl border border-gray-200 bg-white p-4">
    <div className="text-xs font-medium uppercase tracking-wide text-gray-500">{label}</div>
    <div className={`mt-1 text-xl font-bold ${accent || 'text-gray-900'}`}>{value}</div>
  </div>
)

const TimelineRow: React.FC<{ label: string; time: string }> = ({ label, time }) => (
  <div className="flex items-center justify-between">
    <dt className="text-gray-500">{label}</dt>
    <dd className={time === '—' ? 'text-gray-400' : 'font-medium text-gray-900'}>{time}</dd>
  </div>
)

// ─────────────────────────────────────────────────────────────────────────────
// Shared type
// ─────────────────────────────────────────────────────────────────────────────

interface ApiResponse<T> {
  data: T
  success: boolean
  message?: string
  error?: any
}

export default PurchaseOrderDetailsPage
