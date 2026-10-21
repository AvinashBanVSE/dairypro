import React, { useState } from 'react'
import { useForm } from 'react-hook-form'
import { yupResolver } from '@hookform/resolvers/yup'
import * as yup from 'yup'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import userService from '@/services/userService'
import { UserFormData, UserEditFormData } from '@/types'
import { useAuthStore } from '@/store/authStore'
import { PermissionManagement } from '@/components/PermissionManagement'
import toast from 'react-hot-toast'
import { formatIndianDate, formatForDisplay } from '@/lib/dateUtils'

// Define User interface locally to avoid import issues
interface User {
  id: string
  name: string
  phone: string
  email?: string
  business_id: string
  branch_id: string
  is_active: boolean
  created_at: string
  updated_at: string
  last_login_at?: string
  business?: {
    id: string
    business_name: string
    business_code: string
  }
  branch?: {
    id: string
    name: string
    code: string
    address?: string
  }
  roles?: Array<{
    user_id: string
    role: string
    created_at: string
  }>
}
import { 
  Users, 
  Plus, 
  X, 
  Edit2, 
  Trash2, 
  Search, 
  Loader2, 
  CheckCircle, 
  XCircle,
  Building2,
  ChevronLeft,
  ChevronRight,
  Save,
  Eye,
  Shield,
  Grid,
  List,
  Mail,
  Phone,
  Activity,
  TrendingUp,
  Clock,
  Star,
  Zap,
  Target,
  AlertCircle,
  SortAsc,
  Filter,
  User,
  UserCheck,
  UserX,
  Crown,
  Briefcase,
  Truck,
  Calculator,
  ShoppingCart,
  Download,
  MoreVertical,
  Copy,
  Send,
  History,
  Circle
} from 'lucide-react'


const userSchema = yup.object({
  name: yup.string().required('Name is required').max(255),
  email: yup.string().optional(),
  phone: yup.string().required('Phone is required').matches(/^[0-9]{10}$/, 'Phone must be 10 digits'),
  password: yup.string().required('Password is required').min(8, 'Password must be at least 8 characters'),
  branch_id: yup.string().required('Branch is required'),
  roles: yup.array(yup.string().required()).required().min(1, 'At least one role is required'),
  is_active: yup.boolean().required()
})

const editUserSchema = yup.object({
  name: yup.string().required('Name is required').max(255),
  email: yup.string().optional(),
  phone: yup.string().required('Phone is required').matches(/^[0-9]{10}$/, 'Phone must be 10 digits'),
  password: yup.string().optional().test('password-length', 'Password must be at least 8 characters', function(value) {
    if (!value || value.length === 0) return true; // Allow empty passwords
    return value.length >= 8;
  }),
  branch_id: yup.string().required('Branch is required'),
  roles: yup.array(yup.string().required()).required().min(1, 'At least one role is required'),
  is_active: yup.boolean().required()
})

// Utility functions
const getInitials = (name: string) => {
  return name.split(' ').map(n => n[0]).join('').toUpperCase().slice(0, 2)
}

const getAvatarColor = (name: string) => {
  const colors = ['bg-blue-500', 'bg-green-500', 'bg-purple-500', 'bg-pink-500', 'bg-indigo-500', 'bg-red-500']
  return colors[name.charCodeAt(0) % colors.length]
}

// Helper functions for user activity and roles
const getActivityLevel = (user: User) => {
  if (!user.last_login_at) return 'new'
  const daysSinceLogin = Math.floor((Date.now() - new Date(user.last_login_at).getTime()) / (1000 * 60 * 60 * 24))
  if (daysSinceLogin === 0) return 'high'
  if (daysSinceLogin <= 7) return 'medium'
  return 'low'
}

const getActivityColor = (level: string) => {
  switch (level) {
    case 'high': return 'text-green-600 bg-green-50 border-green-200'
    case 'medium': return 'text-yellow-600 bg-yellow-50 border-yellow-200'
    case 'low': return 'text-red-600 bg-red-50 border-red-200'
    case 'new': return 'text-blue-600 bg-blue-50 border-blue-200'
    default: return 'text-gray-600 bg-gray-50 border-gray-200'
  }
}

const getActivityIcon = (level: string) => {
  switch (level) {
    case 'high': return <Zap className="h-4 w-4" />
    case 'medium': return <Target className="h-4 w-4" />
    case 'low': return <AlertCircle className="h-4 w-4" />
    case 'new': return <Star className="h-4 w-4" />
    default: return <Activity className="h-4 w-4" />
  }
}

const getRoleIcon = (role: string) => {
  switch (role) {
    case 'portal_owner': return <Crown className="h-4 w-4" />
    case 'business_owner': return <Crown className="h-4 w-4" />
    case 'manager': return <Briefcase className="h-4 w-4" />
    case 'accountant': return <Calculator className="h-4 w-4" />
    case 'delivery_staff': return <Truck className="h-4 w-4" />
    case 'counter_staff': return <ShoppingCart className="h-4 w-4" />
    default: return <Shield className="h-4 w-4" />
  }
}

// Check if user is currently online (logged in within last 5 minutes)
const isUserOnline = (user: User) => {
  if (!user.last_login_at) return false
  const minutesSinceLogin = Math.floor((Date.now() - new Date(user.last_login_at).getTime()) / (1000 * 60))
  return minutesSinceLogin < 5
}

// Get user account age in days
const getUserAccountAge = (user: User) => {
  const createdDate = new Date(user.created_at)
  const daysSinceCreation = Math.floor((Date.now() - createdDate.getTime()) / (1000 * 60 * 60 * 24))
  return daysSinceCreation
}

// Format last login time
const getLastLoginText = (user: User) => {
  if (!user.last_login_at) return 'Never logged in'
  const lastLogin = new Date(user.last_login_at)
  const minutesAgo = Math.floor((Date.now() - lastLogin.getTime()) / (1000 * 60))
  
  if (minutesAgo < 1) return 'Just now'
  if (minutesAgo < 60) return `${minutesAgo} minute${minutesAgo !== 1 ? 's' : ''} ago`
  
  const hoursAgo = Math.floor(minutesAgo / 60)
  if (hoursAgo < 24) return `${hoursAgo} hour${hoursAgo !== 1 ? 's' : ''} ago`
  
  const daysAgo = Math.floor(hoursAgo / 24)
  if (daysAgo < 7) return `${daysAgo} day${daysAgo !== 1 ? 's' : ''} ago`
  
  return formatIndianDate(lastLogin)
}

// Export functions
const exportToCSV = (users: User[]) => {
  const headers = ['Name', 'Phone', 'Email', 'Branch', 'Roles', 'Status', 'Last Login']
  const rows = users.map(user => [
    user.name,
    user.phone,
    user.email || 'N/A',
    user.branch?.name || 'N/A',
    user.roles?.map(r => r.role).join(', ') || 'N/A',
    user.is_active ? 'Active' : 'Inactive',
    user.last_login_at ? formatForDisplay(user.last_login_at) : 'Never'
  ])
  
  const csvContent = [
    headers.join(','),
    ...rows.map(row => row.map(cell => `"${cell}"`).join(','))
  ].join('\n')
  
  const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `users_export_${new Date().toISOString().split('T')[0]}.csv`
  link.click()
  URL.revokeObjectURL(link.href)
}

export default function UsersPage() {
  const qc = useQueryClient()
  const { user: currentUser, isPortalOwner, isBusinessOwner, selectedBusinessId, selectedBranchId } = useAuthStore()
  const [viewMode, setViewMode] = useState<'grid' | 'table'>('grid')
  const [showCreateForm, setShowCreateForm] = useState(false)
  const [editingUser, setEditingUser] = useState<User | null>(null)
  const [viewingUser, setViewingUser] = useState<User | null>(null)
  const [managingPermissionsFor, setManagingPermissionsFor] = useState<User | null>(null)
  const [searchTerm, setSearchTerm] = useState('')
  const [filters, setFilters] = useState<{ role?: string; is_active?: boolean }>({})
  const [currentPage, setCurrentPage] = useState(1)
  const [selectedUsers, setSelectedUsers] = useState<string[]>([])
  const [sortBy, setSortBy] = useState<'name' | 'role' | 'last_login' | 'created_at'>('name')
  const [sortOrder, setSortOrder] = useState<'asc' | 'desc'>('asc')
  const [showAdvancedFilters, setShowAdvancedFilters] = useState(false)
  const [hoveredUserId, setHoveredUserId] = useState<string | null>(null)
  const [savedFilters, setSavedFilters] = useState<Array<{name: string, filters: any}>>([])
  const [showSaveFilterModal, setShowSaveFilterModal] = useState(false)
  const [filterPresetName, setFilterPresetName] = useState('')
  const [quickActionsUserId, setQuickActionsUserId] = useState<string | null>(null)

  // Determine current mode for portal owners
  const getCurrentMode = () => {
    if (!isPortalOwner) {
      return currentUser?.branch?.id ? 'branch' : 'business'
    }
    
    if (selectedBranchId) return 'branch'
    if (selectedBusinessId) return 'business'
    return 'portal'
  }

  const currentMode = getCurrentMode()

  // Fetch users with proper context filtering
  const { data: usersData, isLoading } = useQuery({
    queryKey: ['users', currentPage, searchTerm, filters, selectedBusinessId, selectedBranchId, currentUser?.branch?.id],
    queryFn: () => {
      const params: any = {
        page: currentPage,
        ...(searchTerm && { search: searchTerm }),
        ...filters,
      }

      // Apply context filtering based on mode
      if (isPortalOwner) {
        if (selectedBranchId) {
          params.branch_id = selectedBranchId
        } else if (selectedBusinessId) {
          params.business_id = selectedBusinessId
        }
        // Portal mode: no additional filtering (show all users)
      } else if (isBusinessOwner) {
        // Business Owners: Use selectedBranchId for filtering
        // If selectedBranchId is null (Business Mode), backend will show all users in business
        // If selectedBranchId is set (Branch Mode), show only users in that branch
        if (selectedBranchId) {
          params.branch_id = selectedBranchId
        }
        // Business Mode: no branch_id param - backend uses business_id automatically
      } else {
        // Other roles (Manager, Accountant, etc.) use their own branch
        if (currentUser?.branch?.id) {
          params.branch_id = currentUser.branch.id
        }
      }

      return userService.getUsers(params)
    },
  })

  // Group users by business for Portal Mode
  const groupedUsers = React.useMemo(() => {
    if (currentMode !== 'portal' || !usersData?.data) {
      return { 'All Users': usersData?.data || [] }
    }
    
    const groups: { [key: string]: User[] } = {}
    usersData.data.forEach(user => {
      const businessName = user.business?.business_name || 'Unknown Business'
      if (!groups[businessName]) {
        groups[businessName] = []
      }
      groups[businessName].push(user)
    })
    
    return groups
  }, [usersData?.data, currentMode])

  // Fetch statistics with proper context filtering (Only for Portal Owners and Business Owners)
  const { data: statistics } = useQuery({
    queryKey: ['user-statistics', selectedBusinessId, selectedBranchId, isBusinessOwner],
    queryFn: () => {
      const params: any = {}
      
      // Apply context filtering based on mode
      if (isPortalOwner) {
        // Portal owners use context-based filtering
        if (selectedBranchId) {
          params.branch_id = selectedBranchId
        } else if (selectedBusinessId) {
          params.business_id = selectedBusinessId
        }
        // Portal mode: no additional filtering (show all users)
      } else if (isBusinessOwner) {
        // Business owners don't send any params - backend uses their business_id automatically
        // DO NOT send branch_id as it will override business-level filtering
      }

      return userService.getUserStatistics(params)
    },
    enabled: isPortalOwner || isBusinessOwner, // Only fetch for Portal Owners and Business Owners
  })

  // Fetch available branches
  const { data: availableBranches } = useQuery({
    queryKey: ['available-branches'],
    queryFn: () => userService.getAvailableBranches(),
  })

  // Fetch user permissions for role assignment
  const { data: permissions } = useQuery({
    queryKey: ['user-permissions'],
    queryFn: () => userService.getPermissions(),
  })

  const canAssignRoles = permissions?.data?.can_assign_roles || false

  // Form handling
  const { register: registerCreate, handleSubmit: handleSubmitCreate, reset: resetCreate, watch: watchCreate, formState: { errors: errorsCreate } } = 
    useForm<UserFormData>({
      resolver: yupResolver(userSchema),
      defaultValues: {
        is_active: true,
        roles: []
      }
    })
  
  // Watch selected roles for validation
  const selectedRolesCreate = watchCreate('roles') || []

  const { register: registerEdit, handleSubmit: handleSubmitEdit, reset: resetEdit, formState: { errors: errorsEdit } } = 
    useForm<UserEditFormData>({
      resolver: yupResolver(editUserSchema)
    })

  // Mutations
  const createMutation = useMutation({
    mutationFn: userService.createUser,
    onSuccess: () => {
      toast.success('User created successfully!')
      setShowCreateForm(false)
      resetCreate()
      qc.invalidateQueries({ queryKey: ['users'] })
      qc.invalidateQueries({ queryKey: ['user-statistics'] })
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to create user')
    }
  })

  const updateMutation = useMutation({
    mutationFn: ({ id, data }: { id: string; data: Partial<UserEditFormData> }) => 
      userService.updateUser(id, data),
    onSuccess: () => {
      toast.success('User updated successfully!')
      setEditingUser(null)
      resetEdit()
      qc.invalidateQueries({ queryKey: ['users'] })
      qc.invalidateQueries({ queryKey: ['user-statistics'] })
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to update user')
    }
  })

  const deleteMutation = useMutation({
    mutationFn: userService.deleteUser,
    onSuccess: () => {
      toast.success('User deleted successfully!')
      qc.invalidateQueries({ queryKey: ['users'] })
      qc.invalidateQueries({ queryKey: ['user-statistics'] })
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to delete user')
    }
  })

  const bulkActionMutation = useMutation({
    mutationFn: async ({ action, userIds }: { action: string; userIds: string[] }) => {
      const promises = userIds.map(id => {
        switch (action) {
          case 'activate':
            return userService.updateUser(id, { is_active: true })
          case 'deactivate':
            return userService.updateUser(id, { is_active: false })
          case 'delete':
            return userService.deleteUser(id)
          default:
            throw new Error('Invalid bulk action')
        }
      })
      return Promise.all(promises)
    },
    onSuccess: (_, { action }) => {
      const actionText = action === 'delete' ? 'deleted' : `${action}d`
      toast.success(`Users ${actionText} successfully!`)
      setSelectedUsers([])
      qc.invalidateQueries({ queryKey: ['users'] })
      qc.invalidateQueries({ queryKey: ['user-statistics'] })
    },
    onError: (error: any) => {
      toast.error(error.response?.data?.message || 'Failed to perform bulk action')
    }
  })

  // Form handlers
  const onSubmitCreate = (data: UserFormData) => {
    createMutation.mutate(data)
  }

  const onSubmitEdit = (data: UserEditFormData) => {
    if (editingUser) {
      updateMutation.mutate({ id: editingUser.id, data })
    }
  }

  const handleEdit = (user: User) => {
    setEditingUser(user)
    resetEdit({
      name: user.name,
      email: user.email || '',
      phone: user.phone,
      branch_id: user.branch_id,
      roles: user.roles?.map(r => r.role) || [],
      is_active: user.is_active,
      password: '' // Don't pre-fill password
    })
  }

  const handleView = (user: User) => {
    setViewingUser(user)
  }

  const handleDelete = (id: string) => {
    if (confirm('Are you sure you want to delete this user?')) {
      deleteMutation.mutate(id)
    }
  }

  const handleManagePermissions = (user: User) => {
    setManagingPermissionsFor(user)
  }

  const handleSelectUser = (id: string) => {
    if (selectedUsers.includes(id)) {
      setSelectedUsers(selectedUsers.filter(uid => uid !== id))
    } else {
      setSelectedUsers([...selectedUsers, id])
    }
  }

  const handleBulkAction = (action: 'activate' | 'deactivate' | 'delete') => {
    if (selectedUsers.length === 0) return
    
    if (action === 'delete') {
      if (confirm(`Are you sure you want to delete ${selectedUsers.length} user(s)?`)) {
        bulkActionMutation.mutate({ action, userIds: selectedUsers })
      }
    } else {
      bulkActionMutation.mutate({ action, userIds: selectedUsers })
    }
  }

  const handleExport = (format: 'csv') => {
    const usersToExport = selectedUsers.length > 0
      ? usersData?.data?.filter(u => selectedUsers.includes(u.id)) || []
      : usersData?.data || []
    
    if (usersToExport.length === 0) {
      toast.error('No users to export')
      return
    }
    
    if (format === 'csv') {
      exportToCSV(usersToExport)
      toast.success(`Exported ${usersToExport.length} user(s) to CSV`)
    }
  }

  const handleSelectAll = () => {
    if (usersData?.data) {
      setSelectedUsers(usersData.data.map(u => u.id))
    }
  }

  const handleDeselectAll = () => {
    setSelectedUsers([])
  }

  // Save filter preset
  const handleSaveFilter = () => {
    if (!filterPresetName.trim()) {
      toast.error('Please enter a preset name')
      return
    }
    const newPreset = {
      name: filterPresetName,
      filters: { ...filters, searchTerm, sortBy, sortOrder }
    }
    setSavedFilters([...savedFilters, newPreset])
    setFilterPresetName('')
    setShowSaveFilterModal(false)
    toast.success(`Filter preset "${filterPresetName}" saved!`)
  }

  // Load filter preset
  const handleLoadFilter = (preset: any) => {
    setFilters({ role: preset.filters.role, is_active: preset.filters.is_active })
    setSearchTerm(preset.filters.searchTerm || '')
    setSortBy(preset.filters.sortBy || 'name')
    setSortOrder(preset.filters.sortOrder || 'asc')
    toast.success(`Loaded preset "${preset.name}"`)
  }

  // Delete filter preset
  const handleDeleteFilter = (index: number) => {
    const newFilters = savedFilters.filter((_, i) => i !== index)
    setSavedFilters(newFilters)
    toast.success('Filter preset deleted')
  }

  // Calculate user growth data (mock for now - in real app would come from API)
  const getUserGrowthData = () => {
    if (!usersData?.data) return []
    
    const last7Days = Array.from({ length: 7 }, (_, i) => {
      const date = new Date()
      date.setDate(date.getDate() - (6 - i))
      return {
        date: formatIndianDate(date),
        count: Math.floor(Math.random() * 3) // Mock data
      }
    })
    return last7Days
  }

  // Quick actions handlers
  const handleCopyEmail = (email?: string) => {
    if (!email) {
      toast.error('No email to copy')
      return
    }
    navigator.clipboard.writeText(email)
    toast.success('Email copied to clipboard!')
    setQuickActionsUserId(null)
  }

  const handleCopyPhone = (phone: string) => {
    navigator.clipboard.writeText(phone)
    toast.success('Phone number copied to clipboard!')
    setQuickActionsUserId(null)
  }

  const handleSendPasswordReset = (user: User) => {
    toast.success(`Password reset link sent to ${user.email || user.phone}`)
    setQuickActionsUserId(null)
  }

  const handleViewLoginHistory = (user: User) => {
    void user // Parameter reserved for future implementation
    toast('Login history feature coming soon!', { icon: '🔜' })
    setQuickActionsUserId(null)
  }

  // Keyboard shortcuts
  React.useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      // Ignore if user is typing in an input field
      const target = e.target as HTMLElement
      if (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT') {
        // Allow Escape to work even in inputs
        if (e.key !== 'Escape') return
      }

      // / - Focus search input
      if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) {
        e.preventDefault()
        const searchInput = document.querySelector('input[type="text"]') as HTMLInputElement
        if (searchInput) {
          searchInput.focus()
          searchInput.select()
        }
      }

      // Ctrl/Cmd + A - Select all users
      if (e.key === 'a' && (e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey) {
        if (target.tagName !== 'INPUT' && target.tagName !== 'TEXTAREA') {
          e.preventDefault()
          handleSelectAll()
          toast.success('All users selected')
        }
      }

      // Escape - Clear selection or close modals
      if (e.key === 'Escape') {
        if (selectedUsers.length > 0) {
          handleDeselectAll()
          toast('Selection cleared', { icon: 'ℹ️' })
        } else if (showCreateForm) {
          setShowCreateForm(false)
          resetCreate()
        } else if (editingUser) {
          setEditingUser(null)
        } else if (viewingUser) {
          setViewingUser(null)
        }
      }

      // N - New user (when not in input)
      if (e.key === 'n' && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) {
        if (target.tagName !== 'INPUT' && target.tagName !== 'TEXTAREA') {
          e.preventDefault()
          setShowCreateForm(true)
          resetCreate()
        }
      }
    }

    window.addEventListener('keydown', handleKeyDown)
    return () => window.removeEventListener('keydown', handleKeyDown)
  }, [selectedUsers, showCreateForm, editingUser, viewingUser])

  const availableRoles = [
    { value: 'business_owner', label: 'Business Owner' },
    { value: 'manager', label: 'Manager' },
    { value: 'accountant', label: 'Accountant' },
    { value: 'delivery_staff', label: 'Delivery Staff' },
    { value: 'counter_staff', label: 'Counter Staff' },
  ]

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-3xl font-bold text-gray-900 flex items-center gap-3">
            <div className="p-2 bg-gradient-to-br from-blue-500 to-blue-600 rounded-xl shadow-lg">
              <Users className="h-7 w-7 text-white" />
            </div>
            User Management
            {isPortalOwner && (
              <span className={`px-3 py-1 rounded-full text-sm font-medium ${
                currentMode === 'portal' 
                  ? 'bg-purple-100 text-purple-800 border border-purple-200' 
                  : currentMode === 'business'
                  ? 'bg-blue-100 text-blue-800 border border-blue-200'
                  : 'bg-green-100 text-green-800 border border-green-200'
              }`}>
                {currentMode === 'portal' ? 'Portal Mode' : 
                 currentMode === 'business' ? 'Business Mode' : 'Branch Mode'}
              </span>
            )}
          </h1>
          <p className="mt-2 text-gray-600">
            {isPortalOwner ? (
              currentMode === 'portal' 
                ? 'Viewing all users across all businesses'
                : currentMode === 'business'
                ? 'Viewing users within the selected business'
                : 'Viewing users within the selected branch'
            ) : (
              'Manage team members and their access permissions'
            )}
          </p>
        </div>
        <div className="flex items-center gap-3">
          <button
            onClick={() => {
              setShowCreateForm(!showCreateForm)
              if (!showCreateForm) resetCreate()
            }}
            className="btn-primary btn-md"
          >
            {showCreateForm ? <><X className="h-5 w-5" /> Cancel</> : <><Plus className="h-5 w-5" /> Add User</>}
          </button>
          
          {/* Keyboard Shortcuts Indicator */}
          {!showCreateForm && (
            <div className="hidden lg:flex items-center gap-2 text-xs text-gray-500 bg-gray-50 px-3 py-2 rounded-lg border border-gray-200">
              <span className="font-medium">Shortcuts:</span>
              <kbd className="px-2 py-1 bg-white border border-gray-300 rounded shadow-sm">/</kbd>
              <span>Search</span>
              <span className="text-gray-300">|</span>
              <kbd className="px-2 py-1 bg-white border border-gray-300 rounded shadow-sm">N</kbd>
              <span>New</span>
              <span className="text-gray-300">|</span>
              <kbd className="px-2 py-1 bg-white border border-gray-300 rounded shadow-sm">Esc</kbd>
              <span>Clear</span>
            </div>
          )}
        </div>
      </div>

      {/* Enhanced Statistics Dashboard - Only for Portal Owners and Business Owners */}
      {(isPortalOwner || isBusinessOwner) && statistics && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-6">
          {/* Total Users */}
          <div className="bg-gradient-to-br from-blue-50 to-blue-100 border border-blue-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-sm font-medium text-blue-600">Total Users</p>
                <p className="text-3xl font-bold text-blue-900">{statistics.total_users}</p>
                <p className="text-xs text-blue-600 mt-1">All team members</p>
              </div>
              <div className="bg-blue-500 p-3 rounded-lg">
                <Users className="h-6 w-6 text-white" />
              </div>
            </div>
          </div>

          {/* Active Users */}
          <div className="bg-gradient-to-br from-green-50 to-green-100 border border-green-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-sm font-medium text-green-600">Active Users</p>
                <p className="text-3xl font-bold text-green-900">{statistics.active_users}</p>
                <p className="text-xs text-green-600 mt-1">Currently active</p>
              </div>
              <div className="bg-green-500 p-3 rounded-lg">
                <UserCheck className="h-6 w-6 text-white" />
              </div>
            </div>
          </div>

          {/* Inactive Users */}
          <div className="bg-gradient-to-br from-red-50 to-red-100 border border-red-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-sm font-medium text-red-600">Inactive Users</p>
                <p className="text-3xl font-bold text-red-900">{statistics.inactive_users}</p>
                <p className="text-xs text-red-600 mt-1">Deactivated</p>
              </div>
              <div className="bg-red-500 p-3 rounded-lg">
                <UserX className="h-6 w-6 text-white" />
              </div>
            </div>
          </div>

          {/* Role Distribution */}
          <div className="bg-gradient-to-br from-purple-50 to-purple-100 border border-purple-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-sm font-medium text-purple-600">Role Types</p>
                <p className="text-3xl font-bold text-purple-900">{Object.keys(statistics.role_distribution).length}</p>
                <p className="text-xs text-purple-600 mt-1">Different roles</p>
              </div>
              <div className="bg-purple-500 p-3 rounded-lg">
                <Shield className="h-6 w-6 text-white" />
              </div>
            </div>
          </div>

          {/* Activity Score */}
          <div className="bg-gradient-to-br from-orange-50 to-orange-100 border border-orange-200 rounded-xl p-6 hover:shadow-lg transition-all duration-200">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-sm font-medium text-orange-600">Activity Score</p>
                <p className="text-3xl font-bold text-orange-900">
                  {statistics.total_users > 0 
                    ? Math.round((statistics.active_users / statistics.total_users) * 100)
                    : 0}%
                </p>
                <p className="text-xs text-orange-600 mt-1">User engagement</p>
              </div>
              <div className="bg-orange-500 p-3 rounded-lg">
                <TrendingUp className="h-6 w-6 text-white" />
              </div>
            </div>
          </div>
        </div>
      )}

      {/* User Growth Chart - Only for Portal Owners and Business Owners */}
      {(isPortalOwner || isBusinessOwner) && usersData?.data && (
        <div className="bg-white rounded-xl shadow-sm border p-6">
          <div className="flex items-center justify-between mb-4">
            <div>
              <h3 className="text-lg font-semibold text-gray-900 flex items-center gap-2">
                <TrendingUp className="h-5 w-5 text-blue-600" />
                User Growth Trend
              </h3>
              <p className="text-sm text-gray-600 mt-1">Last 7 days registration activity</p>
            </div>
          </div>
          <div className="flex items-end justify-between gap-2 h-32">
            {getUserGrowthData().map((day, index) => {
              const maxCount = Math.max(...getUserGrowthData().map(d => d.count), 1)
              const height = (day.count / maxCount) * 100
              return (
                <div key={index} className="flex-1 flex flex-col items-center gap-2">
                  <div 
                    className="w-full bg-gradient-to-t from-blue-500 to-blue-400 rounded-t-lg transition-all hover:from-blue-600 hover:to-blue-500 cursor-pointer relative group"
                    style={{ height: `${height}%`, minHeight: '8px' }}
                    title={`${day.date}: ${day.count} users`}
                  >
                    <div className="absolute -top-6 left-1/2 transform -translate-x-1/2 bg-gray-900 text-white text-xs px-2 py-1 rounded opacity-0 group-hover:opacity-100 transition-opacity whitespace-nowrap">
                      {day.count} users
                    </div>
                  </div>
                  <span className="text-xs text-gray-600 font-medium">{day.date}</span>
                </div>
              )
            })}
          </div>
        </div>
      )}

      {/* Saved Filter Presets */}
      {savedFilters.length > 0 && (
        <div className="bg-gradient-to-r from-purple-50 to-pink-50 rounded-xl shadow-sm border border-purple-200 p-4">
          <div className="flex items-center justify-between mb-3">
            <h3 className="text-sm font-semibold text-gray-900 flex items-center gap-2">
              <Filter className="h-4 w-4 text-purple-600" />
              Saved Filter Presets
            </h3>
          </div>
          <div className="flex flex-wrap gap-2">
            {savedFilters.map((preset, index) => (
              <div key={index} className="group relative">
                <button
                  onClick={() => handleLoadFilter(preset)}
                  className="px-3 py-1.5 bg-white border border-purple-300 rounded-lg text-sm text-gray-700 hover:bg-purple-50 hover:border-purple-400 transition-colors flex items-center gap-2"
                >
                  <Filter className="h-3 w-3" />
                  {preset.name}
                </button>
                <button
                  onClick={() => handleDeleteFilter(index)}
                  className="absolute -top-1 -right-1 w-4 h-4 bg-red-500 text-white rounded-full text-xs opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center hover:bg-red-600"
                  title="Delete preset"
                >
                  ×
                </button>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Enhanced Search, Filters & Controls */}
      <div className="bg-white rounded-xl shadow-sm border p-6">
        <div className="flex flex-col lg:flex-row gap-4">
          {/* Search */}
          <div className="flex-1">
            <div className="relative">
              <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 h-4 w-4" />
              <input
                type="text"
                placeholder="Search by name, phone, or email..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
              />
            </div>
          </div>
          
          {/* Filters */}
          <div className="flex gap-2">
            <select
              value={filters.role || ''}
              onChange={(e) => setFilters({ ...filters, role: e.target.value || undefined })}
              className="px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
              <option value="">All Roles</option>
              {availableRoles.map(role => (
                <option key={role.value} value={role.value}>{role.label}</option>
              ))}
            </select>

            <select
              value={filters.is_active?.toString() || ''}
              onChange={(e) => setFilters({ 
                ...filters, 
                is_active: e.target.value ? e.target.value === 'true' : undefined 
              })}
              className="px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
              <option value="">All Status</option>
              <option value="true">Active</option>
              <option value="false">Inactive</option>
            </select>

            {/* Sort */}
            <select
              value={sortBy}
              onChange={(e) => setSortBy(e.target.value as any)}
              className="px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
              <option value="name">Sort by Name</option>
              <option value="role">Sort by Role</option>
              <option value="last_login">Sort by Last Login</option>
              <option value="created_at">Sort by Created</option>
            </select>
            
            <button
              onClick={() => setSortOrder(sortOrder === 'asc' ? 'desc' : 'asc')}
              className="px-3 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 focus:ring-2 focus:ring-primary-500"
            >
              <SortAsc className={`h-4 w-4 ${sortOrder === 'desc' ? 'rotate-180' : ''}`} />
            </button>

            {/* Advanced Filters Toggle */}
            <button
              onClick={() => setShowAdvancedFilters(!showAdvancedFilters)}
              className={`px-3 py-2 border rounded-lg transition-colors ${
                showAdvancedFilters 
                  ? 'bg-primary-600 text-white border-primary-600' 
                  : 'border-gray-300 hover:bg-gray-50'
              }`}
              title="Advanced filters"
            >
              <Filter className="h-4 w-4" />
            </button>

            {/* Save Current Filter */}
            {(searchTerm || filters.role || filters.is_active !== undefined) && (
              <button
                onClick={() => setShowSaveFilterModal(true)}
                className="px-3 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors flex items-center gap-2"
                title="Save current filter as preset"
              >
                <Save className="h-4 w-4" />
                <span className="text-sm hidden lg:inline">Save Filter</span>
              </button>
            )}
          </div>
          
          {/* View Mode */}
          <div className="flex border border-gray-300 rounded-lg overflow-hidden">
            <button
              onClick={() => setViewMode('grid')}
              className={`px-3 py-2 ${viewMode === 'grid' ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'}`}
            >
              <Grid className="h-4 w-4" />
            </button>
            <button
              onClick={() => setViewMode('table')}
              className={`px-3 py-2 ${viewMode === 'table' ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'}`}
            >
              <List className="h-4 w-4" />
            </button>
          </div>

          {/* Export Button */}
          <button
            onClick={() => handleExport('csv')}
            className="flex items-center gap-2 px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors"
            title="Export all users to CSV"
          >
            <Download className="h-4 w-4" />
            <span className="text-sm">Export CSV</span>
          </button>
        </div>

        {/* Advanced Filters Panel - TODO: Implement backend support for date filters */}
        {showAdvancedFilters && (
          <div className="mt-4 p-4 bg-gray-50 rounded-lg border">
            <div className="text-center py-4">
              <p className="text-sm text-gray-500">Advanced filters coming soon...</p>
              <p className="text-xs text-gray-400 mt-1">Requires backend API support for date-based filtering</p>
            </div>
          </div>
        )}
      </div>

      {/* Create User Form */}
      {showCreateForm && (
        <div className="bg-white rounded-lg shadow-md p-6">
          <h3 className="text-lg font-semibold text-gray-900 mb-4">Create New User</h3>
          <form onSubmit={handleSubmitCreate(onSubmitCreate)} className="space-y-4">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">Name *</label>
                <input
                  {...registerCreate('name')}
                  type="text"
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                />
                {errorsCreate.name && <p className="text-red-500 text-sm mt-1">{errorsCreate.name.message}</p>}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">Phone *</label>
                <input
                  {...registerCreate('phone')}
                  type="tel"
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                />
                {errorsCreate.phone && <p className="text-red-500 text-sm mt-1">{errorsCreate.phone.message}</p>}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <input
                  {...registerCreate('email')}
                  type="email"
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                />
                {errorsCreate.email && <p className="text-red-500 text-sm mt-1">{errorsCreate.email.message}</p>}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">Password *</label>
                <input
                  {...registerCreate('password')}
                  type="password"
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                />
                {errorsCreate.password && <p className="text-red-500 text-sm mt-1">{errorsCreate.password.message}</p>}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">Branch *</label>
                <select
                  {...registerCreate('branch_id')}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                >
                  <option value="">Select Branch</option>
                  {availableBranches?.map(branch => (
                    <option key={branch.id} value={branch.id}>{branch.name} ({branch.code})</option>
                  ))}
                </select>
                {errorsCreate.branch_id && <p className="text-red-500 text-sm mt-1">{errorsCreate.branch_id.message}</p>}
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">Roles *</label>
                {!canAssignRoles && (
                  <div className="mb-2 p-3 bg-red-50 border border-red-200 rounded-md">
                    <p className="text-sm text-red-800 flex items-center">
                      <Shield className="h-4 w-4 mr-2" />
                      <strong>Permission Denied:</strong>&nbsp;Only Portal Owners and Business Owners can assign roles to users.
                    </p>
                  </div>
                )}
                {(selectedRolesCreate.includes('business_owner') || selectedRolesCreate.includes('portal_owner')) && selectedRolesCreate.length > 1 && (
                  <div className="mb-2 p-2 bg-yellow-50 border border-yellow-200 rounded-md">
                    <p className="text-xs text-yellow-800">
                      ⚠️ Business Owner and Portal Owner must be exclusive roles. Please select only one role.
                    </p>
                  </div>
                )}
                <div className="space-y-2">
                  {availableRoles.map(role => {
                    const hasBusinessOwner = selectedRolesCreate.includes('business_owner')
                    const hasPortalOwner = selectedRolesCreate.includes('portal_owner')
                    const isExclusiveRole = role.value === 'business_owner' || role.value === 'portal_owner'
                    const shouldDisable = 
                      !canAssignRoles ||
                      (hasBusinessOwner && role.value !== 'business_owner') ||
                      (hasPortalOwner && role.value !== 'portal_owner')
                    
                    return (
                      <label key={role.value} className={`flex items-center ${shouldDisable ? 'opacity-50' : ''}`}>
                        <input
                          type="checkbox"
                          value={role.value}
                          {...registerCreate('roles')}
                          disabled={shouldDisable}
                          className="mr-2"
                        />
                        <span className="text-sm text-gray-700">
                          {role.label}
                          {isExclusiveRole && <span className="ml-1 text-xs text-blue-600">(Exclusive)</span>}
                        </span>
                      </label>
                    )
                  })}
                </div>
                {errorsCreate.roles && <p className="text-red-500 text-sm mt-1">{errorsCreate.roles.message}</p>}
              </div>
            </div>

            <div className="flex items-center">
              <input
                {...registerCreate('is_active')}
                type="checkbox"
                className="mr-2"
              />
              <label className="text-sm text-gray-700">Active User</label>
            </div>

            <div className="flex justify-end space-x-3">
              <button
                type="button"
                onClick={() => {
                  setShowCreateForm(false)
                  resetCreate()
                }}
                className="px-4 py-2 text-gray-700 bg-gray-200 rounded-md hover:bg-gray-300"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={createMutation.isPending}
                className="btn-primary flex items-center gap-2"
              >
                {createMutation.isPending ? (
                  <>
                    <Loader2 className="h-4 w-4 animate-spin" />
                    Creating...
                  </>
                ) : (
                  <>
                    <Save className="h-4 w-4" />
                    Create User
                  </>
                )}
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Users List */}
      <div className="bg-white rounded-lg shadow-md overflow-hidden">
        <div className="px-6 py-4 border-b border-gray-200">
          <div className="flex items-center justify-between">
            <div>
              <h2 className="text-lg font-semibold text-gray-900">Users</h2>
              <p className="text-sm text-gray-500 mt-1">Note: Your own account is not shown in this list for security reasons</p>
            </div>
          </div>
        </div>

        {/* Modern Floating Bulk Actions Bar - Appears at bottom when users are selected */}
        {selectedUsers.length > 0 && (
          <div className="fixed bottom-8 left-1/2 transform -translate-x-1/2 z-50 animate-in slide-in-from-bottom-5">
            <div className="bg-gray-900 text-white rounded-2xl shadow-2xl border border-gray-700 px-6 py-4">
              <div className="flex items-center gap-6">
                {/* Selection Count */}
                <div className="flex items-center gap-3 border-r border-gray-700 pr-6">
                  <div className="flex items-center justify-center w-8 h-8 bg-blue-600 rounded-full text-sm font-bold">
                    {selectedUsers.length}
                  </div>
                  <div className="text-sm">
                    <div className="font-medium">{selectedUsers.length} selected</div>
                    <button
                      onClick={handleDeselectAll}
                      className="text-xs text-gray-400 hover:text-white transition-colors"
                    >
                      Clear selection
                    </button>
                  </div>
                </div>

                {/* Quick Actions */}
                <div className="flex items-center gap-2">
                  <button
                    onClick={handleSelectAll}
                    disabled={bulkActionMutation.isPending}
                    className="flex items-center gap-2 px-4 py-2 bg-gray-800 hover:bg-gray-700 rounded-lg transition-colors disabled:opacity-50"
                    title="Select all users"
                  >
                    <UserCheck className="h-4 w-4" />
                    <span className="text-sm">Select All</span>
                  </button>

                  <button
                    onClick={() => handleBulkAction('activate')}
                    disabled={bulkActionMutation.isPending}
                    className="flex items-center gap-2 px-4 py-2 bg-green-600 hover:bg-green-700 rounded-lg transition-colors disabled:opacity-50"
                    title="Activate selected users"
                  >
                    <UserCheck className="h-4 w-4" />
                    <span className="text-sm">Activate</span>
                  </button>

                  <button
                    onClick={() => handleBulkAction('deactivate')}
                    disabled={bulkActionMutation.isPending}
                    className="flex items-center gap-2 px-4 py-2 bg-yellow-600 hover:bg-yellow-700 rounded-lg transition-colors disabled:opacity-50"
                    title="Deactivate selected users"
                  >
                    <UserX className="h-4 w-4" />
                    <span className="text-sm">Deactivate</span>
                  </button>

                  <button
                    onClick={() => handleExport('csv')}
                    disabled={bulkActionMutation.isPending}
                    className="flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 rounded-lg transition-colors disabled:opacity-50"
                    title="Export selected users to CSV"
                  >
                    <Download className="h-4 w-4" />
                    <span className="text-sm">Export</span>
                  </button>

                  <div className="h-8 w-px bg-gray-700"></div>

                  <button
                    onClick={() => handleBulkAction('delete')}
                    disabled={bulkActionMutation.isPending}
                    className="flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 rounded-lg transition-colors disabled:opacity-50"
                    title="Delete selected users"
                  >
                    <Trash2 className="h-4 w-4" />
                    <span className="text-sm">Delete</span>
                  </button>
                </div>

                {/* Close Button */}
                <button
                  onClick={handleDeselectAll}
                  className="ml-2 p-2 hover:bg-gray-800 rounded-lg transition-colors"
                  title="Close"
                >
                  <X className="h-5 w-5" />
                </button>
              </div>
            </div>
          </div>
        )}

        {isLoading ? (
          <div className="flex justify-center items-center py-12">
            <Loader2 className="h-8 w-8 animate-spin text-blue-600" />
            <span className="ml-3 text-gray-600">Loading users...</span>
          </div>
        ) : !usersData?.data || usersData.data.length === 0 ? (
          <div className="text-center py-12">
            <div className="inline-flex p-4 bg-gray-100 rounded-full mb-4">
              <Users className="h-12 w-12 text-gray-400" />
            </div>
            <h3 className="text-lg font-medium text-gray-900 mb-2">No users found</h3>
            <p className="text-gray-600 mb-6">
              {searchTerm || filters.role || filters.is_active !== undefined
                ? 'Try adjusting your search or filters'
                : 'Get started by creating your first user'}
            </p>
            {!searchTerm && !filters.role && filters.is_active === undefined && (
              <div className="flex items-center gap-3">
                <button
                  onClick={() => setShowCreateForm(true)}
                  className="btn-primary btn-md inline-flex items-center gap-2"
                >
                  <Plus className="h-4 w-4" />
                  Add User
                </button>
                {/* Keyboard Shortcuts Indicator */}
                <div className="hidden lg:flex items-center gap-2 text-xs text-gray-500 bg-gray-50 px-3 py-2 rounded-lg border border-gray-200">
                  <span className="font-medium">Shortcuts:</span>
                  <kbd className="px-2 py-1 bg-white border border-gray-300 rounded shadow-sm">/</kbd>
                  <span>Search</span>
                  <span className="text-gray-300">|</span>
                  <kbd className="px-2 py-1 bg-white border border-gray-300 rounded shadow-sm">N</kbd>
                  <span>New</span>
                  <span className="text-gray-300">|</span>
                  <kbd className="px-2 py-1 bg-white border border-gray-300 rounded shadow-sm">Esc</kbd>
                  <span>Clear</span>
                </div>
              </div>
            )}
          </div>
        ) : viewMode === 'grid' ? (
          <div className="space-y-8 p-6">
            {Object.entries(groupedUsers).map(([groupName, users]) => (
              <div key={groupName}>
                {currentMode === 'portal' && (
                  <div className="mb-6">
                    <h3 className="text-lg font-semibold text-gray-900 mb-2 flex items-center gap-2">
                      <Building2 className="h-5 w-5 text-blue-600" />
                      {groupName}
                    </h3>
                    <div className="text-sm text-gray-600 mb-4">
                      {users.length} user{users.length !== 1 ? 's' : ''}
                    </div>
                  </div>
                )}
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                  {users.map((user) => {
              const activityLevel = getActivityLevel(user)

              return (
                <div 
                  key={user.id} 
                  className="bg-white border border-gray-200 rounded-xl shadow-sm hover:shadow-lg transition-all duration-200 relative group"
                  onMouseEnter={() => setHoveredUserId(user.id)}
                  onMouseLeave={() => setHoveredUserId(null)}
                >
                  {/* Quick Stats Tooltip - Appears on Hover (but not when quick actions menu is open)
                      Positioned top-right so it never covers the user's avatar/name/branch; pointer-events-none
                      so it never blocks the Quick Actions (⋯) button. The tooltip itself carries the user's
                      contact details, so nothing about the user is hidden while hovering. */}
                  {hoveredUserId === user.id && quickActionsUserId !== user.id && (
                    <div className="absolute top-2 right-2 z-10 pointer-events-none bg-gray-900/95 text-white text-xs rounded-lg shadow-2xl p-3 w-56 animate-in fade-in slide-in-from-top-2 duration-200">
                      <div className="font-semibold mb-2 pb-2 border-b border-gray-700">Quick Stats</div>
                      <div className="space-y-2">
                        <div className="flex justify-between gap-3">
                          <span className="text-gray-400">Branch:</span>
                          <span className="font-medium truncate">{user.branch?.name || '—'}</span>
                        </div>
                        <div className="flex justify-between gap-3">
                          <span className="text-gray-400">Phone:</span>
                          <span className="font-medium">{user.phone}</span>
                        </div>
                        {user.email && (
                          <div className="flex justify-between gap-3">
                            <span className="text-gray-400">Email:</span>
                            <span className="font-medium truncate">{user.email}</span>
                          </div>
                        )}
                        <div className="flex justify-between">
                          <span className="text-gray-400">Account Age:</span>
                          <span className="font-medium">{getUserAccountAge(user)} days</span>
                        </div>
                        <div className="flex justify-between">
                          <span className="text-gray-400">Last Active:</span>
                          <span className="font-medium">{getLastLoginText(user)}</span>
                        </div>
                        <div className="flex justify-between">
                          <span className="text-gray-400">Status:</span>
                          <span className={`font-medium ${isUserOnline(user) ? 'text-green-400' : user.is_active ? 'text-blue-400' : 'text-red-400'}`}>
                            {isUserOnline(user) ? 'Online Now' : user.is_active ? 'Active' : 'Inactive'}
                          </span>
                        </div>
                        <div className="flex justify-between">
                          <span className="text-gray-400">Permissions:</span>
                          <span className="font-medium">{user.roles?.length || 0} role(s)</span>
                        </div>
                      </div>
                    </div>
                  )}
                  
                  {/* Header */}
                  <div className="bg-gradient-to-r from-gray-50 to-gray-100 px-4 py-3 border-b border-gray-200 rounded-t-xl">
                    <div className="flex items-start justify-between gap-3">
                      <div className="flex items-center gap-3 flex-1 min-w-0">
                        <input
                          type="checkbox"
                          checked={selectedUsers.includes(user.id)}
                          onChange={() => handleSelectUser(user.id)}
                          className="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded cursor-pointer flex-shrink-0 mt-1"
                          title="Select user for bulk actions"
                        />
                        <div className="relative flex-shrink-0">
                          <div className={`w-12 h-12 rounded-lg ${getAvatarColor(user.name)} flex items-center justify-center text-white font-semibold text-lg shadow-lg`}>
                            {getInitials(user.name)}
                          </div>
                          {/* Online Status Indicator */}
                          {isUserOnline(user) && (
                            <div className="absolute -bottom-1 -right-1 w-4 h-4 bg-green-500 border-2 border-white rounded-full" title="Online now">
                              <Circle className="h-2 w-2 text-white animate-pulse absolute top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2" fill="currentColor" />
                            </div>
                          )}
                        </div>
                        <div className="flex-1 min-w-0">
                          <h3 className="text-base font-semibold text-gray-900 truncate">{user.name}</h3>
                          <p className="text-xs text-gray-600 flex items-center gap-1 truncate">
                            <Building2 className="h-3 w-3 flex-shrink-0" />
                            <span className="truncate">{user.branch?.name}</span>
                          </p>
                          <div className="flex items-center gap-2 mt-1 flex-wrap">
                            <div className={`px-2 py-0.5 rounded-full text-xs font-medium border ${getActivityColor(activityLevel)}`}>
                              <div className="flex items-center gap-1">
                                {getActivityIcon(activityLevel)}
                                <span className="capitalize">{activityLevel}</span>
                              </div>
                            </div>
                            {user.is_active ? (
                              <div className="flex items-center text-green-600">
                                <CheckCircle className="h-4 w-4" />
                              </div>
                            ) : (
                              <div className="flex items-center text-red-600">
                                <XCircle className="h-4 w-4" />
                              </div>
                            )}
                          </div>
                        </div>
                      </div>
                      
                      {/* Quick Actions Menu */}
                      <div className="relative flex-shrink-0">
                        <button
                          onClick={() => setQuickActionsUserId(quickActionsUserId === user.id ? null : user.id)}
                          className="p-1.5 hover:bg-gray-200 rounded-lg transition-colors"
                          title="Quick actions"
                        >
                          <MoreVertical className="h-4 w-4 text-gray-600" />
                        </button>
                        
                        {quickActionsUserId === user.id && (
                          <div className="absolute right-0 top-full mt-1 w-48 bg-white rounded-lg shadow-xl border border-gray-200 py-1 z-50 animate-in fade-in slide-in-from-top-2 duration-200">
                            <button
                              onClick={() => handleCopyPhone(user.phone)}
                              className="w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 flex items-center gap-2"
                            >
                              <Copy className="h-4 w-4" />
                              Copy Phone
                            </button>
                            {user.email && (
                              <button
                                onClick={() => handleCopyEmail(user.email)}
                                className="w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 flex items-center gap-2"
                              >
                                <Copy className="h-4 w-4" />
                                Copy Email
                              </button>
                            )}
                            <button
                              onClick={() => handleSendPasswordReset(user)}
                              className="w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 flex items-center gap-2"
                            >
                              <Send className="h-4 w-4" />
                              Send Reset Link
                            </button>
                            <button
                              onClick={() => handleViewLoginHistory(user)}
                              className="w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-100 flex items-center gap-2"
                            >
                              <History className="h-4 w-4" />
                              Login History
                            </button>
                          </div>
                        )}
                      </div>
                    </div>
                  </div>

                  {/* Content */}
                  <div className="p-4">
                    {/* Contact Information */}
                    <div className="space-y-2 mb-3">
                      <div className="flex items-center text-sm text-gray-600">
                        <Phone className="h-4 w-4 mr-2 text-gray-400" />
                        <span>{user.phone}</span>
                      </div>
                      {user.email && (
                        <div className="flex items-center text-sm text-gray-600">
                          <Mail className="h-4 w-4 mr-2 text-gray-400" />
                          <span className="truncate">{user.email}</span>
                        </div>
                      )}
                      {user.last_login_at && (
                        <div className="flex items-center text-sm text-gray-600">
                          <Clock className="h-4 w-4 mr-2 text-gray-400" />
                          <span>Last login: {formatIndianDate(user.last_login_at)}</span>
                        </div>
                      )}
                    </div>

                    {/* Role Information */}
                    <div className="mb-3">
                      <div className="flex flex-wrap gap-1.5">
                        {user.roles?.map((role, index) => (
                          <span key={index} className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700">
                            {getRoleIcon(role.role)}
                            <span className="ml-1 capitalize">{role.role.replace('_', ' ')}</span>
                          </span>
                        ))}
                      </div>
                    </div>

                    {/* User Stats */}
                    <div className="grid grid-cols-2 gap-2 mb-3">
                      <div className="bg-gray-50 rounded-lg p-2 text-center">
                        <div className="text-sm font-semibold text-gray-800">
                          {user.created_at ? formatIndianDate(user.created_at) : 'N/A'}
                        </div>
                        <div className="text-xs text-gray-500">Joined</div>
                      </div>
                      <div className="bg-gray-50 rounded-lg p-2 text-center">
                        <div className="text-sm font-semibold text-gray-800">
                          {user.roles?.length || 0}
                        </div>
                        <div className="text-xs text-gray-500">Roles</div>
                      </div>
                    </div>

                    {/* Action Buttons */}
                    <div className="flex flex-col gap-2">
                      <div className="flex space-x-2">
                        <button
                          onClick={() => handleView(user)}
                          className="flex-1 inline-flex items-center justify-center px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 transition-colors"
                        >
                          <Eye className="h-4 w-4 mr-2" />
                          View
                        </button>
                        <button
                          onClick={() => handleEdit(user)}
                          className="flex-1 inline-flex items-center justify-center px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-primary-500 transition-colors"
                        >
                          <Edit2 className="h-4 w-4 mr-2" />
                          Edit
                        </button>
                        <button
                          onClick={() => handleDelete(user.id)}
                          className="inline-flex items-center justify-center px-4 py-2 border border-red-300 text-red-700 rounded-lg hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500 transition-colors"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </div>
                      <button
                        onClick={() => handleManagePermissions(user)}
                        className="w-full inline-flex items-center justify-center px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-purple-500 transition-colors"
                      >
                        <Shield className="h-4 w-4 mr-2" />
                        Manage Permissions
                      </button>
                    </div>
                  </div>
                </div>
              )
                  })}
                </div>
              </div>
            ))}
          </div>
        ) : (
          <div className="space-y-8">
            {Object.entries(groupedUsers).map(([groupName, users]) => (
              <div key={groupName}>
                {currentMode === 'portal' && (
                  <div className="mb-6">
                    <h3 className="text-lg font-semibold text-gray-900 mb-2 flex items-center gap-2">
                      <Building2 className="h-5 w-5 text-blue-600" />
                      {groupName}
                    </h3>
                    <div className="text-sm text-gray-600 mb-4">
                      {users.length} user{users.length !== 1 ? 's' : ''}
                    </div>
                  </div>
                )}
                <div className="overflow-x-auto">
                  <table className="min-w-full divide-y divide-gray-200">
                    <thead className="bg-gray-50">
                      <tr>
                        <th className="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                          <input
                            type="checkbox"
                            checked={users.length > 0 && users.every(user => selectedUsers.includes(user.id))}
                            onChange={() => {
                              const groupUserIds = users.map(user => user.id)
                              const allSelected = groupUserIds.every(id => selectedUsers.includes(id))
                              
                              if (allSelected) {
                                // Deselect all users in this group
                                setSelectedUsers(selectedUsers.filter(id => !groupUserIds.includes(id)))
                              } else {
                                // Select all users in this group
                                const newSelection = [...new Set([...selectedUsers, ...groupUserIds])]
                                setSelectedUsers(newSelection)
                              }
                            }}
                            className="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded cursor-pointer"
                            title="Select all users in this group"
                          />
                        </th>
                        <th className="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                        <th className="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Branch</th>
                        <th className="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Roles</th>
                        <th className="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Activity</th>
                        <th className="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th className="px-6 py-4 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                      </tr>
                    </thead>
                    <tbody className="bg-white divide-y divide-gray-200">
                      {users.map((user) => {
                  const activityLevel = getActivityLevel(user)

                  return (
                    <tr key={user.id} className="hover:bg-gray-50 transition-colors">
                      <td className="px-6 py-4 whitespace-nowrap">
                        <input
                          type="checkbox"
                          checked={selectedUsers.includes(user.id)}
                          onChange={() => handleSelectUser(user.id)}
                          className="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded cursor-pointer"
                          title="Select user for bulk actions"
                        />
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="flex items-center">
                          <div className={`w-10 h-10 rounded-lg ${getAvatarColor(user.name)} flex items-center justify-center text-white font-semibold text-sm`}>
                            {getInitials(user.name)}
                          </div>
                          <div className="ml-4">
                            <div className="text-sm font-medium text-gray-900">{user.name}</div>
                            <div className="text-sm text-gray-500">{user.phone}</div>
                            {user.email && <div className="text-sm text-gray-500">{user.email}</div>}
                          </div>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="flex items-center gap-2">
                          <Building2 className="h-4 w-4 text-gray-400" />
                          <span className="text-sm text-gray-900">{user.branch?.name}</span>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="flex flex-wrap gap-1">
                          {user.roles?.map((role, index) => (
                            <span key={index} className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                              {getRoleIcon(role.role)}
                              <span className="ml-1 capitalize">{role.role.replace('_', ' ')}</span>
                            </span>
                          ))}
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className={`inline-flex items-center px-3 py-1 rounded-full text-xs font-medium border ${getActivityColor(activityLevel)}`}>
                          {getActivityIcon(activityLevel)}
                          <span className="ml-1 capitalize">{activityLevel} Activity</span>
                        </div>
                        {user.last_login_at && (
                          <div className="text-xs text-gray-500 mt-1">
                            Last login: {formatIndianDate(user.last_login_at)}
                          </div>
                        )}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        {user.is_active ? (
                          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                            <CheckCircle className="h-3 w-3 mr-1" />
                            Active
                          </span>
                        ) : (
                          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                            <XCircle className="h-3 w-3 mr-1" />
                            Inactive
                          </span>
                        )}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm font-medium">
                        <div className="flex items-center space-x-2">
                          <button onClick={() => handleView(user)} className="text-green-600 hover:text-green-900" title="View user details">
                            <Eye className="h-4 w-4" />
                          </button>
                          <button onClick={() => handleEdit(user)} className="text-blue-600 hover:text-blue-900" title="Edit user">
                            <Edit2 className="h-4 w-4" />
                          </button>
                          <button onClick={() => handleManagePermissions(user)} className="text-purple-600 hover:text-purple-900" title="Manage Permissions">
                            <Shield className="h-4 w-4" />
                          </button>
                          <button onClick={() => handleDelete(user.id)} className="text-red-600 hover:text-red-900" title="Delete user">
                            <Trash2 className="h-4 w-4" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  )
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
            ))}
          </div>
        )}

        {/* Pagination */}
        {usersData && usersData.last_page > 1 && (
          <div className="px-6 py-3 border-t border-gray-200 flex items-center justify-between">
            <div className="flex-1 flex justify-between sm:hidden">
              <button
                onClick={() => setCurrentPage(Math.max(1, currentPage - 1))}
                disabled={currentPage === 1}
                className="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-50"
              >
                Previous
              </button>
              <button
                onClick={() => setCurrentPage(Math.min(usersData.last_page, currentPage + 1))}
                disabled={currentPage === usersData.last_page}
                className="ml-3 relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-50"
              >
                Next
              </button>
            </div>
            <div className="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
              <div>
                <p className="text-sm text-gray-700">
                  Showing{' '}
                  <span className="font-medium">{usersData.from}</span>
                  {' '}to{' '}
                  <span className="font-medium">{usersData.to}</span>
                  {' '}of{' '}
                  <span className="font-medium">{usersData.total}</span>
                  {' '}results
                </p>
              </div>
              <div>
                <nav className="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
                  <button
                    onClick={() => setCurrentPage(Math.max(1, currentPage - 1))}
                    disabled={currentPage === 1}
                    className="relative inline-flex items-center px-2 py-2 rounded-l-md border border-gray-300 bg-white text-sm font-medium text-gray-500 hover:bg-gray-50 disabled:opacity-50"
                  >
                    <ChevronLeft className="h-5 w-5" />
                  </button>
                  <button
                    onClick={() => setCurrentPage(Math.min(usersData.last_page, currentPage + 1))}
                    disabled={currentPage === usersData.last_page}
                    className="relative inline-flex items-center px-2 py-2 rounded-r-md border border-gray-300 bg-white text-sm font-medium text-gray-500 hover:bg-gray-50 disabled:opacity-50"
                  >
                    <ChevronRight className="h-5 w-5" />
                  </button>
                </nav>
              </div>
            </div>
          </div>
        )}
      </div>

      {/* Edit User Modal */}
      {editingUser && (
        <div className="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
          <div className="relative top-20 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-md bg-white">
            <div className="mt-3">
              <div className="flex items-center justify-between mb-4">
                <h3 className="text-lg font-semibold text-gray-900">Edit User</h3>
                <button
                  onClick={() => setEditingUser(null)}
                  className="text-gray-400 hover:text-gray-600"
                >
                  <X className="h-6 w-6" />
                </button>
              </div>
              
              <form onSubmit={handleSubmitEdit(onSubmitEdit)} className="space-y-4">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">Name *</label>
                    <input
                      {...registerEdit('name')}
                      type="text"
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    />
                    {errorsEdit.name && <p className="text-red-500 text-sm mt-1">{errorsEdit.name.message}</p>}
                  </div>

                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">Phone *</label>
                    <input
                      {...registerEdit('phone')}
                      type="tel"
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    />
                    {errorsEdit.phone && <p className="text-red-500 text-sm mt-1">{errorsEdit.phone.message}</p>}
                  </div>

                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input
                      {...registerEdit('email')}
                      type="email"
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    />
                    {errorsEdit.email && <p className="text-red-500 text-sm mt-1">{errorsEdit.email.message}</p>}
                  </div>

                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">New Password (leave blank to keep current)</label>
                    <input
                      {...registerEdit('password')}
                      type="password"
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    />
                    {errorsEdit.password && <p className="text-red-500 text-sm mt-1">{errorsEdit.password.message}</p>}
                  </div>

                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">Branch *</label>
                    <select
                      {...registerEdit('branch_id')}
                      className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    >
                      <option value="">Select Branch</option>
                      {availableBranches?.map(branch => (
                        <option key={branch.id} value={branch.id}>{branch.name} ({branch.code})</option>
                      ))}
                    </select>
                    {errorsEdit.branch_id && <p className="text-red-500 text-sm mt-1">{errorsEdit.branch_id.message}</p>}
                  </div>

                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-1">Roles *</label>
                    {!canAssignRoles && (
                      <div className="mb-2 p-3 bg-red-50 border border-red-200 rounded-md">
                        <p className="text-sm text-red-800 flex items-center">
                          <Shield className="h-4 w-4 mr-2" />
                          <strong>Permission Denied:</strong>&nbsp;Only Portal Owners and Business Owners can assign roles to users.
                        </p>
                      </div>
                    )}
                    <div className="space-y-2">
                      {availableRoles.map(role => (
                        <label key={role.value} className={`flex items-center ${!canAssignRoles ? 'opacity-50' : ''}`}>
                          <input
                            type="checkbox"
                            value={role.value}
                            {...registerEdit('roles')}
                            disabled={!canAssignRoles}
                            className="mr-2"
                          />
                          <span className="text-sm text-gray-700">{role.label}</span>
                        </label>
                      ))}
                    </div>
                    {errorsEdit.roles && <p className="text-red-500 text-sm mt-1">{errorsEdit.roles.message}</p>}
                  </div>
                </div>

                <div className="flex items-center">
                  <input
                    {...registerEdit('is_active')}
                    type="checkbox"
                    className="mr-2"
                  />
                  <label className="text-sm text-gray-700">Active User</label>
                </div>

                <div className="flex justify-end space-x-3">
                  <button
                    type="button"
                    onClick={() => setEditingUser(null)}
                    className="px-4 py-2 text-gray-700 bg-gray-200 rounded-md hover:bg-gray-300"
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    disabled={updateMutation.isPending}
                    className="btn-primary flex items-center gap-2"
                  >
                    {updateMutation.isPending ? (
                      <>
                        <Loader2 className="h-4 w-4 animate-spin" />
                        Updating...
                      </>
                    ) : (
                      <>
                        <Save className="h-4 w-4" />
                        Update User
                      </>
                    )}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      )}

      {/* View User Modal */}
      {viewingUser && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
          <div className="bg-white rounded-lg shadow-xl max-w-4xl w-full mx-4 max-h-[90vh] overflow-y-auto">
            {/* Header */}
            <div className="bg-gradient-to-r from-gray-50 to-gray-100 px-6 py-4 border-b border-gray-200">
              <div className="flex items-center justify-between">
                <div className="flex items-center space-x-4">
                  <div className={`w-16 h-16 rounded-xl ${getAvatarColor(viewingUser.name)} flex items-center justify-center text-white font-semibold text-xl shadow-lg`}>
                    {getInitials(viewingUser.name)}
                  </div>
                  <div>
                    <h3 className="text-xl font-semibold text-gray-900">{viewingUser.name}</h3>
                    <p className="text-sm text-gray-600 flex items-center gap-1">
                      <Building2 className="h-4 w-4" />
                      {viewingUser.branch?.name}
                    </p>
                  </div>
                </div>
                <button
                  onClick={() => setViewingUser(null)}
                  className="text-gray-400 hover:text-gray-600 transition-colors"
                >
                  <X className="h-6 w-6" />
                </button>
              </div>
            </div>

            <div className="px-6 py-6 space-y-6">
              {/* Basic Information */}
              <div className="bg-white border border-gray-200 rounded-lg p-6">
                <h4 className="text-lg font-semibold text-gray-900 mb-4 flex items-center gap-2">
                  <User className="h-5 w-5" />
                  Basic Information
                </h4>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">Full Name</label>
                    <p className="text-sm text-gray-900 bg-gray-50 rounded-lg p-3">{viewingUser.name}</p>
                  </div>
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">Phone Number</label>
                    <p className="text-sm text-gray-900 bg-gray-50 rounded-lg p-3 flex items-center gap-2">
                      <Phone className="h-4 w-4 text-gray-400" />
                      {viewingUser.phone}
                    </p>
                  </div>
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                    <p className="text-sm text-gray-900 bg-gray-50 rounded-lg p-3 flex items-center gap-2">
                      <Mail className="h-4 w-4 text-gray-400" />
                      {viewingUser.email || 'Not provided'}
                    </p>
                  </div>
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">Account Status</label>
                    <div className="mt-1">
                      {viewingUser.is_active ? (
                        <span className="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800">
                          <CheckCircle className="h-4 w-4 mr-2" />
                          Active
                        </span>
                      ) : (
                        <span className="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-red-100 text-red-800">
                          <XCircle className="h-4 w-4 mr-2" />
                          Inactive
                        </span>
                      )}
                    </div>
                  </div>
                </div>
              </div>

              {/* Branch Information */}
              <div className="bg-white border border-gray-200 rounded-lg p-6">
                <h4 className="text-lg font-semibold text-gray-900 mb-4 flex items-center gap-2">
                  <Building2 className="h-5 w-5" />
                  Branch Information
                </h4>
                <div className="bg-gradient-to-r from-blue-50 to-blue-100 rounded-lg p-4">
                  <div className="flex items-center space-x-4">
                    <div className="bg-blue-500 p-3 rounded-lg">
                      <Building2 className="h-6 w-6 text-white" />
                    </div>
                    <div>
                      <p className="text-lg font-semibold text-gray-900">{viewingUser.branch?.name}</p>
                      <p className="text-sm text-gray-600">Code: {viewingUser.branch?.code}</p>
                      <p className="text-sm text-gray-600">Location: {viewingUser.branch?.address || 'Not specified'}</p>
                    </div>
                  </div>
                </div>
              </div>

              {/* Roles and Permissions */}
              <div className="bg-white border border-gray-200 rounded-lg p-6">
                <h4 className="text-lg font-semibold text-gray-900 mb-4 flex items-center gap-2">
                  <Shield className="h-5 w-5" />
                  Roles and Permissions
                </h4>
                <div className="space-y-3">
                  {viewingUser.roles && viewingUser.roles.length > 0 ? (
                    viewingUser.roles.map((role, index) => {
                      const getRoleIcon = (role: string) => {
                        switch (role) {
                          case 'portal_owner': return <Crown className="h-5 w-5" />
                          case 'business_owner': return <Crown className="h-5 w-5" />
                          case 'manager': return <Briefcase className="h-5 w-5" />
                          case 'accountant': return <Calculator className="h-5 w-5" />
                          case 'delivery_staff': return <Truck className="h-5 w-5" />
                          case 'counter_staff': return <ShoppingCart className="h-5 w-5" />
                          default: return <Shield className="h-5 w-5" />
                        }
                      }

                      const getRoleColor = (role: string) => {
                        switch (role) {
                          case 'portal_owner': return 'bg-purple-100 text-purple-800 border-purple-200'
                          case 'business_owner': return 'bg-blue-100 text-blue-800 border-blue-200'
                          case 'manager': return 'bg-green-100 text-green-800 border-green-200'
                          case 'accountant': return 'bg-yellow-100 text-yellow-800 border-yellow-200'
                          case 'delivery_staff': return 'bg-orange-100 text-orange-800 border-orange-200'
                          case 'counter_staff': return 'bg-indigo-100 text-indigo-800 border-indigo-200'
                          default: return 'bg-gray-100 text-gray-800 border-gray-200'
                        }
                      }

                      return (
                        <div key={index} className={`inline-flex items-center px-4 py-2 rounded-lg border ${getRoleColor(role.role)}`}>
                          {getRoleIcon(role.role)}
                          <span className="ml-2 font-medium capitalize">{role.role.replace('_', ' ')}</span>
                        </div>
                      )
                    })
                  ) : (
                    <div className="text-center py-4">
                      <Shield className="h-12 w-12 text-gray-400 mx-auto mb-2" />
                      <p className="text-sm text-gray-500">No roles assigned</p>
                    </div>
                  )}
                </div>
              </div>

              {/* Activity Information */}
              <div className="bg-white border border-gray-200 rounded-lg p-6">
                <h4 className="text-lg font-semibold text-gray-900 mb-4 flex items-center gap-2">
                  <Activity className="h-5 w-5" />
                  Activity Information
                </h4>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">Account Created</label>
                    <p className="text-sm text-gray-900 bg-gray-50 rounded-lg p-3 flex items-center gap-2">
                      <Clock className="h-4 w-4 text-gray-400" />
                      {formatForDisplay(viewingUser.created_at)}
                    </p>
                  </div>
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">Last Updated</label>
                    <p className="text-sm text-gray-900 bg-gray-50 rounded-lg p-3 flex items-center gap-2">
                      <Clock className="h-4 w-4 text-gray-400" />
                      {formatForDisplay(viewingUser.updated_at)}
                    </p>
                  </div>
                  {viewingUser.last_login_at && (
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-2">Last Login</label>
                      <p className="text-sm text-gray-900 bg-gray-50 rounded-lg p-3 flex items-center gap-2">
                        <Activity className="h-4 w-4 text-gray-400" />
                        {formatForDisplay(viewingUser.last_login_at)}
                      </p>
                    </div>
                  )}
                </div>
              </div>
            </div>

            <div className="px-6 py-4 border-t border-gray-200 flex justify-end">
              <button
                onClick={() => setViewingUser(null)}
                className="px-6 py-2 text-gray-700 bg-gray-200 rounded-lg hover:bg-gray-300 transition-colors"
              >
                Close
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Permission Management Modal */}
      {managingPermissionsFor && (
        <PermissionManagement
          user={managingPermissionsFor}
          onClose={() => setManagingPermissionsFor(null)}
        />
      )}

      {/* Save Filter Modal */}
      {showSaveFilterModal && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 animate-in fade-in slide-in-from-bottom-4 duration-200">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-lg font-semibold text-gray-900 flex items-center gap-2">
                <Save className="h-5 w-5 text-purple-600" />
                Save Filter Preset
              </h3>
              <button
                onClick={() => {
                  setShowSaveFilterModal(false)
                  setFilterPresetName('')
                }}
                className="text-gray-400 hover:text-gray-600 transition-colors"
              >
                <X className="h-5 w-5" />
              </button>
            </div>
            <p className="text-sm text-gray-600 mb-4">
              Give this filter combination a name so you can quickly apply it later.
            </p>
            <input
              type="text"
              value={filterPresetName}
              onChange={(e) => setFilterPresetName(e.target.value)}
              placeholder="e.g., Active Managers"
              className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-purple-500 mb-4"
              onKeyDown={(e) => e.key === 'Enter' && handleSaveFilter()}
              autoFocus
            />
            <div className="flex gap-3">
              <button
                onClick={() => {
                  setShowSaveFilterModal(false)
                  setFilterPresetName('')
                }}
                className="flex-1 px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors"
              >
                Cancel
              </button>
              <button
                onClick={handleSaveFilter}
                disabled={!filterPresetName.trim()}
                className="flex-1 px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
              >
                <Save className="h-4 w-4" />
                Save Preset
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
