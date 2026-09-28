/**
 * Formats a quantity value to remove unnecessary decimal places
 * @param quantity - The quantity value (number or string)
 * @returns Formatted quantity string
 */
export function formatQuantity(quantity: number | string | null | undefined): string {
  // Handle null, undefined, or empty string
  if (quantity === null || quantity === undefined || quantity === '') {
    return '0';
  }
  
  // Convert to number - handle both number and string inputs
  const num = typeof quantity === 'number' ? quantity : parseFloat(quantity);
  
  // Handle NaN
  if (isNaN(num)) {
    return '0';
  }
  
  // Return the number as a string without trailing decimals for whole numbers
  return Number.isInteger(num) ? String(num) : String(num);
}


