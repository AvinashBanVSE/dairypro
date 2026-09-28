package com.dairypro.mobile.data.local

import androidx.room.*
import com.dairypro.mobile.data.model.Delivery
import kotlinx.coroutines.flow.Flow

@Dao
interface DeliveryDao {
    @Query("SELECT * FROM deliveries WHERE deliveryDate = :date ORDER BY deliverySlot, customer_name")
    fun getDeliveriesByDate(date: String): Flow<List<Delivery>>
    
    @Query("SELECT * FROM deliveries WHERE deliveryDate = :date AND deliverySlot = :slot ORDER BY customer_name")
    fun getDeliveriesByDateAndSlot(date: String, slot: String): Flow<List<Delivery>>
    
    @Query("SELECT * FROM deliveries WHERE id = :deliveryId")
    suspend fun getDeliveryById(deliveryId: String): Delivery?
    
    @Query("SELECT * FROM deliveries WHERE needsSync = 1")
    suspend fun getDeliveriesNeedingSync(): List<Delivery>
    
    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insertDelivery(delivery: Delivery)
    
    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insertDeliveries(deliveries: List<Delivery>)
    
    @Update
    suspend fun updateDelivery(delivery: Delivery)
    
    @Query("DELETE FROM deliveries WHERE deliveryDate < :date")
    suspend fun deleteOldDeliveries(date: String)
    
    @Query("DELETE FROM deliveries")
    suspend fun deleteAllDeliveries()
}