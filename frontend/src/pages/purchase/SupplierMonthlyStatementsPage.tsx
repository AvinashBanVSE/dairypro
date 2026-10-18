import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { 
  Plus, 
  Search, 
  Eye,
  FileText,
  CheckCircle,
  Clock,
  AlertCircle
} from 'lucide-react';
import { Link } from 'react-router-dom';
import apiService from '@/services/api';
import { useAuthStore } from '@/store/authStore';
import toast from 'react-hot-toast';
import { formatIndianDate } from '@/lib/dateUtils';


interface SupplierMonthlyStatement {
  id: string;
  statement_number: string;
  statement_month: string;
  statement_date: string;
  period_start: string;
  period_end: string;
  opening_balance: number;
  total_purchases: number;
  total_payments: number;
  total_adjustments: number;
  closing_balance: number;
  status: string;
  status_description: string;
  status_badge_color: string;
  generated_at: string;
  sent_at?: string;
  acknowledged_at?: string;
  paid_at?: string;
  notes?: string;
  supplier: {
    id: string;
    name: string;
    supplier_code: string;
    supplier_type: string;
  };
  total_payments_made: number;
  remaining_balance: number;
  is_fully_paid: boolean;
}

const SupplierMonthlyStatementsPage: React.FC = () => {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore();
  const requiresBusinessContext = isPortalOwner || isBusinessOwner;
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true;
  
  const [searchTerm, setSearchTerm] = useState('');
  const [selectedMonth, setSelectedMonth] = useState('');
  const [selectedStatus, setSelectedStatus] = useState('');
  const [showGenerateModal, setShowGenerateModal] = useState(false);
  const [generateMonth, setGenerateMonth] = useState('');

  const queryClient = useQueryClient();

  // Fetch monthly statements
  const { data: statements, isLoading } = useQuery({
    queryKey: ['supplier-monthly-statements', { search: searchTerm, month: selectedMonth, status: selectedStatus, selectedBusinessId, selectedBranchId }],
    queryFn: async () => {
      const params: any = {};
      if (searchTerm) params.search = searchTerm;
      if (selectedMonth) params.month = selectedMonth;
      if (selectedStatus) params.status = selectedStatus;
      
      const response = await apiService.get('/supplier-monthly/statements', params);
      return response;
    },
    enabled: hasBusinessContext,
    retry: false,
  });


  // Generate all statements mutation
  const generateAllStatementsMutation = useMutation({
    mutationFn: async (data: { month: string }) => {
      const response = await apiService.post('/supplier-monthly/statements/generate-all', data);
      return response;
    },
    onSuccess: (data: any) => {
      toast.success(data.message || 'Monthly statements generated successfully');
      queryClient.invalidateQueries({ queryKey: ['supplier-monthly-statements'] });
    },
    onError: (error: any) => {
      const errorMessage = error.response?.data?.message || 'Failed to generate monthly statements';
      toast.error(errorMessage);
    },
  });

  const handleGenerateAll = () => {
    if (!generateMonth) {
      toast.error('Please select a month');
      return;
    }

    if (window.confirm(`Generate monthly statements for all suppliers for ₹{generateMonth}?`)) {
      generateAllStatementsMutation.mutate({ month: generateMonth });
      setShowGenerateModal(false);
    }
  };

  const getStatusIcon = (status: string) => {
    switch (status) {
      case 'draft':
        return <FileText className="h-4 w-4" />;
      case 'generated':
        return <CheckCircle className="h-4 w-4" />;
      case 'sent':
        return <Clock className="h-4 w-4" />;
      case 'acknowledged':
        return <CheckCircle className="h-4 w-4" />;
      case 'paid':
        return <CheckCircle className="h-4 w-4" />;
      default:
        return <AlertCircle className="h-4 w-4" />;
    }
  };

  const getBalanceColor = (balance: number) => {
    if (balance > 0) return 'text-red-600';
    if (balance < 0) return 'text-green-600';
    return 'text-gray-600';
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
          <h1 className="text-3xl font-bold text-gray-900">Supplier Monthly Statements</h1>
          <p className="text-gray-600">Manage monthly billing statements for suppliers</p>
        </div>
        <div className="flex gap-3">
          <button
            onClick={() => setShowGenerateModal(true)}
            className="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
          >
            <Plus className="h-4 w-4 mr-2" />
            Generate Statements
          </button>
        </div>
      </div>

      {/* Filters */}
      <div className="bg-white rounded-lg shadow p-6">
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div className="relative">
            <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-gray-400" />
            <input
              type="text"
              placeholder="Search statements..."
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            />
          </div>
          <div>
            <input
              type="month"
              value={selectedMonth}
              onChange={(e) => setSelectedMonth(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            />
          </div>
          <select
            value={selectedStatus}
            onChange={(e) => setSelectedStatus(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
          >
            <option value="">All Status</option>
            <option value="draft">Draft</option>
            <option value="generated">Generated</option>
            <option value="sent">Sent</option>
            <option value="acknowledged">Acknowledged</option>
            <option value="paid">Paid</option>
          </select>
          <button
            onClick={() => {
              setSearchTerm('');
              setSelectedMonth('');
              setSelectedStatus('');
            }}
            className="px-4 py-2 border border-gray-300 rounded-md hover:bg-gray-50 focus:ring-2 focus:ring-blue-500"
          >
            Clear Filters
          </button>
        </div>
      </div>

      {/* Statements Table */}
      <div className="bg-white rounded-lg shadow">
        <div className="px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-medium text-gray-900">Monthly Statements ({(statements as any)?.data?.total || 0})</h3>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full divide-y divide-gray-200">
            <thead className="bg-gray-50">
              <tr>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statement</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Supplier</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Period</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amounts</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody className="bg-white divide-y divide-gray-200">
              {(statements as any)?.data?.data?.map((statement: SupplierMonthlyStatement) => (
                <tr key={statement.id} className="hover:bg-gray-50">
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div>
                      <div className="font-medium text-gray-900">{statement.statement_number}</div>
                      <div className="text-sm text-gray-500">{statement.statement_month}</div>
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div>
                      <div className="font-medium text-gray-900">{statement.supplier.name}</div>
                      <div className="text-sm text-gray-500">{statement.supplier.supplier_code}</div>
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="text-sm text-gray-900">
                      {formatIndianDate(statement.period_start)} - {formatIndianDate(statement.period_end)}
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <div className="space-y-1">
                      <div className="text-sm">
                        <span className="text-gray-500">Opening:</span>
                        <span className={`ml-1 font-medium ${getBalanceColor(statement.opening_balance)}`}>
                          ₹{Math.abs(statement.opening_balance).toFixed(2)}
                        </span>
                      </div>
                      <div className="text-sm">
                        <span className="text-gray-500">Purchases:</span>
                        <span className="ml-1 font-medium text-red-600">
                          ₹{statement.total_purchases.toFixed(2)}
                        </span>
                      </div>
                      <div className="text-sm">
                        <span className="text-gray-500">Payments:</span>
                        <span className="ml-1 font-medium text-green-600">
                          ₹{statement.total_payments.toFixed(2)}
                        </span>
                      </div>
                      <div className="text-sm font-bold">
                        <span className="text-gray-500">Closing:</span>
                        <span className={`ml-1 ${getBalanceColor(statement.closing_balance)}`}>
                          ₹{Math.abs(statement.closing_balance).toFixed(2)}
                        </span>
                      </div>
                    </div>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap">
                    <span className={`inline-flex items-center px-2 py-1 text-xs font-semibold rounded-full ₹{statement.status_badge_color}`}>
                      {getStatusIcon(statement.status)}
                      <span className="ml-1">{statement.status_description}</span>
                    </span>
                  </td>
                  <td className="px-6 py-4 whitespace-nowrap text-sm font-medium">
                    <div className="flex items-center space-x-2">
                      <Link
                        to={`/purchase/suppliers/monthly-statements/${statement.id}`}
                        className="text-blue-600 hover:text-blue-900"
                        title="View statement details and manage payments"
                      >
                        <Eye className="h-4 w-4" />
                      </Link>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Generate Modal */}
      {showGenerateModal && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
          <div className="bg-white rounded-xl shadow-2xl max-w-md w-full">
            <div className="p-6 border-b border-gray-200">
              <h3 className="text-lg font-semibold text-gray-900">Generate Monthly Statements</h3>
            </div>
            <div className="p-6 space-y-4">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Select Month
                </label>
                <input
                  type="month"
                  value={generateMonth}
                  onChange={(e) => setGenerateMonth(e.target.value)}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                />
              </div>
            </div>
            <div className="px-6 py-4 bg-gray-50 flex justify-end space-x-3">
              <button
                onClick={() => setShowGenerateModal(false)}
                className="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50"
              >
                Cancel
              </button>
              <button
                onClick={handleGenerateAll}
                disabled={generateAllStatementsMutation.isPending}
                className="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 disabled:opacity-50"
              >
                {generateAllStatementsMutation.isPending ? 'Generating...' : 'Generate All'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default SupplierMonthlyStatementsPage;
