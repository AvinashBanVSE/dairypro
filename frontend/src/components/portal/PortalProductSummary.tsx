import React from 'react';
import { Package, Building2, Store, ArrowRight } from 'lucide-react';
import { useAuthStore } from '@/store/authStore';

interface BranchData {
  business_id: string;
  business_name: string;
  business_code: string;
  branch_id: string;
  branch_name: string;
  branch_code: string;
  total_products: number;
  active_products: number;
  inactive_products: number;
}

interface PortalProductSummaryProps {
  data: {
    mode: string;
    data: BranchData[];
    total_businesses: number;
    total_branches: number;
    grand_total: {
      total_products: number;
      active: number;
      inactive: number;
    };
  };
}

export const PortalProductSummary: React.FC<PortalProductSummaryProps> = ({ data }) => {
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

  const handleBusinessClick = (businessId: string) => {
    setBusinessContext(businessId);
  };

  const handleBranchClick = (businessId: string, branchId: string) => {
    setBusinessContext(businessId);
    setBranchContext(branchId);
  };

  return (
    <div className="space-y-6">
      {/* Platform Summary */}
      <div className="bg-gradient-to-r from-purple-50 to-blue-50 rounded-lg p-6 border border-purple-200">
        <div className="flex items-center gap-3 mb-4">
          <div className="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center">
            <Package className="w-6 h-6 text-purple-600" />
          </div>
          <div>
            <h2 className="text-xl font-semibold text-gray-900">Platform Products Overview</h2>
            <p className="text-sm text-gray-600">Viewing all businesses</p>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Total Products</p>
            <p className="text-3xl font-bold text-gray-900">{data.grand_total.total_products}</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Active</p>
            <p className="text-3xl font-bold text-green-600">{data.grand_total.active}</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Businesses</p>
            <p className="text-3xl font-bold text-blue-600">{data.total_businesses}</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Branches</p>
            <p className="text-3xl font-bold text-purple-600">{data.total_branches}</p>
          </div>
        </div>
      </div>

      {/* Business Breakdown */}
      <div className="space-y-4">
        {Object.entries(businessGroups).map(([businessId, group]) => {
          const businessTotal = group.branches.reduce((sum, b) => sum + b.total_products, 0);
          // Active products count used for display
          void group.branches.reduce((sum, b) => sum + b.active_products, 0);

          return (
            <div key={businessId} className="bg-white rounded-lg border border-gray-200 overflow-hidden">
              {/* Business Header */}
              <div className="bg-gray-50 px-6 py-4 border-b border-gray-200">
                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-3">
                    <Building2 className="w-5 h-5 text-gray-600" />
                    <div>
                      <h3 className="font-semibold text-gray-900">{group.businessName}</h3>
                      <p className="text-sm text-gray-600">{group.businessCode}</p>
                    </div>
                  </div>
                  <div className="text-right">
                    <p className="text-2xl font-bold text-gray-900">{businessTotal}</p>
                    <p className="text-sm text-gray-600">products</p>
                  </div>
                </div>
              </div>

              {/* Branches */}
              <div className="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
                {group.branches.map((branch) => (
                  <button
                    key={branch.branch_id}
                    onClick={() => handleBranchClick(businessId, branch.branch_id)}
                    className="flex items-center justify-between p-4 border border-gray-200 rounded-lg hover:border-blue-500 hover:bg-blue-50 transition-colors text-left group"
                  >
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-blue-100 transition-colors">
                        <Store className="w-5 h-5 text-gray-600 group-hover:text-blue-600" />
                      </div>
                      <div>
                        <p className="font-medium text-gray-900">{branch.branch_name}</p>
                        <p className="text-sm text-gray-600">{branch.branch_code}</p>
                      </div>
                    </div>
                    <div className="flex items-center gap-4">
                      <div className="text-right">
                        <p className="text-lg font-semibold text-gray-900">{branch.total_products}</p>
                        <p className="text-xs text-green-600">{branch.active_products} active</p>
                      </div>
                      <ArrowRight className="w-5 h-5 text-gray-400 group-hover:text-blue-600 transition-colors" />
                    </div>
                  </button>
                ))}
              </div>

              {/* Business View Button */}
              <div className="px-6 py-3 bg-gray-50 border-t border-gray-200">
                <button
                  onClick={() => handleBusinessClick(businessId)}
                  className="text-sm font-medium text-blue-600 hover:text-blue-700 transition-colors"
                >
                  View All {group.businessName} Products →
                </button>
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
};

export default PortalProductSummary;
