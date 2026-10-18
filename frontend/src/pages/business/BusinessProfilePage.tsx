import React, { useState, useEffect, useRef, useCallback } from 'react'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Building2, Upload, Trash2, Info } from 'lucide-react'
import { BusinessProfileData } from '@/types'
import apiService from '@/services/api'
import { useAuthStore } from '@/store/authStore'
import toast from 'react-hot-toast'

const BusinessProfilePage: React.FC = () => {
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [profile, setProfile] = useState<BusinessProfileData | null>(null)
  const [formData, setFormData] = useState<Partial<BusinessProfileData>>({})
  const logoInputRef = useRef<HTMLInputElement>(null)
  const signatureInputRef = useRef<HTMLInputElement>(null)

  const { isPortalOwner, isBusinessOwner, selectedBusinessId } = useAuthStore()

  // Portal owners and business owners must have a business in scope to view a
  // business profile. Regular users are always scoped to their own business.
  const hasBusinessContext = (isPortalOwner || isBusinessOwner) ? !!selectedBusinessId : true

  const fetchProfile = useCallback(async () => {
    try {
      setLoading(true)
      const response = await apiService.getBusinessProfile()
      if (response.success) {
        const data = response.data as BusinessProfileData
        setProfile(data)
        setFormData(data)
      }
    } catch (error: any) {
      // A 404 here means "no business in scope" (e.g. portal owner with no
      // business selected). That is an expected, informational state — it is
      // rendered in-page rather than surfaced as an error toast.
      if (error?.response?.status !== 404) {
        toast.error('Failed to load business profile')
      }
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    if (!hasBusinessContext) {
      // No business selected: render the guidance panel, do not call the API.
      setProfile(null)
      setLoading(false)
      return
    }
    setProfile(null)
    fetchProfile()
  }, [selectedBusinessId, hasBusinessContext, fetchProfile])

  const handleChange = (field: keyof BusinessProfileData, value: string | number | undefined) => {
    setFormData((prev) => ({ ...prev, [field]: value }))
  }

  const handleSubmit = async () => {
    if (!profile) return

    try {
      setSaving(true)
      const payload: Record<string, any> = { ...formData }
      // Never send masked account number back; let backend keep existing value.
      delete payload.bank_account_number_masked
      delete payload.id
      delete payload.logo_url
      delete payload.signature_url

      const response = await apiService.updateBusinessProfile(payload)
      if (response.success) {
        toast.success('Business profile updated successfully')
        await fetchProfile()
      } else {
        toast.error(response.message || 'Failed to update business profile')
      }
    } catch (error: any) {
      console.error('Error updating business profile:', error)
      toast.error(error.response?.data?.message || 'Failed to update business profile')
    } finally {
      setSaving(false)
    }
  }

  const handleFileUpload = async (field: 'logo' | 'signature', file: File) => {
    try {
      const response =
        field === 'logo'
          ? await apiService.uploadBusinessLogo(file)
          : await apiService.uploadBusinessSignature(file)

      if (response.success) {
        toast.success(`${field === 'logo' ? 'Logo' : 'Signature'} uploaded successfully`)
        await fetchProfile()
      } else {
        toast.error(response.message || 'Upload failed')
      }
    } catch (error: any) {
      console.error(`Error uploading ${field}:`, error)
      toast.error(error.response?.data?.message || 'Upload failed')
    }
  }

  const handleDeleteImage = async (field: 'logo' | 'signature') => {
    try {
      const response =
        field === 'logo'
          ? await apiService.deleteBusinessLogo()
          : await apiService.deleteBusinessSignature()

      if (response.success) {
        toast.success(`${field === 'logo' ? 'Logo' : 'Signature'} deleted successfully`)
        await fetchProfile()
      } else {
        toast.error(response.message || 'Delete failed')
      }
    } catch (error: any) {
      console.error(`Error deleting ${field}:`, error)
      toast.error(error.response?.data?.message || 'Delete failed')
    }
  }

  if (!hasBusinessContext) {
    return (
      <div className="max-w-3xl mx-auto">
        <div className="bg-blue-50 border border-blue-200 rounded-xl p-8 text-center">
          <Building2 className="w-12 h-12 text-blue-600 mx-auto mb-4" />
          <h2 className="text-xl font-semibold text-gray-900 mb-2">No business selected</h2>
          <p className="text-gray-600 mb-6">
            A business profile belongs to a single business. Choose a business using the
            business switcher in the top bar to view and edit its details.
          </p>
          <div className="bg-white rounded-lg border border-blue-200 p-4 text-left text-sm text-gray-600">
            <div className="flex items-start gap-2">
              <Info className="w-4 h-4 text-blue-600 mt-0.5 shrink-0" />
              <p>
                Tip: this page shows registration, tax, bank and branding details that are
                printed on invoices. It is not available in platform-wide view.
              </p>
            </div>
          </div>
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

  if (!profile) {
    return (
      <div className="max-w-3xl mx-auto">
        <div className="bg-blue-50 border border-blue-200 rounded-xl p-8 text-center">
          <Info className="w-12 h-12 text-blue-600 mx-auto mb-4" />
          <h2 className="text-xl font-semibold text-gray-900 mb-2">No business profile found</h2>
          <p className="text-gray-600 mb-2">
            The selected business does not have a profile set up yet.
          </p>
          <p className="text-gray-600">
            Pick another business with the business switcher in the top bar, or create this
            business from the portal.
          </p>
        </div>
      </div>
    )
  }

  return (
    <div className="max-w-5xl mx-auto space-y-6">
      <div className="flex items-center gap-4">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Business Profile</h1>
          <p className="text-gray-600">Manage your business information, tax details, and invoice branding</p>
        </div>
      </div>

      <Tabs defaultValue="basic" className="w-full">
        <TabsList className="grid w-full grid-cols-3">
          <TabsTrigger value="basic">Basic Info</TabsTrigger>
          <TabsTrigger value="payment">Bank & Payment</TabsTrigger>
          <TabsTrigger value="branding">Branding</TabsTrigger>
        </TabsList>

        <TabsContent value="basic">
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <Building2 className="w-5 h-5" />
                Basic Information
              </CardTitle>
              <CardDescription>Core business details used across invoices and reports</CardDescription>
            </CardHeader>
            <CardContent className="grid grid-cols-1 md:grid-cols-2 gap-6">
              <div className="space-y-2">
                <Label>Business Name</Label>
                <Input
                  value={formData.business_name || ''}
                  onChange={(e) => handleChange('business_name', e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label>Business Code</Label>
                <Input value={profile.business_code || ''} disabled />
              </div>
              <div className="space-y-2">
                <Label>Contact Person</Label>
                <Input
                  value={formData.contact_person || ''}
                onChange={(e) => handleChange('contact_person', e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label>Phone</Label>
                <Input
                  value={formData.phone || ''}
                  onChange={(e) => handleChange('phone', e.target.value)}
                />
              </div>
              <div className="space-y-2 md:col-span-2">
                <Label>Email</Label>
                <Input
                  value={formData.email || ''}
                  onChange={(e) => handleChange('email', e.target.value)}
                />
              </div>
              <div className="space-y-2 md:col-span-2">
                <Label>Address</Label>
                <Textarea
                  value={formData.address || ''}
                  onChange={(e) => handleChange('address', e.target.value)}
                  rows={3}
                />
              </div>
              <div className="space-y-2 md:col-span-2">
                <Label>Registered Address</Label>
                <Textarea
                  value={formData.registered_address || ''}
                  onChange={(e) => handleChange('registered_address', e.target.value)}
                  rows={3}
                />
              </div>
              <div className="space-y-2 md:col-span-2">
                <Label>Billing Address</Label>
                <Textarea
                  value={formData.billing_address || ''}
                  onChange={(e) => handleChange('billing_address', e.target.value)}
                  rows={3}
                />
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="payment">
          <Card>
            <CardHeader>
              <CardTitle>Bank & Payment Information</CardTitle>
              <CardDescription>Bank and UPI details printed on invoices</CardDescription>
            </CardHeader>
            <CardContent className="grid grid-cols-1 md:grid-cols-2 gap-6">
              <div className="space-y-2">
                <Label>Bank Name</Label>
                <Input
                  value={formData.bank_name || ''}
                  onChange={(e) => handleChange('bank_name', e.target.value)}
                />
              </div>
              <div className="space-y-2">
                <Label>IFSC Code</Label>
                <Input
                  value={formData.bank_ifsc || ''}
                  onChange={(e) => handleChange('bank_ifsc', e.target.value.toUpperCase())}
                  placeholder="ABCD0123456"
                  maxLength={11}
                />
              </div>
              <div className="space-y-2 md:col-span-2">
                <Label>Bank Account Number</Label>
                <Input
                  value={formData.bank_account_number_masked || ''}
                  disabled
                  placeholder="Saved securely"
                />
                <p className="text-sm text-gray-500">To update, enter a new account number below.</p>
              </div>
              <div className="space-y-2 md:col-span-2">
                <Label>New Bank Account Number</Label>
                <Input
                  onChange={(e) => handleChange('bank_account_number', e.target.value)}
                  placeholder="Enter new account number to update"
                />
              </div>
              <div className="space-y-2 md:col-span-2">
                <Label>UPI ID</Label>
                <Input
                  value={formData.upi_id || ''}
                  onChange={(e) => handleChange('upi_id', e.target.value)}
                  placeholder="yourbusiness@upi"
                />
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="branding">
          <Card>
            <CardHeader>
              <CardTitle>Branding & Invoice Customization</CardTitle>
              <CardDescription>Logo, signature, and invoice text customization</CardDescription>
            </CardHeader>
            <CardContent className="space-y-6">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div className="space-y-2">
                  <Label>Business Logo</Label>
                  <div className="flex items-center gap-4">
                    {profile.logo_url ? (
                      <img src={profile.logo_url} alt="Logo" className="h-20 w-20 object-contain border rounded" />
                    ) : (
                      <div className="h-20 w-20 bg-gray-100 flex items-center justify-center text-gray-400 text-sm">No logo</div>
                    )}
                    <div className="flex gap-2">
                      <Button type="button" variant="outline" onClick={() => logoInputRef.current?.click()}>
                        <Upload className="w-4 h-4 mr-2" />
                        Upload
                      </Button>
                      {profile.logo_url && (
                        <Button type="button" variant="destructive" size="sm" onClick={() => handleDeleteImage('logo')}>
                          <Trash2 className="w-4 h-4" />
                        </Button>
                      )}
                    </div>
                    <input
                      type="file"
                      ref={logoInputRef}
                      className="hidden"
                      accept="image/*"
                      onChange={(e) => e.target.files?.[0] && handleFileUpload('logo', e.target.files[0])}
                    />
                  </div>
                </div>

                <div className="space-y-2">
                  <Label>Authorized Signature / Stamp</Label>
                  <div className="flex items-center gap-4">
                    {profile.signature_url ? (
                      <img src={profile.signature_url} alt="Signature" className="h-20 w-20 object-contain border rounded" />
                    ) : (
                      <div className="h-20 w-20 bg-gray-100 flex items-center justify-center text-gray-400 text-sm">No signature</div>
                    )}
                    <div className="flex gap-2">
                      <Button type="button" variant="outline" onClick={() => signatureInputRef.current?.click()}>
                        <Upload className="w-4 h-4 mr-2" />
                        Upload
                      </Button>
                      {profile.signature_url && (
                        <Button type="button" variant="destructive" size="sm" onClick={() => handleDeleteImage('signature')}>
                          <Trash2 className="w-4 h-4" />
                        </Button>
                      )}
                    </div>
                    <input
                      type="file"
                      ref={signatureInputRef}
                      className="hidden"
                      accept="image/*"
                      onChange={(e) => e.target.files?.[0] && handleFileUpload('signature', e.target.files[0])}
                    />
                  </div>
                </div>
              </div>

              <div className="space-y-2">
                <Label>Invoice Terms & Conditions</Label>
                <Textarea
                  value={formData.invoice_terms || ''}
                  onChange={(e) => handleChange('invoice_terms', e.target.value)}
                  rows={4}
                  placeholder="Payment terms, late fees, etc."
                />
              </div>

              <div className="space-y-2">
                <Label>Invoice Footer Note</Label>
                <Textarea
                  value={formData.invoice_footer || ''}
                  onChange={(e) => handleChange('invoice_footer', e.target.value)}
                  rows={3}
                  placeholder="Thank you note or disclaimer"
                />
              </div>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>

      <div className="flex justify-end">
        <Button onClick={handleSubmit} disabled={saving} className="bg-blue-600 hover:bg-blue-700">
          {saving ? 'Saving...' : 'Save Changes'}
        </Button>
      </div>
    </div>
  )
}

export default BusinessProfilePage
