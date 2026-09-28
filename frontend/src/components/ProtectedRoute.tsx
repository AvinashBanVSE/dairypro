import React from 'react'
import { Navigate } from 'react-router-dom'
import { useAuthStore } from '@/store/authStore'

interface ProtectedRouteProps {
  children: React.ReactNode
  resource?: string
  action?: string
  roles?: string[]
  fallbackPath?: string
}

export const ProtectedRoute: React.FC<ProtectedRouteProps> = ({ 
  children, 
  resource, 
  action = 'viewAny', 
  roles = [], 
  fallbackPath = '/dashboard' 
}) => {
  const { user, canAccessResource, hasAnyRole, hasPermission } = useAuthStore()

  if (!user) {
    return <Navigate to="/login" replace />
  }

  // Check resource-based permissions first
  if (resource) {
    // Check for explicit permission
    if (hasPermission(resource, action)) {
      return <>{children}</>
    }
    
    // Check if user can access the resource (combines roles + permissions)
    if (canAccessResource(resource)) {
      return <>{children}</>
    }
    
    // If resource specified but no access, deny
    return <Navigate to={fallbackPath} replace />
  }

  // Fallback to role-based checking
  if (roles.length > 0) {
    if (!hasAnyRole(roles)) {
      return <Navigate to={fallbackPath} replace />
    }
  }

  return <>{children}</>
}

export default ProtectedRoute