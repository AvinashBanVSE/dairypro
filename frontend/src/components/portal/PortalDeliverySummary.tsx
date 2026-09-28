import React from 'react';
import { Truck, Building2, Store, ArrowRight } from 'lucide-react';
import { useAuthStore } from '@/store/authStore';

interface BranchData {
  business_id: string;
  business_name: string;
  business_code: string;
  branch_id: string;
  branch_name: string;
  branch_code: string;
  total_deliveries: number;
  pending: number;
  assigned: number;
  in_transit: number;
  delivered: number;
  failed: number;
  cancelled: number;
  today_deliveries: number;
}

interface PortalDeliverySummaryProps {
  data: {
    mode: string;
    data: BranchData[];
    total_businesses: number;
    total_branches: number;
    grand_total: {
      total_deliveries: number;
      pending: number;
      assigned: number;
      in_transit: number;
      delivered: number;
      failed: number;
      cancelled: number;
      today: number;
    };
  };
}

export const PortalDeliverySummary: React.FC<PortalDeliverySummaryProps> = ({ data }) => {
  const { setBusinessContext, setBranchContext } = useAuthStore();

  // Group by business
  const businessGroups = data.data.reduce((acc, branch) => {
    if (!acc[branch.business_id]) {
      acc[branch.business_id] = {
        businessName: branch.business_name,
        businessCode: branch.business_code,
        branches: []
      };
    }
    acc[branch.business_id].branches.push(branch);
    return acc;
  }, {} as Record<string, { businessName: string; businessCode: string; branches: BranchData[] }>);

  const handleBranchClick = (businessId: string, branchId: string) => {
    setBusinessContext(businessId);
    setBranchContext(branchId);
  };

  const getStatusColor = (status: string) => {
    const colors: Record<string, string> = {
      pending: 'bg-yellow-100 text-yellow-800',
      assigned: 'bg-blue-100 text-blue-800',
      in_transit: 'bg-purple-100 text-purple-800',
      delivered: 'bg-green-100 text-green-800',
      failed: 'bg-red-100 text-red-800',
      cancelled: 'bg-gray-100 text-gray-800'
    };
    return colors[status] || 'bg-gray-100 text-gray-800';
  };

  return (
    <div className="space-y-6">
      {/* Platform Summary */}
      <div className="bg-gradient-to-r from-blue-50 to-green-50 rounded-lg p-6 border border-blue-200">
        <div className="flex items-center gap-3 mb-4">
          <div className="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
            <Truck className="w-6 h-6 text-blue-600" />
          </div>
          <div>
            <h2 className="text-xl font-semibold text-gray-900">Platform Deliveries Overview</h2>
            <p className="text-sm text-gray-600">All deliveries across businesses</p>
          </div>
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
          <div className="bg-white rounded-lg p-3 shadow-sm">
            <p className="text-xs text-gray-600 mb-1">Today</p>
            <p className="text-2xl font-bold text-blue-600">{data.grand_total.today}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm">
            <p className="text-xs text-gray-600 mb-1">Pending</p>
            <p className="text-2xl font-bold text-yellow-600">{data.grand_total.pending}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm">
            <p className="text-xs text-gray-600 mb-1">Assigned</p>
            <p className="text-2xl font-bold text-blue-600">{data.grand_total.assigned}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm">
            <p className="text-xs text-gray-600 mb-1">In Transit</p>
            <p className="text-2xl font-bold text-purple-600">{data.grand_total.in_transit}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm">
            <p className="text-xs text-gray-600 mb-1">Delivered</p>
            <p className="text-2xl font-bold text-green-600">{data.grand_total.delivered}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm">
            <p className="text-xs text-gray-600 mb-1">Failed</p>
            <p className="text-2xl font-bold text-red-600">{data.grand_total.failed}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm">
            <p className="text-xs text-gray-600 mb-1">Cancelled</p>
            <p className="text-2xl font-bold text-gray-600">{data.grand_total.cancelled}</p>
          </div>
        </div>
      </div>

      {/* Business Breakdown */}
      <div className="space-y-4">
        {Object.entries(businessGroups).map(([businessId, group]) => (
          <div key={businessId} className="bg-white rounded-lg border border-gray-200 overflow-hidden">
            <div className="bg-gray-50 px-6 py-4 border-b border-gray-200">
              <div className="flex items-center gap-3">
                <Building2 className="w-5 h-5 text-gray-600" />
                <h3 className="font-semibold text-gray-900">{group.businessName}</h3>
              </div>
            </div>

            <div className="p-4 space-y-3">
              {group.branches.map((branch) => (
                <button
                  key={branch.branch_id}
                  onClick={() => handleBranchClick(businessId, branch.branch_id)}
                  className="w-full flex items-center justify-between p-4 border border-gray-200 rounded-lg hover:border-blue-500 hover:bg-blue-50 transition-colors text-left group"
                >
                  <div className="flex items-center gap-3 flex-1">
                    <Store className="w-5 h-5 text-gray-600 group-hover:text-blue-600" />
                    <div>
                      <p className="font-medium text-gray-900">{branch.branch_name}</p>
                      <p className="text-sm text-gray-600">{branch.branch_code}</p>
                    </div>
                  </div>

                  <div className="flex items-center gap-2 flex-wrap justify-end">
                    <span className={`px-2 py-1 rounded text-xs font-medium ${getStatusColor('today')}`}>
                      Today: {branch.today_deliveries}
                    </span>
                    <span className={`px-2 py-1 rounded text-xs font-medium ${getStatusColor('pending')}`}>
                      P: {branch.pending}
                    </span>
                    <span className={`px-2 py-1 rounded text-xs font-medium ${getStatusColor('delivered')}`}>
                      D: {branch.delivered}
                    </span>
                    <ArrowRight className="w-5 h-5 text-gray-400 group-hover:text-blue-600 ml-2" />
                  </div>
                </button>
              ))}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
};

export default PortalDeliverySummary;
