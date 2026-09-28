import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ChevronDown, Search, User, Loader2 } from 'lucide-react'
import apiService from '@/services/api'
import { DeliveryStaff } from '@/types'

interface StaffSelectionProps {
  selectedStaffId?: string
  onStaffSelect: (staffId: string) => void
  branchId?: string
  disabled?: boolean
  placeholder?: string
}

export default function StaffSelection({ 
  selectedStaffId, 
  onStaffSelect, 
  branchId,
  disabled = false,
  placeholder = "Select staff member..."
}: StaffSelectionProps) {
  const [searchTerm, setSearchTerm] = useState('')
  const [isOpen, setIsOpen] = useState(false)
  
  const { data: staffData, isLoading } = useQuery({
    queryKey: ['delivery-staff', branchId],
    queryFn: () => apiService.getDeliveryStaff(branchId),
    retry: false,
  })

  const staff = (staffData?.data || []) as DeliveryStaff[]
  const selectedStaff = staff.find((s: DeliveryStaff) => s.id === selectedStaffId)

  // Filter staff based on search term
  const filteredStaff = staff.filter((s: DeliveryStaff) =>
    s.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
    s.phone.includes(searchTerm)
  )

  const handleStaffSelect = (staffId: string) => {
    onStaffSelect(staffId)
    setIsOpen(false)
    setSearchTerm('')
  }

  const handleToggle = () => {
    if (!disabled) {
      setIsOpen(!isOpen)
    }
  }

  return (
    <div className="relative">
      <button
        type="button"
        onClick={handleToggle}
        disabled={disabled}
        className={`w-full px-3 py-2 text-left border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent ${
          disabled ? 'bg-gray-100 cursor-not-allowed' : 'bg-white hover:border-gray-400'
        }`}
      >
        <div className="flex items-center justify-between">
          <div className="flex items-center">
            <User className="h-4 w-4 text-gray-400 mr-2" />
            <span className={selectedStaff ? 'text-gray-900' : 'text-gray-500'}>
              {selectedStaff ? selectedStaff.name : placeholder}
            </span>
          </div>
          <ChevronDown className={`h-4 w-4 text-gray-400 transition-transform ${isOpen ? 'rotate-180' : ''}`} />
        </div>
      </button>

      {isOpen && (
        <div className="absolute z-10 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-lg max-h-60 overflow-hidden">
          <div className="p-2 border-b border-gray-200">
            <div className="relative">
              <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-gray-400" />
              <input
                type="text"
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                placeholder="Search staff..."
                className="w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              />
            </div>
          </div>
          
          <div className="max-h-48 overflow-y-auto">
            {isLoading ? (
              <div className="p-4 text-center">
                <Loader2 className="h-4 w-4 animate-spin mx-auto mb-2" />
                <span className="text-sm text-gray-500">Loading staff...</span>
              </div>
            ) : filteredStaff.length === 0 ? (
              <div className="p-4 text-center text-sm text-gray-500">
                {searchTerm ? 'No staff found matching your search' : 'No staff available'}
              </div>
            ) : (
              filteredStaff.map((staffMember: DeliveryStaff) => (
                <button
                  key={staffMember.id}
                  onClick={() => handleStaffSelect(staffMember.id)}
                  className={`w-full px-4 py-3 text-left hover:bg-gray-50 border-b border-gray-100 last:border-b-0 ${
                    selectedStaffId === staffMember.id ? 'bg-blue-50' : ''
                  }`}
                >
                  <div className="flex items-center justify-between">
                    <div>
                      <p className="font-medium text-gray-900">{staffMember.name}</p>
                      <p className="text-sm text-gray-500">{staffMember.phone}</p>
                    </div>
                    <div className="text-right text-xs text-gray-500">
                      <div>{staffMember.total_deliveries} total</div>
                      <div>{staffMember.pending_deliveries} pending</div>
                    </div>
                  </div>
                </button>
              ))
            )}
          </div>
        </div>
      )}
    </div>
  )
}
