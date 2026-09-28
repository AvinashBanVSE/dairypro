package com.dairypro.mobile.data.model

import com.google.gson.annotations.SerializedName

data class ApiResponse<T>(
    @SerializedName("success")
    val success: Boolean,
    
    @SerializedName("message")
    val message: String?,
    
    @SerializedName("data")
    val data: T?
)

data class LoginRequest(
    @SerializedName("email")
    val email: String,
    
    @SerializedName("password")
    val password: String
)

data class LoginResponse(
    @SerializedName("user")
    val user: User,
    
    @SerializedName("token")
    val token: String
)

data class PaginatedResponse<T>(
    @SerializedName("data")
    val data: List<T>,
    
    @SerializedName("current_page")
    val currentPage: Int,
    
    @SerializedName("last_page")
    val lastPage: Int,
    
    @SerializedName("total")
    val total: Int,
    
    @SerializedName("per_page")
    val perPage: Int
)

data class DeliveryUpdateRequest(
    @SerializedName("status")
    val status: String,
    
    @SerializedName("delivered_quantity")
    val deliveredQuantity: Int?,
    
    @SerializedName("gps_latitude")
    val gpsLatitude: Double?,
    
    @SerializedName("gps_longitude")
    val gpsLongitude: Double?,
    
    @SerializedName("delivery_note")
    val deliveryNote: String?
)

data class CustomerCheckRequest(
    @SerializedName("phone")
    val phone: String
)

data class CustomerCheckResponse(
    @SerializedName("exists")
    val exists: Boolean,
    
    @SerializedName("customer_id")
    val customerId: String?,
    
    @SerializedName("customer_name")
    val customerName: String?,
    
    @SerializedName("customer_code")
    val customerCode: String?,
    
    @SerializedName("prepaid_balance")
    val prepaidBalance: Double?,
    
    @SerializedName("warning")
    val warning: String?
)

data class CreateCustomerRequest(
    @SerializedName("name")
    val name: String,
    
    @SerializedName("phone")
    val phone: String,
    
    @SerializedName("email")
    val email: String?,
    
    @SerializedName("address")
    val address: String?
)

data class SaleResponse(
    @SerializedName("sale_id")
    val saleId: String,
    
    @SerializedName("total_amount")
    val totalAmount: Double,
    
    @SerializedName("prepaid_amount")
    val prepaidAmount: Double,
    
    @SerializedName("receipt_data")
    val receiptData: Receipt
)

data class DeliveryStatistics(
    @SerializedName("today_deliveries")
    val todayDeliveries: Int,
    
    @SerializedName("completed_deliveries")
    val completedDeliveries: Int,
    
    @SerializedName("pending_deliveries")
    val pendingDeliveries: Int,
    
    @SerializedName("failed_deliveries")
    val failedDeliveries: Int
)