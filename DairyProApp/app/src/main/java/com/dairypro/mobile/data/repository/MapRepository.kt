package com.dairypro.mobile.data.repository

import com.dairypro.mobile.data.model.*
import com.dairypro.mobile.data.remote.ApiService
import com.dairypro.mobile.utils.NetworkUtils
import com.dairypro.mobile.utils.Resource
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.flow
import javax.inject.Inject
import javax.inject.Singleton

/**
 * Repository for map-related operations
 * All map services (Ola Maps, etc.) are handled by backend
 * Android app only consumes the processed data
 */
@Singleton
class MapRepository @Inject constructor(
    private val apiService: ApiService,
    private val networkUtils: NetworkUtils
) {
    
    /**
     * Get optimized route for multiple deliveries
     * Backend handles route optimization using Ola Maps or other providers
     */
    fun getOptimizedRoute(
        deliveryIds: List<String>,
        startLocation: LocationCoordinates? = null
    ): Flow<Resource<OptimizedRouteResponse>> = flow {
        emit(Resource.Loading())
        
        try {
            if (!networkUtils.isNetworkAvailable()) {
                emit(Resource.Error("No internet connection"))
                return@flow
            }
            
            val request = RouteRequest(
                deliveryIds = deliveryIds,
                startLocation = startLocation,
                optimizeRoute = true
            )
            
            val response = apiService.getOptimizedRoute(request)
            
            if (response.isSuccessful && response.body()?.success == true) {
                val routeData = response.body()?.data
                if (routeData != null) {
                    emit(Resource.Success(routeData))
                } else {
                    emit(Resource.Error("No route data available"))
                }
            } else {
                emit(Resource.Error(response.body()?.message ?: "Failed to get route"))
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
    
    /**
     * Get route for a specific delivery
     */
    fun getDeliveryRoute(deliveryId: String): Flow<Resource<DeliveryRoute>> = flow {
        emit(Resource.Loading())
        
        try {
            if (!networkUtils.isNetworkAvailable()) {
                emit(Resource.Error("No internet connection"))
                return@flow
            }
            
            val response = apiService.getDeliveryRoute(deliveryId)
            
            if (response.isSuccessful && response.body()?.success == true) {
                val route = response.body()?.data
                if (route != null) {
                    emit(Resource.Success(route))
                } else {
                    emit(Resource.Error("Route not found"))
                }
            } else {
                emit(Resource.Error(response.body()?.message ?: "Failed to get route"))
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
    
    /**
     * Reverse geocode coordinates to address
     * Backend calls Ola Maps geocoding API
     */
    fun reverseGeocode(
        latitude: Double,
        longitude: Double
    ): Flow<Resource<ReverseGeocodeResponse>> = flow {
        emit(Resource.Loading())
        
        try {
            if (!networkUtils.isNetworkAvailable()) {
                emit(Resource.Error("No internet connection"))
                return@flow
            }
            
            val response = apiService.reverseGeocode(latitude, longitude)
            
            if (response.isSuccessful && response.body()?.success == true) {
                val geocodeData = response.body()?.data
                if (geocodeData != null) {
                    emit(Resource.Success(geocodeData))
                } else {
                    emit(Resource.Error("Address not found"))
                }
            } else {
                emit(Resource.Error(response.body()?.message ?: "Failed to geocode"))
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
}
