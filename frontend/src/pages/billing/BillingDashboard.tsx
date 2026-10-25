import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import {
  FileText,
  TrendingUp,
  AlertTriangle,
  CreditCard,
  RefreshCw,
  Filter,
  Plus
} from 'lucide-react'
import apiService from '@/services/api'
import { formatCurrency } from '@/utils'
import { Invoice, Payment } from '@/types'
import { useAuthStore } from '@/store/authStore'
import { formatIndianDate } from '@/lib/dateUtils'
import { PortalInvoiceSummary } from '@/components/portal/PortalInvoiceSummary'
import { PortalPaymentSummary } from '@/components/portal/PortalPaymentSummary'


export default function BillingDashboard() {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore()

  // Fetch recent invoices
  const { data: recentInvoices, isLoading: invoicesLoading } = useQuery({
    queryKey: ['invoices', 'recent', selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getInvoices({ page: 1 }),
    retry: false,
  })

  // Fetch recent payments
  const { data: recentPayments, isLoading: paymentsLoading } = useQuery({
    queryKey: ['payments', 'recent', selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getPayments({ page: 1 }),
    retry: false,
  })

  // Fetch customers with outstanding balances
  const { data: outstandingCustomers, isLoading: outstandingLoading } = useQuery({
    queryKey: ['payments', 'outstanding', selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getCustomersWithOutstanding(),
    retry: false,
  })

  // Fetch payment summary for current month
  const currentMonth = new Date().toISOString().slice(0, 7) // YYYY-MM format
  const monthStart = `${currentMonth}-01`
  const monthEnd = new Date(new Date().getFullYear(), new Date().getMonth() + 1, 0).toISOString().slice(0, 10)

  const { data: paymentSummary } = useQuery({
    queryKey: ['payments', 'summary', monthStart, monthEnd, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getPaymentSummary(monthStart, monthEnd),
    retry: false,
  })

  const invoiceData = (recentInvoices as any)?.data
  const paymentData = (recentPayments as any)?.data
  const invoices = invoiceData?.data || []
  const payments = paymentData?.data || []
  const outstanding = (outstandingCustomers as any)?.data || []
  const summary = (paymentSummary as any)?.data || {}

  // Portal/Business Mode return a cross-business aggregation (mode=portal_summary)
  // instead of a flat invoice/payment list; render dedicated summaries in that case.
  const isSummaryMode = (isPortalOwner || isBusinessOwner) && !selectedBranchId &&
    (invoiceData?.mode === 'portal_summary' || paymentData?.mode === 'portal_summary')
  const grandTotal = invoiceData?.grand_total || {}

  // Calculate statistics
  // Branch Mode returns a paginated list, so use the paginated total rather than
  // the page length; summary mode carries its own aggregate total.
  const totalInvoices = isSummaryMode
    ? (grandTotal.total_invoices ?? 0)
    : (invoiceData?.meta?.total ?? invoiceData?.total ?? invoices.length)
  const draftInvoices = isSummaryMode ? (grandTotal.draft ?? 0) : invoices.filter((invoice: Invoice) => invoice.status === 'draft').length
  const totalAmount = summary.summary?.total_amount || 0
  const totalOutstanding = isSummaryMode
    ? (grandTotal.outstanding_amount ?? 0)
    : outstanding.reduce((sum: number, customer: any) => sum + (customer.outstanding_balance || 0), 0)

  const StatCard = ({
    title,
    value,
    subtitle,
    icon: Icon,
    color = 'blue',
    link
  }: {
    title: string
    value: string | number
    subtitle?: string
    icon: any
    color?: string
    link?: string
  }) => {
    const colorClasses = {
      blue: 'from-blue-50 to-blue-100 border-blue-200 text-blue-600',
      green: 'from-green-50 to-green-100 border-green-200 text-green-600',
      yellow: 'from-yellow-50 to-yellow-100 border-yellow-200 text-yellow-600',
      red: 'from-red-50 to-red-100 border-red-200 text-red-600',
      purple: 'from-purple-50 to-purple-100 border-purple-200 text-purple-600',
    }

    const content = (
      <div className={`bg-gradient-to-br ${colorClasses[color as keyof typeof colorClasses]} rounded-xl p-4 border`}>
        <div className="flex items-center justify-between">
          <div>
            <p className="text-xs font-medium opacity-75">{title}</p>
            <p className="text-2xl font-bold mt-1">{value}</p>
            {subtitle && <p className="text-xs opacity-75 mt-1">{subtitle}</p>}
          </div>
          <Icon className="h-8 w-8 opacity-50" />
        </div>
      </div>
    )

    if (link) {
      return <Link to={link}>{content}</Link>
    }

    return content
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Billing Dashboard</h1>
          <p className="text-gray-600">Manage invoices, payments, and customer balances</p>
        </div>
        <div className="flex items-center gap-3">
          <button className="flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
            <Filter className="h-4 w-4" />
            Filters
          </button>
          <button className="flex items-center gap-2 px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700">
            <Plus className="h-4 w-4" />
            New Payment
          </button>
        </div>
      </div>

      {/* Statistics Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard
          title="Total Invoices"
          value={totalInvoices}
          icon={FileText}
          color="blue"
          link="/billing/invoices"
        />
        <StatCard
          title="Pending Invoices"
          value={draftInvoices}
          icon={AlertTriangle}
          color="yellow"
        />
        <StatCard
          title="Paid This Month"
          value={formatCurrency(totalAmount)}
          icon={TrendingUp}
          color="green"
        />
        <StatCard
          title="Outstanding Balance"
          value={formatCurrency(totalOutstanding)}
          icon={CreditCard}
          color="red"
        />
      </div>

      {/* Quick Actions */}
      <div className="bg-white rounded-xl border border-gray-200 p-6">
        <h3 className="text-lg font-semibold text-gray-900 mb-4">Quick Actions</h3>
        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <Link
            to="/billing/invoices"
            className="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
          >
            <FileText className="h-5 w-5 text-blue-600" />
            <div>
              <p className="font-medium text-gray-900">View All Invoices</p>
              <p className="text-sm text-gray-600">Manage customer invoices</p>
            </div>
          </Link>

          <Link
            to="/billing/payments"
            className="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
          >
            <CreditCard className="h-5 w-5 text-green-600" />
            <div>
              <p className="font-medium text-gray-900">Record Payment</p>
              <p className="text-sm text-gray-600">Add new payment</p>
            </div>
          </Link>

          <Link
            to="/billing/outstanding"
            className="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
          >
            <AlertTriangle className="h-5 w-5 text-red-600" />
            <div>
              <p className="font-medium text-gray-900">Outstanding Balances</p>
              <p className="text-sm text-gray-600">View overdue accounts</p>
            </div>
          </Link>
        </div>
      </div>

      {/* Recent Activity */}
      {isSummaryMode ? (
        <div className="space-y-6">
          {invoiceData?.mode === 'portal_summary' && invoiceData && (
            <PortalInvoiceSummary data={invoiceData} />
          )}
          {paymentData?.mode === 'portal_summary' && paymentData && (
            <PortalPaymentSummary data={paymentData} />
          )}
        </div>
      ) : (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Recent Invoices */}
          <div className="bg-white rounded-xl border border-gray-200 p-6">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-lg font-semibold text-gray-900">Recent Invoices</h3>
              <Link
                to="/billing/invoices"
                className="text-sm text-blue-600 hover:text-blue-700"
              >
                View all
              </Link>
            </div>

            {invoicesLoading ? (
              <div className="flex items-center justify-center py-8">
                <RefreshCw className="h-6 w-6 animate-spin text-gray-400" />
              </div>
            ) : invoices.length === 0 ? (
              <p className="text-gray-500 text-center py-8">No invoices found</p>
            ) : (
              <div className="space-y-3">
                {invoices.slice(0, 5).map((invoice: Invoice) => (
                  <div key={invoice.id} className="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                    <div className="flex items-center gap-3">
                      <FileText className="h-4 w-4 text-gray-400" />
                      <div>
                        <p className="font-medium text-gray-900">{invoice.invoice_number}</p>
                        <p className="text-sm text-gray-600">{invoice.customer?.name}</p>
                      </div>
                    </div>
                    <div className="text-right">
                      <p className="font-medium text-gray-900">{formatCurrency(invoice.total_amount)}</p>
                      <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${
                        invoice.status === 'paid' ? 'bg-green-100 text-green-800' :
                        invoice.status === 'draft' ? 'bg-yellow-100 text-yellow-800' :
                        'bg-red-100 text-red-800'
                      }`}>
                        {invoice.status}
                      </span>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>

          {/* Recent Payments */}
          <div className="bg-white rounded-xl border border-gray-200 p-6">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-lg font-semibold text-gray-900">Recent Payments</h3>
              <Link
                to="/billing/payments"
                className="text-sm text-blue-600 hover:text-blue-700"
              >
                View all
              </Link>
            </div>

            {paymentsLoading ? (
              <div className="flex items-center justify-center py-8">
                <RefreshCw className="h-6 w-6 animate-spin text-gray-400" />
              </div>
            ) : payments.length === 0 ? (
              <p className="text-gray-500 text-center py-8">No payments found</p>
            ) : (
              <div className="space-y-3">
                {payments.slice(0, 5).map((payment: Payment) => (
                  <div key={payment.id} className="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                    <div className="flex items-center gap-3">
                      <CreditCard className="h-4 w-4 text-gray-400" />
                      <div>
                        <p className="font-medium text-gray-900">{payment.customer?.name}</p>
                        <p className="text-sm text-gray-600">{payment.payment_method}</p>
                      </div>
                    </div>
                    <div className="text-right">
                      <p className="font-medium text-gray-900">{formatCurrency(payment.amount)}</p>
                      <p className="text-sm text-gray-600">{formatIndianDate(payment.payment_date)}</p>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
      )}

      {/* Outstanding Balances */}
      {outstanding.length > 0 && (
        <div className="bg-white rounded-xl border border-gray-200 p-6">
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-lg font-semibold text-gray-900">Outstanding Balances</h3>
            <Link
              to="/billing/outstanding"
              className="text-sm text-blue-600 hover:text-blue-700"
            >
              View all
            </Link>
          </div>

          {outstandingLoading ? (
            <div className="flex items-center justify-center py-8">
              <RefreshCw className="h-6 w-6 animate-spin text-gray-400" />
            </div>
          ) : (
            <div className="space-y-3">
              {outstanding.slice(0, 5).map((customer: any) => (
                <div key={customer.customer_id} className="flex items-center justify-between p-3 bg-red-50 rounded-lg border border-red-200">
                  <div className="flex items-center gap-3">
                    <AlertTriangle className="h-4 w-4 text-red-500" />
                    <div>
                      <p className="font-medium text-gray-900">{customer.customer_name}</p>
                      <p className="text-sm text-gray-600">{customer.phone}</p>
                    </div>
                  </div>
                  <div className="text-right">
                    <p className="font-medium text-red-600">{formatCurrency(customer.outstanding_balance)}</p>
                    <p className="text-sm text-gray-600">{customer.days_overdue} days overdue</p>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  )
}
