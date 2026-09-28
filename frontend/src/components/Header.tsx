import React, { useState } from 'react'
import { useAuthStore } from '@/store/authStore'
import { Bell, User, LogOut, ChevronDown, Settings, Building2 } from 'lucide-react'
import { Link } from 'react-router-dom'
import BranchSwitcher from './BranchSwitcher'
import BusinessSwitcher from './BusinessSwitcher'
import { ModeIndicator } from './ModeIndicator'
import { Tooltip, TooltipTrigger, TooltipContent } from './ui/tooltip'

interface RoleConfig {
  className: string
  badgeClass: string
  icon: any
  label: string
}

interface HeaderProps {
  title?: string
  userRole?: string | null
  roleConfig?: Record<string, RoleConfig>
}

export default function Header({ title = "Dashboard", userRole, roleConfig }: HeaderProps) {
  const { user, logout, isPortalOwner } = useAuthStore()
  const [isProfileOpen, setIsProfileOpen] = useState(false)

  const handleLogout = async () => {
    try {
      await logout()
    } catch (error) {
      // Error is handled by the store
    }
  }

  return (
    <header className="bg-white shadow-sm border-b border-gray-200">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="flex justify-between items-center py-4">
          {/* Left side - Title */}
          <div className="flex items-center">
            <h1 className="text-xl font-semibold text-gray-900">{title}</h1>
          </div>

          {/* Right side - Portal Link, Branch Switcher, Notifications and Profile Dropdown */}
          <div className="flex items-center space-x-4">
            {/* Portal Owner Link */}
            {isPortalOwner && (
              <Tooltip>
                <TooltipTrigger asChild>
                  <Link 
                    to="/portal" 
                    className="flex items-center gap-2 px-3 py-2 text-sm font-medium text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-md transition-colors"
                  >
                    <Building2 className="h-4 w-4" />
                    Portal
                  </Link>
                </TooltipTrigger>
                <TooltipContent>Access portal management</TooltipContent>
              </Tooltip>
            )}
            
            {/* Business Switcher (for portal owners only) */}
            <BusinessSwitcher />
            
            {/* Branch Switcher (for owners only) */}
            <BranchSwitcher />

            {/* Mode Indicator */}
            <ModeIndicator />

            {/* Notifications */}
            <Tooltip>
              <TooltipTrigger asChild>
                <button className="p-2 text-gray-400 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 rounded-full">
                  <Bell className="h-6 w-6" />
                </button>
              </TooltipTrigger>
              <TooltipContent>View notifications</TooltipContent>
            </Tooltip>

            {/* Profile Dropdown */}
            <div className="relative">
              <Tooltip>
                <TooltipTrigger asChild>
                  <button
                    onClick={() => setIsProfileOpen(!isProfileOpen)}
                    className="flex items-center space-x-3 p-2 text-gray-700 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 rounded-md"
                  >
                    <div className="h-8 w-8 rounded-full bg-primary-500 flex items-center justify-center">
                      <User className="h-5 w-5 text-white" />
                    </div>
                    <div className="hidden md:block text-left">
                      <p className="text-sm font-medium text-gray-900">{user?.name}</p>
                      <p className="text-xs text-gray-500">{user?.phone}</p>
                    </div>
                    <ChevronDown className="h-4 w-4 text-gray-400" />
                  </button>
                </TooltipTrigger>
                <TooltipContent>Open profile menu</TooltipContent>
              </Tooltip>

              {/* Dropdown Menu */}
              {isProfileOpen && (
                <div className="absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg py-1 z-50 border border-gray-200">
                  <div className="px-4 py-2 border-b border-gray-100">
                    <p className="text-sm font-medium text-gray-900">{user?.name}</p>
                    <p className="text-xs text-gray-500">{user?.phone}</p>
                    {userRole && roleConfig && roleConfig[userRole] && (
                      <span className={`mt-1 inline-flex items-center ${roleConfig[userRole].badgeClass}`}>
                        {React.createElement(roleConfig[userRole].icon, { className: "h-3 w-3 mr-1" })}
                        {roleConfig[userRole].label}
                      </span>
                    )}
                  </div>
                  <a
                    href="/profile"
                    className="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                    onClick={() => setIsProfileOpen(false)}
                  >
                    <Settings className="h-4 w-4 mr-3" />
                    Profile Settings
                  </a>
                  <button
                    onClick={() => {
                      setIsProfileOpen(false)
                      handleLogout()
                    }}
                    className="flex items-center w-full px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"
                  >
                    <LogOut className="h-4 w-4 mr-3" />
                    Logout
                  </button>
                </div>
              )}
            </div>
          </div>
        </div>
      </div>
    </header>
  )
}
