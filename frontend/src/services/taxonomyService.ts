import apiService from './api'
import { Brand, Category, Subcategory } from '@/types'

export interface TaxonomyFilters {
  brand_id?: string
  category_id?: string
}

class TaxonomyService {
  // Branch ID helper - reserved for future use
  // private getBranchId(): string {
  //   // Get current branch ID from localStorage or auth store
  //   const authData = localStorage.getItem('dairy-pro-auth')
  //   if (authData) {
  //     try {
  //       const parsed = JSON.parse(authData)
  //       return parsed.state?.user?.branch?.id || ''
  //     } catch {
  //       return ''
  //     }
  //   }
  //   return ''
  // }

  // Query key builder - reserved for future use
  // private getQueryKey(baseKey: string, filters?: TaxonomyFilters): string[] {
  //   const branchId = this.getBranchId()
  //   const key = [baseKey, branchId]
  //   
  //   if (filters?.brand_id) {
  //     key.push(filters.brand_id)
  //   }
  //   if (filters?.category_id) {
  //     key.push(filters.category_id)
  //   }
  //   
  //   return key
  // }

  async getBrands(): Promise<Brand[]> {
    const response = await apiService.get<Brand[]>('/brands')
    return response.data
  }

  async getCategories(filters?: TaxonomyFilters): Promise<Category[]> {
    const params = filters ? { ...filters } : {}
    const response = await apiService.get<Category[]>('/categories', params)
    return response.data
  }

  async getSubcategories(filters?: TaxonomyFilters): Promise<Subcategory[]> {
    const params = filters ? { ...filters } : {}
    const response = await apiService.get<Subcategory[]>('/subcategories', params)
    return response.data
  }

  async getAllCategories(): Promise<Category[]> {
    // Optimized: Get all categories in a single API call
    const response = await apiService.get<Category[]>('/categories')
    return response.data
  }

  async getAllSubcategories(): Promise<Subcategory[]> {
    // Optimized: Get all subcategories in a single API call
    const response = await apiService.get<Subcategory[]>('/subcategories')
    return response.data
  }

  // CRUD operations
  async createBrand(name: string): Promise<Brand> {
    const response = await apiService.post<Brand>('/brands', { name })
    return response.data
  }

  async updateBrand(id: string, name: string): Promise<Brand> {
    const response = await apiService.put<Brand>(`/brands/${id}`, { name })
    return response.data
  }

  async deleteBrand(id: string): Promise<void> {
    await apiService.delete(`/brands/${id}`)
  }

  async createCategory(brandIds: string[], name: string): Promise<Category> {
    const response = await apiService.post<Category>('/categories', { brand_ids: brandIds, name })
    return response.data
  }

  async updateCategory(id: string, name: string): Promise<Category> {
    const response = await apiService.put<Category>(`/categories/${id}`, { name })
    return response.data
  }

  async deleteCategory(id: string): Promise<void> {
    await apiService.delete(`/categories/${id}`)
  }

  async createSubcategory(categoryId: string, name: string): Promise<Subcategory> {
    const response = await apiService.post<Subcategory>('/subcategories', { category_id: categoryId, name })
    return response.data
  }

  async updateSubcategory(id: string, name: string): Promise<Subcategory> {
    const response = await apiService.put<Subcategory>(`/subcategories/${id}`, { name })
    return response.data
  }

  async deleteSubcategory(id: string): Promise<void> {
    await apiService.delete(`/subcategories/${id}`)
  }

  // Brand-Category Association Management
  async getCategoryBrands(categoryId: string): Promise<Brand[]> {
    const response = await apiService.get<Brand[]>(`/categories/${categoryId}/brands`)
    return response.data
  }

  async associateBrandCategory(brandId: string, categoryId: string): Promise<void> {
    await apiService.post('/brand-categories', { brand_id: brandId, category_id: categoryId })
  }

  async dissociateBrandCategory(brandId: string, categoryId: string): Promise<void> {
    await apiService.delete('/brand-categories', { brand_id: brandId, category_id: categoryId })
  }
}

export default new TaxonomyService()
