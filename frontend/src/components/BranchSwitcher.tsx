import { useState, useEffect } from 'react'
import { useAuthStore } from '@/store/authStore'
import branchService from '@/services/branchService'
import { Branch } from '@/types'
import { Building, ChevronDown, Check, Loader } from 'lucide-react'
import toast from 'react-hot-toast'
import { useQueryClient } from '@tanstack/react-query'

interface BranchSwitcherProps {
  className?: string
}

export default function BranchSwitcher({ className = '' }: BranchSwitcherProps) {
  const { user, isPortalOwner, isBusinessOwner, selectedBusinessId, selectedBranchId, setBranchContext } = useAuthStore()
  const queryClient = useQueryClient()
  const [isOpen, setIsOpen] = useState(false)
  const [availableBranches, setAvailableBranches] = useState<Branch[]>([])
  const [isLoading, setIsLoading] = useState(false)

  const canSwitchBranches = isPortalOwner || isBusinessOwner
  
  // Portal owners need to select a business first
  const canShowBranchSwitcher = canSwitchBranches && (isBusinessOwner || (isPortalOwner && selectedBusinessId))

  useEffect(() => {
    if (canSwitchBranches && isOpen) {
      loadAvailableBranches()
    }
  }, [canSwitchBranches, isOpen])

  // Refresh branches when component mounts if user can switch
  useEffect(() => {
    if (canSwitchBranches) {
      loadAvailableBranches()
    }
  }, [canSwitchBranches])

  // Refresh branches when business context changes (for portal owners)
  useEffect(() => {
    if (isPortalOwner && canSwitchBranches) {
      loadAvailableBranches()
    }
  }, [selectedBusinessId, isPortalOwner, canSwitchBranches])

  const loadAvailableBranches = async () => {
    try {
      setIsLoading(true)
      const branches = await branchService.getAvailableBranches()
      setAvailableBranches(branches)
    } catch (error: any) {
      // Don't handle 401 errors - let the API interceptor handle logout
      if (error?.response?.status === 401) {
        throw error // Re-throw to let interceptor handle it
      }
      console.error('Error loading available branches:', error)
      toast.error('Failed to load available branches')
    } finally {
      setIsLoading(false)
    }
  }

  const handleBranchSwitch = async (branch: Branch | null) => {
    // For portal owners, just set context (data filter)
    if (isPortalOwner) {
      if (branch?.id === selectedBranchId || (branch === null && selectedBranchId === null)) {
        setIsOpen(false)
        return
      }
      
      setBranchContext(branch?.id || null)
      // Invalidate specific queries that depend on branch context
      queryClient.invalidateQueries({ queryKey: ['users'] })
      queryClient.invalidateQueries({ queryKey: ['user-statistics'] })
      queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
      queryClient.invalidateQueries({ queryKey: ['subscriptions-all'] })
      queryClient.invalidateQueries({ queryKey: ['customers'] })
      queryClient.invalidateQueries({ queryKey: ['deliveries'] })
      // Invalidate taxonomy queries for branch-specific data
      queryClient.invalidateQueries({ queryKey: ['brands'] })
      queryClient.invalidateQueries({ queryKey: ['all-categories'] })
      queryClient.invalidateQueries({ queryKey: ['all-subcategories'] })
      toast.success(branch ? `Viewing: ${branch.name}` : 'Viewing: All Branches (Business Mode)')
      setIsOpen(false)
      return
    }

    // For business owners, set branch context (data filter) - same as portal owners
    if (branch?.id === selectedBranchId || (branch === null && selectedBranchId === null)) {
      setIsOpen(false)
      return
    }
    
    setBranchContext(branch?.id || null)
    // Invalidate specific queries that depend on branch context
    queryClient.invalidateQueries({ queryKey: ['users'] })
    queryClient.invalidateQueries({ queryKey: ['user-statistics'] })
    queryClient.invalidateQueries({ queryKey: ['branches'] })
    queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
    queryClient.invalidateQueries({ queryKey: ['customers'] })
    queryClient.invalidateQueries({ queryKey: ['deliveries'] })
    // Invalidate taxonomy queries for branch-specific data
    queryClient.invalidateQueries({ queryKey: ['brands'] })
    queryClient.invalidateQueries({ queryKey: ['all-categories'] })
    queryClient.invalidateQueries({ queryKey: ['all-subcategories'] })
    toast.success(branch ? `Viewing: ${branch.name}` : 'Viewing: All Branches (Business Mode)')
    setIsOpen(false)
  }

  // Only show when appropriate
  if (!canShowBranchSwitcher) {
    return null
  }

  // Display current branch
  const currentBranchName = (isPortalOwner || isBusinessOwner)
    ? (selectedBranchId 
        ? availableBranches.find(b => b.id === selectedBranchId)?.name 
        : 'All Branches')
    : (user?.branch?.name || 'Select Branch')

  return (
    <div className={`relative ${className}`}>
      <button
        onClick={() => setIsOpen(!isOpen)}
        className="flex items-center space-x-2 px-3 py-2 text-sm text-gray-700 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 rounded-md border border-gray-300 hover:border-gray-400"
        title={`Switch branch (${currentBranchName})`}
      >
        <Building className="h-4 w-4" />
        <span className="hidden sm:inline">{currentBranchName}</span>
        <ChevronDown className="h-4 w-4" />
      </button>

      {isOpen && (
        <div className="absolute right-0 mt-2 w-64 bg-white rounded-md shadow-lg py-1 z-50 border border-gray-200">
          <div className="px-4 py-2 border-b border-gray-100 flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-gray-900">Switch Branch</p>
              <p className="text-xs text-gray-500">Select a branch to switch to</p>
            </div>
            <button
              onClick={loadAvailableBranches}
              disabled={isLoading}
              className="p-1 text-gray-400 hover:text-gray-600 disabled:opacity-50"
              title="Refresh branches"
            >
              <Loader className={`h-4 w-4 ${isLoading ? 'animate-spin' : ''}`} />
            </button>
          </div>

          {isLoading ? (
            <div className="flex items-center justify-center py-4">
              <Loader className="h-5 w-5 animate-spin text-primary-600" />
              <span className="ml-2 text-sm text-gray-500">Loading branches...</span>
            </div>
          ) : availableBranches && availableBranches.length > 0 ? (
            <div className="max-h-64 overflow-y-auto">
              {/* All Branches Option - for Business Mode */}
              {(isPortalOwner || isBusinessOwner) && (
                <button
                  onClick={() => handleBranchSwitch(null)}
                  className={`w-full flex items-center justify-between px-4 py-2 text-sm hover:bg-gray-100 ${
                    selectedBranchId === null ? 'bg-primary-50 text-primary-700' : 'text-gray-700'
                  }`}
                >
                  <div className="flex items-center space-x-3">
                    <Building className="h-4 w-4" />
                    <div className="text-left">
                      <p className="font-medium">All Branches</p>
                      <p className="text-xs text-gray-500">Business Mode</p>
                    </div>
                  </div>
                  {selectedBranchId === null && (
                    <Check className="h-4 w-4 text-primary-600" />
                  )}
                </button>
              )}

              {/* Individual Branches */}
              {availableBranches.map((branch) => {
                // Both portal owners and business owners use selectedBranchId
                const isSelected = (isPortalOwner || isBusinessOwner)
                  ? branch.id === selectedBranchId
                  : branch.id === user?.branch?.id
                
                return (
                  <button
                    key={branch.id}
                    onClick={() => handleBranchSwitch(branch)}
                    className={`w-full flex items-center justify-between px-4 py-2 text-sm hover:bg-gray-100 ${
                      isSelected ? 'bg-primary-50 text-primary-700' : 'text-gray-700'
                    }`}
                  >
                    <div className="flex items-center space-x-3">
                      <Building className="h-4 w-4" />
                      <div className="text-left">
                        <p className="font-medium">{branch.name}</p>
                        <p className="text-xs text-gray-500">Code: {branch.code}</p>
                      </div>
                    </div>
                    {isSelected && (
                      <Check className="h-4 w-4 text-primary-600" />
                    )}
                  </button>
                )
              })}
            </div>
          ) : (
            <div className="px-4 py-3 text-sm text-gray-500 text-center">
              No branches available
            </div>
          )}
        </div>
      )}

      {/* Overlay to close dropdown when clicking outside */}
      {isOpen && (
        <div
          className="fixed inset-0 z-40"
          onClick={() => setIsOpen(false)}
        />
      )}
    </div>
  )
}
