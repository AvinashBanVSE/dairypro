import { useState, useEffect } from 'react'
import { useAuthStore } from '@/store/authStore'
import { Building2, ChevronDown, Check, Loader } from 'lucide-react'
import toast from 'react-hot-toast'
import { useQueryClient } from '@tanstack/react-query'
import apiService from '@/services/api'

interface Business {
  id: string
  business_name: string
  business_code: string
}

interface BusinessSwitcherProps {
  className?: string
}

export default function BusinessSwitcher({ className = '' }: BusinessSwitcherProps) {
  const { isPortalOwner, selectedBusinessId, setBusinessContext, setBranchContext } = useAuthStore()
  const queryClient = useQueryClient()
  const [isOpen, setIsOpen] = useState(false)
  const [businesses, setBusinesses] = useState<Business[]>([])
  const [isLoading, setIsLoading] = useState(false)
  const [selectedBusiness, setSelectedBusiness] = useState<Business | null>(null)

  useEffect(() => {
    if (isPortalOwner && isOpen) {
      loadBusinesses()
    }
  }, [isPortalOwner, isOpen])

  // Load businesses on mount
  useEffect(() => {
    if (isPortalOwner) {
      loadBusinesses()
    }
  }, [isPortalOwner])

  // Find selected business details
  useEffect(() => {
    if (selectedBusinessId && businesses.length > 0) {
      const business = businesses.find(b => b.id === selectedBusinessId)
      setSelectedBusiness(business || null)
    } else {
      setSelectedBusiness(null)
    }
  }, [selectedBusinessId, businesses])

  const loadBusinesses = async () => {
    try {
      setIsLoading(true)
      const response = await apiService.get('/portal/businesses?per_page=100')
      const businessList = (response.data as any).data || []
      setBusinesses(businessList)
    } catch (error: any) {
      if (error?.response?.status === 401) {
        throw error
      }
      console.error('Error loading businesses:', error)
      toast.error('Failed to load businesses')
    } finally {
      setIsLoading(false)
    }
  }

  const handleBusinessSelect = (business: Business | null) => {
    if (business?.id === selectedBusinessId) {
      setIsOpen(false)
      return
    }

    // Set business context (null = All Businesses)
    setBusinessContext(business?.id || null)
    
    // Clear branch context when business changes
    setBranchContext(null)
    
    // Invalidate all queries to refetch with new context
    queryClient.invalidateQueries()
    
    if (business) {
      toast.success(`Viewing: ${business.business_name}`)
    } else {
      toast.success('Viewing: All Businesses (Portal Mode)')
    }
    
    setIsOpen(false)
  }

  // Only show for Portal Owners
  if (!isPortalOwner) {
    return null
  }

  const displayName = selectedBusiness 
    ? selectedBusiness.business_name 
    : 'All Businesses'

  return (
    <div className={`relative ${className}`}>
      <button
        onClick={() => setIsOpen(!isOpen)}
        className="flex items-center space-x-2 px-3 py-2 text-sm text-gray-700 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 rounded-md border border-gray-300 hover:border-gray-400"
        title={`Switch business (${displayName})`}
      >
        <Building2 className="h-4 w-4" />
        <span className="hidden sm:inline">{displayName}</span>
        <ChevronDown className="h-4 w-4" />
      </button>

      {isOpen && (
        <div className="absolute right-0 mt-2 w-64 bg-white rounded-md shadow-lg py-1 z-50 border border-gray-200">
          <div className="px-4 py-2 border-b border-gray-100 flex items-center justify-between">
            <div>
              <p className="text-sm font-medium text-gray-900">Select Business</p>
              <p className="text-xs text-gray-500">Choose a business to view</p>
            </div>
            <button
              onClick={loadBusinesses}
              disabled={isLoading}
              className="p-1 text-gray-400 hover:text-gray-600 disabled:opacity-50"
              title="Refresh businesses"
            >
              <Loader className={`h-4 w-4 ${isLoading ? 'animate-spin' : ''}`} />
            </button>
          </div>

          {isLoading ? (
            <div className="flex items-center justify-center py-4">
              <Loader className="h-5 w-5 animate-spin text-primary-600" />
              <span className="ml-2 text-sm text-gray-500">Loading businesses...</span>
            </div>
          ) : (
            <div className="max-h-64 overflow-y-auto">
              {/* All Businesses Option */}
              <button
                onClick={() => handleBusinessSelect(null)}
                className={`w-full flex items-center justify-between px-4 py-2 text-sm hover:bg-gray-100 ${
                  !selectedBusinessId ? 'bg-primary-50 text-primary-700' : 'text-gray-700'
                }`}
              >
                <div className="flex items-center space-x-3">
                  <Building2 className="h-4 w-4" />
                  <div className="text-left">
                    <p className="font-medium">All Businesses</p>
                    <p className="text-xs text-gray-500">Portal Mode</p>
                  </div>
                </div>
                {!selectedBusinessId && (
                  <Check className="h-4 w-4 text-primary-600" />
                )}
              </button>

              {/* Individual Businesses */}
              {businesses.length > 0 ? (
                businesses.map((business) => (
                  <button
                    key={business.id}
                    onClick={() => handleBusinessSelect(business)}
                    className={`w-full flex items-center justify-between px-4 py-2 text-sm hover:bg-gray-100 ${
                      business.id === selectedBusinessId ? 'bg-primary-50 text-primary-700' : 'text-gray-700'
                    }`}
                  >
                    <div className="flex items-center space-x-3">
                      <Building2 className="h-4 w-4" />
                      <div className="text-left">
                        <p className="font-medium">{business.business_name}</p>
                        <p className="text-xs text-gray-500">Code: {business.business_code}</p>
                      </div>
                    </div>
                    {business.id === selectedBusinessId && (
                      <Check className="h-4 w-4 text-primary-600" />
                    )}
                  </button>
                ))
              ) : (
                <div className="px-4 py-3 text-sm text-gray-500 text-center">
                  No businesses available
                </div>
              )}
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
