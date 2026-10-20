import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { 
  Plus, 
  Search, 
  Edit, 
  Trash2, 
  Eye, 
  Phone, 
  Mail
} from 'lucide-react';
import { Link } from 'react-router-dom';
import apiService from '@/services/api';
import { useAuthStore } from '@/store/authStore';
import toast from 'react-hot-toast';

interface Supplier {
  id: string;
  supplier_code: string;
  name: string;
  contact_person?: string;
  phone: string;
  email?: string;
  address: string;
  supplier_type: 'farmer' | 'branded_company' | 'other';
  payment_terms: 'cash' | 'credit' | 'advance';
  credit_days: number;
  credit_limit?: number;
  current_balance: number;
  is_active: boolean;
  created_at: string;
}

const SuppliersPage: React.FC = () => {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, canActInBranch } = useAuthStore();
  
  // Check if in Portal Mode (Portal Owner with no business selected)
  const isPortalMode = isPortalOwner && !selectedBusinessId;
  
  // Add Supplier button requires branch context (owner must be in Branch Mode;
  // non-owner roles are inherently bound to their own branch)
  const hasBranchContext = canActInBranch();
  
  const [searchTerm, setSearchTerm] = useState('');
  const [supplierType, setSupplierType] = useState<string>('all');
  const [paymentTerms, setPaymentTerms] = useState<string>('all');

  const queryClient = useQueryClient();

  // Fetch suppliers
  const {
    data: suppliers,
    isLoading: loadingSuppliers,
  } = useQuery({
    queryKey: ['suppliers', { selectedBusinessId, selectedBranchId, searchTerm, supplierType, paymentTerms }],
    queryFn: async () => {
      const params: any = {};
      
      // Portal Mode: No params needed, backend will return all suppliers
      // Business Mode: If business selected but no branch selected, fetch all branches
      if (!isPortalMode && selectedBusinessId && !selectedBranchId) {
        params.all_branches = 'true';
      }
      
      // Add filter parameters to API request
      if (searchTerm) {
        params.search = searchTerm;
      }
      if (supplierType !== 'all') {
        params.supplier_type = supplierType;
      }
      if (paymentTerms !== 'all') {
        params.payment_terms = paymentTerms;
      }
      
      const response = await apiService.get('/suppliers', params);
      // Return the full paginated response structure: { data: [...], meta: { total: ... } }
      return response.data;
    },
    enabled: true, // Enable for all modes including Portal Mode
    retry: false,
  });

  // Delete supplier mutation
  const deleteSupplierMutation = useMutation({
    mutationFn: async (id: string) => {
      const response = await apiService.delete(`/suppliers/${id}`);
      return response;
    },
    onSuccess: (data: any) => {
      toast.success(data.message || 'Supplier deleted successfully');
      queryClient.invalidateQueries({ queryKey: ['suppliers'] });
      queryClient.invalidateQueries({ queryKey: ['supplier-stats'] });
    },
    onError: (error: any) => {
      const errorMessage = error.response?.data?.message || 'Failed to delete supplier';
      toast.error(errorMessage);
    },
  });

  const handleDelete = (supplier: Supplier) => {
    if (window.confirm(`Are you sure you want to delete ${supplier.name}?`)) {
      deleteSupplierMutation.mutate(supplier.id);
    }
  };

  const getSupplierTypeBadge = (type: string) => {
    const variants = {
      farmer: 'bg-blue-100 text-blue-800',
      branded_company: 'bg-gray-100 text-gray-800',
      other: 'bg-yellow-100 text-yellow-800'
    } as const;
    
    return (
      <span className={`inline-flex px-2 py-1 text-xs font-semibold rounded-full ${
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
      <span className={`inline-flex px-2 py-1 text-xs font-semibold rounded-full ${
        variants[terms as keyof typeof variants] || 'bg-gray-100 text-gray-800'
      }`}>
        {terms.toUpperCase()}
      </span>
    );
  };

  const getBalanceColor = (balance: number) => {
    if (balance > 0) return 'text-red-600';
    if (balance < 0) return 'text-green-600';
    return 'text-gray-600';
  };

  if (loadingSuppliers) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex justify-between items-center">
        <div>
          <h1 className="text-2xl font-bold">Suppliers</h1>
          <p className="text-gray-600">Manage your suppliers and their payment terms</p>
        </div>
        <Link
          to="/purchase/suppliers/new"
          className={`inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium ${
            !hasBranchContext ? 'pointer-events-none opacity-50' : 'text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500'
          }`}
        >
          <Plus className="h-4 w-4 mr-2" />
          Add Supplier
        </Link>
      </div>

      {(
        <>
          {/* Filters */}
          <div className="bg-white rounded-lg shadow p-6">
            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
              <div className="relative">
                <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-gray-400" />
                <input
                  type="text"
                  placeholder="Search suppliers..."
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                />
              </div>
              <select
                value={supplierType}
                onChange={(e) => setSupplierType(e.target.value)}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              >
                <option value="all">All Types</option>
                <option value="farmer">Farmer</option>
                <option value="branded_company">Branded Company</option>
                <option value="other">Other</option>
              </select>
              <select
                value={paymentTerms}
                onChange={(e) => setPaymentTerms(e.target.value)}
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              >
                <option value="all">All Terms</option>
                <option value="cash">Cash</option>
                <option value="credit">Credit</option>
                <option value="advance">Advance</option>
              </select>
              <button
                onClick={() => {
                  setSearchTerm('');
                  setSupplierType('all');
                  setPaymentTerms('all');
                }}
                className="px-4 py-2 border border-gray-300 rounded-md hover:bg-gray-50 focus:ring-2 focus:ring-blue-500"
              >
                Clear Filters
              </button>
            </div>
          </div>

          {/* Suppliers Table */}
          <div className="bg-white rounded-lg shadow">
            <div className="px-6 py-4 border-b border-gray-200">
              <h3 className="text-lg font-medium text-gray-900">Suppliers ({(suppliers as any)?.meta?.total ?? (suppliers as any)?.data?.length ?? 0})</h3>
            </div>
            <div className="overflow-x-auto">
              <table className="min-w-full divide-y divide-gray-200">
                <thead className="bg-gray-50">
                  <tr>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Supplier</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contact</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Terms</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                  </tr>
                </thead>
                <tbody className="bg-white divide-y divide-gray-200">
                  {((suppliers as any)?.data || []).map((supplier: Supplier) => (
                    <tr key={supplier.id} className="hover:bg-gray-50">
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div>
                          <div className="font-medium text-gray-900">{supplier.name}</div>
                          <div className="text-sm text-gray-500">{supplier.supplier_code}</div>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="space-y-1">
                          <div className="flex items-center space-x-2">
                            <Phone className="h-3 w-3" />
                            <span className="text-sm text-gray-900">{supplier.phone}</span>
                          </div>
                          {supplier.email && (
                            <div className="flex items-center space-x-2">
                              <Mail className="h-3 w-3" />
                              <span className="text-sm text-gray-900">{supplier.email}</span>
                            </div>
                          )}
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        {getSupplierTypeBadge(supplier.supplier_type)}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div>
                          {getPaymentTermsBadge(supplier.payment_terms)}
                          {supplier.payment_terms === 'credit' && (
                            <div className="text-xs text-gray-500 mt-1">
                              {supplier.credit_days} days
                            </div>
                          )}
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className={`font-medium ${getBalanceColor(supplier.current_balance)}`}>
                          ₹{Math.abs(supplier.current_balance).toFixed(2)}
                          {supplier.current_balance > 0 && (
                            <span className="text-xs text-red-500 ml-1">(Owed)</span>
                          )}
                          {supplier.current_balance < 0 && (
                            <span className="text-xs text-green-500 ml-1">(Advance)</span>
                          )}
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <span className={`inline-flex px-2 py-1 text-xs font-semibold rounded-full ${
                          supplier.is_active 
                            ? 'bg-green-100 text-green-800' 
                            : 'bg-gray-100 text-gray-800'
                        }`}>
                          {supplier.is_active ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm font-medium">
                        <div className="flex items-center space-x-2">
                          <Link
                            to={`/purchase/suppliers/${supplier.id}`}
                            className="text-blue-600 hover:text-blue-900"
                          >
                            <Eye className="h-4 w-4" />
                          </Link>
                          <Link
                            to={`/purchase/suppliers/${supplier.id}/edit`}
                            className="text-indigo-600 hover:text-indigo-900"
                          >
                            <Edit className="h-4 w-4" />
                          </Link>
                          <button
                            onClick={() => handleDelete(supplier)}
                            disabled={deleteSupplierMutation.isPending}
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
        </>
      )}
    </div>
  );
};

export default SuppliersPage;
