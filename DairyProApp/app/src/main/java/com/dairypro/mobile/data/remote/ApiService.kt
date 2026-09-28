package com.dairypro.mobile.data.remote

import com.dairypro.mobile.data.model.*
import retrofit2.Response
import retrofit2.http.*

interface ApiService {
    // Authentication
    @POST("/api/v1/auth/login")
    suspend fun login(@Body request: LoginRequest): Response<ApiResponse<LoginResponse>>
    
    @POST("/api/v1/auth/logout")
    suspend fun logout(): Response<ApiResponse<Unit>>
    
    @GET("/api/v1/auth/me")
    suspend fun getCurrentUser(): Response<ApiResponse<User>>
    
    // Delivery APIs
    @GET("/api/v1/mobile/deliveries/assigned")
    suspend fun getDeliveries(
        @Query("date") date: String? = null,
        @Query("slot") slot: String? = null
    ): Response<ApiResponse<List<Delivery>>>
    
    @PUT("/api/v1/mobile/deliveries/{id}/update-status")
    suspend fun updateDeliveryStatus(
        @Path("id") deliveryId: String,
        @Body request: DeliveryUpdateRequest
    ): Response<ApiResponse<Delivery>>
    
    @POST("/api/v1/mobile/deliveries/sync-batch")
    suspend fun syncDeliveries(
        @Body updates: Map<String, List<DeliveryUpdateRequest>>
    ): Response<ApiResponse<Unit>>
    
    @GET("/api/v1/mobile/statistics")
    suspend fun getDeliveryStatistics(): Response<ApiResponse<DeliveryStatistics>>
    
    // Product APIs
    @GET("/api/v1/products")
    suspend fun getProducts(
        @Query("search") search: String? = null,
        @Query("page") page: Int = 1
    ): Response<ApiResponse<PaginatedResponse<Product>>>
    
    // Customer APIs
    @GET("/api/v1/customers")
    suspend fun getCustomers(
        @Query("search") search: String? = null,
        @Query("page") page: Int = 1
    ): Response<ApiResponse<PaginatedResponse<Customer>>>
    
    @POST("/api/v1/customers")
    suspend fun createCustomer(
        @Body request: CreateCustomerRequest
    ): Response<ApiResponse<Customer>>
    
    @POST("/api/v1/pos/check-customer")
    suspend fun checkCustomer(
        @Body request: CustomerCheckRequest
    ): Response<ApiResponse<CustomerCheckResponse>>
    
    // POS APIs
    @POST("/api/v1/pos")
    suspend fun createSale(
        @Body request: SaleRequest
    ): Response<ApiResponse<SaleResponse>>
    
    @GET("/api/v1/pos/{id}/receipt")
    suspend fun getReceipt(
        @Path("id") saleId: String
    ): Response<ApiResponse<Receipt>>
    
    // Map & Route Services (Backend-based Ola Maps integration)
    @POST("/api/v1/mobile/routes/optimize")
    suspend fun getOptimizedRoute(@Body request: RouteRequest): Response<ApiResponse<OptimizedRouteResponse>>
    
    @GET("/api/v1/mobile/routes/delivery/{id}")
    suspend fun getDeliveryRoute(@Path("id") deliveryId: String): Response<ApiResponse<DeliveryRoute>>
    
    @GET("/api/v1/mobile/geocode/reverse")
    suspend fun reverseGeocode(
        @Query("latitude") latitude: Double,
        @Query("longitude") longitude: Double
    ): Response<ApiResponse<ReverseGeocodeResponse>>
}