import React, { useState, useEffect } from 'react'
import { useParams, Link } from 'react-router-dom'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { ArrowLeft, Building2, Users, MapPin, Phone, Mail, Calendar, AlertCircle, Edit, Trash2 } from 'lucide-react'
import { useAuthStore } from '@/store/authStore'
import { Business } from '@/types'
import apiService from '@/services/api'
import toast from 'react-hot-toast'

const BusinessDetailsPage: React.FC = () => {
  const { id } = useParams<{ id: string }>()
  const { isPortalOwner } = useAuthStore()
  const [business, setBusiness] = useState<Business | null>(null)
  const [statistics, setStatistics] = useState<any>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!isPortalOwner) {
      toast.error('Access denied: Portal Owner privileges required')
      return
    }
    if (id) {
      fetchBusinessDetails()
    }
  }, [isPortalOwner, id])

  const fetchBusinessDetails = async () => {
    try {
      setLoading(true)
      // For Portal Owners: temporarily set business context to fetch business details
      const response = await apiService.getBusinessWithContext(id!)
      if (response.success) {
        setBusiness((response.data as any).business)
        setStatistics((response.data as any).statistics)
      }
    } catch (error) {
      console.error('Error fetching business details:', error)
      toast.error('Failed to load business details')
    } finally {
      setLoading(false)
    }
  }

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

  const formatDate = (dateString?: string) => {
    if (!dateString) return 'N/A'
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric'
    })
  }

  if (!isPortalOwner) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="text-center">
          <AlertCircle className="w-12 h-12 text-red-500 mx-auto mb-4" />
          <h2 className="text-xl font-semibold text-gray-900 mb-2">Access Denied</h2>
          <p className="text-gray-600">Portal Owner privileges required to access this page.</p>
          <Link to="/portal" className="text-blue-600 hover:underline mt-2 inline-block">
            Return to Portal Dashboard
          </Link>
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

  if (!business) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="text-center">
          <AlertCircle className="w-12 h-12 text-gray-400 mx-auto mb-4" />
          <h2 className="text-xl font-semibold text-gray-900 mb-2">Business Not Found</h2>
          <p className="text-gray-600">The requested business could not be found.</p>
          <Link to="/portal" className="text-blue-600 hover:underline mt-2 inline-block">
            Return to Portal Dashboard
          </Link>
        </div>
      </div>
    )
  }

  return (
    <div className="max-w-6xl mx-auto space-y-6">
      <div className="flex items-center gap-4">
        <Link to="/portal">
          <Button variant="ghost" size="sm">
            <ArrowLeft className="w-4 h-4 mr-2" />
            Back to Portal
          </Button>
        </Link>
        <div className="flex-1">
          <h1 className="text-2xl font-bold text-gray-900">{business.business_name}</h1>
          <p className="text-gray-600">Business Code: {business.business_code}</p>
        </div>
        <div className="flex gap-2">
          <Link to={`/portal/businesses/${business.id}/edit`}>
            <Button variant="outline" size="sm">
              <Edit className="w-4 h-4 mr-2" />
              Edit Business
            </Button>
          </Link>
          <Link to={`/portal/businesses/${business.id}/owners/create`}>
            <Button size="sm" className="bg-blue-600 hover:bg-blue-700">
              <Users className="w-4 h-4 mr-2" />
              Add Owner
            </Button>
          </Link>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Business Information */}
        <div className="lg:col-span-2 space-y-6">
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <Building2 className="w-5 h-5" />
                Business Information
              </CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="text-sm font-medium text-gray-600">Business Name</label>
                  <p className="text-gray-900">{business.business_name}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-600">Business Code</label>
                  <p className="text-gray-900">{business.business_code}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-600">Contact Person</label>
                  <p className="text-gray-900">{business.contact_person || 'N/A'}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-600">Business Type</label>
                  <p className="text-gray-900 capitalize">{business.business_type.replace('_', ' ')}</p>
                </div>
                {business.email && (
                  <div>
                    <label className="text-sm font-medium text-gray-600">Email</label>
                    <div className="flex items-center gap-2">
                      <Mail className="w-4 h-4 text-gray-400" />
                      <p className="text-gray-900">{business.email}</p>
                    </div>
                  </div>
                )}
                {business.phone && (
                  <div>
                    <label className="text-sm font-medium text-gray-600">Phone</label>
                    <div className="flex items-center gap-2">
                      <Phone className="w-4 h-4 text-gray-400" />
                      <p className="text-gray-900">{business.phone}</p>
                    </div>
                  </div>
                )}
              </div>
              {business.address && (
                <div>
                  <label className="text-sm font-medium text-gray-600">Address</label>
                  <div className="flex items-start gap-2 mt-1">
                    <MapPin className="w-4 h-4 text-gray-400 mt-0.5" />
                    <p className="text-gray-900">{business.address}</p>
                  </div>
                </div>
              )}
            </CardContent>
          </Card>

          {/* Subscription Information */}
          <Card>
            <CardHeader>
              <CardTitle>Subscription Details</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="text-sm font-medium text-gray-600">Subscription Plan</label>
                  <p className="text-gray-900 capitalize">{business.subscription_plan}</p>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-600">Status</label>
                  <div className="mt-1">
                    {getStatusBadge(business.subscription_status)}
                  </div>
                </div>
                <div>
                  <label className="text-sm font-medium text-gray-600">Created Date</label>
                  <div className="flex items-center gap-2">
                    <Calendar className="w-4 h-4 text-gray-400" />
                    <p className="text-gray-900">{formatDate(business.created_at)}</p>
                  </div>
                </div>
                {business.trial_ends_at && (
                  <div>
                    <label className="text-sm font-medium text-gray-600">Trial Ends</label>
                    <div className="flex items-center gap-2">
                      <Calendar className="w-4 h-4 text-gray-400" />
                      <p className="text-gray-900">{formatDate(business.trial_ends_at)}</p>
                    </div>
                  </div>
                )}
              </div>
            </CardContent>
          </Card>
        </div>

        {/* Statistics */}
        <div className="space-y-6">
          <Card>
            <CardHeader>
              <CardTitle>Statistics</CardTitle>
              <CardDescription>Business performance metrics</CardDescription>
            </CardHeader>
            <CardContent>
              {statistics ? (
                <div className="space-y-4">
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-gray-600">Total Branches</span>
                    <span className="font-semibold">{statistics.total_branches || 0}</span>
                  </div>
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-gray-600">Active Branches</span>
                    <span className="font-semibold">{statistics.active_branches || 0}</span>
                  </div>
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-gray-600">Total Users</span>
                    <span className="font-semibold">{statistics.total_users || 0}</span>
                  </div>
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-gray-600">Active Users</span>
                    <span className="font-semibold">{statistics.active_users || 0}</span>
                  </div>
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-gray-600">Total Customers</span>
                    <span className="font-semibold">{statistics.total_customers || 0}</span>
                  </div>
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-gray-600">Active Customers</span>
                    <span className="font-semibold">{statistics.active_customers || 0}</span>
                  </div>
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-gray-600">Total Products</span>
                    <span className="font-semibold">{statistics.total_products || 0}</span>
                  </div>
                  <div className="flex justify-between items-center">
                    <span className="text-sm text-gray-600">Active Subscriptions</span>
                    <span className="font-semibold">{statistics.active_subscriptions || 0}</span>
                  </div>
                  {statistics.trial_days_remaining > 0 && (
                    <div className="flex justify-between items-center">
                      <span className="text-sm text-gray-600">Trial Days Remaining</span>
                      <span className="font-semibold text-orange-600">{statistics.trial_days_remaining}</span>
                    </div>
                  )}
                </div>
              ) : (
                <p className="text-sm text-gray-500">Loading statistics...</p>
              )}
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>Actions</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="space-y-2">
                <Link to={`/portal/businesses/${business.id}/edit`}>
                  <Button variant="outline" className="w-full justify-start">
                    <Edit className="w-4 h-4 mr-2" />
                    Edit Business
                  </Button>
                </Link>
                <Link to={`/portal/businesses/${business.id}/owners/create`}>
                  <Button variant="outline" className="w-full justify-start">
                    <Users className="w-4 h-4 mr-2" />
                    Add Business Owner
                  </Button>
                </Link>
                <Button variant="outline" className="w-full justify-start text-red-600 hover:text-red-700">
                  <Trash2 className="w-4 h-4 mr-2" />
                  Delete Business
                </Button>
              </div>
            </CardContent>
          </Card>
        </div>
      </div>
    </div>
  )
}

export default BusinessDetailsPage