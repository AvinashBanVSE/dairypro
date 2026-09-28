package com.dairypro.mobile.presentation.delivery

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dairypro.mobile.data.model.Delivery
import com.dairypro.mobile.data.repository.DeliveryRepository
import com.dairypro.mobile.utils.Resource
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import javax.inject.Inject

@HiltViewModel
class DeliveryViewModel @Inject constructor(
    private val deliveryRepository: DeliveryRepository
) : ViewModel() {
    
    private val _deliveries = MutableStateFlow<Resource<List<Delivery>>>(Resource.Loading())
    val deliveries: StateFlow<Resource<List<Delivery>>> = _deliveries.asStateFlow()
    
    private val _selectedDate = MutableStateFlow(LocalDate.now())
    val selectedDate: StateFlow<LocalDate> = _selectedDate.asStateFlow()
    
    private val _selectedSlot = MutableStateFlow<String?>(null)
    val selectedSlot: StateFlow<String?> = _selectedSlot.asStateFlow()
    
    init {
        loadDeliveries()
    }
    
    fun loadDeliveries() {
        viewModelScope.launch {
            val dateStr = _selectedDate.value.format(DateTimeFormatter.ofPattern("yyyy-MM-dd"))
            deliveryRepository.getDeliveries(dateStr, _selectedSlot.value).collect { result ->
                _deliveries.value = result
            }
        }
    }
    
    fun setDate(date: LocalDate) {
        _selectedDate.value = date
        loadDeliveries()
    }
    
    fun setSlot(slot: String?) {
        _selectedSlot.value = slot
        loadDeliveries()
    }
    
    fun updateDeliveryStatus(
        deliveryId: String,
        status: String,
        quantity: Int?,
        latitude: Double?,
        longitude: Double?,
        note: String?
    ) {
        viewModelScope.launch {
            deliveryRepository.updateDeliveryStatus(
                deliveryId, status, quantity, latitude, longitude, note
            ).collect { _ ->
                // Refresh deliveries after update
                loadDeliveries()
            }
        }
    }
}