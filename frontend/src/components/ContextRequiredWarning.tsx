import React from 'react';
import { AlertCircle, Building2, Store } from 'lucide-react';
import { useNavigate } from 'react-router-dom';

interface Branch {
  id: string;
  name: string;
  code: string;
  business_name: string;
  business_id: string;
}

interface ContextRequiredWarningProps {
  message: string;
  reason: string;
  availableBranches: Branch[];
  onBranchSelect: (branchId: string, businessId: string) => void;
}

/**
 * ContextRequiredWarning Component
 * 
 * Displays a warning when branch context is required
 * Used for Inventory, POS, and other branch-specific operations
 */
export const ContextRequiredWarning: React.FC<ContextRequiredWarningProps> = ({
  message,
  reason,
  availableBranches,
  onBranchSelect
}) => {
  const navigate = useNavigate();

  // Group branches by business
  const branchesByBusiness = availableBranches.reduce((acc, branch) => {
    if (!acc[branch.business_id]) {
      acc[branch.business_id] = {
        businessName: branch.business_name,
        branches: []
      };
    }
    acc[branch.business_id].branches.push(branch);
    return acc;
  }, {} as Record<string, { businessName: string; branches: Branch[] }>);

  const handleBranchClick = (branch: Branch) => {
    onBranchSelect(branch.id, branch.business_id);
  };

  return (
    <div className="flex items-center justify-center min-h-[60vh]">
      <div className="max-w-2xl w-full bg-white rounded-lg shadow-lg border border-gray-200 p-8">
        {/* Header */}
        <div className="flex items-start gap-4 mb-6">
          <div className="flex-shrink-0">
            <div className="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
              <AlertCircle className="w-6 h-6 text-yellow-600" />
            </div>
          </div>
          <div className="flex-1">
            <h2 className="text-xl font-semibold text-gray-900 mb-2">
              Branch Selection Required
            </h2>
            <p className="text-gray-600 mb-1">{message}</p>
            <p className="text-sm text-gray-500">{reason}</p>
          </div>
        </div>

        {/* Branch Selection */}
        <div className="space-y-6">
          <h3 className="text-sm font-medium text-gray-700 mb-3">
            Select a branch to continue:
          </h3>

          {Object.entries(branchesByBusiness).map(([businessId, { businessName, branches }]) => (
            <div key={businessId} className="space-y-2">
              <div className="flex items-center gap-2 text-sm font-medium text-gray-700 mb-2">
                <Building2 className="w-4 h-4" />
                <span>{businessName}</span>
              </div>
              
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 ml-6">
                {branches.map((branch) => (
                  <button
                    key={branch.id}
                    onClick={() => handleBranchClick(branch)}
                    className="flex items-center gap-3 p-4 border border-gray-200 rounded-lg hover:border-blue-500 hover:bg-blue-50 transition-colors text-left group"
                  >
                    <div className="flex-shrink-0">
                      <div className="w-10 h-10 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-blue-100 transition-colors">
                        <Store className="w-5 h-5 text-gray-600 group-hover:text-blue-600" />
                      </div>
                    </div>
                    <div className="flex-1 min-w-0">
                      <p className="font-medium text-gray-900 truncate">
                        {branch.name}
                      </p>
                      <p className="text-sm text-gray-500 truncate">
                        {branch.code}
                      </p>
                    </div>
                  </button>
                ))}
              </div>
            </div>
          ))}
        </div>

        {/* Info Box */}
        <div className="mt-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
          <p className="text-sm text-blue-800">
            <strong>Note:</strong> Branch-specific operations require a branch context. 
            After selecting a branch, you can perform create, edit, and delete operations.
          </p>
        </div>

        {/* Back Button */}
        <div className="mt-6 flex justify-end">
          <button
            onClick={() => navigate(-1)}
            className="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors"
          >
            Go Back
          </button>
        </div>
      </div>
    </div>
  );
};

export default ContextRequiredWarning;
