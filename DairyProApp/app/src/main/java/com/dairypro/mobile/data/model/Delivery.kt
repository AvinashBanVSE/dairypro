package com.dairypro.mobile.data.model

import androidx.room.ColumnInfo
import androidx.room.Entity
import androidx.room.PrimaryKey
import com.google.gson.annotations.SerializedName

@Entity(tableName = "deliveries")
data class Delivery(
    @PrimaryKey
    @SerializedName("id")
    val id: String,
    
    @SerializedName("customer_id")
    val customerId: String,
    
    @ColumnInfo(name = "customer_name")
    @SerializedName("customer_name")
    val customerName: String,
    
    @SerializedName("customer_phone")
    val customerPhone: String,
    
    @SerializedName("customer_address")
    val customerAddress: String,
    
    @SerializedName("product_variant_id")
    val productVariantId: String,
    
    @SerializedName("product_name")
    val productName: String,
    
    @SerializedName("package_quantity")
    val packageQuantity: Int,
    
    @SerializedName("delivered_package_count")
    val deliveredPackageCount: Int?,
    
    @SerializedName("unit_price")
    val unitPrice: Double,
    
    @SerializedName("total_amount")
    val totalAmount: Double,
    
    @ColumnInfo(name = "deliveryDate")
    @SerializedName("delivery_date")
    val deliveryDate: String,
    
    @ColumnInfo(name = "deliverySlot")
    @SerializedName("delivery_slot")
    val deliverySlot: String,
    
    @SerializedName("status")
    val status: String,
    
    @SerializedName("gps_latitude")
    val gpsLatitude: Double?,
    
    @SerializedName("gps_longitude")
    val gpsLongitude: Double?,
    
    @SerializedName("gps_captured")
    val gpsCaptured: Boolean,
    
    @SerializedName("delivery_note")
    val deliveryNote: String?,
    
    @SerializedName("payment_status")
    val paymentStatus: String,
    
    val needsSync: Boolean = false,
    val lastModified: Long = System.currentTimeMillis()
)

enum class DeliveryStatus {
    @SerializedName("pending")
    PENDING,
    
    @SerializedName("assigned")
    ASSIGNED,
    
    @SerializedName("delivered")
    DELIVERED,
    
    @SerializedName("failed")
    FAILED,
    
    @SerializedName("cancelled")
    CANCELLED
}

enum class DeliverySlot {
    @SerializedName("morning")
    MORNING,
    
    @SerializedName("evening")
    EVENING
}

enum class PaymentStatus {
    @SerializedName("prepaid")
    PREPAID,
    
    @SerializedName("paid")
    PAID,
    
    @SerializedName("due")
    DUE
}