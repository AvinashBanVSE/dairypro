package com.dairypro.mobile.data.local

import androidx.room.*
import com.dairypro.mobile.data.model.Customer
import kotlinx.coroutines.flow.Flow

@Dao
interface CustomerDao {
    @Query("SELECT * FROM customers WHERE name LIKE '%' || :search || '%' OR phone LIKE '%' || :search || '%' ORDER BY name")
    fun searchCustomers(search: String): Flow<List<Customer>>
    
    @Query("SELECT * FROM customers WHERE phone = :phone")
    suspend fun getCustomerByPhone(phone: String): Customer?
    
    @Query("SELECT * FROM customers WHERE id = :customerId")
    suspend fun getCustomerById(customerId: String): Customer?
    
    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insertCustomer(customer: Customer)
    
    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insertCustomers(customers: List<Customer>)
    
    @Update
    suspend fun updateCustomer(customer: Customer)
    
    @Query("DELETE FROM customers")
    suspend fun deleteAllCustomers()
}