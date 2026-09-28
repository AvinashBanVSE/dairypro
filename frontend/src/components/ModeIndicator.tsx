import React from 'react';
import { useAuthStore } from '@/store/authStore';
import { Globe, Building2, Store } from 'lucide-react';
import { Tooltip, TooltipTrigger, TooltipContent } from './ui/tooltip';

/**
 * ModeIndicator Component
 * 
 * Displays the current mode badge in the header
 * - Portal Mode (Purple): No business selected
 * - Business Mode (Blue): Business selected, no branch
 * - Branch Mode (Green): Branch selected
 */
export const ModeIndicator: React.FC = () => {
  const { 
    isPortalOwner, 
    isBusinessOwner, 
    selectedBusinessId, 
    selectedBranchId,
    currentBusiness 
  } = useAuthStore();

  // Determine current mode
  const getMode = () => {
    // Portal Mode: Portal owner with no business selected
    if (isPortalOwner && !selectedBusinessId) {
      return {
        label: 'Portal Mode',
        icon: Globe,
        color: 'bg-purple-100 text-purple-700 border-purple-300',
        description: 'Viewing all businesses'
      };
    }
    
    // Business Mode: (Portal or Business owner) with business selected but NO branch
    if ((isPortalOwner || isBusinessOwner) && selectedBusinessId && !selectedBranchId) {
      return {
        label: 'Business Mode',
        icon: Building2,
        color: 'bg-blue-100 text-blue-700 border-blue-300',
        description: currentBusiness?.business_name || 'Business-wide view'
      };
    }
    
    // Branch Mode: Any user with a branch selected
    if ((isPortalOwner || isBusinessOwner) && selectedBranchId) {
      return {
        label: 'Branch Mode',
        icon: Store,
        color: 'bg-green-100 text-green-700 border-green-300',
        description: 'Branch operations'
      };
    }

    // Default for branch staff (assigned to a specific branch)
    return {
      label: 'Branch Mode',
      icon: Store,
      color: 'bg-green-100 text-green-700 border-green-300',
      description: 'Your branch'
    };
  };

  const mode = getMode();
  const Icon = mode.icon;

  // Don't show for regular branch staff
  if (!isPortalOwner && !isBusinessOwner) {
    return null;
  }

  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <div 
          className={`flex items-center gap-2 px-3 py-1.5 rounded-lg border ${mode.color} text-sm font-medium cursor-help`}
        >
          <Icon className="w-4 h-4" />
          <span>{mode.label}</span>
        </div>
      </TooltipTrigger>
      <TooltipContent>{mode.description}</TooltipContent>
    </Tooltip>
  );
};

export default ModeIndicator;
