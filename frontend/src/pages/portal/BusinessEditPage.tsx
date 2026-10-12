import React, { useState, useEffect } from 'react'
import { useNavigate, useParams, Link } from 'react-router-dom'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { ArrowLeft, Building2, AlertCircle } from 'lucide-react'
import { useAuthStore } from '@/store/authStore'
import { Business, BusinessFormData } from '@/types'
import apiService from '@/services/api'
import toast from 'react-hot-toast'

const BusinessEditPage: React.FC = () => {
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isPortalOwner } = useAuthStore()
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [business, setBusiness] = useState<Business | null>(null)
  const [formData, setFormData] = useState<BusinessFormData>({
    business_name: '',
    contact_person: '',
    email: '',
    phone: '',
    address: '',
    business_type: 'dairy',
    subscription_plan: 'basic',
    subscription_status: 'trial',
    is_active: true
  })

  useEffect(() => {
    if (!isPortalOwner || !id) {
      return
    }

    const fetchBusiness = async () => {
      try {
        const response = await apiService.getBusinessWithContext(id)
        if (response.success) {
          const b = (response.data as { business: Business }).business
          setBusiness(b)
          setFormData({
            business_name: b.business_name,
            contact_person: b.contact_person || '',
            email: b.email || '',
            phone: b.phone || '',
            address: b.address || '',
            business_type: b.business_type,
            subscription_plan: b.subscription_plan,
            subscription_status: b.subscription_status,
            is_active: b.is_active
          })
        } else {
          toast.error('Failed to load business details')
        }
      } catch (error) {
        console.error('Error fetching business:', error)
        toast.error('Failed to load business details')
      } finally {
        setLoading(false)
      }
    }

    fetchBusiness()
  }, [isPortalOwner, id])

  const handleInputChange = (field: keyof BusinessFormData, value: string | boolean) => {
    setFormData(prev => ({
      ...prev,
      [field]: value
    }))
  }

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()

    if (!formData.business_name || !formData.contact_person) {
      toast.error('Please fill in required fields')
      return
    }

    try {
      setSaving(true)
      const response = await apiService.updateBusiness(id!, {
        business_name: formData.business_name,
        contact_person: formData.contact_person,
        email: formData.email,
        phone: formData.phone,
        address: formData.address,
        business_type: formData.business_type,
        subscription_plan: formData.subscription_plan,
        subscription_status: formData.subscription_status,
        is_active: formData.is_active
      })

      if (response.success) {
        toast.success('Business updated successfully')
        navigate(`/portal/businesses/${id}`)
      } else {
        toast.error(response.message || 'Failed to update business')
      }
    } catch (error: any) {
      console.error('Error updating business:', error)
      const validationErrors = error.response?.data?.errors
      if (validationErrors && typeof validationErrors === 'object') {
        const firstField = Object.keys(validationErrors)[0]
        const firstMessage = validationErrors[firstField]?.[0]
        if (firstMessage) {
          toast.error(firstMessage)
          return
        }
      }
      toast.error(error.response?.data?.message || 'Failed to update business')
    } finally {
      setSaving(false)
    }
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
    <div className="max-w-4xl mx-auto space-y-6">
      <div className="flex items-center gap-4">
        <Link to={`/portal/businesses/${business.id}`}>
          <Button variant="ghost" size="sm">
            <ArrowLeft className="w-4 h-4 mr-2" />
            Back to Business
          </Button>
        </Link>
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Edit Business</h1>
          <p className="text-gray-600">Update the details for {business.business_name}</p>
        </div>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <Building2 className="w-5 h-5" />
            Business Information
          </CardTitle>
          <CardDescription>
            Update the details for this business client
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={handleSubmit} className="space-y-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
              <div className="space-y-2">
                <Label htmlFor="business_name">Business Name *</Label>
                <Input
                  id="business_name"
                  value={formData.business_name}
                  onChange={(e) => handleInputChange('business_name', e.target.value)}
                  placeholder="Enter business name"
                  required
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="business_code">Business Code</Label>
                <Input
                  id="business_code"
                  value={business.business_code}
                  disabled
                />
                <p className="text-sm text-gray-500">Auto-generated at creation — cannot be changed.</p>
              </div>

              <div className="space-y-2">
                <Label htmlFor="contact_person">Contact Person *</Label>
                <Input
                  id="contact_person"
                  value={formData.contact_person}
                  onChange={(e) => handleInputChange('contact_person', e.target.value)}
                  placeholder="Enter contact person name"
                  required
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="email">Email</Label>
                <Input
                  id="email"
                  type="email"
                  value={formData.email}
                  onChange={(e) => handleInputChange('email', e.target.value)}
                  placeholder="Enter email address"
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="phone">Phone</Label>
                <Input
                  id="phone"
                  value={formData.phone}
                  onChange={(e) => handleInputChange('phone', e.target.value)}
                  placeholder="Enter phone number"
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="business_type">Business Type *</Label>
                <Select
                  value={formData.business_type}
                  onValueChange={(value) => handleInputChange('business_type', value)}
                >
                  <SelectTrigger>
                    <SelectValue placeholder="Select business type" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="dairy">Dairy</SelectItem>
                    <SelectItem value="milk_delivery">Milk Delivery</SelectItem>
                    <SelectItem value="food_beverage">Food & Beverage</SelectItem>
                    <SelectItem value="other">Other</SelectItem>
                  </SelectContent>
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="subscription_plan">Subscription Plan *</Label>
                <Select
                  value={formData.subscription_plan}
                  onValueChange={(value) => handleInputChange('subscription_plan', value)}
                >
                  <SelectTrigger>
                    <SelectValue placeholder="Select subscription plan" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="basic">Basic</SelectItem>
                    <SelectItem value="standard">Standard</SelectItem>
                    <SelectItem value="premium">Premium</SelectItem>
                    <SelectItem value="enterprise">Enterprise</SelectItem>
                  </SelectContent>
                </Select>
              </div>

              <div className="space-y-2">
                <Label htmlFor="subscription_status">Subscription Status</Label>
                <Select
                  value={formData.subscription_status}
                  onValueChange={(value) => handleInputChange('subscription_status', value)}
                >
                  <SelectTrigger>
                    <SelectValue placeholder="Select subscription status" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="trial">Trial</SelectItem>
                    <SelectItem value="active">Active</SelectItem>
                    <SelectItem value="suspended">Suspended</SelectItem>
                    <SelectItem value="cancelled">Cancelled</SelectItem>
                  </SelectContent>
                </Select>
                <p className="text-sm text-gray-500">
                  Used for portal reporting and dashboard filters.
                </p>
              </div>

              <div className="space-y-2">
                <Label htmlFor="is_active">Business Status</Label>
                <Select
                  value={formData.is_active ? 'true' : 'false'}
                  onValueChange={(value) => handleInputChange('is_active', value === 'true')}
                >
                  <SelectTrigger>
                    <SelectValue placeholder="Select business status" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="true">Active</SelectItem>
                    <SelectItem value="false">Inactive</SelectItem>
                  </SelectContent>
                </Select>
                <p className="text-sm text-gray-500">
                  Stored on the business record — automatic access blocking for inactive businesses is not implemented yet.
                </p>
              </div>
            </div>

            <div className="space-y-2">
              <Label htmlFor="address">Address</Label>
              <Textarea
                id="address"
                value={formData.address}
                onChange={(e) => handleInputChange('address', e.target.value)}
                placeholder="Enter business address"
                rows={3}
              />
            </div>

            <div className="flex justify-end gap-4">
              <Link to={`/portal/businesses/${business.id}`}>
                <Button type="button" variant="outline">
                  Cancel
                </Button>
              </Link>
              <Button type="submit" disabled={saving} className="bg-blue-600 hover:bg-blue-700">
                {saving ? (
                  <>
                    <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-white mr-2"></div>
                    Saving...
                  </>
                ) : (
                  'Save Changes'
                )}
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}

export default BusinessEditPage
