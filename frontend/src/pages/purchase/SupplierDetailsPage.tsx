import React, { useState } from 'react';
import { useParams, useNavigate, Link } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { 
  ArrowLeft, 
  Edit, 
  Trash2, 
  Phone, 
  Mail, 
  MapPin, 
  CreditCard,
  Calendar,
  FileText,
  TrendingUp,
  History,
  BarChart3,
  Package,
  Receipt,
  Wallet,
  Star,
  Clock,
  CheckCircle
} from 'lucide-react';
import toast from 'react-hot-toast';
import apiService from '@/services/api'
import { formatIndianDate } from '@/lib/dateUtils'

;

interface Supplier {
  id: string;
  supplier_code: string;
  name: string;
  contact_person?: string;
  phone: string;
  alternate_phone?: string;
  email?: string;
  address: string;
  supplier_type: 'farmer' | 'branded_company' | 'other';
  payment_terms: 'cash' | 'credit' | 'advance';
  credit_days: number;
  credit_limit?: number;
  current_balance: number;
  is_active: boolean;
  notes?: string;
  created_at: string;
  updated_at: string;
}

const SupplierDetailsPage: React.FC = () => {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [activeTab, setActiveTab] = useState<'details' | 'history' | 'performance'>('details');

  const { data: supplier, isLoading } = useQuery<Supplier>({
    queryKey: ['supplier', id],
    queryFn: async () => {
      const response = await apiService.get(`/suppliers/${id}`);
      return response.data as Supplier;
    },
  });

  // Fetch purchase history
  const { data: purchaseHistory, isLoading: loadingHistory } = useQuery<any>({
    queryKey: ['supplier-purchase-history', id],
    queryFn: async () => {
      const response = await apiService.get(`/suppliers/${id}/purchase-history`);
      return response.data;
    },
    enabled: activeTab === 'history',
  });

  // Fetch performance metrics
  const { data: performance, isLoading: loadingPerformance } = useQuery<any>({
    queryKey: ['supplier-performance', id],
    queryFn: async () => {
      const response = await apiService.get(`/suppliers/${id}/performance`);
      return response.data;
    },
    enabled: activeTab === 'performance',
  });

  const deleteMutation = useMutation({
    mutationFn: async () => {
      const response = await apiService.delete(`/suppliers/${id}`);
      return response;
    },
    onSuccess: (data: any) => {
      toast.success(data.message || 'Supplier deleted successfully');
      queryClient.invalidateQueries({ queryKey: ['suppliers'] });
      navigate('/purchase/suppliers');
    },
    onError: (error: any) => {
      const errorMessage = error.response?.data?.message || 'Failed to delete supplier';
      toast.error(errorMessage);
    },
  });

  const handleDelete = () => {
    if (window.confirm(`Are you sure you want to delete ${supplier?.name}?`)) {
      deleteMutation.mutate();
    }
  };

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    );
  }

  if (!supplier) {
    return (
      <div className="text-center py-12">
        <p className="text-gray-500">Supplier not found</p>
        <button
          onClick={() => navigate('/purchase/suppliers')}
          className="mt-4 text-blue-600 hover:text-blue-800"
        >
          Back to Suppliers
        </button>
      </div>
    );
  }

  const getSupplierTypeBadge = (type: string) => {
    const variants = {
      farmer: 'bg-blue-100 text-blue-800',
      branded_company: 'bg-gray-100 text-gray-800',
      other: 'bg-yellow-100 text-yellow-800'
    } as const;
    
    return (
      <span className={`inline-flex px-3 py-1 text-sm font-semibold rounded-full ${
        variants[type as keyof typeof variants] || 'bg-gray-100 text-gray-800'
      }`}>
        {type.replace('_', ' ').toUpperCase()}
      </span>
    );
  };

  const getPaymentTermsBadge = (terms: string) => {
    const variants = {
      cash: 'bg-green-100 text-green-800',
      credit: 'bg-blue-100 text-blue-800',
      advance: 'bg-red-100 text-red-800'
    } as const;
    
    return (
      <span className={`inline-flex px-3 py-1 text-sm font-semibold rounded-full ${
        variants[terms as keyof typeof variants] || 'bg-gray-100 text-gray-800'
      }`}>
        {terms.toUpperCase()}
      </span>
    );
  };

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div className="flex items-center space-x-4">
          <button
            onClick={() => navigate('/purchase/suppliers')}
            className="p-2 hover:bg-gray-100 rounded-md"
          >
            <ArrowLeft className="h-5 w-5" />
          </button>
          <div>
            <h1 className="text-3xl font-bold text-gray-900">{supplier.name}</h1>
            <p className="text-gray-600">Supplier Code: {supplier.supplier_code}</p>
          </div>
        </div>
        <div className="flex items-center space-x-2">
          <Link
            to={`/purchase/suppliers/${id}/ledger`}
            className="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
          >
            <FileText className="h-4 w-4 mr-2" />
            View Ledger
          </Link>
          <Link
            to={`/purchase/suppliers/${id}/edit`}
            className="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
          >
            <Edit className="h-4 w-4 mr-2" />
            Edit
          </Link>
          <button
            onClick={handleDelete}
            disabled={deleteMutation.isPending}
            className="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 disabled:opacity-50"
          >
            <Trash2 className="h-4 w-4 mr-2" />
            Delete
          </button>
        </div>
      </div>

      {/* Status Badge */}
      <div className="flex items-center space-x-3">
        <span className={`inline-flex px-3 py-1 text-sm font-semibold rounded-full ${
          supplier.is_active 
            ? 'bg-green-100 text-green-800' 
            : 'bg-gray-100 text-gray-800'
        }`}>
          {supplier.is_active ? 'Active' : 'Inactive'}
        </span>
        {getSupplierTypeBadge(supplier.supplier_type)}
        {getPaymentTermsBadge(supplier.payment_terms)}
      </div>

      {/* Tabs */}
      <div className="border-b border-gray-200">
        <nav className="-mb-px flex space-x-8">
          <button
            onClick={() => setActiveTab('details')}
            className={`py-2 px-1 border-b-2 font-medium text-sm ${
              activeTab === 'details'
                ? 'border-blue-500 text-blue-600'
                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
            }`}
          >
            <FileText className="h-4 w-4 inline mr-2" />
            Details
          </button>
          <button
            onClick={() => setActiveTab('history')}
            className={`py-2 px-1 border-b-2 font-medium text-sm ${
              activeTab === 'history'
                ? 'border-blue-500 text-blue-600'
                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
            }`}
          >
            <History className="h-4 w-4 inline mr-2" />
            Purchase History
          </button>
          <button
            onClick={() => setActiveTab('performance')}
            className={`py-2 px-1 border-b-2 font-medium text-sm ${
              activeTab === 'performance'
                ? 'border-blue-500 text-blue-600'
                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
            }`}
          >
            <BarChart3 className="h-4 w-4 inline mr-2" />
            Performance
          </button>
        </nav>
      </div>

      {/* Tab Content */}
      {activeTab === 'history' && (
        <div className="space-y-6">
          {loadingHistory ? (
            <div className="flex items-center justify-center h-32">
              <div className="animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600"></div>
            </div>
          ) : purchaseHistory ? (
            <>
              {/* Summary Cards */}
              <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center">
                    <Package className="h-8 w-8 text-blue-500" />
                    <div className="ml-3">
                      <p className="text-sm text-gray-500">Total Orders</p>
                      <p className="text-xl font-bold text-gray-900">{purchaseHistory.summary?.total_orders || 0}</p>
                    </div>
                  </div>
                </div>
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center">
                    <Receipt className="h-8 w-8 text-green-500" />
                    <div className="ml-3">
                      <p className="text-sm text-gray-500">Total Receipts</p>
                      <p className="text-xl font-bold text-gray-900">{purchaseHistory.summary?.total_receipts || 0}</p>
                    </div>
                  </div>
                </div>
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center">
                    <Wallet className="h-8 w-8 text-purple-500" />
                    <div className="ml-3">
                      <p className="text-sm text-gray-500">Total Paid</p>
                      <p className="text-xl font-bold text-gray-900">₹{(purchaseHistory.summary?.total_paid_amount || 0).toFixed(2)}</p>
                    </div>
                  </div>
                </div>
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center">
                    <CreditCard className={`h-8 w-8 ${(purchaseHistory.summary?.current_balance || 0) > 0 ? 'text-red-500' : 'text-green-500'}`} />
                    <div className="ml-3">
                      <p className="text-sm text-gray-500">Balance</p>
                      <p className={`text-xl font-bold ${(purchaseHistory.summary?.current_balance || 0) > 0 ? 'text-red-600' : 'text-green-600'}`}>
                        ₹{Math.abs(purchaseHistory.summary?.current_balance || 0).toFixed(2)}
                      </p>
                    </div>
                  </div>
                </div>
              </div>

              {/* History Table */}
              <div className="bg-white rounded-lg shadow">
                <div className="px-6 py-4 border-b border-gray-200">
                  <h3 className="text-lg font-medium text-gray-900">Transaction History</h3>
                </div>
                <div className="overflow-x-auto">
                  <table className="min-w-full divide-y divide-gray-200">
                    <thead className="bg-gray-50">
                      <tr>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Reference</th>
                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
                      </tr>
                    </thead>
                    <tbody className="bg-white divide-y divide-gray-200">
                      {(purchaseHistory.history || []).map((item: any, index: number) => (
                        <tr key={index} className="hover:bg-gray-50">
                          <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{formatIndianDate(item.date)}</td>
                          <td className="px-6 py-4 whitespace-nowrap">
                            <span className={`inline-flex px-2 py-1 text-xs font-semibold rounded-full ${
                              item.type === 'purchase_order' ? 'bg-blue-100 text-blue-800' :
                              item.type === 'goods_receipt' ? 'bg-green-100 text-green-800' :
                              'bg-purple-100 text-purple-800'
                            }`}>
                              {item.type.replace('_', ' ').toUpperCase()}
                            </span>
                          </td>
                          <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{item.reference}</td>
                          <td className="px-6 py-4 whitespace-nowrap">
                            <span className={`inline-flex px-2 py-1 text-xs font-semibold rounded-full ${
                              item.status === 'completed' || item.status === 'processed' || item.status === 'received' ? 'bg-green-100 text-green-800' :
                              item.status === 'cancelled' || item.status === 'reversed' ? 'bg-red-100 text-red-800' :
                              item.status === 'pending' || item.status === 'draft' ? 'bg-yellow-100 text-yellow-800' :
                              'bg-gray-100 text-gray-800'
                            }`}>
                              {item.status?.toUpperCase() || 'N/A'}
                            </span>
                          </td>
                          <td className="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">
                            ₹{(item.amount || 0).toFixed(2)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  {(purchaseHistory.history || []).length === 0 && (
                    <div className="text-center py-8 text-gray-500">No transactions found</div>
                  )}
                </div>
              </div>
            </>
          ) : null}
        </div>
      )}

      {activeTab === 'performance' && (
        <div className="space-y-6">
          {loadingPerformance ? (
            <div className="flex items-center justify-center h-32">
              <div className="animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600"></div>
            </div>
          ) : performance ? (
            <>
              {/* Overall Score */}
              <div className="bg-white rounded-lg shadow p-6">
                <div className="flex items-center justify-between">
                  <div>
                    <h3 className="text-lg font-medium text-gray-900">Overall Performance</h3>
                    <p className="text-sm text-gray-500">
                      {performance.period?.from} to {performance.period?.to}
                    </p>
                  </div>
                  <div className="text-right">
                    <div className="flex items-center space-x-2">
                      <Star className={`h-6 w-6 ${
                        performance.rating === 'Excellent' ? 'text-green-500' :
                        performance.rating === 'Good' ? 'text-blue-500' :
                        performance.rating === 'Average' ? 'text-yellow-500' :
                        'text-red-500'
                      }`} />
                      <span className={`text-2xl font-bold ${
                        performance.rating === 'Excellent' ? 'text-green-600' :
                        performance.rating === 'Good' ? 'text-blue-600' :
                        performance.rating === 'Average' ? 'text-yellow-600' :
                        'text-red-600'
                      }`}>
                        {performance.overall_score !== null ? `${performance.overall_score}%` : 'N/A'}
                      </span>
                    </div>
                    <p className={`text-sm font-medium ${
                      performance.rating === 'Excellent' ? 'text-green-600' :
                      performance.rating === 'Good' ? 'text-blue-600' :
                      performance.rating === 'Average' ? 'text-yellow-600' :
                      'text-red-600'
                    }`}>
                      {performance.rating}
                    </p>
                  </div>
                </div>
              </div>

              {/* Metrics Grid */}
              <div className="grid grid-cols-2 md:grid-cols-5 gap-4">
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center justify-between">
                    <CheckCircle className="h-5 w-5 text-green-500" />
                    <span className="text-xs text-gray-500">Fulfillment</span>
                  </div>
                  <p className="mt-2 text-2xl font-bold text-gray-900">
                    {performance.metrics?.order_fulfillment_rate !== null ? `${performance.metrics.order_fulfillment_rate}%` : 'N/A'}
                  </p>
                </div>
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center justify-between">
                    <Clock className="h-5 w-5 text-blue-500" />
                    <span className="text-xs text-gray-500">On-Time</span>
                  </div>
                  <p className="mt-2 text-2xl font-bold text-gray-900">
                    {performance.metrics?.on_time_delivery_rate !== null ? `${performance.metrics.on_time_delivery_rate}%` : 'N/A'}
                  </p>
                </div>
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center justify-between">
                    <CheckCircle className="h-5 w-5 text-purple-500" />
                    <span className="text-xs text-gray-500">Quality</span>
                  </div>
                  <p className="mt-2 text-2xl font-bold text-gray-900">
                    {performance.metrics?.quality_acceptance_rate !== null ? `${performance.metrics.quality_acceptance_rate}%` : 'N/A'}
                  </p>
                </div>
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center justify-between">
                    <TrendingUp className="h-5 w-5 text-orange-500" />
                    <span className="text-xs text-gray-500">Price Consistency</span>
                  </div>
                  <p className="mt-2 text-2xl font-bold text-gray-900">
                    {performance.metrics?.price_consistency !== null ? `${Math.max(0, performance.metrics.price_consistency).toFixed(1)}%` : 'N/A'}
                  </p>
                </div>
                <div className="bg-white rounded-lg shadow p-4">
                  <div className="flex items-center justify-between">
                    <Calendar className="h-5 w-5 text-gray-500" />
                    <span className="text-xs text-gray-500">Lead Time</span>
                  </div>
                  <p className="mt-2 text-2xl font-bold text-gray-900">
                    {performance.metrics?.avg_lead_time_days !== null ? `${performance.metrics.avg_lead_time_days} days` : 'N/A'}
                  </p>
                </div>
              </div>

              {/* Summary Stats */}
              <div className="bg-white rounded-lg shadow p-6">
                <h3 className="text-lg font-medium text-gray-900 mb-4">Summary Statistics</h3>
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                  <div>
                    <p className="text-sm text-gray-500">Total Orders</p>
                    <p className="text-lg font-semibold text-gray-900">{performance.summary?.total_orders || 0}</p>
                  </div>
                  <div>
                    <p className="text-sm text-gray-500">Completed Orders</p>
                    <p className="text-lg font-semibold text-green-600">{performance.summary?.completed_orders || 0}</p>
                  </div>
                  <div>
                    <p className="text-sm text-gray-500">On-Time Deliveries</p>
                    <p className="text-lg font-semibold text-blue-600">{performance.summary?.on_time_deliveries || 0}</p>
                  </div>
                  <div>
                    <p className="text-sm text-gray-500">Late Deliveries</p>
                    <p className="text-lg font-semibold text-red-600">{performance.summary?.late_deliveries || 0}</p>
                  </div>
                </div>
              </div>

              {/* Monthly Trend */}
              {performance.monthly_trend && performance.monthly_trend.length > 0 && (
                <div className="bg-white rounded-lg shadow p-6">
                  <h3 className="text-lg font-medium text-gray-900 mb-4">Monthly Trend</h3>
                  <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-gray-200">
                      <thead className="bg-gray-50">
                        <tr>
                          <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Month</th>
                          <th className="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Orders</th>
                          <th className="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Order Value</th>
                          <th className="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Receipts</th>
                          <th className="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Receipt Value</th>
                        </tr>
                      </thead>
                      <tbody className="bg-white divide-y divide-gray-200">
                        {performance.monthly_trend.map((month: any, index: number) => (
                          <tr key={index}>
                            <td className="px-4 py-3 whitespace-nowrap text-sm font-medium text-gray-900">{month.month}</td>
                            <td className="px-4 py-3 whitespace-nowrap text-sm text-right text-gray-900">{month.orders_count}</td>
                            <td className="px-4 py-3 whitespace-nowrap text-sm text-right text-gray-900">₹{month.orders_amount.toFixed(2)}</td>
                            <td className="px-4 py-3 whitespace-nowrap text-sm text-right text-gray-900">{month.receipts_count}</td>
                            <td className="px-4 py-3 whitespace-nowrap text-sm text-right text-gray-900">₹{month.receipts_amount.toFixed(2)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              )}
            </>
          ) : null}
        </div>
      )}

      {activeTab === 'details' && (
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Main Information */}
        <div className="lg:col-span-2 space-y-6">
          {/* Contact Information */}
          <div className="bg-white rounded-lg shadow p-6">
            <h2 className="text-lg font-medium text-gray-900 mb-4">Contact Information</h2>
            <div className="space-y-4">
              {supplier.contact_person && (
                <div className="flex items-start">
                  <div className="flex-shrink-0">
                    <div className="h-10 w-10 rounded-full bg-blue-100 flex items-center justify-center">
                      <span className="text-blue-600 font-medium">
                        {supplier.contact_person.charAt(0).toUpperCase()}
                      </span>
                    </div>
                  </div>
                  <div className="ml-3">
                    <p className="text-sm font-medium text-gray-900">Contact Person</p>
                    <p className="text-sm text-gray-600">{supplier.contact_person}</p>
                  </div>
                </div>
              )}

              <div className="flex items-start">
                <Phone className="h-5 w-5 text-gray-400 mt-0.5" />
                <div className="ml-3">
                  <p className="text-sm font-medium text-gray-900">Phone</p>
                  <p className="text-sm text-gray-600">{supplier.phone}</p>
                  {supplier.alternate_phone && (
                    <p className="text-sm text-gray-500 mt-1">Alt: {supplier.alternate_phone}</p>
                  )}
                </div>
              </div>

              {supplier.email && (
                <div className="flex items-start">
                  <Mail className="h-5 w-5 text-gray-400 mt-0.5" />
                  <div className="ml-3">
                    <p className="text-sm font-medium text-gray-900">Email</p>
                    <p className="text-sm text-gray-600">{supplier.email}</p>
                  </div>
                </div>
              )}

              <div className="flex items-start">
                <MapPin className="h-5 w-5 text-gray-400 mt-0.5" />
                <div className="ml-3">
                  <p className="text-sm font-medium text-gray-900">Address</p>
                  <p className="text-sm text-gray-600">{supplier.address}</p>
                </div>
              </div>
            </div>
          </div>

          {/* Payment Terms */}
          <div className="bg-white rounded-lg shadow p-6">
            <h2 className="text-lg font-medium text-gray-900 mb-4">Payment Terms</h2>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <p className="text-sm text-gray-500">Payment Terms</p>
                <p className="text-base font-medium text-gray-900 mt-1">
                  {supplier.payment_terms.toUpperCase()}
                </p>
              </div>
              {supplier.payment_terms === 'credit' && (
                <>
                  <div>
                    <p className="text-sm text-gray-500">Credit Days</p>
                    <p className="text-base font-medium text-gray-900 mt-1">
                      {supplier.credit_days} days
                    </p>
                  </div>
                  {supplier.credit_limit && (
                    <div>
                      <p className="text-sm text-gray-500">Credit Limit</p>
                      <p className="text-base font-medium text-gray-900 mt-1">
                        ₹{supplier.credit_limit.toFixed(2)}
                      </p>
                    </div>
                  )}
                </>
              )}
            </div>
          </div>

          {/* Notes */}
          {supplier.notes && (
            <div className="bg-white rounded-lg shadow p-6">
              <h2 className="text-lg font-medium text-gray-900 mb-4">Notes</h2>
              <p className="text-sm text-gray-600 whitespace-pre-wrap">{supplier.notes}</p>
            </div>
          )}
        </div>

        {/* Sidebar */}
        <div className="space-y-6">
          {/* Balance Card */}
          <div className="bg-white rounded-lg shadow p-6">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-sm font-medium text-gray-500">Current Balance</h3>
              <CreditCard className="h-5 w-5 text-gray-400" />
            </div>
            <div className={`text-2xl font-bold ${
              supplier.current_balance > 0 ? 'text-red-600' : 
              supplier.current_balance < 0 ? 'text-green-600' : 
              'text-gray-900'
            }`}>
              ₹{Math.abs(supplier.current_balance).toFixed(2)}
            </div>
            {supplier.current_balance > 0 && (
              <p className="text-sm text-red-500 mt-1">Outstanding (Owed)</p>
            )}
            {supplier.current_balance < 0 && (
              <p className="text-sm text-green-500 mt-1">Advance Received</p>
            )}
            {supplier.current_balance === 0 && (
              <p className="text-sm text-gray-500 mt-1">No balance</p>
            )}
          </div>

          {/* Quick Stats */}
          <div className="bg-white rounded-lg shadow p-6">
            <h3 className="text-sm font-medium text-gray-900 mb-4">Quick Actions</h3>
            <div className="space-y-2">
              <Link
                to={`/purchase/suppliers/${id}/ledger`}
                className="flex items-center justify-between p-3 border border-gray-200 rounded-md hover:bg-gray-50"
              >
                <span className="text-sm text-gray-700">View Ledger</span>
                <FileText className="h-4 w-4 text-gray-400" />
              </Link>
              <Link
                to={`/purchase/orders?supplier=${id}`}
                className="flex items-center justify-between p-3 border border-gray-200 rounded-md hover:bg-gray-50"
              >
                <span className="text-sm text-gray-700">Purchase Orders</span>
                <TrendingUp className="h-4 w-4 text-gray-400" />
              </Link>
            </div>
          </div>

          {/* Metadata */}
          <div className="bg-white rounded-lg shadow p-6">
            <h3 className="text-sm font-medium text-gray-900 mb-4">Metadata</h3>
            <div className="space-y-3">
              <div className="flex items-start">
                <Calendar className="h-4 w-4 text-gray-400 mt-0.5" />
                <div className="ml-2">
                  <p className="text-xs text-gray-500">Created</p>
                  <p className="text-sm text-gray-900">
                    {formatIndianDate(supplier.created_at)}
                  </p>
                </div>
              </div>
              <div className="flex items-start">
                <Calendar className="h-4 w-4 text-gray-400 mt-0.5" />
                <div className="ml-2">
                  <p className="text-xs text-gray-500">Last Updated</p>
                  <p className="text-sm text-gray-900">
                    {formatIndianDate(supplier.updated_at)}
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      )}
    </div>
  );
};

export default SupplierDetailsPage;
