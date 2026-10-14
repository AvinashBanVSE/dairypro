// API Response Types
export interface ApiResponse<T = any> {
  success: boolean
  data: T
  message?: string
  errors?: Record<string, string[]>
}

export interface PaginatedResponse<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number
  to: number
}

// Business Types
export interface Business {
  id: string
  business_name: string
  business_code: string
  contact_person?: string
  email?: string
  phone?: string
  address?: string
  business_type: 'dairy' | 'milk_delivery' | 'food_beverage' | 'other'
  subscription_plan: 'basic' | 'standard' | 'premium' | 'enterprise'
  subscription_status: 'trial' | 'active' | 'suspended' | 'cancelled'
  trial_ends_at?: string
  subscription_starts_at?: string
  subscription_ends_at?: string
  is_active: boolean
  settings?: Record<string, any>
  created_at: string
  updated_at: string
  branches_count?: number
  users_count?: number
  customers_count?: number
}

export interface BusinessFormData {
  business_name: string
  business_code?: string
  contact_person: string
  email?: string
  phone?: string
  address?: string
  business_type: 'dairy' | 'milk_delivery' | 'food_beverage' | 'other'
  subscription_plan: 'basic' | 'standard' | 'premium' | 'enterprise'
  subscription_status?: 'trial' | 'active' | 'suspended' | 'cancelled'
  is_active?: boolean
  trial_days?: number
}

export interface BusinessProfileData {
  id: string
  business_name: string
  business_code: string
  contact_person?: string
  email?: string
  phone?: string
  address?: string
  registered_address?: string
  billing_address?: string

  gstin?: string
  gst_rate?: number
  pan?: string
  msme_number?: string

  bank_name?: string
  bank_ifsc?: string
  bank_account_number?: string
  bank_account_number_masked?: string
  upi_id?: string

  logo_url?: string
  signature_url?: string

  invoice_terms?: string
  invoice_footer?: string
}

// User & Authentication Types
export interface User {
  id: string
  name: string
  phone: string
  email?: string
  business_id: string
  branch_id: string
  is_active: boolean
  created_at: string
  updated_at: string
  last_login_at?: string
  business?: Business
  branch?: Branch
  roles?: Role[]
}

export interface Role {
  user_id: string
  role: string
  created_at: string
}

export interface UserFormData {
  name: string
  email?: string
  phone: string
  password: string
  business_id?: string
  branch_id: string
  roles: string[]
  is_active: boolean
}

export interface UserEditFormData {
  name: string
  email?: string
  phone: string
  password?: string
  business_id?: string
  branch_id: string
  roles: string[]
  is_active: boolean
}

// Inventory Alert Types
export interface InventoryAlert {
  inventory_id: string
  product_variant_id: string
  product_name: string
  sku: string
  category_name?: string
  subcategory_name?: string
  current_stock: number
  reorder_level: number
  content_quantity: number
  content_unit: string
  alert_level: 'critical' | 'warning' | 'ok'
}

export interface InventoryAlertsResponse {
  branch_id: string
  total_alerts: number
  critical_count: number
  warning_count: number
  alerts: InventoryAlert[]
}

export interface UserStatistics {
  total_users: number
  active_users: number
  inactive_users: number
  role_distribution: Record<string, number>
}

export interface Branch {
  id: string
  business_id: string
  name: string
  code: string
  address?: string
  phone?: string
  timezone?: string
  is_active: boolean
  created_at?: string
  updated_at?: string
  business?: Business
  users_count?: number
  customers_count?: number
  inventory_count?: number
  product_variants_count?: number
  brands_count?: number
  categories_count?: number
  subscriptions_count?: number
  deliveries_count?: number
  invoices_count?: number
  payments_count?: number
  suppliers_count?: number
}

export interface BranchFormData {
  business_id?: string
  name: string
  code: string
  address?: string
  phone?: string
  timezone?: string
  is_active: boolean
}

export interface BranchStatistics {
  users_count: number
  customers_count: number
  active_users_count: number
  active_customers_count: number
  inventory_items_count: number
  total_sales_today: number
  total_deliveries_today: number
}

export interface LoginCredentials {
  phone: string
  password: string
}

export interface AuthState {
  user: User | null
  token: string | null
  isAuthenticated: boolean
  isPortalOwner: boolean
  isBusinessOwner: boolean
  currentBusiness?: Business | null
}

// Customer Types
export interface Customer {
  id: string
  branch_id: string
  customer_code: string
  name: string
  phone: string
  alternate_phone?: string
  address: string
  customer_type: 'retail' | 'wholesale'
  is_active: boolean
  join_date: string
  created_at: string
  updated_at: string
  deleted_at?: string
  branch?: Branch
  current_balance?: number
  subscriptions_count?: number
  subscriptions?: Subscription[]
}

export interface CustomerFormData {
  name: string
  phone: string
  alternate_phone?: string
  address: string
  customer_type: 'retail' | 'wholesale'
  customer_code?: string
}

// Product Types
export interface Brand {
  id: string
  name: string
  branch_id?: string
  business_id?: string
  branch?: {
    id: string
    name: string
    code: string
  }
  business?: {
    id: string
    business_name: string
    business_code: string
  }
}

export interface Category {
  id: string
  name: string
  branch_id?: string
  business_id?: string
  branch?: {
    id: string
    name: string
    code: string
  }
  business?: {
    id: string
    business_name: string
    business_code: string
  }
  brands?: Brand[]
}

export interface Subcategory {
  id: string
  category_id: string
  name: string
  branch_id?: string
  business_id?: string
  branch?: {
    id: string
    name: string
    code: string
  }
  business?: {
    id: string
    business_name: string
    business_code: string
  }
  category?: Category
}

export interface ProductVariant {
  id: string
  subcategory_id: string
  sku: string
  name: string
  packaging_type?: 'pouch' | 'bottle' | 'can' | 'cup' | 'block' | 'tub' | 'carton'
  content_quantity: number    // UPDATED: What's IN one package (e.g., 1.0 for 1L)
  content_unit: string         // UPDATED: Unit of content ('liter', 'gram', etc.)
  hsn_code?: string
  gst_rate?: number | null
  is_active: boolean
  created_at: string
  updated_at: string
  subcategory?: Subcategory
  current_price?: number
  retail_price?: number
  wholesale_price?: number
}

// Delivery Types
export interface Delivery {
  id: string
  branch_id: string
  delivery_group_id?: string
  subscription_id?: string
  customer_id: string
  product_variant_id: string
  package_quantity: number                  // UPDATED: Number of packages to deliver
  delivered_package_count?: number          // UPDATED: Actual packages delivered
  unit_price: number
  total_amount: number
  delivery_date: string
  delivery_slot: 'morning' | 'evening'
  assigned_to?: string
  assigned_at?: string
  status: 'pending' | 'assigned' | 'delivered' | 'failed' | 'cancelled'
  completed_at?: string
  gps_latitude?: number
  gps_longitude?: number
  gps_captured: boolean
  delivery_note?: string
  created_at: string
  updated_at: string
  total_content_quantity?: number           // NEW: Calculated total content (package_quantity × content_quantity)
  content_unit?: string                     // NEW: Content unit (liter, milliliter, etc.)
  content_unit_short?: string               // NEW: Short unit format (L, ML, etc.)
  customer?: Customer
  product_variant?: ProductVariant
  assigned_staff?: User
  subscription?: Subscription
  branch?: Branch
}

export interface DeliveryFormData {
  customer_id: string
  product_variant_id: string
  subscription_id?: string
  package_quantity: number              // UPDATED: Number of packages to deliver
  unit_price: number
  delivery_date: string
  delivery_slot: 'morning' | 'evening'
  delivery_note?: string
}

export interface DeliveryStats {
  date: string
  total_deliveries: number
  total_amount: number
  actual_amount: number
  morning: { count: number; amount: number }
  evening: { count: number; amount: number }
  by_status: {
    pending: number
    assigned: number
    delivered: number
    failed: number
    cancelled: number
  }
}

// Subscription Types
export type DeliveryScheduleType = 'daily' | 'alternate' | 'interval' | 'weekly_once' | 'weekly_twice' | 'weekly_thrice' | 'custom'
export type DeliveryBaseType = 'date_based' | 'day_based'

export interface Subscription {
  id: string
  branch_id: string
  customer_id: string
  product_variant_id: string
  package_quantity: number                  // UPDATED: Number of packages per delivery
  billing_type: 'prepaid' | 'pay_per_parcel' | 'postpaid'
  delivery_schedule_type: DeliveryScheduleType
  delivery_base_type?: DeliveryBaseType
  interval_days?: number
  last_delivery_date?: string
  next_delivery_date?: string
  price_type: 'retail' | 'wholesale'
  delivery_slot: 'morning' | 'evening'
  delivery_days: Record<string, boolean>
  excluded_dates: string[]
  start_date: string
  end_date?: string
  auto_renew: boolean
  is_active: boolean
  is_paused: boolean
  pause_start_date?: string
  pause_end_date?: string
  paused_at?: string                        // NEW: ISO timestamp when paused
  paused_by?: string                        // NEW: User ID who paused the subscription
  pause_reason?: string                     // NEW: Reason for pausing
  created_at: string
  updated_at: string
  current_price?: number
  total_content_quantity?: number           // NEW: Calculated total content (package_quantity × content_quantity)
  content_unit?: string                     // NEW: Content unit (liter, milliliter, etc.)
  content_unit_short?: string               // NEW: Short unit format (L, ML, etc.)
  customer?: Customer
  product_variant?: ProductVariant
  branch?: Branch
}

export interface SubscriptionFormData {
  customer_id: string
  product_variant_id: string
  package_quantity: number              // UPDATED: Number of packages per delivery
  billing_type: 'prepaid' | 'pay_per_parcel' | 'postpaid'
  delivery_schedule_type: DeliveryScheduleType
  interval_days?: number
  price_type?: 'retail' | 'wholesale'
  delivery_slot: 'morning' | 'evening'
  delivery_days: Record<string, boolean>
  excluded_dates?: string[]
  start_date: string
  end_date?: string
  auto_renew: boolean
}

// POS/Counter Sale Types
export interface CounterSale {
  id: string
  branch_id: string
  customer_id?: string
  sale_date: string
  total_amount: number
  payment_method?: 'cash' | 'upi' | 'card' | 'cheque' | 'bank_transfer' | null
  payment_status: 'paid' | 'pending'
  created_by: string
  created_at: string
  customer?: Customer
  items?: CounterSaleItem[]
  created_by_user?: User
}

export interface CounterSaleItem {
  id: string
  branch_id: string
  counter_sale_id: string
  product_variant_id: string
  quantity: number
  unit_price: number
  total_amount: number
  created_at: string
  product_variant?: ProductVariant
  branch?: Branch
}

export interface POSFormData {
  customer_id?: string
  items: {
    product_variant_id: string
    package_quantity: number            // UPDATED: Number of packages sold
    unit_price: number
  }[]
  payment_method: 'cash' | 'upi' | 'card' | 'cheque' | 'bank_transfer'
  payment_status: 'paid' | 'pending'
  use_prepaid_balance?: boolean
  prepaid_amount?: number
}

// Inventory Types
export interface Inventory {
  id: string
  branch_id: string
  product_variant_id: string
  package_count: number                     // UPDATED: Number of packages in stock
  total_content_available?: number          // CALCULATED: Total content (packages × content_per_package)
  content_unit?: string                     // Content unit from product variant
  last_updated_at: string
  product_variant?: ProductVariant
  stock_status?: 'out_of_stock' | 'low' | 'medium' | 'high'
}

export interface StockMovement {
  id: string
  branch_id: string
  inventory_id: string
  movement_type: 'purchase' | 'sale' | 'adjustment' | 'delivery'
  reference_type: string
  reference_id?: string
  package_change: number                    // UPDATED: Change in package count (+ or -)
  package_count_before: number              // UPDATED: Package count before movement
  package_count_after: number               // UPDATED: Package count after movement
  reason?: string
  created_by: string
  created_at: string
  inventory?: Inventory
  created_by_user?: User
  branch?: Branch
}

export interface StockAlert {
  product_variant_id: string
  product_name: string
  current_stock: number
  required_stock: number
  shortage: number
  severity: 'critical' | 'warning'
}

// Invoice Types
export interface Invoice {
  id: string
  branch_id: string
  customer_id: string
  invoice_number: string
  invoice_month: string
  billing_period_start: string
  billing_period_end: string
  total_amount: number
  paid_amount: number
  balance: number
  status: 'draft' | 'pending' | 'paid' | 'partially_paid' | 'overdue' | 'cancelled'
  issued_at: string
  due_date: string
  created_at: string
  updated_at: string
  customer?: Customer
  items?: InvoiceItem[]
  branch?: Branch
}

export interface InvoiceItem {
  id: string
  invoice_id: string
  item_type: 'delivery' | 'counter_sale' | 'adjustment'
  reference_id?: string
  item_date: string
  description: string
  quantity: number
  unit_price: number
  amount: number
  created_at: string
}

// Payment Types
export interface Payment {
  id: string
  branch_id: string
  customer_id: string
  amount: number
  payment_method: 'cash' | 'upi' | 'card' | 'cheque' | 'bank_transfer'
  payment_date: string
  reference_number?: string
  notes?: string
  recorded_by: string
  created_at: string
  customer?: Customer
  branch?: Branch
}

// Ledger Types
export interface LedgerEntry {
  id: string
  customer_id: string
  transaction_date: string
  transaction_type: string
  reference_type: string
  reference_id?: string
  description: string
  debit_amount: number
  credit_amount: number
  balance: number
  created_at: string
  customer?: Customer
}

// Filter Types
export interface DeliveryFilters {
  date?: string
  status?: string
  assigned_to?: string
  customer_id?: string
  delivery_slot?: string
}

// Delivery Staff Types
export interface DeliveryStaff {
  id: string
  name: string
  phone: string
  email?: string
  is_active: boolean
  total_deliveries: number
  pending_deliveries: number
  assigned_deliveries: number
  completed_deliveries: number
}

export interface AssignmentFormData {
  delivery_id: string
  assigned_to: string
  reason?: string
}

export interface BulkAssignmentData {
  delivery_ids: string[]
  assigned_to?: string
  assignment_type: 'auto' | 'manual'
}

export interface CustomerFilters {
  search?: string
  customer_type?: string
  is_active?: boolean
  branch_id?: string
}

export interface InventoryFilters {
  product_variant_id?: string
  status?: string
}

// Dashboard Types
export interface DashboardStats {
  today_deliveries: {
    total: number
    pending: number
    delivered: number
    amount: number
  }
  inventory_alerts: {
    critical: number
    warning: number
    total: number
  }
  sales_today: {
    counter_sales: number
    amount: number
  }
  customers: {
    total: number
    active_subscriptions: number
    outstanding_balance: number
  }
}
