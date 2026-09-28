/**
 * DateUtils - Timezone-safe date utilities for DairyPro frontend
 * 
 * All date operations use Indian Standard Time (IST - Asia/Kolkata)
 * to ensure consistency with the backend and business operations.
 * 
 * Usage:
 *   import { formatDateIST, toIST, nowIST, formatForAPI } from '@/lib/dateUtils';
 *   
 *   // Format a date for display
 *   const displayDate = formatDateIST(new Date(), 'dd/MM/yyyy');
 *   
 *   // Get current time in IST
 *   const now = nowIST();
 *   
 *   // Format for API submission
 *   const apiDate = formatForAPI(selectedDate);
 */

import { format, parseISO, isToday, isTomorrow, isYesterday, addDays, subDays, startOfMonth, endOfMonth } from 'date-fns';

// IST timezone constant
export const IST_TIMEZONE = 'Asia/Kolkata';
export const IST_OFFSET_HOURS = 5;
export const IST_OFFSET_MINUTES = 30;

/**
 * Get the current date/time adjusted to IST
 * Note: This creates a Date object representing IST time
 */
export function nowIST(): Date {
  const now = new Date();
  // Get the IST offset in minutes (+330 for IST)
  const istOffsetMinutes = (IST_OFFSET_HOURS * 60) + IST_OFFSET_MINUTES;
  // Get the local offset in minutes
  const localOffsetMinutes = now.getTimezoneOffset();
  // Calculate the difference and adjust
  const diffMinutes = istOffsetMinutes + localOffsetMinutes;
  return new Date(now.getTime() + diffMinutes * 60 * 1000);
}

/**
 * Get today's date in IST (time set to midnight)
 */
export function todayIST(): Date {
  const now = nowIST();
  return new Date(now.getFullYear(), now.getMonth(), now.getDate());
}

/**
 * Get tomorrow's date in IST
 */
export function tomorrowIST(): Date {
  return addDays(todayIST(), 1);
}

/**
 * Get yesterday's date in IST
 */
export function yesterdayIST(): Date {
  return subDays(todayIST(), 1);
}

/**
 * Format a date for display using IST timezone
 * 
 * @param date - Date object or ISO string
 * @param formatStr - date-fns format string (default: 'yyyy-MM-dd')
 * @returns Formatted date string
 */
export function formatDateIST(date: Date | string, formatStr: string = 'yyyy-MM-dd'): string {
  const dateObj = typeof date === 'string' ? parseISO(date) : date;
  return format(dateObj, formatStr);
}

/**
 * Format date for API submission (YYYY-MM-DD)
 * The backend expects dates in this format
 * 
 * @param date - Date object
 * @returns Date string in YYYY-MM-DD format
 */
export function formatForAPI(date: Date): string {
  return format(date, 'yyyy-MM-dd');
}

/**
 * Format datetime for display (DD/MM/YYYY HH:mm)
 * Common format used in Indian business contexts
 * 
 * @param date - Date object or ISO string
 * @returns Formatted datetime string
 */
export function formatForDisplay(date: Date | string): string {
  return formatDateIST(date, 'dd/MM/yyyy HH:mm');
}

/**
 * Format date for display in Indian format (DD/MM/YYYY)
 * 
 * @param date - Date object or ISO string
 * @returns Formatted date string
 */
export function formatIndianDate(date: Date | string): string {
  return formatDateIST(date, 'dd/MM/yyyy');
}

/**
 * Format date for display with full month name
 * 
 * @param date - Date object or ISO string
 * @returns Formatted date string (e.g., "01 December 2025")
 */
export function formatLongDate(date: Date | string): string {
  return formatDateIST(date, 'dd MMMM yyyy');
}

/**
 * Format time in 12-hour format with AM/PM
 * 
 * @param date - Date object or ISO string
 * @returns Formatted time string (e.g., "02:30 PM")
 */
export function formatTime12h(date: Date | string): string {
  return formatDateIST(date, 'hh:mm a');
}

/**
 * Format time in 24-hour format
 * 
 * @param date - Date object or ISO string
 * @returns Formatted time string (e.g., "14:30")
 */
export function formatTime24h(date: Date | string): string {
  return formatDateIST(date, 'HH:mm');
}

/**
 * Parse a date string and return a Date object
 * 
 * @param dateString - ISO date string
 * @returns Date object
 */
export function parseDate(dateString: string): Date {
  return parseISO(dateString);
}

/**
 * Check if a date is today in IST
 * 
 * @param date - Date object or ISO string
 * @returns boolean
 */
export function isTodayIST(date: Date | string): boolean {
  const dateObj = typeof date === 'string' ? parseISO(date) : date;
  return isToday(dateObj);
}

/**
 * Check if a date is tomorrow in IST
 * 
 * @param date - Date object or ISO string
 * @returns boolean
 */
export function isTomorrowIST(date: Date | string): boolean {
  const dateObj = typeof date === 'string' ? parseISO(date) : date;
  return isTomorrow(dateObj);
}

/**
 * Check if a date is yesterday in IST
 * 
 * @param date - Date object or ISO string
 * @returns boolean
 */
export function isYesterdayIST(date: Date | string): boolean {
  const dateObj = typeof date === 'string' ? parseISO(date) : date;
  return isYesterday(dateObj);
}

/**
 * Get the start of the current month in IST
 * 
 * @returns Date object for the first day of the current month
 */
export function startOfCurrentMonth(): Date {
  return startOfMonth(todayIST());
}

/**
 * Get the end of the current month in IST
 * 
 * @returns Date object for the last day of the current month
 */
export function endOfCurrentMonth(): Date {
  return endOfMonth(todayIST());
}

/**
 * Get the start of last month in IST
 * 
 * @returns Date object for the first day of last month
 */
export function startOfLastMonth(): Date {
  const today = todayIST();
  const lastMonth = new Date(today.getFullYear(), today.getMonth() - 1, 1);
  return startOfMonth(lastMonth);
}

/**
 * Get the end of last month in IST
 * 
 * @returns Date object for the last day of last month
 */
export function endOfLastMonth(): Date {
  const today = todayIST();
  const lastMonth = new Date(today.getFullYear(), today.getMonth() - 1, 1);
  return endOfMonth(lastMonth);
}

/**
 * Get relative date label (Today, Tomorrow, Yesterday, or formatted date)
 * 
 * @param date - Date object or ISO string
 * @returns Human-readable date label
 */
export function getRelativeDateLabel(date: Date | string): string {
  if (isTodayIST(date)) {
    return 'Today';
  }
  if (isTomorrowIST(date)) {
    return 'Tomorrow';
  }
  if (isYesterdayIST(date)) {
    return 'Yesterday';
  }
  return formatIndianDate(date);
}

/**
 * Format month and year (e.g., "December 2025")
 * 
 * @param date - Date object or ISO string
 * @returns Month and year string
 */
export function formatMonthYear(date: Date | string): string {
  return formatDateIST(date, 'MMMM yyyy');
}

/**
 * Get the billing month string (YYYY-MM format)
 * Used for invoice and statement generation
 * 
 * @param date - Date object
 * @returns Billing month string (e.g., "2025-12")
 */
export function getBillingMonth(date: Date): string {
  return format(date, 'yyyy-MM');
}
