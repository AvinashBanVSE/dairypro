import React, { useState, useEffect } from 'react'
import { useParams, useNavigate, Link } from 'react-router-dom'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { ArrowLeft, User, AlertCircle } from 'lucide-react'
import { useAuthStore } from '@/store/authStore'
import { Business, Branch } from '@/types'
import apiService from '@/services/api'
import toast from 'react-hot-toast'

interface BusinessOwnerFormData {
  name: string
  email: string
  phone: string
  password: string
  branch_id: string
}

const BusinessOwnerCreatePage: React.FC = () => {
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isPortalOwner } = useAuthStore()
  const [loading, setLoading] = useState(false)
  const [business, setBusiness] = useState<Business | null>(null)
  const [branches, setBranches] = useState<Branch[]>([])
  const [formData, setFormData] = useState<BusinessOwnerFormData>({
    name: '',
    email: '',
    phone: '',
    password: '',
    branch_id: ''
  })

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
      // For Portal Owners: temporarily set business context to fetch business details
      const response = await apiService.getBusinessWithContext(id!)
      if (response.success) {
        setBusiness((response.data as any).business)
        setBranches((response.data as any).business.branches || [])

        // Auto-select first branch if only one exists
        if ((response.data as any).business.branches?.length === 1) {
          setFormData(prev => ({
            ...prev,
            branch_id: (response.data as any).business.branches[0].id
          }))
        }
      }
    } catch (error) {
      console.error('Error fetching business details:', error)
      toast.error('Failed to load business details')
    }
  }

  const handleInputChange = (field: keyof BusinessOwnerFormData, value: string) => {
    setFormData(prev => ({
      ...prev,
      [field]: value
    }))
  }

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    
    if (!formData.name || !formData.phone || !formData.password || !formData.branch_id) {
      toast.error('Please fill in all required fields')
      return
    }

    try {
      setLoading(true)
      const response = await apiService.createBusinessOwner(id!, formData)
      
      if (response.success) {
        toast.success('Business Owner created successfully')
        navigate(`/portal/businesses/${id}`)
      } else {
        toast.error(response.message || 'Failed to create Business Owner')
      }
    } catch (error: any) {
      console.error('Error creating Business Owner:', error)
      toast.error(error.response?.data?.message || 'Failed to create Business Owner')
    } finally {
      setLoading(false)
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

  if (!business) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
      </div>
    )
  }

  return (
    <div className="max-w-4xl mx-auto space-y-6">
      <div className="flex items-center gap-4">
        <Link to={`/portal/businesses/${id}`}>
          <Button variant="ghost" size="sm">
            <ArrowLeft className="w-4 h-4 mr-2" />
            Back to Business
          </Button>
        </Link>
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Create Business Owner</h1>
          <p className="text-gray-600">Add a Business Owner for {business.business_name}</p>
        </div>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <User className="w-5 h-5" />
            Business Owner Information
          </CardTitle>
          <CardDescription>
            Create a new Business Owner user for this business
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={handleSubmit} className="space-y-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
              <div className="space-y-2">
                <Label htmlFor="name">Full Name *</Label>
                <Input
                  id="name"
                  value={formData.name}
                  onChange={(e) => handleInputChange('name', e.target.value)}
                  placeholder="Enter full name"
                  required
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="phone">Phone Number *</Label>
                <Input
                  id="phone"
                  value={formData.phone}
                  onChange={(e) => handleInputChange('phone', e.target.value)}
                  placeholder="Enter phone number"
                  required
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="email">Email Address</Label>
                <Input
                  id="email"
                  type="email"
                  value={formData.email}
                  onChange={(e) => handleInputChange('email', e.target.value)}
                  placeholder="Enter email address (optional)"
                />
              </div>

              <div className="space-y-2">
                <Label htmlFor="branch_id">Primary Branch *</Label>
                <Select
                  value={formData.branch_id}
                  onValueChange={(value) => handleInputChange('branch_id', value)}
                >
                  <SelectTrigger>
                    <SelectValue placeholder="Select primary branch" />
                  </SelectTrigger>
                  <SelectContent>
                    {branches.map((branch) => (
                      <SelectItem key={branch.id} value={branch.id}>
                        {branch.name} ({branch.code})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {branches.length === 0 && (
                  <p className="text-sm text-red-600">
                    No branches available. Please create a branch first.
                  </p>
                )}
              </div>

              <div className="md:col-span-2 space-y-2">
                <Label htmlFor="password">Password *</Label>
                <Input
                  id="password"
                  type="password"
                  value={formData.password}
                  onChange={(e) => handleInputChange('password', e.target.value)}
                  placeholder="Enter password (minimum 8 characters)"
                  required
                  minLength={8}
                />
              </div>
            </div>

            {/* Business Information Display */}
            <div className="bg-gray-50 p-4 rounded-lg">
              <h3 className="font-medium text-gray-900 mb-2">Business Details</h3>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div>
                  <span className="text-gray-600">Business Name:</span>
                  <span className="ml-2 font-medium">{business.business_name}</span>
                </div>
                <div>
                  <span className="text-gray-600">Business Code:</span>
                  <span className="ml-2 font-medium">{business.business_code}</span>
                </div>
                <div>
                  <span className="text-gray-600">Business Type:</span>
                  <span className="ml-2 font-medium capitalize">{business.business_type.replace('_', ' ')}</span>
                </div>
                <div>
                  <span className="text-gray-600">Subscription Plan:</span>
                  <span className="ml-2 font-medium capitalize">{business.subscription_plan}</span>
                </div>
              </div>
            </div>

            <div className="flex justify-end gap-4">
              <Link to={`/portal/businesses/${id}`}>
                <Button type="button" variant="outline">
                  Cancel
                </Button>
              </Link>
              <Button 
                type="submit" 
                disabled={loading || branches.length === 0} 
                className="bg-blue-600 hover:bg-blue-700"
              >
                {loading ? (
                  <>
                    <div className="animate-spin rounded-full h-4 w-4 border-b-2 border-white mr-2"></div>
                    Creating...
                  </>
                ) : (
                  'Create Business Owner'
                )}
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}

export default BusinessOwnerCreatePage