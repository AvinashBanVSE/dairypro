import apiService from './api'
import { User, UserFormData, UserStatistics, Branch, ApiResponse, PaginatedResponse } from '@/types'

class UserService {
  /**
   * Get all users
   */
  async getUsers(params?: {
    page?: number
    search?: string
    role?: string
    is_active?: boolean
    branch_id?: string
  }): Promise<PaginatedResponse<User>> {
    const response = await apiService.get<{ data: User[], pagination: any }>('/users', params)
    return {
      data: (response as any).data,
      current_page: (response as any).pagination.current_page,
      last_page: (response as any).pagination.last_page,
      per_page: (response as any).pagination.per_page,
      total: (response as any).pagination.total,
      from: (response as any).pagination.from,
      to: (response as any).pagination.to
    }
  }

  /**
   * Get a specific user by ID
   */
  async getUser(id: string): Promise<User> {
    const response = await apiService.get<{ user: User }>(`/users/${id}`)
    return (response.data as any).user
  }

  /**
   * Create a new user
   */
  async createUser(data: UserFormData): Promise<User> {
    const response = await apiService.post<{ user: User }>('/users', data)
    return (response.data as any).user
  }

  /**
   * Update a user
   */
  async updateUser(id: string, data: Partial<UserFormData>): Promise<User> {
    const response = await apiService.put<{ user: User }>(`/users/${id}`, data)
    return (response.data as any).user
  }

  /**
   * Delete a user
   */
  async deleteUser(id: string): Promise<void> {
    await apiService.delete<ApiResponse<void>>(`/users/${id}`)
  }

  /**
   * Get user statistics
   */
  async getUserStatistics(params?: { branch_id?: string }): Promise<UserStatistics> {
    const response = await apiService.get<UserStatistics>('/users/statistics', params)
    return response.data as UserStatistics
  }

  /**
   * Get available branches for user creation
   */
  async getAvailableBranches(): Promise<Branch[]> {
    const response = await apiService.get<Branch[]>('/users/available-branches')
    return response.data as Branch[]
  }

  /**
   * Get user permissions for role assignment
   */
  async getPermissions(): Promise<{
    data: {
      can_assign_roles: boolean
      can_assign_portal_owner: boolean
      is_portal_owner: boolean
      is_business_owner: boolean
      is_manager: boolean
    }
  }> {
    const response = await apiService.get('/users/permissions')
    return response as any
  }
}

export default new UserService()
