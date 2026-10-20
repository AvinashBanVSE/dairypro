import { create } from 'zustand'
import { persist } from 'zustand/middleware'
import { AuthState, User, LoginCredentials, Business } from '@/types'
import apiService from '@/services/api'

interface AuthStore extends AuthState {
  login: (credentials: LoginCredentials) => Promise<void>
  logout: () => void
  setUser: (user: User) => void
  updateUser: (user: User) => void
  clearAuth: () => void
  refreshUser: () => Promise<void>
  refreshPermissions: () => Promise<void>
  setCurrentBusiness: (business: Business) => void
  hasRole: (role: string) => boolean
  hasAnyRole: (roles: string[]) => boolean
  hasPermission: (resource: string, action?: string) => boolean
  canAccessResource: (resource: string) => boolean
  // Portal Owner Context Switching
  selectedBusinessId: string | null
  selectedBranchId: string | null
  setBusinessContext: (businessId: string | null) => void
  setBranchContext: (branchId: string | null) => void
  clearContext: () => void
  // Branch-scoped actions availability
  canActInBranch: () => boolean
  // User Permissions & Resources
  userPermissions: Array<{resource: string, action: string, permission: string}>
  accessibleResources: Record<string, string>
}

// Helper function to detect user roles
const detectUserRoles = (user: User | null) => {
  if (!user || !user.roles) {
    return { isPortalOwner: false, isBusinessOwner: false }
  }
  
  // Handle both flat array ['role1', 'role2'] and object array [{role: 'role1'}, {role: 'role2'}]
  const roles = Array.isArray(user.roles)
    ? user.roles.map(r => typeof r === 'string' ? r : r.role)
    : []
  
  return {
    isPortalOwner: roles.includes('portal_owner'),
    isBusinessOwner: roles.includes('business_owner')
  }
}

export const useAuthStore = create<AuthStore>()(
  persist(
    (set, get) => ({
      user: null,
      token: null,
      isAuthenticated: false,
      isPortalOwner: false,
      isBusinessOwner: false,
      currentBusiness: null,
      // Portal Owner Context
      selectedBusinessId: null,
      selectedBranchId: null,
      // User Permissions & Resources
      userPermissions: [],
      accessibleResources: {},

      login: async (credentials: LoginCredentials) => {
        try {
          // Real backend login
          const response = await apiService.post<any>('/auth/login', credentials)
          const { user, token } = response.data as any
          const userObj = user as unknown as User
          const roleFlags = detectUserRoles(userObj)

          // Auto-set business context for business owners (but NOT branch - start in Business Mode)
          let selectedBusinessId = null
          let selectedBranchId = null
          
          if (roleFlags.isBusinessOwner && userObj.business) {
            selectedBusinessId = userObj.business.id
            // Do NOT auto-set branch - business owners start in Business Mode
            selectedBranchId = null
          }

          set({
            user: userObj,
            token: token as string,
            isAuthenticated: true,
            isPortalOwner: roleFlags.isPortalOwner,
            isBusinessOwner: roleFlags.isBusinessOwner,
            currentBusiness: userObj.business || null,
            selectedBusinessId,
            selectedBranchId,
          })
          
          // Load user permissions after successful login
          await get().refreshPermissions()
        } catch (error) {
          set({
            user: null,
            token: null,
            isAuthenticated: false,
            isPortalOwner: false,
            isBusinessOwner: false,
            currentBusiness: null,
            selectedBusinessId: null,
            selectedBranchId: null,
            userPermissions: [],
            accessibleResources: {},
          })
          throw error
        }
      },

      logout: async () => {
        try {
          if (get().isAuthenticated) {
            await apiService.post('/auth/logout')
          }
        } catch (error) {
          // Ignore logout errors, still clear local state
          console.error('Logout error:', error)
        } finally {
          set({
            user: null,
            token: null,
            isAuthenticated: false,
            isPortalOwner: false,
            isBusinessOwner: false,
            currentBusiness: null,
            selectedBusinessId: null,
            selectedBranchId: null,
            userPermissions: [],
            accessibleResources: {},
          })
        }
      },

      setUser: (user: User) => {
        const roleFlags = detectUserRoles(user)
        set({ 
          user, 
          isPortalOwner: roleFlags.isPortalOwner,
          isBusinessOwner: roleFlags.isBusinessOwner,
          currentBusiness: user.business || null,
        })
      },

      updateUser: (user: User) => {
        const roleFlags = detectUserRoles(user)
        set({ 
          user,
          isPortalOwner: roleFlags.isPortalOwner,
          isBusinessOwner: roleFlags.isBusinessOwner,
          currentBusiness: user.business || null,
        })
      },

      clearAuth: () => {
        set({
          user: null,
          token: null,
          isAuthenticated: false,
          isPortalOwner: false,
          isBusinessOwner: false,
          currentBusiness: null,
          selectedBusinessId: null,
          selectedBranchId: null,
          userPermissions: [],
          accessibleResources: {},
        })
      },

      refreshUser: async () => {
        try {
          const response = await apiService.get<{ user: User }>('/auth/me')
          const user = (response.data as any).user as User
          const roleFlags = detectUserRoles(user)
          
          // Auto-set business context for business owners (but NOT branch - start in Business Mode)
          let selectedBusinessId = null
          let selectedBranchId = null
          
          if (roleFlags.isBusinessOwner && user.business) {
            selectedBusinessId = user.business.id
            // Do NOT auto-set branch - business owners start in Business Mode
            selectedBranchId = null
          }
          
          set({ 
            user,
            isPortalOwner: roleFlags.isPortalOwner,
            isBusinessOwner: roleFlags.isBusinessOwner,
            currentBusiness: user.business || null,
            selectedBusinessId,
            selectedBranchId,
          })
          
          // Also refresh permissions after user refresh
          await get().refreshPermissions()
        } catch (error) {
          // If refresh fails, clear auth
          get().clearAuth()
          throw error
        }
      },

      refreshPermissions: async () => {
        const currentState = get()
        
        // Only fetch permissions if user is authenticated
        if (!currentState.isAuthenticated || !currentState.token) {
          set({
            userPermissions: [],
            accessibleResources: {},
          })
          return
        }
        
        try {
          const response = await apiService.get('/users/accessible-resources')
          // Backend returns response.data with the actual data, not nested under 'data'
          const data = (response.data || response) as any
          
          if (data) {
            set({
              userPermissions: Array.isArray(data.permissions) ? data.permissions : [],
              accessibleResources: data.accessible_resources || {},
            })
          } else {
            console.warn('No data received from permissions endpoint')
            set({
              userPermissions: [],
              accessibleResources: {},
            })
          }
        } catch (error) {
          console.error('Failed to refresh permissions:', error)
          // Don't throw error here, just set empty permissions
          set({
            userPermissions: [],
            accessibleResources: {},
          })
        }
      },

      setCurrentBusiness: (business: Business) => {
        set({ currentBusiness: business })
      },

      hasRole: (role: string) => {
        const user = get().user
        if (!user || !user.roles) return false
        return user.roles.some(r => (typeof r === 'string' ? r : r.role) === role)
      },

      hasAnyRole: (roles: string[]) => {
        const user = get().user
        if (!user || !user.roles) return false
        return user.roles.some(r => roles.includes(typeof r === 'string' ? r : r.role))
      },

      hasPermission: (resource: string, action: string = 'viewAny') => {
        const permissions = get().userPermissions
        return permissions.some(p => p.resource === resource && p.action === action && p.permission === 'granted')
      },

      canAccessResource: (resource: string) => {
        const accessibleResources = get().accessibleResources
        return resource in accessibleResources
      },

      // Branch-scoped actions are available when:
      // - Portal/business owners explicitly selected a branch (Branch Mode), OR
      // - Non-owner roles are inherently bound to their own branch (user.branch_id)
      //   — backend resolves their branch automatically via user.branch_id.
      canActInBranch: () => {
        const state = get()
        if (state.isPortalOwner || state.isBusinessOwner) {
          return !!state.selectedBranchId
        }
        return !!state.user?.branch_id
      },

      // Portal Owner Context Methods
      setBusinessContext: (businessId: string | null) => {
        set({ 
          selectedBusinessId: businessId,
          // Clear branch when changing business
          selectedBranchId: businessId ? get().selectedBranchId : null
        })
      },

      setBranchContext: (branchId: string | null) => {
        set({ selectedBranchId: branchId })
      },

      clearContext: () => {
        set({ 
          selectedBusinessId: null,
          selectedBranchId: null
        })
      },
    }),
    {
      name: 'dairy-pro-auth',
      partialize: (state) => ({
        user: state.user,
        token: state.token,
        isAuthenticated: state.isAuthenticated,
        isPortalOwner: state.isPortalOwner,
        isBusinessOwner: state.isBusinessOwner,
        currentBusiness: state.currentBusiness,
        selectedBusinessId: state.selectedBusinessId,
        selectedBranchId: state.selectedBranchId,
        userPermissions: state.userPermissions,
        accessibleResources: state.accessibleResources,
      }),
    }
  )
)
