import { APIRequestContext, expect } from '@playwright/test';

/**
 * API testing helpers
 */
export class APIHelper {
  constructor(private request: APIRequestContext, private token?: string) {}

  /**
   * Set authentication token
   */
  setToken(token: string): void {
    this.token = token;
  }

  /**
   * Get default headers
   */
  private getHeaders(additionalHeaders?: Record<string, string>): Record<string, string> {
    const headers: Record<string, string> = {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
    };

    if (this.token) {
      headers['Authorization'] = `Bearer ${this.token}`;
    }

    return { ...headers, ...additionalHeaders };
  }

  /**
   * GET request
   */
  async get(endpoint: string, options?: { headers?: Record<string, string> }) {
    const response = await this.request.get(endpoint, {
      headers: this.getHeaders(options?.headers)
    });
    return response;
  }

  /**
   * POST request
   */
  async post(endpoint: string, data: any, options?: { headers?: Record<string, string> }) {
    const response = await this.request.post(endpoint, {
      headers: this.getHeaders(options?.headers),
      data
    });
    return response;
  }

  /**
   * PUT request
   */
  async put(endpoint: string, data: any, options?: { headers?: Record<string, string> }) {
    const response = await this.request.put(endpoint, {
      headers: this.getHeaders(options?.headers),
      data
    });
    return response;
  }

  /**
   * DELETE request
   */
  async delete(endpoint: string, options?: { headers?: Record<string, string> }) {
    const response = await this.request.delete(endpoint, {
      headers: this.getHeaders(options?.headers)
    });
    return response;
  }

  /**
   * Assert successful response
   */
  async assertSuccess(response: any, expectedStatus = 200) {
    expect(response.status()).toBe(expectedStatus);
    const data = await response.json();
    expect(data).toHaveProperty('success', true);
    return data;
  }

  /**
   * Assert error response
   */
  async assertError(response: any, expectedStatus: number) {
    expect(response.status()).toBe(expectedStatus);
    const data = await response.json();
    expect(data).toHaveProperty('success', false);
    return data;
  }

  /**
   * Create business via API
   */
  async createBusiness(businessData: any) {
    return await this.post('/portal/businesses', businessData);
  }

  /**
   * Create branch via API
   */
  async createBranch(branchData: any, businessContext: string) {
    return await this.post('/branches', branchData, {
      headers: { 'X-Business-Context': businessContext }
    });
  }

  /**
   * Create customer via API
   */
  async createCustomer(customerData: any, businessContext: string, branchContext: string) {
    return await this.post('/customers', customerData, {
      headers: {
        'X-Business-Context': businessContext,
        'X-Branch-Context': branchContext
      }
    });
  }

  /**
   * Create product via API
   */
  async createProduct(productData: any, businessContext: string, branchContext: string) {
    return await this.post('/products', productData, {
      headers: {
        'X-Business-Context': businessContext,
        'X-Branch-Context': branchContext
      }
    });
  }

  /**
   * Create subscription via API
   */
  async createSubscription(subscriptionData: any, businessContext: string, branchContext: string) {
    return await this.post('/subscriptions', subscriptionData, {
      headers: {
        'X-Business-Context': businessContext,
        'X-Branch-Context': branchContext
      }
    });
  }

  /**
   * Get dashboard statistics
   */
  async getDashboardStats(businessContext?: string, branchContext?: string) {
    return await this.get('/dashboard/statistics', {
      headers: {
        ...(businessContext && { 'X-Business-Context': businessContext }),
        ...(branchContext && { 'X-Branch-Context': branchContext })
      }
    });
  }
}
