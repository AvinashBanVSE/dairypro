import axios, { AxiosInstance, AxiosResponse } from 'axios'
import { ApiResponse } from '@/types'
import { useAuthStore } from '@/store/authStore'
import toast from 'react-hot-toast'

class ApiService {
  private api: AxiosInstance

  constructor() {
    this.api = axios.create({
      baseURL: '/api/v1',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      },
    })

    this.setupInterceptors()
  }

  private setupInterceptors() {
    // Request interceptor to add auth token and context headers
    this.api.interceptors.request.use(
      (config) => {
        const { token, selectedBusinessId, selectedBranchId, isPortalOwner, isBusinessOwner, user } = useAuthStore.getState()

        if (token) {
          config.headers.Authorization = `Bearer ${token}`
        }

        // Add context headers for portal owners, business owners, and branch staff (manager/accountant/counter_staff/delivery_staff)
        // Non-owners are inherently branch-bound via user.branch_id; we pass it via X-Branch-Context header
        if (isPortalOwner || isBusinessOwner || (user && user.branch_id)) {
          if (selectedBusinessId) {
            config.headers['X-Business-Context'] = selectedBusinessId
          }
          // For non-owners, use their inherent branch_id; for owners, require explicit branch selection
          const branchId = isPortalOwner || isBusinessOwner ? selectedBranchId : user?.branch_id
          if (branchId) {
            config.headers['X-Branch-Context'] = branchId
          }
        }

        return config
      },
      (error) => Promise.reject(error)
    )

    // Response interceptor for error handling
    this.api.interceptors.response.use(
      (response: AxiosResponse<ApiResponse>) => {
        // Success feedback is owned by the calling page (its onSuccess handler).
        // The transport layer must not display toasts — that was the source of
        // duplicate toasts (one here, one in the page).
        return response
      },
      (error) => {
        const url: string = error.config?.url || ''
        // Endpoints where 401 can be expected and should NOT force logout
        const ignore401Urls = [
          '/branches/available',
          '/system-settings/test-ola-maps',
        ]

        // Handle 401 Unauthorized - logout except for ignored endpoints
        if (error.response?.status === 401) {
          if (!ignore401Urls.some(u => url.includes(u))) {
            useAuthStore.getState().clearAuth()
            window.location.replace('/login')
          }
          return Promise.reject(error)
        }

        // Don't show errors for disabled queries or expected failures
        const isExpectedError = url.includes('/deliveries/stats/summary') || 
                               url.includes('/subscriptions/') && url.includes('/resume') ||
                               url === '/business-profile' && error.response?.status === 404

        // Don't show toast errors for expected API failures, or for blob
        // (PDF) downloads — pages show contextual messages for those.
        if (!isExpectedError && error.config?.responseType !== 'blob') {
          if (error.response?.status === 422) {
            // Validation errors
            const errors = error.response.data.errors
            if (errors) {
              Object.values(errors).flat().forEach((message: any) => {
                toast.error(message)
              })
            }
          } else if (error.response?.data?.message) {
            // Other API errors
            toast.error(error.response.data.message)
          } else if (error.message) {
            // Network or other errors
            toast.error(error.message)
          }
        }

        return Promise.reject(error)
      }
    )
  }

  // Generic methods
  async get<T>(url: string, params?: any): Promise<ApiResponse<T>> {
    const response = await this.api.get(url, { params })
    return response.data
  }

  async post<T>(url: string, data?: any): Promise<ApiResponse<T>> {
    const response = await this.api.post(url, data)
    return response.data
  }

  async put<T>(url: string, data?: any): Promise<ApiResponse<T>> {
    const response = await this.api.put(url, data)
    return response.data
  }

  async patch<T>(url: string, data?: any): Promise<ApiResponse<T>> {
    const response = await this.api.patch(url, data)
    return response.data
  }

  async delete<T>(url: string, data?: any): Promise<ApiResponse<T>> {
    const response = await this.api.delete(url, { data })
    return response.data
  }

  // File upload
  async upload<T>(url: string, formData: FormData): Promise<ApiResponse<T>> {
    const response = await this.api.post(url, formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    })
    return response.data
  }

  // ==================== SUBSCRIPTION APIs ====================
  
  async getSubscriptions(params?: { customer_id?: string; page?: number }) {
    return this.get('/subscriptions', params)
  }

  async getAllSubscriptions() {
    return this.get('/subscriptions/all')
  }

  async getExpiredSubscriptions(params?: { customer_id?: string; page?: number }) {
    return this.get('/subscriptions/expired', params)
  }

  async getSubscription(id: string) {
    return this.get(`/subscriptions/${id}`)
  }

  async createSubscription(data: any) {
    return this.post('/subscriptions', data)
  }

  async updateSubscription(id: string, data: any) {
    return this.put(`/subscriptions/${id}`, data)
  }

  async deleteSubscription(id: string) {
    return this.delete(`/subscriptions/${id}`)
  }

  async pauseSubscription(id: string, data: { pause_start_date: string; pause_end_date: string }) {
    return this.put(`/subscriptions/${id}/pause`, data)
  }

  async resumeSubscription(id: string) {
    return this.put(`/subscriptions/${id}/resume`, {})
  }

  async getSubscriptionLogs(id: string) {
    return this.get(`/subscriptions/${id}/logs`)
  }

  async getSubscriptionAnalytics() {
    return this.get('/subscriptions/analytics')
  }

  // ==================== CUSTOMER APIs ====================
  
  async getCustomers(params?: { search?: string; page?: number }) {
    const response = await this.get<any>('/customers', params)
    return response.data
  }

  async getCustomer(id: string) {
    const response = await this.get<any>(`/customers/${id}`)
    return response.data
  }

  async createCustomer(data: any) {
    return this.post('/customers', data)
  }

  async updateCustomer(id: string, data: any) {
    return this.put(`/customers/${id}`, data)
  }

  async deleteCustomer(id: string) {
    return this.delete(`/customers/${id}`)
  }

  // ==================== PRODUCT APIs ====================
  
  async getProducts(params?: { search?: string; page?: number }) {
    const response = await this.get<any>('/products', params)
    return response.data
  }

  async getProduct(id: string) {
    return this.get(`/products/${id}`)
  }

  async createProduct(data: any) {
    return this.post('/products', data)
  }

  async updateProduct(id: string, data: any) {
    return this.put(`/products/${id}`, data)
  }

  async deleteProduct(id: string) {
    return this.delete(`/products/${id}`)
  }

  // ==================== DELIVERY APIs ====================
  
  async getDeliveries(params?: { date?: string; status?: string; delivery_slot?: string; assigned_to?: string; customer_id?: string; per_page?: number; branch_id?: string }, branchId?: string) {
    const queryParams = { ...params }
    if (branchId) {
      queryParams.branch_id = branchId
    }
    return this.get('/deliveries', queryParams)
  }

  async getDelivery(id: string) {
    const response = await this.get<any>(`/deliveries/${id}`)
    return response.data
  }

  async createDelivery(data: any) {
    return this.post('/deliveries', data)
  }

  async updateDelivery(id: string, data: any) {
    return this.put(`/deliveries/${id}`, data)
  }

  async assignDelivery(id: string, assigned_to: string) {
    return this.post(`/deliveries/${id}/assign`, { assigned_to })
  }

  async reassignDelivery(id: string, assigned_to: string) {
    return this.post(`/deliveries/${id}/reassign`, { assigned_to })
  }

  async autoAssignDeliveries(date: string) {
    return this.post('/deliveries/auto-assign', { date })
  }

  async getDeliveryStaff(branchId?: string) {
    const params = branchId ? { branch_id: branchId } : {}
    return this.get('/users/delivery-staff', { params })
  }

  async generateDeliveries(date: string, slot: 'morning' | 'evening' | 'both' = 'both', branchId?: string) {
    const payload: any = { date, slot }
    if (branchId) {
      payload.branch_id = branchId
    }
    return this.post('/deliveries/generate', payload)
  }

  async getDeliveryStats(date?: string, branchId?: string) {
    const params: any = {}
    if (date) params.date = date
    if (branchId) params.branch_id = branchId
    return this.get('/deliveries/stats/summary', params)
  }

  async getDeliveryPDF(deliveryId: string) {
    const response = await this.api.get(`/deliveries/${deliveryId}/pdf`, { responseType: 'blob' })
    return response
  }

  async getInvoicePDF(invoiceId: string) {
    const response = await this.api.get(`/invoices/${invoiceId}/pdf`, { responseType: 'blob' })
    return response
  }

  // ==================== INVOICE APIs ====================
  
  async getInvoices(params?: { customer_id?: string; month?: string; status?: string; branch_id?: string; page?: number }) {
    return this.get('/invoices', params)
  }

  async getInvoice(id: string) {
    return this.get(`/invoices/${id}`)
  }

  async generateMonthlyInvoice(customerId: string, month: string) {
    return this.post('/invoices/generate-monthly', { customer_id: customerId, month })
  }

  async issueInvoice(id: string) {
    return this.post(`/invoices/${id}/issue`, {})
  }

  async recordInvoicePayment(id: string, amount: number) {
    return this.post(`/invoices/${id}/payment`, { amount })
  }

  async getCustomerStatementPDF(customerId: string, startDate?: string, endDate?: string) {
    const params: any = {}
    if (startDate) params.start_date = startDate
    if (endDate) params.end_date = endDate
    const response = await this.api.get(`/customers/${customerId}/statement-pdf`, { params, responseType: 'blob' })
    return response
  }

  async getCustomerInvoices(customerId: string, params?: { status?: string; page?: number }) {
    return this.get(`/customers/${customerId}/invoices`, params)
  }

  // ==================== LEDGER APIs ====================

  async getCustomerLedger(customerId: string, params?: { from_date?: string; to_date?: string }) {
    return this.get(`/customers/${customerId}/ledger`, params)
  }

  async downloadCustomerStatementPDF(customerId: string, startDate?: string, endDate?: string) {
    const params: any = {}
    if (startDate) params.start_date = startDate
    if (endDate) params.end_date = endDate
    const response = await this.api.get(`/customers/${customerId}/statement-pdf`, { params, responseType: 'blob' })
    return response
  }

  async createCustomerAdjustment(
    customerId: string,
    data: { type: 'credit' | 'debit'; amount: number; reason: string; date?: string }
  ) {
    return this.post(`/customers/${customerId}/adjustments`, data)
  }

  // ==================== PAYMENT APIs ====================
  
  async getPayments(params?: { customer_id?: string; date_from?: string; date_to?: string; payment_method?: string; page?: number }) {
    return this.get('/payments', params)
  }

  async createPayment(data: { customer_id: string; amount: number; payment_method: string; payment_date?: string; reference_number?: string; notes?: string; is_prepaid?: boolean; invoice_id?: string }) {
    return this.post('/payments', data)
  }

  async getOutstandingInvoices(customerId: string) {
    return this.get(`/payments/outstanding-invoices/${customerId}`)
  }

  async getCustomersWithOutstanding() {
    return this.get('/payments/customers/outstanding')
  }

  async getPaymentSummary(dateFrom: string, dateTo: string) {
    return this.get('/payments/summary', { date_from: dateFrom, date_to: dateTo })
  }

  // ==================== REPORT APIs ====================
  
  async getReportStats(params: {
    date_from: string;
    date_to: string;
    branch_id?: string;
  }) {
    return this.get('/reports/stats', params)
  }

  async getSalesTrend(params: {
    date_from: string;
    date_to: string;
    branch_id?: string;
    group_by?: 'day' | 'week' | 'month';
  }) {
    return this.get('/reports/sales-trend', params)
  }

  async getDeliveryStatus(params: {
    date_from: string;
    date_to: string;
    branch_id?: string;
  }) {
    return this.get('/reports/delivery-status', params)
  }

  async getTopProducts(params: {
    limit?: number;
    date_from?: string;
    date_to?: string;
    branch_id?: string;
  }) {
    return this.get('/reports/top-products', params)
  }

  async exportReport(type: string, format: string, filters: any) {
    return this.post('/reports/export', {
      report_type: type,
      format: format,
      filters: filters
    })
  }

  // ==================== PORTAL OWNER APIs ====================
  
  async getBusinesses(params?: { status?: string; type?: string; search?: string; page?: number }) {
    return this.get('/portal/businesses', params)
  }

  async getBusiness(id: string) {
    return this.get(`/portal/businesses/${id}`)
  }

  async getBusinessWithContext(id: string) {
    // Temporarily add business context header for this specific request
    const response = await this.api.get(`/portal/businesses/${id}`, {
      headers: {
        'X-Business-Context': id
      }
    })
    return response.data
  }

  async createBusiness(data: any) {
    return this.post('/portal/businesses', data)
  }

  async updateBusiness(id: string, data: any) {
    return this.put(`/portal/businesses/${id}`, data)
  }

  async deleteBusiness(id: string) {
    return this.delete(`/portal/businesses/${id}`)
  }

  async createBusinessOwner(businessId: string, data: any) {
    return this.post(`/portal/businesses/${businessId}/owners`, data)
  }

  async getPortalStatistics() {
    return this.get('/portal/businesses/statistics')
  }

  // Business Profile (self-service)
  async getBusinessProfile() {
    return this.get('/business-profile')
  }

  async updateBusinessProfile(data: Record<string, any>) {
    return this.put('/business-profile', data)
  }

  async uploadBusinessLogo(file: File) {
    const formData = new FormData()
    formData.append('logo', file)
    return this.upload('/business-profile/logo', formData)
  }

  async uploadBusinessSignature(file: File) {
    const formData = new FormData()
    formData.append('signature', file)
    return this.upload('/business-profile/signature', formData)
  }

  async deleteBusinessLogo() {
    return this.delete('/business-profile/logo')
  }

  async deleteBusinessSignature() {
    return this.delete('/business-profile/signature')
  }
}

export const apiService = new ApiService()
export default apiService
