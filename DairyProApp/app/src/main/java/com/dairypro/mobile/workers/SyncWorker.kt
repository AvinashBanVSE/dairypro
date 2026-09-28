package com.dairypro.mobile.workers

import android.content.Context
import androidx.hilt.work.HiltWorker
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import com.dairypro.mobile.data.local.DeliveryDao
import com.dairypro.mobile.data.model.DeliveryUpdateRequest
import com.dairypro.mobile.data.remote.ApiService
import com.dairypro.mobile.utils.NetworkUtils
import dagger.assisted.Assisted
import dagger.assisted.AssistedInject
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

@HiltWorker
class SyncWorker @AssistedInject constructor(
    @Assisted context: Context,
    @Assisted params: WorkerParameters,
    private val deliveryDao: DeliveryDao,
    private val apiService: ApiService,
    private val networkUtils: NetworkUtils
) : CoroutineWorker(context, params) {
    
    override suspend fun doWork(): Result = withContext(Dispatchers.IO) {
        try {
            // Check if network is available
            if (!networkUtils.isNetworkAvailable()) {
                return@withContext Result.retry()
            }
            
            // Sync pending delivery updates
            syncPendingDeliveries()
            
            return@withContext Result.success()
        } catch (e: Exception) {
            e.printStackTrace()
            return@withContext Result.retry()
        }
    }
    
    private suspend fun syncPendingDeliveries() {
        try {
            val pendingDeliveries = deliveryDao.getDeliveriesNeedingSync()
            
            if (pendingDeliveries.isEmpty()) {
                return
            }
            
            // Group updates by delivery ID and prepare batch sync
            val updates = pendingDeliveries.map { delivery ->
                delivery.id to DeliveryUpdateRequest(
                    status = delivery.status,
                    deliveredQuantity = delivery.deliveredPackageCount,
                    gpsLatitude = delivery.gpsLatitude,
                    gpsLongitude = delivery.gpsLongitude,
                    deliveryNote = delivery.deliveryNote
                )
            }.toMap()
            
            // Send batch sync request
            val response = apiService.syncDeliveries(mapOf("updates" to updates.values.toList()))
            
            if (response.isSuccessful && response.body()?.success == true) {
                // Mark all synced deliveries as no longer needing sync
                pendingDeliveries.forEach { delivery ->
                    val syncedDelivery = delivery.copy(needsSync = false)
                    deliveryDao.updateDelivery(syncedDelivery)
                }
            }
        } catch (e: Exception) {
            e.printStackTrace()
            throw e
        }
    }
}
