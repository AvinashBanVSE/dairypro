import { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { useAuthStore } from '@/store/authStore'
import { PortalInvoiceSummary } from '@/components/portal/PortalInvoiceSummary'
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip'
import { 
  FileText, 
  Search, 
  Filter, 
  Plus, 
  Eye, 
  CheckCircle,
  AlertTriangle,
  Clock,
  IndianRupee,
  Calendar,
  Users,
  RefreshCw,
  FileDown
} from 'lucide-react'
import apiService from '@/services/api'
import { formatCurrency } from '@/utils'
import { Invoice } from '@/types'
import { formatIndianDate } from '@/lib/dateUtils'


export default function InvoicesPage() {
  const { selectedBranchId, isPortalOwner, isBusinessOwner, canActInBranch } = useAuthStore()
  const [filters, setFilters] = useState({
    search: '',
    status: '',
    month: '',
    customer_id: '',
    page: 1
  })
  const [showFilters, setShowFilters] = useState(false)

  const queryClient = useQueryClient()

  // Fetch invoices
  const { data: invoicesData, isLoading } = useQuery({
    queryKey: ['invoices', 'recent'],
    queryFn: () => apiService.getInvoices({ page: 1 }),
  })

  // Issue invoice mutation
  const issueInvoiceMutation = useMutation({
    mutationFn: (id: string) => apiService.issueInvoice(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['invoices'] })
    },
  })

  const invoices = (invoicesData as any)?.data?.data || []
  const pagination = (invoicesData as any)?.data || {}

  const handleFilterChange = (key: string, value: string) => {
    setFilters(prev => ({ ...prev, [key]: value, page: 1 }))
  }

  const handleIssueInvoice = (invoiceId: string) => {
    if (confirm('Are you sure you want to issue this invoice?')) {
      issueInvoiceMutation.mutate(invoiceId)
    }
  }

  // PDF download function
  const handleDownloadPDF = async (invoiceId: string, invoiceNumber: string) => {
    try {
      const response = await apiService.getInvoicePDF(invoiceId)
      const blob = new Blob([response.data as BlobPart], { type: 'application/pdf' })
      const url = window.URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `invoice-${invoiceNumber}.pdf`
      link.click()
      window.URL.revokeObjectURL(url)
    } catch (error: any) {
      console.error('Failed to download PDF:', error)
    }
  }

  const getStatusBadge = (status: string) => {
    const statusConfig = {
      draft: { color: 'bg-gray-100 text-gray-800', icon: Clock, description: 'Invoice created but not finalized' },
      pending: { color: 'bg-blue-100 text-blue-800', icon: FileText, description: 'Awaiting payment' },
      paid: { color: 'bg-green-100 text-green-800', icon: CheckCircle, description: 'Invoice fully paid' },
      partially_paid: { color: 'bg-yellow-100 text-yellow-800', icon: AlertTriangle, description: 'Partially paid' },
      overdue: { color: 'bg-red-100 text-red-800', icon: AlertTriangle, description: 'Payment overdue' },
      cancelled: { color: 'bg-gray-200 text-gray-700', icon: AlertTriangle, description: 'Invoice cancelled' },
    }

    const config = statusConfig[status as keyof typeof statusConfig] || statusConfig.draft
    const Icon = config.icon

    return (
      <Tooltip>
        <TooltipTrigger asChild>
          <span className={`inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium ${config.color}`}>
            <Icon className="h-3 w-3" />
            {status.charAt(0).toUpperCase() + status.slice(1)}
          </span>
        </TooltipTrigger>
        <TooltipContent>{config.description}</TooltipContent>
      </Tooltip>
    )
  }

  // Mode detection for portal/business summary
  const shouldShowSummary = (isPortalOwner || isBusinessOwner) && !selectedBranchId

  // If in summary mode, show portal summary component
  if (shouldShowSummary && (invoicesData as any)?.data?.mode === 'portal_summary') {
    return (
      <div className="space-y-6">
        <div className="flex items-center justify-between mb-6">
          <div>
            <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
              <FileText className="h-8 w-8 text-primary-600" />
              Invoices Overview
            </h1>
            <p className="text-gray-600 mt-2">Platform-wide financial metrics</p>
          </div>
        </div>
        <PortalInvoiceSummary data={(invoicesData as any).data} />
      </div>
    )
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Invoices</h1>
          <p className="text-gray-600">Manage customer invoices and payments</p>
        </div>
        <div className="flex items-center gap-3">
          <button
            onClick={() => setShowFilters(!showFilters)}
            className="flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
          >
            <Filter className="h-4 w-4" />
            Filters
          </button>
          {canActInBranch() && (
          <button className="flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700">
            <Plus className="h-4 w-4" />
            Generate Invoice
          </button>
          )}
        </div>
      </div>

      {/* Filters */}
      {showFilters && (
        <div className="bg-white rounded-xl border border-gray-200 p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Filters</h3>
          <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Search</label>
              <div className="relative">
                <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-gray-400" />
                <input
                  type="text"
                  placeholder="Invoice number or customer..."
                  value={filters.search}
                  onChange={(e) => handleFilterChange('search', e.target.value)}
                  className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                />
              </div>
            </div>
            
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Status</label>
              <select
                value={filters.status}
                onChange={(e) => handleFilterChange('status', e.target.value)}
                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
              >
                <option value="">All Status</option>
                <option value="draft">Draft</option>
                <option value="pending">Pending</option>
                <option value="paid">Paid</option>
                <option value="partially_paid">Partially Paid</option>
                <option value="overdue">Overdue</option>
              </select>
            </div>
            
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Month</label>
              <input
                type="month"
                value={filters.month}
                onChange={(e) => handleFilterChange('month', e.target.value)}
                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
              />
            </div>
            
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Customer</label>
              <input
                type="text"
                placeholder="Customer name..."
                value={filters.customer_id}
                onChange={(e) => handleFilterChange('customer_id', e.target.value)}
                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
              />
            </div>
          </div>
        </div>
      )}

      {/* Invoices Table */}
      <div className="bg-white rounded-xl border border-gray-200 overflow-hidden">
        {isLoading ? (
          <div className="flex items-center justify-center py-12">
            <RefreshCw className="h-6 w-6 animate-spin text-gray-400" />
          </div>
        ) : invoices.length === 0 ? (
          <div className="text-center py-12">
            <FileText className="h-12 w-12 text-gray-400 mx-auto mb-4" />
            <h3 className="text-lg font-medium text-gray-900 mb-2">No invoices found</h3>
            <p className="text-gray-600 mb-4">Get started by generating your first invoice</p>
            {canActInBranch() && (
            <button className="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700">
              <Plus className="h-4 w-4" />
              Generate Invoice
            </button>
            )}
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead className="bg-gray-50 border-b border-gray-200">
                <tr>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Invoice
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Customer
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Period
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Amount
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Status
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Due Date
                  </th>
                  <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Actions
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-200">
                {invoices.map((invoice: Invoice) => (
                  <tr key={invoice.id} className="hover:bg-gray-50">
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-3">
                        <FileText className="h-4 w-4 text-gray-400" />
                        <div>
                          <p className="text-sm font-medium text-gray-900">{invoice.invoice_number}</p>
                          <p className="text-xs text-gray-500">{invoice.invoice_month}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-3">
                        <Users className="h-4 w-4 text-gray-400" />
                        <div>
                          <p className="text-sm font-medium text-gray-900">{invoice.customer?.name}</p>
                          <p className="text-xs text-gray-500">{invoice.customer?.phone}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-2">
                        <Calendar className="h-4 w-4 text-gray-400" />
                        <div>
                          <p className="text-sm text-gray-900">
                            {formatIndianDate(invoice.billing_period_start)}
                          </p>
                          <p className="text-xs text-gray-500">to</p>
                          <p className="text-sm text-gray-900">
                            {formatIndianDate(invoice.billing_period_end)}
                          </p>
                        </div>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-1">
                        <IndianRupee className="h-4 w-4 text-gray-400" />
                        <div>
                          <p className="text-sm font-medium text-gray-900">{formatCurrency(invoice.total_amount)}</p>
                          {invoice.paid_amount > 0 && (
                            <p className="text-xs text-gray-500">
                              Paid: {formatCurrency(invoice.paid_amount)}
                            </p>
                          )}
                        </div>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      {getStatusBadge(invoice.status)}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <p className="text-sm text-gray-900">
                        {invoice.due_date ? formatIndianDate(invoice.due_date) : '-'}
                      </p>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-right">
                      <div className="flex items-center justify-end gap-2">
                        <Link
                          to={`/billing/invoices/${invoice.id}`}
                          className="p-2 text-gray-400 hover:text-blue-600 transition-colors"
                          title="View Details"
                        >
                          <Eye className="h-4 w-4" />
                        </Link>
                        
                        <button
                          onClick={() => handleDownloadPDF(invoice.id, invoice.invoice_number)}
                          className="p-2 text-gray-400 hover:text-green-600 transition-colors"
                          title="Download PDF"
                        >
                          <FileDown className="h-4 w-4" />
                        </button>
                        
                        {invoice.status === 'draft' && (
                          <button
                            onClick={() => handleIssueInvoice(invoice.id)}
                            disabled={issueInvoiceMutation.isPending}
                            className="p-2 text-gray-400 hover:text-blue-600 transition-colors disabled:opacity-50"
                            title="Issue Invoice"
                          >
                            <CheckCircle className="h-4 w-4" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Pagination */}
      {pagination.last_page > 1 && (
        <div className="flex items-center justify-between">
          <p className="text-sm text-gray-700">
            Showing {pagination.from || 0} to {pagination.to || 0} of {pagination.total || 0} results
          </p>
          <div className="flex items-center gap-2">
            <button
              onClick={() => handleFilterChange('page', String(pagination.current_page - 1))}
              disabled={pagination.current_page <= 1}
              className="px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
            >
              Previous
            </button>
            <span className="px-3 py-2 text-sm font-medium text-gray-700">
              Page {pagination.current_page} of {pagination.last_page}
            </span>
            <button
              onClick={() => handleFilterChange('page', String(pagination.current_page + 1))}
              disabled={pagination.current_page >= pagination.last_page}
              className="px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
            >
              Next
            </button>
          </div>
        </div>
      )}
    </div>
  )
}

