import React from 'react';
import { useQuery } from '@tanstack/react-query';
import apiService from '@/services/api';
import { useAuthStore } from '@/store/authStore';

import { 
  Package, 
  ShoppingCart, 
  Truck, 
  Factory, 
  CreditCard, 
  AlertCircle
} from 'lucide-react';
import { Link } from 'react-router-dom';

const PurchaseDashboard: React.FC = () => {
  const { selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner } = useAuthStore()
  const requiresBusinessContext = isPortalOwner || isBusinessOwner
  const hasBusinessContext = requiresBusinessContext ? !!selectedBusinessId : true
  // Fetch purchase statistics
  const { data: stats, isLoading } = useQuery<any>({
    queryKey: ['purchase-stats', selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      const response = await apiService.get('/purchase-orders/statistics');
      return response.data;
    },
    enabled: hasBusinessContext,
    retry: false,
  });

  const { data: supplierStats } = useQuery<any>({
    queryKey: ['supplier-stats', selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      const response = await apiService.get('/suppliers/statistics');
      return response.data;
    },
    enabled: hasBusinessContext,
    retry: false,
  });

  const { data: receiptStats } = useQuery<any>({
    queryKey: ['receipt-stats', selectedBusinessId, selectedBranchId],
    queryFn: async () => {
      const response = await apiService.get('/goods-receipts/statistics');
      return response.data;
    },
    enabled: hasBusinessContext,
    retry: false,
  });

  if (isLoading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    );
  }

  const purchaseStats: any = stats ?? {};
  const supplierData: any = supplierStats ?? {};
  const receiptData: any = receiptStats ?? {};

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div>
          <h1 className="text-3xl font-bold text-gray-900">Purchase Management</h1>
          <p className="text-gray-600">Manage suppliers, purchase orders, and inventory procurement</p>
        </div>
        <div className="flex space-x-2">
          <Link
            to="/purchase/orders/new"
            className="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
          >
            New Purchase Order
          </Link>
          <Link
            to="/purchase/suppliers/new"
            className="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
          >
            Add Supplier
          </Link>
        </div>
      </div>

      {/* Quick Stats */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div className="bg-white rounded-lg shadow p-6">
          <div className="flex flex-row items-center justify-between space-y-0 pb-2">
            <h3 className="text-sm font-medium text-gray-500">Active Suppliers</h3>
            <Package className="h-4 w-4 text-gray-400" />
          </div>
          <div className="pt-2">
            <div className="text-2xl font-bold text-gray-900">{supplierData.active_suppliers || 0}</div>
            <p className="text-xs text-gray-500">
              {supplierData.total_suppliers || 0} total suppliers
            </p>
          </div>
        </div>

        <div className="bg-white rounded-lg shadow p-6">
          <div className="flex flex-row items-center justify-between space-y-0 pb-2">
            <h3 className="text-sm font-medium text-gray-500">Pending Orders</h3>
            <ShoppingCart className="h-4 w-4 text-gray-400" />
          </div>
          <div className="pt-2">
            <div className="text-2xl font-bold text-gray-900">{purchaseStats.pending_orders || 0}</div>
            <p className="text-xs text-gray-500">
              {purchaseStats.total_orders || 0} total orders
            </p>
          </div>
        </div>

        <div className="bg-white rounded-lg shadow p-6">
          <div className="flex flex-row items-center justify-between space-y-0 pb-2">
            <h3 className="text-sm font-medium text-gray-500">Pending Receipts</h3>
            <Truck className="h-4 w-4 text-gray-400" />
          </div>
          <div className="pt-2">
            <div className="text-2xl font-bold text-gray-900">{receiptData.pending_receipts || 0}</div>
            <p className="text-xs text-gray-500">
              {receiptData.total_receipts || 0} total receipts
            </p>
          </div>
        </div>

        <div className="bg-white rounded-lg shadow p-6">
          <div className="flex flex-row items-center justify-between space-y-0 pb-2">
            <h3 className="text-sm font-medium text-gray-500">Outstanding Balance</h3>
            <CreditCard className="h-4 w-4 text-gray-400" />
          </div>
          <div className="pt-2">
            <div className="text-2xl font-bold text-gray-900">
              ₹{supplierData.outstanding_balance || 0}
            </div>
            <p className="text-xs text-gray-500">
              Amount owed to suppliers
            </p>
          </div>
        </div>
      </div>

      {/* Quick Actions */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <div className="bg-white rounded-lg shadow p-6">
          <div className="flex items-center space-x-2 mb-4">
            <ShoppingCart className="h-5 w-5 text-blue-600" />
            <h3 className="text-lg font-medium text-gray-900">Purchase Orders</h3>
          </div>
          <div className="space-y-2 mb-4">
            <div className="flex justify-between">
              <span className="text-sm text-gray-600">Draft</span>
              <span className="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">
                {purchaseStats.draft_orders || 0}
              </span>
            </div>
            <div className="flex justify-between">
              <span className="text-sm text-gray-600">Sent</span>
              <span className="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                {purchaseStats.sent_orders || 0}
              </span>
            </div>
            <div className="flex justify-between">
              <span className="text-sm text-gray-600">Confirmed</span>
              <span className="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">
                {purchaseStats.confirmed_orders || 0}
              </span>
            </div>
          </div>
          <Link
            to="/purchase/orders"
            className="w-full inline-flex justify-center items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
          >
            Manage Orders
          </Link>
        </div>

        <div className="bg-white rounded-lg shadow p-6">
          <div className="flex items-center space-x-2 mb-4">
            <Truck className="h-5 w-5 text-green-600" />
            <h3 className="text-lg font-medium text-gray-900">Goods Receipts</h3>
          </div>
          <div className="space-y-2 mb-4">
            <div className="flex justify-between">
              <span className="text-sm text-gray-600">Pending</span>
              <span className="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">
                {receiptData.pending_receipts || 0}
              </span>
            </div>
            <div className="flex justify-between">
              <span className="text-sm text-gray-600">Processed</span>
              <span className="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">
                {receiptData.processed_receipts || 0}
              </span>
            </div>
          </div>
          <Link
            to="/purchase/receipts"
            className="w-full inline-flex justify-center items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500"
          >
            Manage Receipts
          </Link>
        </div>

        <div className="bg-white rounded-lg shadow p-6">
          <div className="flex items-center space-x-2 mb-4">
            <Factory className="h-5 w-5 text-purple-600" />
            <h3 className="text-lg font-medium text-gray-900">Raw Material Processing</h3>
          </div>
          <div className="space-y-2 mb-4">
            <div className="flex justify-between">
              <span className="text-sm text-gray-600">Pending Processing</span>
              <span className="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                0
              </span>
            </div>
            <div className="flex justify-between">
              <span className="text-sm text-gray-600">Completed</span>
              <span className="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">
                0
              </span>
            </div>
          </div>
          <Link
            to="/purchase/processing"
            className="w-full inline-flex justify-center items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-purple-600 hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-purple-500"
          >
            Manage Processing
          </Link>
        </div>
      </div>

      {/* Recent Activity */}
      <div className="bg-white rounded-lg shadow">
        <div className="px-6 py-4 border-b border-gray-200">
          <h3 className="text-lg font-medium text-gray-900">Recent Activity</h3>
        </div>
        <div className="p-6">
          <div className="text-center text-gray-500 py-8">
            <AlertCircle className="h-12 w-12 mx-auto mb-4 text-gray-400" />
            <p>No recent activity to display</p>
          </div>
        </div>
      </div>
    </div>
  );
};

export default PurchaseDashboard;