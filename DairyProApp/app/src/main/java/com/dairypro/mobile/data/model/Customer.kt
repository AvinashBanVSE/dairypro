package com.dairypro.mobile.data.model

import androidx.room.Entity
import androidx.room.PrimaryKey
import com.google.gson.annotations.SerializedName

@Entity(tableName = "customers")
data class Customer(
    @PrimaryKey
    @SerializedName("id")
    val id: String,
    
    @SerializedName("name")
    val name: String,
    
    @SerializedName("phone")
    val phone: String,
    
    @SerializedName("email")
    val email: String?,
    
    @SerializedName("address")
    val address: String?,
    
    @SerializedName("customer_code")
    val customerCode: String,
    
    @SerializedName("is_active")
    val isActive: Boolean,
    
    @SerializedName("prepaid_balance")
    val prepaidBalance: Double
)