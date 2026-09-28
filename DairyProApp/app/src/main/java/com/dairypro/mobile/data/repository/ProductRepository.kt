package com.dairypro.mobile.data.repository

import com.dairypro.mobile.data.local.ProductDao
import com.dairypro.mobile.data.model.Product
import com.dairypro.mobile.data.remote.ApiService
import com.dairypro.mobile.utils.NetworkUtils
import com.dairypro.mobile.utils.Resource
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.flow
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class ProductRepository @Inject constructor(
    private val apiService: ApiService,
    private val productDao: ProductDao,
    private val networkUtils: NetworkUtils
) {
    fun searchProducts(query: String): Flow<Resource<List<Product>>> = flow {
        emit(Resource.Loading())
        
        try {
            // First emit cached results
            productDao.searchProducts(query).collect { cached ->
                if (cached.isNotEmpty()) {
                    emit(Resource.Success(cached))
                }
            }
            
            // Then fetch from network if available
            if (networkUtils.isNetworkAvailable()) {
                val response = apiService.getProducts(search = query)
                
                if (response.isSuccessful && response.body()?.success == true) {
                    val products = response.body()?.data?.data ?: emptyList()
                    productDao.insertProducts(products)
                    emit(Resource.Success(products))
                }
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
}