package com.dairypro.mobile.data.repository

import com.dairypro.mobile.data.local.CustomerDao
import com.dairypro.mobile.data.model.*
import com.dairypro.mobile.data.remote.ApiService
import com.dairypro.mobile.utils.NetworkUtils
import com.dairypro.mobile.utils.Resource
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.flow
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class CustomerRepository @Inject constructor(
    private val apiService: ApiService,
    private val customerDao: CustomerDao,
    private val networkUtils: NetworkUtils
) {
    fun searchCustomers(query: String): Flow<Resource<List<Customer>>> = flow {
        emit(Resource.Loading())
        
        try {
            // First emit cached results
            customerDao.searchCustomers(query).collect { cached ->
                if (cached.isNotEmpty()) {
                    emit(Resource.Success(cached))
                }
            }
            
            // Then fetch from network if available
            if (networkUtils.isNetworkAvailable()) {
                val response = apiService.getCustomers(search = query)
                
                if (response.isSuccessful && response.body()?.success == true) {
                    val customers = response.body()?.data?.data ?: emptyList()
                    customerDao.insertCustomers(customers)
                    emit(Resource.Success(customers))
                }
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
    
    suspend fun checkCustomer(phone: String): Flow<Resource<CustomerCheckResponse>> = flow {
        emit(Resource.Loading())
        
        try {
            if (!networkUtils.isNetworkAvailable()) {
                emit(Resource.Error("No internet connection"))
                return@flow
            }
            
            val response = apiService.checkCustomer(CustomerCheckRequest(phone))
            
            if (response.isSuccessful && response.body()?.success == true) {
                val data = response.body()?.data
                if (data != null) {
                    emit(Resource.Success(data))
                } else {
                    emit(Resource.Error("Invalid response"))
                }
            } else {
                emit(Resource.Error("Failed to check customer"))
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
    
    suspend fun createCustomer(
        name: String,
        phone: String,
        email: String?,
        address: String?
    ): Flow<Resource<Customer>> = flow {
        emit(Resource.Loading())
        
        try {
            if (!networkUtils.isNetworkAvailable()) {
                emit(Resource.Error("No internet connection"))
                return@flow
            }
            
            val request = CreateCustomerRequest(name, phone, email, address)
            val response = apiService.createCustomer(request)
            
            if (response.isSuccessful && response.body()?.success == true) {
                val customer = response.body()?.data
                if (customer != null) {
                    customerDao.insertCustomer(customer)
                    emit(Resource.Success(customer))
                } else {
                    emit(Resource.Error("Invalid response"))
                }
            } else {
                emit(Resource.Error("Failed to create customer"))
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
}