package com.dairypro.mobile.data.remote

import com.dairypro.mobile.utils.PreferencesManager
import kotlinx.coroutines.runBlocking
import okhttp3.Interceptor
import okhttp3.Response
import javax.inject.Inject

class AuthInterceptor @Inject constructor(
    private val preferencesManager: PreferencesManager
) : Interceptor {
    override fun intercept(chain: Interceptor.Chain): Response {
        val original = chain.request()
        val builder = original.newBuilder()
        
        // Get token and context from preferences
        val token = runBlocking { preferencesManager.getToken() }
        val businessId = runBlocking { preferencesManager.getBusinessId() }
        val branchId = runBlocking { preferencesManager.getBranchId() }
        
        // Add Authorization header
        if (!token.isNullOrEmpty()) {
            builder.header("Authorization", "Bearer $token")
        }
        
        // Add Context headers
        if (!businessId.isNullOrEmpty()) {
            builder.header("X-Business-Context", businessId)
        }
        if (!branchId.isNullOrEmpty()) {
            builder.header("X-Branch-Context", branchId)
        }
        
        // Add common headers
        builder.header("Content-Type", "application/json")
        builder.header("Accept", "application/json")
        
        val request = builder.build()
        return chain.proceed(request)
    }
}