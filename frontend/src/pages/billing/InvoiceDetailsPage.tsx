import { useParams, Link } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { 
  ArrowLeft, 
  FileText, 
  Download, 
  CheckCircle, 
  AlertTriangle,
  IndianRupee,
  Calendar,
  Users,
  Package,
  RefreshCw,
  Plus,
  FileDown
} from 'lucide-react'
import apiService from '@/services/api'
import { formatCurrency } from '@/utils'
import { Invoice, InvoiceItem } from '@/types'
import toast from 'react-hot-toast'
import { formatIndianDate } from '@/lib/dateUtils'


export default function InvoiceDetailsPage() {
  const { id } = useParams<{ id: string }>()
  const queryClient = useQueryClient()

  // Fetch invoice details
  const { data: invoiceData, isLoading } = useQuery({
    queryKey: ['invoice', id],
    queryFn: () => apiService.getInvoice(id!),
    enabled: !!id,
  })

  // Issue invoice mutation
  const issueInvoiceMutation = useMutation({
    mutationFn: () => apiService.issueInvoice(id!),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['invoice', id] })
    },
  })

  const recordPaymentMutation = useMutation({
    mutationFn: (amount: number) =>
      apiService.createPayment({
        customer_id: (invoice as Invoice)!.customer_id,
        amount,
        payment_method: 'cash',
        payment_date: new Date().toISOString().split('T')[0],
        invoice_id: id!,
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['invoice', id] })
    },
  })

  const invoice = invoiceData?.data as Invoice

  // PDF download function
  const handleDownloadPDF = async () => {
    try {
      const response = await apiService.getInvoicePDF(id!)
      const blob = new Blob([response.data], { type: 'application/pdf' })
      const url = window.URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `invoice-${invoice?.invoice_number || id}.pdf`
      link.click()
      window.URL.revokeObjectURL(url)
      toast.success('Invoice PDF downloaded successfully')
    } catch (error: any) {
      toast.error('Failed to download PDF: ' + (error.response?.data?.message || error.message))
    }
  }

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <RefreshCw className="h-6 w-6 animate-spin text-gray-400" />
      </div>
    )
  }

  if (!invoice) {
    return (
      <div className="text-center py-12">
        <FileText className="h-12 w-12 text-gray-400 mx-auto mb-4" />
        <h3 className="text-lg font-medium text-gray-900 mb-2">Invoice not found</h3>
        <p className="text-gray-600 mb-4">The invoice you're looking for doesn't exist</p>
        <Link
          to="/billing/invoices"
          className="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700"
        >
          <ArrowLeft className="h-4 w-4" />
          Back to Invoices
        </Link>
      </div>
    )
  }

  const getStatusBadge = (status: string) => {
    const statusConfig = {
      draft: { color: 'bg-gray-100 text-gray-800', icon: FileText },
      pending: { color: 'bg-blue-100 text-blue-800', icon: FileText },
      paid: { color: 'bg-green-100 text-green-800', icon: CheckCircle },
      partially_paid: { color: 'bg-yellow-100 text-yellow-800', icon: AlertTriangle },
      overdue: { color: 'bg-red-100 text-red-800', icon: AlertTriangle },
      cancelled: { color: 'bg-gray-200 text-gray-700', icon: AlertTriangle },
    }

    const config = statusConfig[status as keyof typeof statusConfig] || statusConfig.draft
    const Icon = config.icon

    return (
      <span className={`inline-flex items-center gap-1 px-3 py-1 rounded-full text-sm font-medium ${config.color}`}>
        <Icon className="h-4 w-4" />
        {status.charAt(0).toUpperCase() + status.slice(1)}
      </span>
    )
  }

  const handleIssueInvoice = () => {
    if (confirm('Are you sure you want to issue this invoice?')) {
      issueInvoiceMutation.mutate()
    }
  }

  const handleRecordPayment = () => {
    const amount = prompt('Enter payment amount:', invoice.balance.toString())
    if (amount && !isNaN(Number(amount)) && Number(amount) > 0) {
      recordPaymentMutation.mutate(Number(amount))
    }
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div className="flex items-center gap-4">
          <Link
            to="/billing/invoices"
            className="p-2 text-gray-400 hover:text-gray-600 transition-colors"
          >
            <ArrowLeft className="h-5 w-5" />
          </Link>
          <div>
            <h1 className="text-2xl font-bold text-gray-900">{invoice.invoice_number}</h1>
            <p className="text-gray-600">Invoice Details</p>
          </div>
        </div>
        <div className="flex items-center gap-3">
          {getStatusBadge(invoice.status)}
          <button
            onClick={handleDownloadPDF}
            className="flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
          >
            <FileDown className="h-4 w-4" />
            Download PDF
          </button>
          {invoice.status === 'draft' && (
            <button
              onClick={handleIssueInvoice}
              disabled={issueInvoiceMutation.isPending}
              className="flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700 disabled:opacity-50"
            >
              <CheckCircle className="h-4 w-4" />
              Issue Invoice
            </button>
          )}
        </div>
      </div>

      {/* Invoice Information */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Customer Information */}
        <div className="bg-white rounded-xl border border-gray-200 p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Customer Information</h3>
          <div className="space-y-3">
            <div className="flex items-center gap-3">
              <Users className="h-5 w-5 text-gray-400" />
              <div>
                <p className="font-medium text-gray-900">{invoice.customer?.name}</p>
                <p className="text-sm text-gray-600">{invoice.customer?.phone}</p>
              </div>
            </div>
            <div className="flex items-center gap-3">
              <Calendar className="h-5 w-5 text-gray-400" />
              <div>
                <p className="text-sm text-gray-600">Invoice Month</p>
                <p className="font-medium text-gray-900">{invoice.invoice_month}</p>
              </div>
            </div>
            <div className="flex items-center gap-3">
              <Calendar className="h-5 w-5 text-gray-400" />
              <div>
                <p className="text-sm text-gray-600">Billing Period</p>
                <p className="font-medium text-gray-900">
                  {formatIndianDate(invoice.billing_period_start)} - {formatIndianDate(invoice.billing_period_end)}
                </p>
              </div>
            </div>
          </div>
        </div>

        {/* Invoice Summary */}
        <div className="bg-white rounded-xl border border-gray-200 p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Invoice Summary</h3>
          <div className="space-y-3">
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Total Amount</span>
              <span className="font-medium text-gray-900">{formatCurrency(invoice.total_amount)}</span>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-gray-600">Paid Amount</span>
              <span className="font-medium text-green-600">{formatCurrency(invoice.paid_amount)}</span>
            </div>
            <div className="flex justify-between items-center border-t pt-3">
              <span className="font-medium text-gray-900">Balance</span>
              <span className={`font-bold ${invoice.balance > 0 ? 'text-red-600' : 'text-green-600'}`}>
                {formatCurrency(invoice.balance)}
              </span>
            </div>
            {invoice.due_date && (
              <div className="flex justify-between items-center">
                <span className="text-gray-600">Due Date</span>
                <span className="font-medium text-gray-900">
                  {formatIndianDate(invoice.due_date)}
                </span>
              </div>
            )}
          </div>
        </div>

        {/* Actions */}
        <div className="bg-white rounded-xl border border-gray-200 p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Actions</h3>
          <div className="space-y-3">
            {invoice.balance > 0 && (
              <button
                onClick={handleRecordPayment}
                disabled={recordPaymentMutation.isPending}
                className="w-full flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700 disabled:opacity-50"
              >
                <Plus className="h-4 w-4" />
                Record Payment
              </button>
            )}
            <Link
              to={`/customers/${invoice.customer_id}`}
              className="w-full flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
            >
              <Users className="h-4 w-4" />
              View Customer
            </Link>
            <button
              onClick={() => window.open(`/api/v1/invoices/${invoice.id}/pdf`, '_blank')}
              className="w-full flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
            >
              <Download className="h-4 w-4" />
              Download PDF
            </button>
          </div>
        </div>
      </div>

      {/* Invoice Items */}
      <div className="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div className="px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-semibold text-gray-900">Invoice Items</h3>
        </div>
        
        {invoice.items && invoice.items.length > 0 ? (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead className="bg-gray-50 border-b border-gray-200">
                <tr>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Date
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Description
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Quantity
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Unit Price
                  </th>
                  <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Amount
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-200">
                {invoice.items.map((item: InvoiceItem) => (
                  <tr key={item.id}>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-2">
                        <Calendar className="h-4 w-4 text-gray-400" />
                        <span className="text-sm text-gray-900">
                          {formatIndianDate(item.item_date)}
                        </span>
                      </div>
                    </td>
                    <td className="px-6 py-4">
                      <div className="flex items-center gap-2">
                        <Package className="h-4 w-4 text-gray-400" />
                        <span className="text-sm text-gray-900">{item.description}</span>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <span className="text-sm text-gray-900">{item.quantity}</span>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-1">
                        <IndianRupee className="h-4 w-4 text-gray-400" />
                        <span className="text-sm text-gray-900">{formatCurrency(item.unit_price)}</span>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-right">
                      <div className="flex items-center justify-end gap-1">
                        <IndianRupee className="h-4 w-4 text-gray-400" />
                        <span className="text-sm font-medium text-gray-900">{formatCurrency(item.amount)}</span>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
              <tfoot className="bg-gray-50 border-t border-gray-200">
                <tr>
                  <td colSpan={4} className="px-6 py-4 text-right text-sm font-medium text-gray-900">
                    Total Amount:
                  </td>
                  <td className="px-6 py-4 text-right">
                    <div className="flex items-center justify-end gap-1">
                      <IndianRupee className="h-4 w-4 text-gray-400" />
                      <span className="text-lg font-bold text-gray-900">{formatCurrency(invoice.total_amount)}</span>
                    </div>
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        ) : (
          <div className="text-center py-12">
            <Package className="h-12 w-12 text-gray-400 mx-auto mb-4" />
            <h3 className="text-lg font-medium text-gray-900 mb-2">No items found</h3>
            <p className="text-gray-600">This invoice doesn't have any items</p>
          </div>
        )}
      </div>
    </div>
  )
}

