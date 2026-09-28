package com.dairypro.mobile.data.repository

import com.dairypro.mobile.data.local.DeliveryDao
import com.dairypro.mobile.data.model.Delivery
import com.dairypro.mobile.data.model.DeliveryUpdateRequest
import com.dairypro.mobile.data.remote.ApiService
import com.dairypro.mobile.utils.NetworkUtils
import com.dairypro.mobile.utils.Resource
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.flow
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class DeliveryRepository @Inject constructor(
    private val apiService: ApiService,
    private val deliveryDao: DeliveryDao,
    private val networkUtils: NetworkUtils
) {
    fun getDeliveries(date: String, slot: String? = null): Flow<Resource<List<Delivery>>> = flow {
        emit(Resource.Loading())
        
        try {
            // First emit cached data
            val localDeliveries = if (slot.isNullOrEmpty()) {
                deliveryDao.getDeliveriesByDate(date)
            } else {
                deliveryDao.getDeliveriesByDateAndSlot(date, slot)
            }
            
            localDeliveries.collect { cached ->
                if (cached.isNotEmpty()) {
                    emit(Resource.Success(cached))
                }
            }
            
            // Then fetch from network if available
            if (networkUtils.isNetworkAvailable()) {
                val response = apiService.getDeliveries(date, slot)
                
                if (response.isSuccessful && response.body()?.success == true) {
                    val deliveries = response.body()?.data ?: emptyList()
                    deliveryDao.insertDeliveries(deliveries)
                    emit(Resource.Success(deliveries))
                } else {
                    // If network fetch fails, use cached data
                    emit(Resource.Error("Failed to fetch deliveries"))
                }
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
    
    suspend fun updateDeliveryStatus(
        deliveryId: String,
        status: String,
        deliveredQuantity: Int?,
        latitude: Double?,
        longitude: Double?,
        note: String?
    ): Flow<Resource<Delivery>> = flow {
        emit(Resource.Loading())
        
        try {
            val request = DeliveryUpdateRequest(
                status = status,
                deliveredQuantity = deliveredQuantity,
                gpsLatitude = latitude,
                gpsLongitude = longitude,
                deliveryNote = note
            )
            
            // Update local database first
            val localDelivery = deliveryDao.getDeliveryById(deliveryId)
            if (localDelivery != null) {
                val updatedDelivery = localDelivery.copy(
                    status = status,
                    deliveredPackageCount = deliveredQuantity,
                    gpsLatitude = latitude,
                    gpsLongitude = longitude,
                    deliveryNote = note,
                    gpsCaptured = latitude != null && longitude != null,
                    needsSync = true
                )
                deliveryDao.updateDelivery(updatedDelivery)
                emit(Resource.Success(updatedDelivery))
            }
            
            // Try to sync with server if online
            if (networkUtils.isNetworkAvailable()) {
                val response = apiService.updateDeliveryStatus(deliveryId, request)
                
                if (response.isSuccessful && response.body()?.success == true) {
                    val delivery = response.body()?.data
                    if (delivery != null) {
                        val syncedDelivery = delivery.copy(needsSync = false)
                        deliveryDao.updateDelivery(syncedDelivery)
                        emit(Resource.Success(syncedDelivery))
                    }
                }
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
    
    suspend fun syncPendingDeliveries() {
        try {
            if (!networkUtils.isNetworkAvailable()) return
            
            val pendingDeliveries = deliveryDao.getDeliveriesNeedingSync()
            // Implement batch sync logic here
        } catch (e: Exception) {
            // Log error
        }
    }
}