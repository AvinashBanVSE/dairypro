import React from 'react';
import { FileText, Building2, Store, ArrowRight, DollarSign } from 'lucide-react';
import { useAuthStore } from '@/store/authStore';

interface BranchData {
  business_id: string;
  business_name: string;
  business_code: string;
  branch_id: string;
  branch_name: string;
  branch_code: string;
  total_invoices: number;
  draft: number;
  pending: number;
  paid: number;
  partially_paid: number; // added to reflect backend summary
  overdue: number;
  cancelled: number;
  total_amount: number;
  paid_amount: number;
  outstanding_amount: number;
}

interface PortalInvoiceSummaryProps {
  data: {
    mode: string;
    data: BranchData[];
    total_businesses: number;
    total_branches: number;
    grand_total: {
      total_invoices: number;
      draft: number;
      pending: number;
      paid: number;
      partially_paid: number; // added to reflect backend summary
      overdue: number;
      cancelled: number;
      total_amount: number;
      paid_amount: number;
      outstanding_amount: number;
    };
  };
}

export const PortalInvoiceSummary: React.FC<PortalInvoiceSummaryProps> = ({ data }) => {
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

  return (
    <div className="space-y-6">
      {/* Platform Summary */}
      <div className="bg-gradient-to-r from-green-50 to-blue-50 rounded-lg p-6 border border-green-200">
        <div className="flex items-center gap-3 mb-4">
          <div className="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
            <FileText className="w-6 h-6 text-green-600" />
          </div>
          <div>
            <h2 className="text-xl font-semibold text-gray-900">Platform Invoices Overview</h2>
            <p className="text-sm text-gray-600">Financial metrics across all businesses</p>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Total Invoices</p>
            <p className="text-3xl font-bold text-gray-900">{data.grand_total.total_invoices}</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Total Amount</p>
            <p className="text-2xl font-bold text-blue-600">{formatCurrency(data.grand_total.total_amount)}</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Paid</p>
            <p className="text-2xl font-bold text-green-600">{formatCurrency(data.grand_total.paid_amount)}</p>
          </div>
          <div className="bg-white rounded-lg p-4 shadow-sm">
            <p className="text-sm text-gray-600 mb-1">Outstanding</p>
            <p className="text-2xl font-bold text-red-600">{formatCurrency(data.grand_total.outstanding_amount)}</p>
          </div>
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-6 gap-3">
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Draft</p>
            <p className="text-xl font-bold text-gray-600">{data.grand_total.draft}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Pending</p>
            <p className="text-xl font-bold text-blue-600">{data.grand_total.pending}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Paid</p>
            <p className="text-xl font-bold text-green-600">{data.grand_total.paid}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Partially Paid</p>
            <p className="text-xl font-bold text-yellow-600">{data.grand_total.partially_paid}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Overdue</p>
            <p className="text-xl font-bold text-red-600">{data.grand_total.overdue}</p>
          </div>
          <div className="bg-white rounded-lg p-3 shadow-sm text-center">
            <p className="text-xs text-gray-600">Cancelled</p>
            <p className="text-xl font-bold text-gray-600">{data.grand_total.cancelled}</p>
          </div>
        </div>
      </div>

      {/* Business Breakdown */}
      <div className="space-y-4">
        {Object.entries(businessGroups).map(([businessId, group]) => {
          const businessTotal = group.branches.reduce((sum, b) => sum + b.total_amount, 0);
          const businessOutstanding = group.branches.reduce((sum, b) => sum + b.outstanding_amount, 0);

          return (
            <div key={businessId} className="bg-white rounded-lg border border-gray-200 overflow-hidden">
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
                    <p className="text-lg font-bold text-gray-900">{formatCurrency(businessTotal)}</p>
                    <p className="text-sm text-red-600">Outstanding: {formatCurrency(businessOutstanding)}</p>
                  </div>
                </div>
              </div>

              <div className="p-4 space-y-3">
                {group.branches.map((branch) => (
                  <button
                    key={branch.branch_id}
                    onClick={() => handleBranchClick(businessId, branch.branch_id)}
                    className="w-full flex items-center justify-between p-4 border border-gray-200 rounded-lg hover:border-blue-500 hover:bg-blue-50 transition-colors text-left group"
                  >
                    <div className="flex items-center gap-3">
                      <Store className="w-5 h-5 text-gray-600 group-hover:text-blue-600" />
                      <div>
                        <p className="font-medium text-gray-900">{branch.branch_name}</p>
                        <p className="text-sm text-gray-600">{branch.total_invoices} invoices</p>
                      </div>
                    </div>

                    <div className="flex items-center gap-4">
                      <div className="text-right">
                        <div className="flex items-center gap-2 text-sm text-gray-600">
                          <DollarSign className="w-4 h-4" />
                          <span>{formatCurrency(branch.total_amount)}</span>
                        </div>
                        <p className="text-xs text-red-600">Due: {formatCurrency(branch.outstanding_amount)}</p>
                      </div>
                      <ArrowRight className="w-5 h-5 text-gray-400 group-hover:text-blue-600" />
                    </div>
                  </button>
                ))}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
};

export default PortalInvoiceSummary;
