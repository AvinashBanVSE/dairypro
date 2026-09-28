package com.dairypro.mobile.data.model

import androidx.room.Entity
import androidx.room.PrimaryKey
import com.google.gson.annotations.SerializedName

@Entity(tableName = "users")
data class User(
    @PrimaryKey
    @SerializedName("id")
    val id: String,
    
    @SerializedName("name")
    val name: String,
    
    @SerializedName("email")
    val email: String,
    
    @SerializedName("phone")
    val phone: String?,
    
    @SerializedName("role")
    val role: String,
    
    @SerializedName("business_id")
    val businessId: String,
    
    @SerializedName("branch_id")
    val branchId: String,
    
    @SerializedName("is_active")
    val isActive: Boolean
)

enum class UserRole {
    @SerializedName("portal_owner")
    PORTAL_OWNER,
    
    @SerializedName("business_owner")
    BUSINESS_OWNER,
    
    @SerializedName("manager")
    MANAGER,
    
    @SerializedName("accountant")
    ACCOUNTANT,
    
    @SerializedName("delivery_staff")
    DELIVERY_STAFF,
    
    @SerializedName("counter_staff")
    COUNTER_STAFF
}