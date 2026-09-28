import apiService from './api'
import { Branch, BranchFormData, BranchStatistics } from '@/types'

class BranchService {
  /**
   * Get all branches
   */
  async getBranches(): Promise<Branch[]> {
    const response = await apiService.get<Branch[]>('/branches')
    return response.data as Branch[]
  }

  /**
   * Get a specific branch by ID
   */
  async getBranch(id: string): Promise<Branch> {
    const response = await apiService.get<Branch>(`/branches/${id}`)
    return response.data as Branch
  }

  /**
   * Create a new branch
   */
  async createBranch(data: BranchFormData): Promise<Branch> {
    const response = await apiService.post<Branch>('/branches', data)
    return response.data as Branch
  }

  /**
   * Update a branch
   */
  async updateBranch(id: string, data: Partial<BranchFormData>): Promise<Branch> {
    const response = await apiService.put<Branch>(`/branches/${id}`, data)
    return response.data as Branch
  }

  /**
   * Delete a branch
   */
  async deleteBranch(id: string): Promise<void> {
    await apiService.delete(`/branches/${id}`)
  }

  /**
   * Get branch statistics
   */
  async getBranchStatistics(id: string): Promise<BranchStatistics> {
    const response = await apiService.get<BranchStatistics>(`/branches/${id}/statistics`)
    return response.data as BranchStatistics
  }

  /**
   * Switch to a different branch (owners only)
   */
  async switchBranch(branchId: string): Promise<{ user: any; message: string }> {
    const response = await apiService.post<{ user: any; message: string }>('/branches/switch', {
      branch_id: branchId
    })
    return response.data as { user: any; message: string }
  }

  /**
   * Get available branches for switching (owners only)
   */
  async getAvailableBranches(): Promise<Branch[]> {
    const response = await apiService.get<Branch[]>('/branches/available')
    return response.data as Branch[]
  }
}

export default new BranchService()
