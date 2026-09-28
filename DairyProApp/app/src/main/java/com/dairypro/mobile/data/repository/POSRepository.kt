package com.dairypro.mobile.data.repository

import com.dairypro.mobile.data.model.*
import com.dairypro.mobile.data.remote.ApiService
import com.dairypro.mobile.utils.NetworkUtils
import com.dairypro.mobile.utils.Resource
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.flow
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class POSRepository @Inject constructor(
    private val apiService: ApiService,
    private val networkUtils: NetworkUtils
) {
    fun createSale(
        customerId: String?,
        items: List<CartItem>,
        paymentMethod: PaymentMethod?,
        usePrepaidBalance: Boolean,
        prepaidAmount: Double?
    ): Flow<Resource<SaleResponse>> = flow {
        emit(Resource.Loading())
        
        try {
            if (!networkUtils.isNetworkAvailable()) {
                emit(Resource.Error("No internet connection. Please try again when online."))
                return@flow
            }
            
            // Convert cart items to sale items
            val saleItems = items.map { cartItem ->
                SaleItem(
                    productVariantId = cartItem.product.id,
                    quantity = cartItem.quantity,
                    unitPrice = cartItem.product.currentPrice
                )
            }
            
            val request = SaleRequest(
                customerId = customerId,
                items = saleItems,
                paymentMethod = paymentMethod?.name?.lowercase(),
                usePrepaidBalance = usePrepaidBalance,
                prepaidAmount = prepaidAmount
            )
            
            val response = apiService.createSale(request)
            
            if (response.isSuccessful && response.body()?.success == true) {
                val saleResponse = response.body()?.data
                if (saleResponse != null) {
                    emit(Resource.Success(saleResponse))
                } else {
                    emit(Resource.Error("Invalid response from server"))
                }
            } else {
                val errorMessage = response.body()?.message ?: "Failed to create sale"
                emit(Resource.Error(errorMessage))
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred while creating sale"))
        }
    }
    
    fun getReceipt(saleId: String): Flow<Resource<Receipt>> = flow {
        emit(Resource.Loading())
        
        try {
            if (!networkUtils.isNetworkAvailable()) {
                emit(Resource.Error("No internet connection"))
                return@flow
            }
            
            val response = apiService.getReceipt(saleId)
            
            if (response.isSuccessful && response.body()?.success == true) {
                val receipt = response.body()?.data
                if (receipt != null) {
                    emit(Resource.Success(receipt))
                } else {
                    emit(Resource.Error("Receipt not found"))
                }
            } else {
                emit(Resource.Error(response.body()?.message ?: "Failed to get receipt"))
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
}
