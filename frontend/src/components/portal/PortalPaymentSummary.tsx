import React from 'react';
import { CreditCard, Building2, Store, Banknote } from 'lucide-react';
import { useAuthStore } from '@/store/authStore';

interface BranchData {
  business_id: string;
  business_name: string;
  business_code: string;
  branch_id: string;
  branch_name: string;
  branch_code: string;
  total_payments: number;
  total_amount: number;
  cash_amount: number;
  bank_transfer_amount: number;
  upi_amount: number;
  credit_card_amount: number;
  check_amount: number;
  today_amount: number;
}

interface PortalPaymentSummaryProps {
  data: {
    mode: string;
    data: BranchData[];
    total_businesses: number;
    total_branches: number;
    grand_total: {
      total_payments: number;
      total_amount: number;
      cash_amount: number;
      bank_transfer_amount: number;
      upi_amount: number;
      credit_card_amount: number;
      check_amount: number;
      today_amount: number;
    };
  };
}

export const PortalPaymentSummary: React.FC<PortalPaymentSummaryProps> = ({ data }) => {
  const { setBusinessContext, setBranchContext } = useAuthStore();

  const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('en-IN', {
      style: 'currency',
      currency: 'INR',
      maximumFractionDigits: 0
    }).format(amount);
  };

  const businessGroups = data.data.reduce((acc, branch) => {
    if (!acc[branch.business_id]) {
      acc[branch.business_id] = {
        businessName: branch.business_name,
        branches: []
      };
    }
    acc[branch.business_id].branches.push(branch);
    return acc;
  }, {} as Record<string, { businessName: string; branches: BranchData[] }>);

  const handleBranchClick = (businessId: string, branchId: string) => {
    setBusinessContext(businessId);
    setBranchContext(branchId);
  };

  return (
    <div className="space-y-6">
      {/* Platform Summary */}
      <div className="bg-gradient-to-r from-blue-50 to-purple-50 rounded-lg p-6 border border-blue-200">
        <div className="flex items-center gap-3 mb-4">
          <div className="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
            <CreditCard className="w-6 h-6 text-blue-600" />
          </div>
          <div>
            <h2 className="text-xl font-semibold text-gray-900">Platform Payments Overview</h2>
            <p className="text-sm text-gray-600">Payment collection across all businesses</p>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Total Collected</p>
            <p className="text-3xl font-bold text-green-600">{formatCurrency(data.grand_total.total_amount)}</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Today's Collection</p>
            <p className="text-3xl font-bold text-blue-600">{formatCurrency(data.grand_total.today_amount)}</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Total Payments</p>
            <p className="text-3xl font-bold text-gray-900">{data.grand_total.total_payments}</p>
          </div>
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Cash</p>
            <p className="text-lg font-bold text-green-600">{formatCurrency(data.grand_total.cash_amount)}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Bank Transfer</p>
            <p className="text-lg font-bold text-blue-600">{formatCurrency(data.grand_total.bank_transfer_amount)}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">UPI</p>
            <p className="text-lg font-bold text-purple-600">{formatCurrency(data.grand_total.upi_amount)}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Card</p>
            <p className="text-lg font-bold text-indigo-600">{formatCurrency(data.grand_total.credit_card_amount)}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Check</p>
            <p className="text-lg font-bold text-gray-600">{formatCurrency(data.grand_total.check_amount)}</p>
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

            <div className="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
              {group.branches.map((branch) => (
                <button
                  key={branch.branch_id}
                  onClick={() => handleBranchClick(businessId, branch.branch_id)}
                  className="flex items-center justify-between p-4 border border-gray-200 rounded-lg hover:border-blue-500 hover:bg-blue-50 transition-colors text-left group"
                >
                  <div className="flex items-center gap-3">
                    <Store className="w-5 h-5 text-gray-600 group-hover:text-blue-600" />
                    <div>
                      <p className="font-medium text-gray-900">{branch.branch_name}</p>
                      <p className="text-sm text-gray-600">{branch.total_payments} payments</p>
                    </div>
                  </div>

                  <div className="flex items-center gap-3">
                    <div className="text-right">
                      <div className="flex items-center gap-1">
                        <Banknote className="w-4 h-4 text-green-600" />
                        <span className="font-semibold text-green-600">{formatCurrency(branch.total_amount)}</span>
                      </div>
                      <p className="text-xs text-gray-500">Today: {formatCurrency(branch.today_amount)}</p>
                    </div>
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

export default PortalPaymentSummary;
