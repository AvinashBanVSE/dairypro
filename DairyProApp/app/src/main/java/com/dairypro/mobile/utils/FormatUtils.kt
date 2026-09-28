package com.dairypro.mobile.utils

import java.text.NumberFormat
import java.text.SimpleDateFormat
import java.util.*

/**
 * Utility functions for formatting various data types
 */
object FormatUtils {
    
    // Currency formatting (Indian Rupee)
    private val currencyFormat = NumberFormat.getCurrencyInstance(Locale("en", "IN"))
    
    fun formatCurrency(amount: Double): String {
        return currencyFormat.format(amount)
    }
    
    fun formatCurrencyShort(amount: Double): String {
        return "₹${String.format("%.2f", amount)}"
    }
    
    // Date formatting
    private val dateFormat = SimpleDateFormat("dd MMM yyyy", Locale.getDefault())
    private val dateTimeFormat = SimpleDateFormat("dd MMM yyyy, hh:mm a", Locale.getDefault())
    private val timeFormat = SimpleDateFormat("hh:mm a", Locale.getDefault())
    private val apiDateFormat = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault())
    
    fun formatDate(dateString: String): String {
        return try {
            val date = apiDateFormat.parse(dateString)
            if (date != null) dateFormat.format(date) else dateString
        } catch (e: Exception) {
            dateString
        }
    }
    
    fun formatDateTime(dateTimeString: String): String {
        return try {
            val date = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.getDefault()).parse(dateTimeString)
            if (date != null) dateTimeFormat.format(date) else dateTimeString
        } catch (e: Exception) {
            dateTimeString
        }
    }
    
    fun formatTime(dateTimeString: String): String {
        return try {
            val date = SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.getDefault()).parse(dateTimeString)
            if (date != null) timeFormat.format(date) else dateTimeString
        } catch (e: Exception) {
            dateTimeString
        }
    }
    
    fun getCurrentDate(): String {
        return apiDateFormat.format(Date())
    }
    
    fun getCurrentDateTime(): String {
        return SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.getDefault()).format(Date())
    }
    
    // Phone formatting
    fun formatPhone(phone: String): String {
        val cleaned = phone.replace(Regex("[^0-9]"), "")
        return when {
            cleaned.length == 10 -> "+91 ${cleaned.substring(0, 5)} ${cleaned.substring(5)}"
            cleaned.length == 12 && cleaned.startsWith("91") -> "+${cleaned.substring(0, 2)} ${cleaned.substring(2, 7)} ${cleaned.substring(7)}"
            else -> phone
        }
    }
    
    // Status formatting
    fun formatStatus(status: String): String {
        return status.replace("_", " ").split(" ")
            .joinToString(" ") { it.lowercase().replaceFirstChar { char -> char.uppercase() } }
    }
    
    // Distance formatting
    fun formatDistance(meters: Int): String {
        return when {
            meters < 1000 -> "$meters m"
            else -> "${String.format("%.1f", meters / 1000.0)} km"
        }
    }
    
    // Duration formatting
    fun formatDuration(seconds: Int): String {
        val hours = seconds / 3600
        val minutes = (seconds % 3600) / 60
        
        return when {
            hours > 0 -> "$hours h ${minutes} min"
            else -> "$minutes min"
        }
    }
    
    // Quantity formatting
    fun formatQuantity(quantity: Int, unit: String = "packages"): String {
        return "$quantity $unit"
    }
    
    // Percentage formatting
    fun formatPercentage(value: Double): String {
        return "${String.format("%.1f", value)}%"
    }
    
    // File size formatting
    fun formatFileSize(bytes: Long): String {
        return when {
            bytes < 1024 -> "$bytes B"
            bytes < 1024 * 1024 -> "${bytes / 1024} KB"
            else -> "${bytes / (1024 * 1024)} MB"
        }
    }
    
    // Coordinates formatting
    fun formatCoordinates(latitude: Double, longitude: Double): String {
        return "${String.format("%.6f", latitude)}, ${String.format("%.6f", longitude)}"
    }
    
    // Slot formatting
    fun formatDeliverySlot(slot: String): String {
        return when (slot.lowercase()) {
            "morning" -> "Morning (6 AM - 12 PM)"
            "evening" -> "Evening (3 PM - 9 PM)"
            else -> formatStatus(slot)
        }
    }
    
    // Payment method formatting
    fun formatPaymentMethod(method: String): String {
        return when (method.lowercase()) {
            "cash" -> "Cash"
            "upi" -> "UPI"
            "card" -> "Card"
            "cheque" -> "Cheque"
            "bank_transfer" -> "Bank Transfer"
            else -> formatStatus(method)
        }
    }
    
    // Role formatting
    fun formatRole(role: String): String {
        return when (role.lowercase()) {
            "delivery_staff" -> "Delivery Staff"
            "counter_staff" -> "Counter Staff"
            "manager" -> "Manager"
            "accountant" -> "Accountant"
            "business_owner" -> "Business Owner"
            "portal_owner" -> "Portal Owner"
            else -> formatStatus(role)
        }
    }
}
