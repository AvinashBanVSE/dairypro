package com.dairypro.mobile.utils

import android.util.Patterns

/**
 * Comprehensive validation helper for form inputs and data
 */
object ValidationHelper {
    
    // Email validation
    fun isValidEmail(email: String): Boolean {
        return email.isNotBlank() && Patterns.EMAIL_ADDRESS.matcher(email).matches()
    }
    
    // Phone validation (Indian format)
    fun isValidPhone(phone: String): Boolean {
        val cleanedPhone = phone.replace(Regex("[^0-9]"), "")
        return cleanedPhone.length == 10 && cleanedPhone.matches(Regex("^[6-9][0-9]{9}$"))
    }
    
    // Password validation
    fun isValidPassword(password: String): Boolean {
        return password.length >= 6
    }
    
    fun getPasswordError(password: String): String? {
        return when {
            password.isBlank() -> "Password is required"
            password.length < 6 -> "Password must be at least 6 characters"
            else -> null
        }
    }
    
    // Name validation
    fun isValidName(name: String): Boolean {
        return name.isNotBlank() && name.length >= 2
    }
    
    fun getNameError(name: String): String? {
        return when {
            name.isBlank() -> "Name is required"
            name.length < 2 -> "Name must be at least 2 characters"
            else -> null
        }
    }
    
    // Phone validation with error message
    fun getPhoneError(phone: String): String? {
        val cleanedPhone = phone.replace(Regex("[^0-9]"), "")
        return when {
            phone.isBlank() -> "Phone number is required"
            cleanedPhone.length < 10 -> "Phone number must be 10 digits"
            cleanedPhone.length > 10 -> "Phone number must be 10 digits"
            !cleanedPhone.matches(Regex("^[6-9][0-9]{9}$")) -> "Invalid phone number format"
            else -> null
        }
    }
    
    // Email validation with error message
    fun getEmailError(email: String): String? {
        return when {
            email.isBlank() -> "Email is required"
            !Patterns.EMAIL_ADDRESS.matcher(email).matches() -> "Invalid email format"
            else -> null
        }
    }
    
    // Amount validation
    fun isValidAmount(amount: String): Boolean {
        return try {
            val value = amount.toDouble()
            value > 0
        } catch (e: Exception) {
            false
        }
    }
    
    fun getAmountError(amount: String): String? {
        return when {
            amount.isBlank() -> "Amount is required"
            !amount.matches(Regex("^[0-9]+(\\.[0-9]{1,2})?$")) -> "Invalid amount format"
            amount.toDoubleOrNull()?.let { it <= 0 } == true -> "Amount must be greater than 0"
            else -> null
        }
    }
    
    // Quantity validation
    fun isValidQuantity(quantity: String): Boolean {
        return try {
            val value = quantity.toInt()
            value > 0
        } catch (e: Exception) {
            false
        }
    }
    
    fun getQuantityError(quantity: String): String? {
        return when {
            quantity.isBlank() -> "Quantity is required"
            !quantity.matches(Regex("^[0-9]+$")) -> "Quantity must be a number"
            quantity.toIntOrNull()?.let { it <= 0 } == true -> "Quantity must be greater than 0"
            else -> null
        }
    }
    
    // Address validation
    fun isValidAddress(address: String): Boolean {
        return address.isNotBlank() && address.length >= 10
    }
    
    fun getAddressError(address: String): String? {
        return when {
            address.isBlank() -> "Address is required"
            address.length < 10 -> "Address must be at least 10 characters"
            else -> null
        }
    }
    
    // Prepaid amount validation (specific to checkout)
    fun getPrepaidAmountError(prepaidAmount: String, maxAmount: Double, totalAmount: Double): String? {
        if (prepaidAmount.isBlank()) return null // Optional field
        
        val amount = prepaidAmount.toDoubleOrNull()
        return when {
            amount == null -> "Invalid amount format"
            amount <= 0 -> "Amount must be greater than 0"
            amount > maxAmount -> "Cannot exceed available balance (₹${String.format("%.2f", maxAmount)})"
            amount > totalAmount -> "Cannot exceed total amount (₹${String.format("%.2f", totalAmount)})"
            else -> null
        }
    }
    
    // Delivery quantity validation (for partial deliveries)
    fun getDeliveryQuantityError(deliveredQty: String, orderedQty: Int): String? {
        if (deliveredQty.isBlank()) return "Delivered quantity is required"
        
        val qty = deliveredQty.toIntOrNull()
        return when {
            qty == null -> "Quantity must be a number"
            qty <= 0 -> "Quantity must be greater than 0"
            qty > orderedQty -> "Cannot deliver more than ordered quantity ($orderedQty)"
            else -> null
        }
    }
    
    // General text validation
    fun isValidText(text: String, minLength: Int = 1, maxLength: Int = 500): Boolean {
        return text.isNotBlank() && text.length >= minLength && text.length <= maxLength
    }
    
    fun getTextError(text: String, fieldName: String, minLength: Int = 1, maxLength: Int = 500): String? {
        return when {
            text.isBlank() -> "$fieldName is required"
            text.length < minLength -> "$fieldName must be at least $minLength characters"
            text.length > maxLength -> "$fieldName must not exceed $maxLength characters"
            else -> null
        }
    }
    
    // Coordinates validation
    fun isValidLatitude(lat: Double): Boolean {
        return lat >= -90.0 && lat <= 90.0
    }
    
    fun isValidLongitude(lon: Double): Boolean {
        return lon >= -180.0 && lon <= 180.0
    }
    
    fun isValidCoordinates(lat: Double?, lon: Double?): Boolean {
        return lat != null && lon != null && isValidLatitude(lat) && isValidLongitude(lon)
    }
}
