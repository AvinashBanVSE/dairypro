import { formatIndianDate, formatForDisplay } from '@/lib/dateUtils'

// Format currency. Backend amounts may arrive as numeric strings (e.g. "124.00");
// coerce to a finite number so string concatenation or missing values render as
// ₹0.00 instead of ₹NaN.
export function formatCurrency(amount: number | string | null | undefined, fractionDigits = 2): string {
  const value = Number(amount)
  const safe = Number.isFinite(value) ? value : 0
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    minimumFractionDigits: fractionDigits,
    maximumFractionDigits: fractionDigits,
  }).format(safe)
}

// Format date
export function formatDate(date: string | Date): string {
  return formatIndianDate(date)
}

// Format datetime
export function formatDateTime(date: string | Date): string {
  return formatForDisplay(date)
}

// Debounce function
export function debounce<T extends (...args: any[]) => any>(
  func: T,
  wait: number
): (...args: Parameters<T>) => void {
  let timeout: NodeJS.Timeout
  return (...args: Parameters<T>) => {
    clearTimeout(timeout)
    timeout = setTimeout(() => func(...args), wait)
  }
}

// Generate random ID
export function generateId(): string {
  return Math.random().toString(36).substr(2, 9)
}

// Validate phone number
export function isValidPhone(phone: string): boolean {
  return /^[0-9]{10}$/.test(phone)
}

// Get initials from name
export function getInitials(name: string): string {
  return name
    .split(' ')
    .map(word => word.charAt(0).toUpperCase())
    .join('')
    .slice(0, 2)
}

// Calculate percentage
export function calculatePercentage(value: number, total: number): number {
  if (total === 0) return 0
  return Math.round((value / total) * 100)
}

// Truncate text
export function truncateText(text: string, maxLength: number): string {
  if (text.length <= maxLength) return text
  return text.slice(0, maxLength) + '...'
}
