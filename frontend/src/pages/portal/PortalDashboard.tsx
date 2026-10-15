import React, { useState, useEffect } from 'react'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Badge } from '@/components/ui/badge'
import { Search, Plus, Building2, Users, Briefcase, TrendingUp, AlertCircle, Settings } from 'lucide-react'
import { useAuthStore } from '@/store/authStore'
import { Business } from '@/types'
import apiService from '@/services/api'
import { Link } from 'react-router-dom'
import toast from 'react-hot-toast'

interface PortalStats {
  total_businesses: number
  active_businesses: number
  trial_businesses: number
  active_subscriptions: number
  suspended_businesses: number
  total_users: number
  total_customers: number
  businesses_by_type: Record<string, number>
  businesses_by_plan: Record<string, number>
}

const PortalDashboard: React.FC = () => {
  const { isPortalOwner } = useAuthStore()
  const [businesses, setBusinesses] = useState<Business[]>([])
  const [stats, setStats] = useState<PortalStats | null>(null)
  const [searchTerm, setSearchTerm] = useState('')
  const [filterStatus, setFilterStatus] = useState<string>('all')
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!isPortalOwner) {
      toast.error('Access denied: Portal Owner privileges required')
      return
    }
    fetchData()
  }, [isPortalOwner])

  const fetchData = async () => {
    try {
      setLoading(true)
      // Fetch businesses and stats separately to avoid Promise.all failing if stats endpoint doesn't exist
      const businessesRes = await apiService.getBusinesses({ page: 1 })
      setBusinesses((businessesRes.data as any).data || [])

      // Try to fetch stats, but don't fail if endpoint doesn't exist
      try {
        const statsRes = await apiService.getPortalStatistics()
        setStats((statsRes.data as any) || null)
      } catch (statsError) {
        // Stats endpoint doesn't exist yet, just skip it
        console.log('Portal statistics endpoint not available')
        setStats(null)
      }
    } catch (error) {
      console.error('Error fetching portal data:', error)
      toast.error('Failed to load businesses')
    } finally {
      setLoading(false)
    }
  }

  const filteredBusinesses = businesses.filter(business => {
    const matchesSearch = business.business_name.toLowerCase().includes(searchTerm.toLowerCase()) ||
                         business.business_code.toLowerCase().includes(searchTerm.toLowerCase()) ||
                         (business.contact_person || '').toLowerCase().includes(searchTerm.toLowerCase())
    
    const matchesStatus = filterStatus === 'all' || business.subscription_status === filterStatus
    
    return matchesSearch && matchesStatus
  })

  const getStatusBadge = (status: string) => {
    const statusConfig = {
      trial: { color: 'bg-blue-100 text-blue-800', text: 'Trial' },
      active: { color: 'bg-green-100 text-green-800', text: 'Active' },
      suspended: { color: 'bg-yellow-100 text-yellow-800', text: 'Suspended' },
      cancelled: { color: 'bg-red-100 text-red-800', text: 'Cancelled' }
    }
    const config = statusConfig[status as keyof typeof statusConfig] || statusConfig.cancelled
    return <Badge className={config.color}>{config.text}</Badge>
  }

  if (!isPortalOwner) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="text-center">
          <AlertCircle className="w-12 h-12 text-red-500 mx-auto mb-4" />
          <h2 className="text-xl font-semibold text-gray-900 mb-2">Access Denied</h2>
          <p className="text-gray-600">Portal Owner privileges required to access this page.</p>
        </div>
      </div>
    )
  }

  if (loading) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    )
  }

  return (
    <div className="space-y-6">
      <div className="flex justify-between items-center">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Portal Dashboard</h1>
          <p className="text-gray-600">Manage businesses across the DairyPro platform</p>
        </div>
        <div className="flex gap-3">
          <Link to="/portal/integrations/ola-maps">
            <Button variant="outline" className="border-gray-300 hover:bg-gray-50">
              <Settings className="w-4 h-4 mr-2" />
              Ola Maps Configuration
            </Button>
          </Link>
          <Link to="/portal/businesses/create">
            <Button className="bg-blue-600 hover:bg-blue-700">
              <Plus className="w-4 h-4 mr-2" />
              Create Business
            </Button>
          </Link>
        </div>
      </div>

      {/* Statistics Cards */}
      {stats && (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-gray-600">Total Businesses</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="flex items-center">
                <Building2 className="w-4 h-4 text-blue-600 mr-2" />
                <span className="text-2xl font-bold">{stats.total_businesses}</span>
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-gray-600">Active Subscriptions</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="flex items-center">
                <TrendingUp className="w-4 h-4 text-green-600 mr-2" />
                <span className="text-2xl font-bold">{stats.active_subscriptions}</span>
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-gray-600">Trial Businesses</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="flex items-center">
                <Briefcase className="w-4 h-4 text-yellow-600 mr-2" />
                <span className="text-2xl font-bold">{stats.trial_businesses}</span>
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-gray-600">Total Users</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="flex items-center">
                <Users className="w-4 h-4 text-purple-600 mr-2" />
                <span className="text-2xl font-bold">{stats.total_users}</span>
              </div>
            </CardContent>
          </Card>
        </div>
      )}

      {/* Filters */}
      <div className="flex flex-col sm:flex-row gap-4">
        <div className="relative flex-1">
          <Search className="w-4 h-4 absolute left-3 top-3 text-gray-400" />
          <Input
            placeholder="Search businesses..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            className="pl-10"
          />
        </div>
        <select
          value={filterStatus}
          onChange={(e) => setFilterStatus(e.target.value)}
          className="px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
        >
          <option value="all">All Status</option>
          <option value="trial">Trial</option>
          <option value="active">Active</option>
          <option value="suspended">Suspended</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>

      {/* Businesses List */}
      <Card>
        <CardHeader>
          <CardTitle>Businesses ({filteredBusinesses.length})</CardTitle>
          <CardDescription>
            Manage all businesses on the platform
          </CardDescription>
        </CardHeader>
        <CardContent>
          {filteredBusinesses.length === 0 ? (
            <div className="text-center py-8">
              <Building2 className="w-12 h-12 text-gray-400 mx-auto mb-4" />
              <p className="text-gray-600">No businesses found</p>
              {searchTerm && (
                <Button
                  variant="ghost"
                  onClick={() => setSearchTerm('')}
                  className="mt-2"
                >
                  Clear search
                </Button>
              )}
            </div>
          ) : (
            <div className="space-y-4">
              {filteredBusinesses.map((business) => (
                <div
                  key={business.id}
                  className="flex items-center justify-between p-4 border rounded-lg hover:bg-gray-50 transition-colors"
                >
                  <div className="flex-1">
                    <div className="flex items-center gap-3 mb-2">
                      <h3 className="font-semibold text-gray-900">
                        {business.business_name}
                      </h3>
                      <Badge variant="outline" className="text-xs">
                        {business.business_code}
                      </Badge>
                      {getStatusBadge(business.subscription_status)}
                    </div>
                    <div className="text-sm text-gray-600 space-y-1">
                      <p>Contact: {business.contact_person}</p>
                      <p>Plan: {business.subscription_plan}</p>
                      <div className="flex gap-4">
                        <span>Branches: {business.branches_count || 0}</span>
                        <span>Users: {business.users_count || 0}</span>
                        <span>Customers: {business.customers_count || 0}</span>
                      </div>
                    </div>
                  </div>
                  <div className="flex items-center gap-2">
                    <Link to={`/portal/businesses/${business.id}`}>
                      <Button variant="outline" size="sm">
                        View Details
                      </Button>
                    </Link>
                    <Link to={`/portal/businesses/${business.id}/owners/create`}>
                      <Button variant="outline" size="sm">
                        Add Owner
                      </Button>
                    </Link>
                  </div>
                </div>
              ))}
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

export default PortalDashboard