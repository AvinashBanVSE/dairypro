/**
 * Date utility functions to handle timezone issues consistently
 */

/**
 * Get today's date in local timezone as YYYY-MM-DD format
 * This avoids timezone issues that occur with toISOString()
 */
export function getTodayLocal(): string {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

/**
 * Get a date N days ago in local timezone as YYYY-MM-DD format
 */
export function getDaysAgoLocal(days: number): string {
  const date = new Date()
  date.setDate(date.getDate() - days)
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

/**
 * Get first day of current month in local timezone as YYYY-MM-DD format
 */
export function getFirstDayOfMonthLocal(): string {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  return `${year}-${month}-01`
}

/**
 * Get last day of current month in local timezone as YYYY-MM-DD format
 */
export function getLastDayOfMonthLocal(): string {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const lastDay = new Date(year, now.getMonth() + 1, 0).getDate()
  return `${year}-${month}-${String(lastDay).padStart(2, '0')}`
}

/**
 * Convert a Date object to local timezone YYYY-MM-DD format
 */
export function formatDateLocal(date: Date): string {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

/**
 * Get yesterday's date in local timezone as YYYY-MM-DD format
 */
export function getYesterdayLocal(): string {
  return getDaysAgoLocal(1)
}

/**
 * Validate that a date is not in the past (for start dates)
 */
export function isDateInPast(dateString: string): boolean {
  const today = getTodayLocal()
  return dateString < today
}

/**
 * Validate that a date is not in the future (for end dates)
 */
export function isDateInFuture(dateString: string): boolean {
  const today = getTodayLocal()
  return dateString > today
}

/**
 * Normalize an API date value to a local-timezone YYYY-MM-DD string.
 *
 * The backend serializes some dates as YYYY-MM-DD (e.g. order_date via
 * toDateString()) and others as ISO 8601 (e.g. expected_delivery_date is
 * returned as a Carbon value). ISO strings carry an offset or Z, so taking
 * the first 10 characters can yield the UTC calendar day, which differs from
 * the local calendar day for IST. Parsing into a Date and formatting with the
 * local getFullYear/getMonth/getDate recovers the correct local day.
 *
 * Returns an empty string when the value is null/empty/undefined.
 */
export function toDateOnlyLocal(value?: string | null): string {
  if (!value) return ''
  // Already a date-only value.
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return ''
  const year = parsed.getFullYear()
  const month = String(parsed.getMonth() + 1).padStart(2, '0')
  const day = String(parsed.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}
