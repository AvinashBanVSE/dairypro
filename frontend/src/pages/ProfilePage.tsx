import React, { useState } from 'react'
import { useAuthStore } from '@/store/authStore'
import { User, Building, Shield, Calendar, Save, Eye, EyeOff, Lock, UserCheck, Settings, Crown, Building2, Calculator, Truck, ShoppingCart } from 'lucide-react'
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip'
import toast from 'react-hot-toast'
import { formatIndianDate } from '@/lib/dateUtils'


interface ProfileFormData {
  name: string
  email: string
  phone: string
  current_password: string
  password: string
  password_confirmation: string
}

export default function ProfilePage() {
  const { user, updateUser, token } = useAuthStore()
  const [isLoading, setIsLoading] = useState(false)
  const [showPassword, setShowPassword] = useState(false)
  const [showCurrentPassword, setShowCurrentPassword] = useState(false)
  const [showConfirmPassword, setShowConfirmPassword] = useState(false)
  const [formData, setFormData] = useState<ProfileFormData>({
    name: user?.name || '',
    email: user?.email || '',
    phone: user?.phone || '',
    current_password: '',
    password: '',
    password_confirmation: '',
  })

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
      icon: Truck,
      label: 'Delivery Staff'
    },
    counter_staff: {
      className: 'role-counter_staff',
      badgeClass: 'role-badge-counter_staff',
      icon: ShoppingCart,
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

  const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const { name, value } = e.target
    setFormData(prev => ({
      ...prev,
      [name]: value
    }))
  }

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    setIsLoading(true)

    try {
      const response = await fetch('/api/v1/auth/profile', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': `Bearer ${token}`,
        },
        body: JSON.stringify({
          name: formData.name,
          email: formData.email,
          phone: formData.phone,
          ...(formData.password && {
            current_password: formData.current_password,
            password: formData.password,
            password_confirmation: formData.password_confirmation,
          }),
        }),
      })

      const data = await response.json()

      if (data.success) {
        updateUser(data.data.user)
        toast.success('Profile updated successfully!')
        // Clear password fields
        setFormData(prev => ({
          ...prev,
          current_password: '',
          password: '',
          password_confirmation: '',
        }))
      } else {
        toast.error(data.message || 'Failed to update profile')
      }
    } catch (error) {
      toast.error('An error occurred while updating profile')
    } finally {
      setIsLoading(false)
    }
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="bg-gradient-to-r from-primary-500 to-primary-600 shadow-lg rounded-xl p-6 text-white">
        <div className="flex items-center space-x-4">
          <div className="h-16 w-16 rounded-full bg-white/20 backdrop-blur-sm flex items-center justify-center border-2 border-white/30">
            <User className="h-8 w-8 text-white" />
          </div>
          <div>
            <h1 className="text-2xl font-bold text-white">My Profile</h1>
            <p className="text-primary-100">Update your personal information and account details</p>
            {userRole && roleConfig[userRole] && (
              <Tooltip>
                <TooltipTrigger asChild>
                  <span className={`mt-2 inline-flex items-center ${roleConfig[userRole].badgeClass} cursor-help`}>
                    {React.createElement(roleConfig[userRole].icon, { className: "h-4 w-4 mr-1" })}
                    {roleConfig[userRole].label}
                  </span>
                </TooltipTrigger>
                <TooltipContent>Your role in the system</TooltipContent>
              </Tooltip>
            )}
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Profile Information */}
        <div className="lg:col-span-2">
          <div className="bg-white shadow-lg rounded-xl p-6 border border-gray-100">
            <div className="flex items-center space-x-3 mb-6">
              <div className="h-10 w-10 rounded-lg bg-blue-100 flex items-center justify-center">
                <UserCheck className="h-5 w-5 text-blue-600" />
              </div>
              <h2 className="text-lg font-semibold text-gray-900">Personal Information</h2>
            </div>
            
            <form onSubmit={handleSubmit} className="space-y-6">
              {/* Basic Information */}
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label htmlFor="name" className="block text-sm font-medium text-gray-700 mb-2">
                    Full Name
                  </label>
                  <input
                    type="text"
                    id="name"
                    name="name"
                    value={formData.name}
                    onChange={handleInputChange}
                    className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                    required
                  />
                </div>

                <div>
                  <label htmlFor="phone" className="block text-sm font-medium text-gray-700 mb-2">
                    Phone Number
                  </label>
                  <input
                    type="tel"
                    id="phone"
                    name="phone"
                    value={formData.phone}
                    readOnly
                    className="w-full px-3 py-2 border border-gray-200 bg-gray-50 text-gray-500 rounded-md cursor-not-allowed"
                  />
                  <p className="mt-1 text-xs text-gray-500">Phone number cannot be changed</p>
                </div>
              </div>

              <div>
                <label htmlFor="email" className="block text-sm font-medium text-gray-700 mb-2">
                  Email Address
                </label>
                <input
                  type="email"
                  id="email"
                  name="email"
                  value={formData.email}
                  onChange={handleInputChange}
                  className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                />
              </div>

              {/* Password Change Section */}
              <div className="border-t border-gray-200 pt-6">
                <div className="flex items-center space-x-3 mb-4">
                  <div className="h-8 w-8 rounded-lg bg-red-100 flex items-center justify-center">
                    <Lock className="h-4 w-4 text-red-600" />
                  </div>
                  <h3 className="text-md font-medium text-gray-900">Security Settings</h3>
                </div>
                
                <div className="space-y-4">
                  <div>
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <label htmlFor="current_password" className="block text-sm font-medium text-gray-700 mb-2 cursor-help">
                          Current Password
                        </label>
                      </TooltipTrigger>
                      <TooltipContent>Enter your current password for security verification</TooltipContent>
                    </Tooltip>
                    <div className="relative">
                      <input
                        type={showCurrentPassword ? "text" : "password"}
                        id="current_password"
                        name="current_password"
                        value={formData.current_password}
                        onChange={handleInputChange}
                        className="w-full px-3 py-2 pr-10 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        placeholder="Enter current password"
                      />
                      <button
                        type="button"
                        onClick={() => setShowCurrentPassword(!showCurrentPassword)}
                        className="absolute inset-y-0 right-0 pr-3 flex items-center"
                      >
                        {showCurrentPassword ? (
                          <EyeOff className="h-5 w-5 text-gray-400" />
                        ) : (
                          <Eye className="h-5 w-5 text-gray-400" />
                        )}
                      </button>
                    </div>
                  </div>

                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <Tooltip>
                        <TooltipTrigger asChild>
                          <label htmlFor="password" className="block text-sm font-medium text-gray-700 mb-2 cursor-help">
                            New Password
                          </label>
                        </TooltipTrigger>
                        <TooltipContent>Minimum 8 characters required</TooltipContent>
                      </Tooltip>
                      <div className="relative">
                        <input
                          type={showPassword ? "text" : "password"}
                          id="password"
                          name="password"
                          value={formData.password}
                          onChange={handleInputChange}
                          className="w-full px-3 py-2 pr-10 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                          placeholder="Enter new password"
                          minLength={8}
                        />
                        <button
                          type="button"
                          onClick={() => setShowPassword(!showPassword)}
                          className="absolute inset-y-0 right-0 pr-3 flex items-center"
                        >
                          {showPassword ? (
                            <EyeOff className="h-5 w-5 text-gray-400" />
                          ) : (
                            <Eye className="h-5 w-5 text-gray-400" />
                          )}
                        </button>
                      </div>
                    </div>

                    <div>
                      <Tooltip>
                        <TooltipTrigger asChild>
                          <label htmlFor="password_confirmation" className="block text-sm font-medium text-gray-700 mb-2 cursor-help">
                            Confirm New Password
                          </label>
                        </TooltipTrigger>
                        <TooltipContent>Must match the new password above</TooltipContent>
                      </Tooltip>
                      <div className="relative">
                        <input
                          type={showConfirmPassword ? "text" : "password"}
                          id="password_confirmation"
                          name="password_confirmation"
                          value={formData.password_confirmation}
                          onChange={handleInputChange}
                          className="w-full px-3 py-2 pr-10 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                          placeholder="Confirm new password"
                          minLength={8}
                        />
                        <button
                          type="button"
                          onClick={() => setShowConfirmPassword(!showConfirmPassword)}
                          className="absolute inset-y-0 right-0 pr-3 flex items-center"
                        >
                          {showConfirmPassword ? (
                            <EyeOff className="h-5 w-5 text-gray-400" />
                          ) : (
                            <Eye className="h-5 w-5 text-gray-400" />
                          )}
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              {/* Submit Button */}
              <div className="flex justify-end pt-4">
                <button
                  type="submit"
                  disabled={isLoading}
                  className="inline-flex items-center px-6 py-3 border border-transparent rounded-lg shadow-sm text-sm font-medium text-white bg-gradient-to-r from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 disabled:opacity-50 disabled:cursor-not-allowed transition-all duration-200 transform hover:scale-105"
                >
                  {isLoading ? (
                    <>
                      <div className="animate-spin -ml-1 mr-3 h-5 w-5 text-white">
                        <div className="rounded-full h-5 w-5 border-b-2 border-white"></div>
                      </div>
                      Updating...
                    </>
                  ) : (
                    <>
                      <Save className="h-5 w-5 mr-2" />
                      Update Profile
                    </>
                  )}
                </button>
              </div>
            </form>
          </div>
        </div>

        {/* Account Information */}
        <div className="space-y-6">
          {/* Account Details */}
          <div className="bg-white shadow-lg rounded-xl p-6 border border-gray-100">
            <div className="flex items-center space-x-3 mb-4">
              <div className="h-8 w-8 rounded-lg bg-green-100 flex items-center justify-center">
                <Settings className="h-4 w-4 text-green-600" />
              </div>
              <h3 className="text-lg font-semibold text-gray-900">Account Information</h3>
            </div>
            <div className="space-y-4">
              <div className="flex items-center space-x-3">
                <Building className="h-5 w-5 text-gray-400" />
                <div>
                  <p className="text-sm font-medium text-gray-900">Branch</p>
                  <p className="text-sm text-gray-600">{user?.branch?.name || 'N/A'}</p>
                </div>
              </div>

              <div className="flex items-center space-x-3">
                <Shield className="h-5 w-5 text-gray-400" />
                <div>
                  <p className="text-sm font-medium text-gray-900">Roles</p>
                  <div className="flex flex-wrap gap-2 mt-1">
                    {user?.roles?.map((roleObj, index) => {
                      const roleName = typeof roleObj === 'string' ? roleObj : roleObj.role
                      const roleInfo = roleConfig[roleName]
                      const Icon = roleInfo?.icon || Shield
                      
                      return (
                        <span 
                          key={index} 
                          className={`inline-flex items-center ${roleInfo?.badgeClass || 'bg-gray-100 text-gray-800'}`}
                        >
                          {Icon ? React.createElement(Icon, { className: "h-3 w-3 mr-1" }) : <Shield className="h-3 w-3 mr-1" />}
                          {roleInfo?.label || roleName}
                        </span>
                      )
                    })}
                  </div>
                </div>
              </div>

              <div className="flex items-center space-x-3">
                <Calendar className="h-5 w-5 text-gray-400" />
                <div>
                  <p className="text-sm font-medium text-gray-900">Member Since</p>
                  <p className="text-sm text-gray-600">
                    {user?.created_at 
                      ? formatIndianDate(user.created_at)
                      : 'Unknown'
                    }
                  </p>
                </div>
              </div>
            </div>
          </div>

          {/* Additional Options */}
          <div className="bg-white shadow-lg rounded-xl p-6 border border-gray-100">
            <div className="flex items-center space-x-3 mb-4">
              <div className="h-8 w-8 rounded-lg bg-purple-100 flex items-center justify-center">
                <Settings className="h-4 w-4 text-purple-600" />
              </div>
              <h3 className="text-lg font-semibold text-gray-900">Additional Options</h3>
            </div>
            <div className="space-y-3">
              <button className="w-full text-left px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 rounded-lg border border-gray-200 hover:border-gray-300 transition-colors duration-200 flex items-center space-x-3">
                <div className="h-8 w-8 rounded-lg bg-blue-100 flex items-center justify-center">
                  <User className="h-4 w-4 text-blue-600" />
                </div>
                <span>Export My Data</span>
              </button>
              <button className="w-full text-left px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 rounded-lg border border-gray-200 hover:border-gray-300 transition-colors duration-200 flex items-center space-x-3">
                <div className="h-8 w-8 rounded-lg bg-red-100 flex items-center justify-center">
                  <Shield className="h-4 w-4 text-red-600" />
                </div>
                <span>Privacy & Security</span>
              </button>
              <button className="w-full text-left px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 rounded-lg border border-gray-200 hover:border-gray-300 transition-colors duration-200 flex items-center space-x-3">
                <div className="h-8 w-8 rounded-lg bg-yellow-100 flex items-center justify-center">
                  <Settings className="h-4 w-4 text-yellow-600" />
                </div>
                <span>Notification Settings</span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
