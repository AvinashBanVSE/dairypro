import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import apiService from '@/services/api';
import { useAuthStore } from '@/store/authStore';
import { ApiResponse, PaginatedResponse } from '@/types';
import { 
  Plus, 
  Search, 
  Eye,
  Edit,
  Trash2,
  CheckCircle,
  XCircle,
  Clock
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { formatIndianDate } from '@/lib/dateUtils';

 
interface GoodsReceipt {
  id: string;
  receipt_number: string;
  purchase_order_id?: string;
  supplier_id: string;
  supplier_name: string;
  status: 'pending' | 'processed' | 'cancelled';
  total_amount: number;
  receipt_date: string;
  created_at: string;
}

const GoodsReceiptsPage: React.FC = () => {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner, canActInBranch } = useAuthStore();
  const requiresBusinessContext = isPortalOwner || isBusinessOwner;
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true;
  
  const [searchTerm, setSearchTerm] = useState('');
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [fromDate, setFromDate] = useState('');
  const [toDate, setToDate] = useState('');

  const queryClient = useQueryClient();

  // Fetch goods receipts
  const { data: receipts, isLoading } = useQuery<ApiResponse<PaginatedResponse<GoodsReceipt>>>(
    {
      queryKey: ['goods-receipts', { search: searchTerm, status: statusFilter, from: fromDate, to: toDate, selectedBusinessId, selectedBranchId }],
      queryFn: async () => {
        const params: any = {}
        if (searchTerm) params.search = searchTerm
        if (statusFilter !== 'all') params.status = statusFilter
        if (fromDate) params.from_date = fromDate
        if (toDate) params.to_date = toDate
        const response = await apiService.get<PaginatedResponse<GoodsReceipt>>('/goods-receipts', params)
        return response
      },
      enabled: hasBusinessContext,
      retry: false,
    },
  );
  const deleteReceiptMutation = useMutation({
    mutationFn: async (id: string) => {
      await apiService.delete(`/goods-receipts/${id}`)
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['goods-receipts'] });
    },
  });

  const handleDelete = (receipt: GoodsReceipt) => {
    if (window.confirm(`Are you sure you want to delete receipt ${receipt.receipt_number}?`)) {
      deleteReceiptMutation.mutate(receipt.id);
    }
  }

  const getStatusBadge = (status: string) => {
    const variants = {
      pending: 'bg-yellow-100 text-yellow-800',
      processed: 'bg-green-100 text-green-800',
      cancelled: 'bg-red-100 text-red-800'
    } as const;
    
    return (
      <span className={`inline-flex px-2 py-1 text-xs font-semibold rounded-full ${
        variants[status as keyof typeof variants] || 'bg-gray-100 text-gray-800'
      }`}>
        {status.toUpperCase()}
      </span>
    );
  };

  const getStatusIcon = (status: string) => {
    switch (status) {
      case 'pending': return <Clock className="h-4 w-4" />;
      case 'processed': return <CheckCircle className="h-4 w-4" />;
      case 'cancelled': return <XCircle className="h-4 w-4" />;
      default: return <Clock className="h-4 w-4" />;
    }
  };

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900">Goods Receipts</h1>
          <p className="text-gray-600">Manage received goods and track inventory</p>
        </div>
        {canActInBranch() && (
        <Link
          to="/purchase/receipts/new"
          className="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
        >
          <Plus className="h-4 w-4 mr-2" />
          New Goods Receipt
        </Link>
        )}
      </div>

      {/* Filters */}
      <div className="bg-white rounded-lg shadow p-6">
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div className="relative">
            <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-gray-400" />
            <input
              type="text"
              placeholder="Search receipts..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            />
          </div>
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          >
            <option value="all">All Status</option>
            <option value="pending">Pending</option>
            <option value="processed">Processed</option>
            <option value="cancelled">Cancelled</option>
          </select>
          <input
            type="date"
            placeholder="From Date"
            value={fromDate}
            onChange={(e) => setFromDate(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          />
          <input
            type="date"
            placeholder="To Date"
            value={toDate}
            onChange={(e) => setToDate(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          />
        </div>
      </div>

      {/* Receipts Table */}
      <div className="bg-white rounded-lg shadow">
        <div className="px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-medium text-gray-900">Goods Receipts ({receipts?.data?.total || 0})</h3>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full divide-y divide-gray-200">
            <thead className="bg-gray-50">
              <tr>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Receipt</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Supplier</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody className="bg-white divide-y divide-gray-200">
              {receipts?.data?.data?.map((receipt: GoodsReceipt) => (
                <tr key={receipt.id} className="hover:bg-gray-50">
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div>
                      <div className="font-medium text-gray-900">{receipt.receipt_number}</div>
                      <div className="text-sm text-gray-500">#{receipt.id.slice(-8)}</div>
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="font-medium text-gray-900">{receipt.supplier_name}</div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="font-medium text-gray-900">₹{receipt.total_amount.toFixed(2)}</div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="flex items-center">
                      {getStatusIcon(receipt.status)}
                      <span className="ml-2">
                        {getStatusBadge(receipt.status)}
                      </span>
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="text-sm text-gray-900">
                      {formatIndianDate(receipt.receipt_date)}
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap text-sm font-medium">
                    <div className="flex items-center space-x-2">
                      <Link
                        to={`/purchase/receipts/${receipt.id}`}
                        className="text-blue-600 hover:text-blue-900"
                      >
                        <Eye className="h-4 w-4" />
                      </Link>
                      {receipt.status === 'pending' ? (
                        <Link
                          to={`/purchase/receipts/${receipt.id}/edit`}
                          className="text-indigo-600 hover:text-indigo-900"
                          title="Edit (pending only)"
                        >
                          <Edit className="h-4 w-4" />
                        </Link>
                      ) : (
                        <span
                          className="cursor-not-allowed text-gray-300"
                          title={`Receipt is ${receipt.status} — cannot be edited. View only.`}
                        >
                          <Edit className="h-4 w-4" />
                        </span>
                      )}
                      <button
                        onClick={() => handleDelete(receipt)}
                        disabled={deleteReceiptMutation.isPending}
                        className="text-red-600 hover:text-red-900 disabled:opacity-50"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};

export default GoodsReceiptsPage;
