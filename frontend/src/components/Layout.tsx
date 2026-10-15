import React, { useState, useEffect } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useAuthStore } from '@/store/authStore'
import Header from './Header'
import Footer from './Footer'
import { Tooltip, TooltipTrigger, TooltipContent } from './ui/tooltip'
import {
  LayoutDashboard,
  Truck,
  Users,
  ShoppingCart,
  CreditCard,
  Package,
  BarChart3,
  Menu,
  X,
  LogOut,
  User,
  Tags,
  Building,
  Calendar,
  TrendingUp,
  ShoppingBag,
  ChevronDown,
  ChevronRight,
  UserCircle2,
  Box,
  LineChart,
  Settings as SettingIcon,
  FileText,
  ClipboardCheck,
  Factory,
  UserCog,
  Receipt,
  Crown,
  Building2,
  Shield,
  Calculator,
  MapPin,
  Truck as TruckIcon,
  ShoppingCart as CartIcon,
} from 'lucide-react'

interface LayoutProps {
  children: React.ReactNode
}

interface MenuItem {
  name: string
  href: string
  icon: any
  ownerOnly?: boolean
  ownerOnlyPortal?: boolean
  managerOrOwner?: boolean
  resource?: string // Resource-based permission check
  action?: string   // Action for permission check
  description?: string // Tooltip description
}

interface MenuGroup {
  name: string
  icon: any
  items: MenuItem[]
  resource?: string // For resource-based access control
}

// Grouped navigation structure - Business Function Grouping
const navigationGroups: MenuGroup[] = [
  {
    name: 'Operations',
    icon: Truck,
    items: [
      { name: 'Deliveries', href: '/deliveries', icon: Truck, resource: 'delivery', description: 'Manage and track deliveries' },
      { name: 'POS', href: '/pos', icon: ShoppingCart, resource: 'counter_sale', description: 'Counter sales and transactions' },
      { name: 'Subscriptions', href: '/subscriptions', icon: Calendar, resource: 'subscription', description: 'Customer subscriptions and recurring orders' },
    ],
  },
  {
    name: 'Customer Management',
    icon: UserCircle2,
    items: [
      { name: 'Customers', href: '/customers', icon: Users, resource: 'customer', description: 'Manage customer information' },
      { name: 'Billing', href: '/billing', icon: CreditCard, resource: 'invoice', description: 'Invoices and billing records' },
    ],
  },
  {
    name: 'Inventory & Products',
    icon: Box,
    items: [
      { name: 'Products', href: '/products', icon: Package, resource: 'product', description: 'Product catalog and variants' },
      { name: 'Taxonomy', href: '/taxonomy', icon: Tags, resource: 'taxonomy', description: 'Categories, brands, and classifications' },
      { name: 'Inventory', href: '/inventory', icon: Box, resource: 'inventory', description: 'Stock levels and inventory tracking' },
    ],
  },
  {
    name: 'Purchase & Suppliers',
    icon: ShoppingBag,
    items: [
      { name: 'Purchase Dashboard', href: '/purchase', icon: ShoppingBag, resource: 'supplier', description: 'Purchase overview and management' },
      { name: 'Suppliers', href: '/purchase/suppliers', icon: UserCog, resource: 'supplier', description: 'Supplier information and contacts' },
      { name: 'Purchase Orders', href: '/purchase/orders', icon: FileText, resource: 'purchase_order', description: 'Create and manage purchase orders' },
      { name: 'Goods Receipts', href: '/purchase/receipts', icon: ClipboardCheck, resource: 'goods_receipt', description: 'Record received goods and shipments' },
      { name: 'Raw Material Processing', href: '/purchase/processing', icon: Factory, resource: 'goods_receipt', description: 'Process and manage raw materials' },
      { name: 'Monthly Statements', href: '/purchase/suppliers/monthly-statements', icon: Receipt, resource: 'supplier', description: 'Supplier monthly billing statements' },
    ],
  },
  {
    name: 'Analytics & Reports',
    icon: LineChart,
    items: [
      { name: 'Analytics', href: '/analytics', icon: TrendingUp, resource: 'report', description: 'Business performance analytics' },
      { name: 'Reports', href: '/reports', icon: BarChart3, resource: 'report', description: 'Generate and view reports' },
    ],
  },
  {
    name: 'System Administration',
    icon: SettingIcon,
    items: [
      { name: 'Business Profile', href: '/business-profile', icon: Building2, resource: 'business_profile', description: 'Manage business information and invoice branding' },
      { name: 'Branches', href: '/branches', icon: Building, resource: 'branch', description: 'Manage business branches' },
      { name: 'Users', href: '/users', icon: Users, resource: 'user', description: 'User accounts and permissions' },
      { name: 'Ola Maps Integration', href: '/portal/integrations/ola-maps', icon: MapPin, ownerOnlyPortal: true, description: 'Configure Ola Maps API credentials' },
    ],
  },
]

const standaloneItems: MenuItem[] = [
  { name: 'Dashboard', href: '/dashboard', icon: LayoutDashboard, description: 'Main dashboard overview' },
]

export default function Layout({ children }: LayoutProps) {
  const [sidebarOpen, setSidebarOpen] = useState(false)
  const [expandedGroups, setExpandedGroups] = useState<Set<string>>(new Set())
  const location = useLocation()
  const { user, logout, hasAnyRole, canAccessResource, refreshPermissions } = useAuthStore()

  // Role mapping for styling and icons
  const roleConfig: Record<string, { className: string; badgeClass: string; icon: any; label: string }> = {
    portal_owner: {
      className: 'role-portal_owner',
      badgeClass: 'role-badge-portal_owner',
      icon: Crown,
      label: 'Portal Owner'
    },
    business_owner: {
      className: 'role-business_owner',
      badgeClass: 'role-badge-business_owner',
      icon: Building2,
      label: 'Business Owner'
    },
    manager: {
      className: 'role-manager',
      badgeClass: 'role-badge-manager',
      icon: Shield,
      label: 'Manager'
    },
    accountant: {
      className: 'role-accountant',
      badgeClass: 'role-badge-accountant',
      icon: Calculator,
      label: 'Accountant'
    },
    delivery_staff: {
      className: 'role-delivery_staff',
      badgeClass: 'role-badge-delivery_staff',
      icon: TruckIcon,
      label: 'Delivery Staff'
    },
    counter_staff: {
      className: 'role-counter_staff',
      badgeClass: 'role-badge-counter_staff',
      icon: CartIcon,
      label: 'Counter Staff'
    }
  }

  // Get user's primary role
  const getUserRole = () => {
    if (!user?.roles) return null
    
    // Check for roles in priority order
    const roles = Array.isArray(user.roles) 
      ? user.roles.map(r => typeof r === 'string' ? r : r.role)
      : []
    
    // Return the first matching role from our config
    for (const roleKey of Object.keys(roleConfig)) {
      if (roles.includes(roleKey)) {
        return roleKey
      }
    }
    
    return null
  }

  const userRole = getUserRole()

  // Load user permissions on component mount
  useEffect(() => {
    const loadPermissions = async () => {
      try {
        await refreshPermissions()
      } catch (error) {
        console.error('Failed to load permissions:', error)
      }
    }
    
    if (user) {
      loadPermissions()
    }
  }, [user, refreshPermissions])

  // Apply role-based classes to body
  useEffect(() => {
    if (userRole && roleConfig[userRole]) {
      document.body.className = roleConfig[userRole].className
    } else {
      document.body.className = ''
    }
    
    return () => {
      document.body.className = ''
    }
  }, [userRole])

  // Load expanded state from localStorage on mount
  useEffect(() => {
    const saved = localStorage.getItem('sidebar-expanded-groups')
    if (saved) {
      const savedGroups = JSON.parse(saved)
      // Accordion: only keep the first expanded group
      setExpandedGroups(new Set(savedGroups.length > 0 ? [savedGroups[0]] : []))
    } else {
      // Default: expand the first group that contains the current page, or the first group
      const currentGroup = navigationGroups.find(group => 
        group.items.some(item => location.pathname.startsWith(item.href))
      )
      if (currentGroup) {
        setExpandedGroups(new Set([currentGroup.name]))
      } else {
        // Expand first group by default
        setExpandedGroups(new Set([navigationGroups[0]?.name].filter(Boolean)))
      }
    }
  }, [])

  // Save expanded state to localStorage
  useEffect(() => {
    localStorage.setItem('sidebar-expanded-groups', JSON.stringify(Array.from(expandedGroups)))
  }, [expandedGroups])

  const handleLogout = async () => {
    try {
      await logout()
    } catch (error) {
      // Error is handled by the store
    }
  }

  const toggleGroup = (groupName: string) => {
    // Accordion behavior: only one group can be expanded at a time
    if (expandedGroups.has(groupName)) {
      // If clicking the currently expanded group, collapse it
      setExpandedGroups(new Set())
    } else {
      // Expand the clicked group and collapse all others
      setExpandedGroups(new Set([groupName]))
    }
  }

  const filterMenuItem = (item: MenuItem) => {
    // Priority 1: Check resource-based permissions
    if (item.resource) {
      return canAccessResource(item.resource)
    }
    
    // Priority 2: Fallback to role-based checks
    if (item.ownerOnlyPortal) {
      // Portal Owner only — not visible to business owners or other roles
      return hasAnyRole(['portal_owner'])
    }
    if (item.ownerOnly) {
      // Check for portal_owner or business_owner roles
      return hasAnyRole(['portal_owner', 'business_owner'])
    }
    if (item.managerOrOwner) {
      // Check for portal_owner, business_owner, or manager roles
      return hasAnyRole(['portal_owner', 'business_owner', 'manager'])
    }
    return true
  }

  const filterGroup = (group: MenuGroup) => {
    // Check if group itself has a resource requirement
    if (group.resource && !canAccessResource(group.resource)) {
      return false
    }
    
    // Check if any items in the group are accessible
    return group.items.some(filterMenuItem)
  }

  // Get page title based on current route
  const getPageTitle = () => {
    // Check standalone items
    const standalone = standaloneItems.find(item => location.pathname.startsWith(item.href))
    if (standalone) return standalone.name

    // Check grouped items
    for (const group of navigationGroups) {
      const found = group.items.find(item => location.pathname.startsWith(item.href))
      if (found) return found.name
    }
    return 'Dashboard'
  }

  return (
    <div className="h-screen flex overflow-hidden bg-gray-100">
      {/* Mobile sidebar */}
      <div className={`fixed inset-0 flex z-40 md:hidden ${sidebarOpen ? '' : 'hidden'}`}>
        <div className="fixed inset-0 bg-gray-600 bg-opacity-75" onClick={() => setSidebarOpen(false)} />
        <div className="relative flex-1 flex flex-col max-w-xs w-full bg-white">
          <div className="absolute top-0 right-0 -mr-12 pt-2">
            <button
              type="button"
              className="ml-1 flex items-center justify-center h-10 w-10 rounded-full focus:outline-none focus:ring-2 focus:ring-inset focus:ring-white"
              onClick={() => setSidebarOpen(false)}
            >
              <X className="h-6 w-6 text-white" />
            </button>
          </div>
          <div className="flex-1 h-0 pt-5 pb-4 overflow-y-auto">
            <div className="flex-shrink-0 flex items-center px-4">
              <h1 className="text-xl font-bold text-dairy-600">Dairy Pro</h1>
            </div>
            <nav className="mt-5 px-2 space-y-1">
              {/* Standalone items */}
              {standaloneItems.map((item) => {
                const isActive = location.pathname.startsWith(item.href)
                return (
                  <Tooltip key={item.name}>
                    <TooltipTrigger asChild>
                      <Link
                        to={item.href}
                        className={`${
                          isActive
                            ? 'bg-primary-100 text-primary-900'
                            : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                        } group flex items-center px-2 py-2 text-base font-medium rounded-md`}
                        onClick={() => setSidebarOpen(false)}
                      >
                        <item.icon
                          className={`${
                            isActive ? 'text-primary-500' : 'text-gray-400 group-hover:text-gray-500'
                          } mr-4 flex-shrink-0 h-6 w-6`}
                        />
                        {item.name}
                      </Link>
                    </TooltipTrigger>
                    {item.description && <TooltipContent>{item.description}</TooltipContent>}
                  </Tooltip>
                )
              })}

              {/* Grouped items */}
              {navigationGroups.filter(filterGroup).map((group) => {
                const isExpanded = expandedGroups.has(group.name)
                const hasActiveItem = group.items.some(item => location.pathname.startsWith(item.href))
                
                return (
                  <div key={group.name} className="space-y-1">
                    <button
                      onClick={() => toggleGroup(group.name)}
                      className={`${
                        hasActiveItem ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                      } group w-full flex items-center justify-between px-2 py-2 text-base font-medium rounded-md transition-colors`}
                    >
                      <div className="flex items-center">
                        <group.icon
                          className={`${
                            hasActiveItem ? 'text-primary-500' : 'text-gray-400 group-hover:text-gray-500'
                          } mr-4 flex-shrink-0 h-6 w-6`}
                        />
                        {group.name}
                      </div>
                      {isExpanded ? (
                        <ChevronDown className="h-4 w-4 text-gray-400" />
                      ) : (
                        <ChevronRight className="h-4 w-4 text-gray-400" />
                      )}
                    </button>
                    
                    {isExpanded && (
                      <div className="ml-4 space-y-1">
                        {group.items.filter(filterMenuItem).map((item) => {
                          // Check if this is the most specific match among siblings
                          const allItemHrefs = group.items.map(i => i.href)
                          const hasMoreSpecificMatch = allItemHrefs.some(href => 
                            href !== item.href && 
                            href.startsWith(item.href + '/') && 
                            location.pathname.startsWith(href)
                          )
                          const isActive = (location.pathname === item.href || 
                            location.pathname.startsWith(item.href + '/')) && !hasMoreSpecificMatch
                          return (
                            <Tooltip key={item.name}>
                              <TooltipTrigger asChild>
                                <Link
                                  to={item.href}
                                  className={`${
                                    isActive
                                      ? 'bg-primary-100 text-primary-900'
                                      : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                                  } group flex items-center px-2 py-2 text-sm font-medium rounded-md`}
                                  onClick={() => setSidebarOpen(false)}
                                >
                                  <item.icon
                                    className={`${
                                      isActive ? 'text-primary-500' : 'text-gray-400 group-hover:text-gray-500'
                                    } mr-3 flex-shrink-0 h-5 w-5`}
                                  />
                                  {item.name}
                                </Link>
                              </TooltipTrigger>
                              {item.description && <TooltipContent>{item.description}</TooltipContent>}
                            </Tooltip>
                          )
                        })}
                      </div>
                    )}
                  </div>
                )
              })}
            </nav>
          </div>
        </div>
      </div>

      {/* Desktop sidebar - full height */}
      <div className="hidden md:flex md:flex-shrink-0">
        <div className="flex flex-col w-64">
          <div className="flex flex-col h-screen border-r border-gray-200 bg-white">
            <div className="flex-1 flex flex-col pt-5 pb-4 overflow-y-auto">
              <div className="flex items-center flex-shrink-0 px-4">
                <h1 className="text-xl font-bold text-dairy-600">Dairy Pro</h1>
              </div>
              <nav className="mt-5 flex-1 px-2 bg-white space-y-1">
                {/* Standalone items */}
                {standaloneItems.map((item) => {
                  const isActive = location.pathname.startsWith(item.href)
                  return (
                    <Tooltip key={item.name}>
                      <TooltipTrigger asChild>
                        <Link
                          to={item.href}
                          className={`${
                            isActive
                              ? 'bg-primary-100 text-primary-900'
                              : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                          } group flex items-center px-2 py-2 text-sm font-medium rounded-md transition-colors`}
                        >
                          <item.icon
                            className={`${
                              isActive ? 'text-primary-500' : 'text-gray-400 group-hover:text-gray-500'
                            } mr-3 flex-shrink-0 h-6 w-6`}
                          />
                          {item.name}
                        </Link>
                      </TooltipTrigger>
                      {item.description && <TooltipContent>{item.description}</TooltipContent>}
                    </Tooltip>
                  )
                })}

                {/* Grouped items */}
                {navigationGroups.filter(filterGroup).map((group) => {
                  const isExpanded = expandedGroups.has(group.name)
                  const hasActiveItem = group.items.some(item => location.pathname.startsWith(item.href))
                  
                  return (
                    <div key={group.name} className="space-y-1">
                      <button
                        onClick={() => toggleGroup(group.name)}
                        className={`${
                          hasActiveItem ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                        } group w-full flex items-center justify-between px-2 py-2 text-sm font-medium rounded-md transition-colors`}
                      >
                        <div className="flex items-center">
                          <group.icon
                            className={`${
                              hasActiveItem ? 'text-primary-500' : 'text-gray-400 group-hover:text-gray-500'
                            } mr-3 flex-shrink-0 h-5 w-5`}
                          />
                          <span className="truncate">{group.name}</span>
                        </div>
                        {isExpanded ? (
                          <ChevronDown className="h-4 w-4 text-gray-400 transition-transform" />
                        ) : (
                          <ChevronRight className="h-4 w-4 text-gray-400 transition-transform" />
                        )}
                      </button>
                      
                      {isExpanded && (
                        <div className="ml-3 pl-3 border-l-2 border-gray-200 space-y-1">
                          {group.items.filter(filterMenuItem).map((item) => {
                            // Check if this is the most specific match among siblings
                            const allItemHrefs = group.items.map(i => i.href)
                            const hasMoreSpecificMatch = allItemHrefs.some(href => 
                              href !== item.href && 
                              href.startsWith(item.href + '/') && 
                              location.pathname.startsWith(href)
                            )
                            const isActive = (location.pathname === item.href || 
                              location.pathname.startsWith(item.href + '/')) && !hasMoreSpecificMatch
                            return (
                              <Tooltip key={item.name}>
                                <TooltipTrigger asChild>
                                  <Link
                                    to={item.href}
                                    className={`${
                                      isActive
                                        ? 'bg-primary-100 text-primary-900'
                                        : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                                    } group flex items-center px-2 py-2 text-sm font-medium rounded-md transition-colors`}
                                  >
                                    <item.icon
                                      className={`${
                                        isActive ? 'text-primary-500' : 'text-gray-400 group-hover:text-gray-500'
                                      } mr-3 flex-shrink-0 h-5 w-5`}
                                    />
                                    <span className="truncate">{item.name}</span>
                                  </Link>
                                </TooltipTrigger>
                                {item.description && <TooltipContent>{item.description}</TooltipContent>}
                              </Tooltip>
                            )
                          })}
                        </div>
                      )}
                    </div>
                  )
                })}
              </nav>
            </div>
            <div className="flex-shrink-0 flex border-t border-gray-200 p-4">
              <div className="flex items-center w-full">
                <div className="flex-shrink-0">
                  <div className="h-8 w-8 rounded-full bg-primary-500 flex items-center justify-center">
                    <User className="h-5 w-5 text-white" />
                  </div>
                </div>
                <div className="ml-3 flex-1">
                  <p className="text-sm font-medium text-gray-700">{user?.name}</p>
                  <p className="text-xs text-gray-500">{user?.phone}</p>
                  {userRole && roleConfig[userRole] && (
                    <span className={`mt-1 inline-flex items-center ${roleConfig[userRole].badgeClass}`}>
                      {React.createElement(roleConfig[userRole].icon, { className: "h-3 w-3 mr-1" })}
                      {roleConfig[userRole].label}
                    </span>
                  )}
                </div>
                <button
                  onClick={handleLogout}
                  className="p-1 text-gray-400 hover:text-gray-500"
                  title="Logout"
                >
                  <LogOut className="h-5 w-5" />
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Main content area with header and footer */}
      <div className="flex flex-col w-0 flex-1 h-screen overflow-hidden">
        {/* Header */}
        <div className="flex-shrink-0">
          <Header title={getPageTitle()} userRole={userRole} roleConfig={roleConfig} />
        </div>

        {/* Mobile menu button */}
        <div className="md:hidden pl-1 pt-1 sm:pl-3 sm:pt-3">
          <button
            type="button"
            className="-ml-0.5 -mt-0.5 h-12 w-12 inline-flex items-center justify-center rounded-md text-gray-500 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary-500"
            onClick={() => setSidebarOpen(true)}
            title="Open sidebar menu"
          >
            <Menu className="h-6 w-6" />
          </button>
        </div>

        {/* Main content - flexible height between header and footer */}
        <main className="flex-1 relative z-0 overflow-y-auto focus:outline-none">
          <div className="py-6">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-8">
              {children}
            </div>
          </div>
        </main>

        {/* Footer - fixed at bottom */}
        <div className="flex-shrink-0">
          <Footer />
        </div>
      </div>
    </div>
  )
}
