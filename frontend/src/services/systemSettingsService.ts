import apiService from './api';

export interface SystemSetting {
  key: string;
  value: any;
  type: string;
  description: string;
  metadata: {
    provider?: string;
    category?: string;
    display_name?: string;
    placeholder?: string;
    required?: boolean;
    min?: number;
    max?: number;
    toggle?: boolean;
    hint?: string;
    docs_url?: string;
  };
}

export interface SystemSettingsResponse {
  success: boolean;
  message?: string;
  data: Record<string, SystemSetting>;
}

export interface UpdateSettingRequest {
  value: any;
}

export interface BulkUpdateRequest {
  settings: Array<{
    key: string;
    value: any;
  }>;
}

export interface TestConnectionRequest {
  api_key?: string;
  client_id?: string;
  client_secret?: string;
}

class SystemSettingsService {
  /**
   * Get all system settings, optionally filtered by category
   */
  async getSettings(category?: string): Promise<SystemSettingsResponse> {
    const params = category ? { category } : {};
    const resp = await apiService.get<Record<string, SystemSetting>>('/system-settings', params);
    return { success: resp.success, message: resp.message, data: resp.data };
  }

  /**
   * Get a specific setting by key
   */
  async getSetting(key: string): Promise<{ success: boolean; message: string; data: SystemSetting }> {
    const resp = await apiService.get<SystemSetting>(`/system-settings/${key}`);
    return { success: resp.success, message: resp.message || '', data: resp.data };
  }

  /**
   * Update a specific setting
   */
  async updateSetting(key: string, value: any): Promise<{ success: boolean; message: string; data: any }> {
    const resp = await apiService.put<any>(`/system-settings/${key}`, { value });
    return { success: resp.success, message: resp.message || '', data: resp.data };
  }

  /**
   * Bulk update multiple settings
   */
  async bulkUpdateSettings(settings: BulkUpdateRequest): Promise<{
    success: boolean;
    message: string;
    data: { updated: string[]; errors: string[] };
  }> {
    const resp = await apiService.post<{ updated: string[]; errors: string[] }>('/system-settings/bulk-update', settings);
    return { success: resp.success, message: resp.message || '', data: resp.data };
  }

  /**
   * Test Ola Maps API connection
   * Supports both OAuth 2.0 (client_id + client_secret) and API Key methods
   */
  async testOlaMapsConnection(
    apiKey?: string,
    clientId?: string,
    clientSecret?: string
  ): Promise<{
    success: boolean;
    message: string;
    data: { status: string; response_code?: number; error?: string; auth_method?: string };
  }> {
    const payload: TestConnectionRequest = {};
    if (apiKey) payload.api_key = apiKey;
    if (clientId) payload.client_id = clientId;
    if (clientSecret) payload.client_secret = clientSecret;
    
    const resp = await apiService.post<{ status: string; response_code?: number; error?: string; auth_method?: string }>('/system-settings/test-ola-maps', payload);
    return { success: resp.success, message: resp.message || '', data: resp.data };
  }
}

export const systemSettingsService = new SystemSettingsService();
