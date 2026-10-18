import React, { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { 
  AlertTriangle, 
  Search, 
  Filter, 
  IndianRupee,
  Calendar,
  Users,
  RefreshCw,
  Phone,
  Mail,
  MapPin,
  TrendingUp,
  TrendingDown
} from 'lucide-react'
import apiService from '@/services/api'
import { formatCurrency } from '@/utils'
import { useAuthStore } from '@/store/authStore'
import { formatIndianDate } from '@/lib/dateUtils'


export default function OutstandingPage() {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore()
  const requiresBusinessContext = isPortalOwner || isBusinessOwner
  // Context check - used for conditional API calls
  void (requiresBusinessContext ? !!selectedBusinessId : true)
  
  const [filters, setFilters] = useState({
    search: '',
    min_balance: '',
    max_balance: '',
    days_overdue: '',
    page: 1
  })
  const [showFilters, setShowFilters] = useState(false)

  // Fetch customers with outstanding balances
  const { data: outstandingData, isLoading } = useQuery({
    queryKey: ['payments', 'outstanding', filters, selectedBusinessId, selectedBranchId],
    queryFn: () => apiService.getCustomersWithOutstanding(),
  })

  const customers = (outstandingData?.data as any[]) || []

  const handleFilterChange = (key: string, value: string) => {
    setFilters(prev => ({ ...prev, [key]: value, page: 1 }))
  }

  // Calculate statistics
  const totalOutstanding = customers.reduce((sum: number, customer: any) => sum + (customer.outstanding_balance || 0), 0)
  const totalCustomers = customers.length
  const overdueCustomers = customers.filter((customer: any) => (customer.days_overdue || 0) > 0).length
  const averageBalance = totalCustomers > 0 ? totalOutstanding / totalCustomers : 0

  const getOverdueBadge = (daysOverdue: number) => {
    if (daysOverdue <= 0) return null
    
    const config = {
      color: daysOverdue <= 30 ? 'bg-yellow-100 text-yellow-800' : 
             daysOverdue <= 60 ? 'bg-orange-100 text-orange-800' : 
             'bg-red-100 text-red-800',
      text: daysOverdue <= 30 ? 'Recent' : 
            daysOverdue <= 60 ? 'Overdue' : 
            'Critical'
    }

    return (
      <span className={`inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium ${config.color}`}>
        <AlertTriangle className="h-3 w-3" />
        {config.text} ({daysOverdue} days)
      </span>
    )
  }

  const StatCard = ({ 
    title, 
    value, 
    subtitle, 
    icon: Icon, 
    color = 'blue',
    trend 
  }: { 
    title: string
    value: string | number
    subtitle?: string
    icon: any
    color?: string
    trend?: 'up' | 'down' | 'neutral'
  }) => {
    const colorClasses = {
      blue: 'from-blue-50 to-blue-100 border-blue-200 text-blue-600',
      green: 'from-green-50 to-green-100 border-green-200 text-green-600',
      yellow: 'from-yellow-50 to-yellow-100 border-yellow-200 text-yellow-600',
      red: 'from-red-50 to-red-100 border-red-200 text-red-600',
      purple: 'from-purple-50 to-purple-100 border-purple-200 text-purple-600',
    }

    const trendIcon = trend === 'up' ? TrendingUp : trend === 'down' ? TrendingDown : null

    return (
      <div className={`bg-gradient-to-br ${colorClasses[color as keyof typeof colorClasses]} rounded-xl p-4 border`}>
        <div className="flex items-center justify-between">
          <div>
            <p className="text-xs font-medium opacity-75">{title}</p>
            <p className="text-2xl font-bold mt-1">{value}</p>
            {subtitle && <p className="text-xs opacity-75 mt-1">{subtitle}</p>}
          </div>
          <div className="flex items-center gap-2">
            {trendIcon && React.createElement(trendIcon, { className: "h-5 w-5 opacity-50" })}
            <Icon className="h-8 w-8 opacity-50" />
          </div>
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Outstanding Balances</h1>
          <p className="text-gray-600">Track customers with outstanding balances and overdue payments</p>
        </div>
        <div className="flex items-center gap-3">
          <button
            onClick={() => setShowFilters(!showFilters)}
            className="flex items-center gap-2 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
          >
            <Filter className="h-4 w-4" />
            Filters
          </button>
        </div>
      </div>

      {/* Statistics */}
      <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
        <StatCard
          title="Total Outstanding"
          value={formatCurrency(totalOutstanding)}
          icon={IndianRupee}
          color="red"
        />
        <StatCard
          title="Total Customers"
          value={totalCustomers}
          icon={Users}
          color="blue"
        />
        <StatCard
          title="Overdue Customers"
          value={overdueCustomers}
          icon={AlertTriangle}
          color="yellow"
        />
        <StatCard
          title="Average Balance"
          value={formatCurrency(averageBalance)}
          icon={TrendingUp}
          color="purple"
        />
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
                  placeholder="Customer name or phone..."
                  value={filters.search}
                  onChange={(e) => handleFilterChange('search', e.target.value)}
                  className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                />
              </div>
            </div>
            
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Min Balance</label>
              <div className="relative">
                <IndianRupee className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-gray-400" />
                <input
                  type="number"
                  placeholder="0"
                  value={filters.min_balance}
                  onChange={(e) => handleFilterChange('min_balance', e.target.value)}
                  className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                />
              </div>
            </div>
            
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Max Balance</label>
              <div className="relative">
                <IndianRupee className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-gray-400" />
                <input
                  type="number"
                  placeholder="No limit"
                  value={filters.max_balance}
                  onChange={(e) => handleFilterChange('max_balance', e.target.value)}
                  className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                />
              </div>
            </div>
            
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Days Overdue</label>
              <select
                value={filters.days_overdue}
                onChange={(e) => handleFilterChange('days_overdue', e.target.value)}
                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
              >
                <option value="">All</option>
                <option value="0">Not Overdue</option>
                <option value="30">1-30 Days</option>
                <option value="60">31-60 Days</option>
                <option value="90">61-90 Days</option>
                <option value="90+">90+ Days</option>
              </select>
            </div>
          </div>
        </div>
      )}

      {/* Customers List */}
      <div className="bg-white rounded-xl border border-gray-200 overflow-hidden">
        {isLoading ? (
          <div className="flex items-center justify-center py-12">
            <RefreshCw className="h-6 w-6 animate-spin text-gray-400" />
          </div>
        ) : customers.length === 0 ? (
          <div className="text-center py-12">
            <AlertTriangle className="h-12 w-12 text-gray-400 mx-auto mb-4" />
            <h3 className="text-lg font-medium text-gray-900 mb-2">No outstanding balances</h3>
            <p className="text-gray-600">All customers are up to date with their payments</p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead className="bg-gray-50 border-b border-gray-200">
                <tr>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Customer
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Contact
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Outstanding Balance
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Status
                  </th>
                  <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Last Payment
                  </th>
                  <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                    Actions
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-200">
                {customers.map((customer: any) => (
                  <tr key={customer.customer_id} className="hover:bg-gray-50">
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-3">
                        <Users className="h-4 w-4 text-gray-400" />
                        <div>
                          <p className="text-sm font-medium text-gray-900">{customer.customer_name}</p>
                          <p className="text-xs text-gray-500">ID: {customer.customer_code}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="space-y-1">
                        {customer.phone && (
                          <div className="flex items-center gap-2">
                            <Phone className="h-3 w-3 text-gray-400" />
                            <span className="text-sm text-gray-900">{customer.phone}</span>
                          </div>
                        )}
                        {customer.email && (
                          <div className="flex items-center gap-2">
                            <Mail className="h-3 w-3 text-gray-400" />
                            <span className="text-sm text-gray-900">{customer.email}</span>
                          </div>
                        )}
                        {customer.address && (
                          <div className="flex items-center gap-2">
                            <MapPin className="h-3 w-3 text-gray-400" />
                            <span className="text-sm text-gray-900">{customer.address}</span>
                          </div>
                        )}
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-1">
                        <IndianRupee className="h-4 w-4 text-gray-400" />
                        <span className="text-sm font-medium text-gray-900">{formatCurrency(customer.outstanding_balance)}</span>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      {getOverdueBadge(customer.days_overdue)}
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap">
                      <div className="flex items-center gap-2">
                        <Calendar className="h-4 w-4 text-gray-400" />
                        <span className="text-sm text-gray-900">
                          {customer.last_payment_date ? formatIndianDate(customer.last_payment_date) : 'Never'}
                        </span>
                      </div>
                    </td>
                    <td className="px-6 py-4 whitespace-nowrap text-right">
                      <div className="flex items-center justify-end gap-2">
                        <Link
                          to={`/customers/${customer.customer_id}`}
                          className="p-2 text-gray-400 hover:text-blue-600 transition-colors"
                          title="View Customer"
                        >
                          <Users className="h-4 w-4" />
                        </Link>
                        <Link
                          to={`/billing/payments?customer_id=${customer.customer_id}`}
                          className="p-2 text-gray-400 hover:text-green-600 transition-colors"
                          title="View Payments"
                        >
                          <IndianRupee className="h-4 w-4" />
                        </Link>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  )
}
