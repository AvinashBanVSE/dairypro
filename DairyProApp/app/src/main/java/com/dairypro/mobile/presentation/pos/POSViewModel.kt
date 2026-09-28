package com.dairypro.mobile.presentation.pos

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dairypro.mobile.data.model.*
import com.dairypro.mobile.data.repository.CustomerRepository
import com.dairypro.mobile.data.repository.POSRepository
import com.dairypro.mobile.data.repository.ProductRepository
import com.dairypro.mobile.utils.Resource
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch
import javax.inject.Inject

@HiltViewModel
class POSViewModel @Inject constructor(
    private val productRepository: ProductRepository,
    private val customerRepository: CustomerRepository,
    private val posRepository: POSRepository
) : ViewModel() {
    
    private val _products = MutableStateFlow<Resource<List<Product>>>(Resource.Loading())
    val products: StateFlow<Resource<List<Product>>> = _products.asStateFlow()
    
    private val _cart = MutableStateFlow<List<CartItem>>(emptyList())
    val cart: StateFlow<List<CartItem>> = _cart.asStateFlow()
    
    private val _customer = MutableStateFlow<Customer?>(null)
    val customer: StateFlow<Customer?> = _customer.asStateFlow()
    
    val cartTotal: StateFlow<Double> = _cart.map { items ->
        items.sumOf { it.totalPrice }
    }.stateIn(viewModelScope, SharingStarted.Lazily, 0.0)
    
    private val _saleResult = MutableStateFlow<Resource<SaleResponse>?>(null)
    val saleResult: StateFlow<Resource<SaleResponse>?> = _saleResult.asStateFlow()
    
    fun searchProducts(query: String) {
        viewModelScope.launch {
            productRepository.searchProducts(query).collect { result ->
                _products.value = result
            }
        }
    }
    
    fun addToCart(product: Product) {
        val currentCart = _cart.value.toMutableList()
        val existingItem = currentCart.find { it.product.id == product.id }
        
        if (existingItem != null) {
            existingItem.quantity++
        } else {
            currentCart.add(CartItem(product, 1))
        }
        
        _cart.value = currentCart
    }
    
    fun removeFromCart(product: Product) {
        val currentCart = _cart.value.toMutableList()
        currentCart.removeAll { it.product.id == product.id }
        _cart.value = currentCart
    }
    
    fun updateQuantity(product: Product, quantity: Int) {
        if (quantity <= 0) {
            removeFromCart(product)
            return
        }
        
        val currentCart = _cart.value.toMutableList()
        val existingItem = currentCart.find { it.product.id == product.id }
        
        if (existingItem != null) {
            existingItem.quantity = quantity
            _cart.value = currentCart
        }
    }
    
    fun clearCart() {
        _cart.value = emptyList()
        _customer.value = null
    }
    
    fun setCustomer(customer: Customer?) {
        _customer.value = customer
    }
    
    fun searchCustomer(phone: String) {
        viewModelScope.launch {
            customerRepository.checkCustomer(phone).collect { result ->
                if (result is Resource.Success && result.data?.exists == true) {
                    // Load full customer details if needed
                }
            }
        }
    }
    
    fun createSale(
        paymentMethod: PaymentMethod?,
        usePrepaidBalance: Boolean,
        prepaidAmount: Double?
    ) {
        viewModelScope.launch {
            posRepository.createSale(
                customerId = _customer.value?.id,
                items = _cart.value,
                paymentMethod = paymentMethod,
                usePrepaidBalance = usePrepaidBalance,
                prepaidAmount = prepaidAmount
            ).collect { result ->
                _saleResult.value = result
            }
        }
    }
    
    fun resetSaleResult() {
        _saleResult.value = null
    }
}