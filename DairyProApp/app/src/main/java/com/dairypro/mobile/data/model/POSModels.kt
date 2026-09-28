package com.dairypro.mobile.data.model

import com.google.gson.annotations.SerializedName

data class CartItem(
    val product: Product,
    var quantity: Int
) {
    val totalPrice: Double
        get() = product.currentPrice * quantity
}

data class SaleItem(
    @SerializedName("product_variant_id")
    val productVariantId: String,
    
    @SerializedName("quantity")
    val quantity: Int,
    
    @SerializedName("unit_price")
    val unitPrice: Double
)

data class SaleRequest(
    @SerializedName("customer_id")
    val customerId: String?,
    
    @SerializedName("items")
    val items: List<SaleItem>,
    
    @SerializedName("payment_method")
    val paymentMethod: String?,
    
    @SerializedName("use_prepaid_balance")
    val usePrepaidBalance: Boolean,
    
    @SerializedName("prepaid_amount")
    val prepaidAmount: Double?
)

data class Receipt(
    @SerializedName("sale_id")
    val saleId: String,
    
    @SerializedName("sale_date")
    val saleDate: String,
    
    @SerializedName("branch_name")
    val branchName: String,
    
    @SerializedName("customer_name")
    val customerName: String?,
    
    @SerializedName("customer_phone")
    val customerPhone: String?,
    
    @SerializedName("items")
    val items: List<ReceiptItem>,
    
    @SerializedName("total_amount")
    val totalAmount: Double,
    
    @SerializedName("payment_method")
    val paymentMethod: String?,
    
    @SerializedName("payment_status")
    val paymentStatus: String
)

data class ReceiptItem(
    @SerializedName("product_name")
    val productName: String,
    
    @SerializedName("package_quantity")
    val packageQuantity: Int,
    
    @SerializedName("unit_price")
    val unitPrice: Double,
    
    @SerializedName("total_amount")
    val totalAmount: Double
)

enum class PaymentMethod {
    @SerializedName("cash")
    CASH,
    
    @SerializedName("upi")
    UPI,
    
    @SerializedName("card")
    CARD,
    
    @SerializedName("cheque")
    CHEQUE,
    
    @SerializedName("bank_transfer")
    BANK_TRANSFER
}