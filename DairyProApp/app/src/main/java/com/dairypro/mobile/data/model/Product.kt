package com.dairypro.mobile.data.model

import androidx.room.Entity
import androidx.room.PrimaryKey
import com.google.gson.annotations.SerializedName

@Entity(tableName = "products")
data class Product(
    @PrimaryKey
    @SerializedName("id")
    val id: String,
    
    @SerializedName("name")
    val name: String,
    
    @SerializedName("brand_name")
    val brandName: String?,
    
    @SerializedName("category_name")
    val categoryName: String?,
    
    @SerializedName("content_quantity")
    val contentQuantity: Double,
    
    @SerializedName("unit")
    val unit: String,
    
    @SerializedName("current_price")
    val currentPrice: Double,
    
    @SerializedName("is_active")
    val isActive: Boolean,
    
    @SerializedName("stock_quantity")
    val stockQuantity: Int
)