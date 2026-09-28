package com.dairypro.mobile.presentation.delivery

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dairypro.mobile.data.model.LocationCoordinates
import com.dairypro.mobile.data.model.OptimizedRouteResponse
import com.dairypro.mobile.data.repository.MapRepository
import com.dairypro.mobile.utils.Resource
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import javax.inject.Inject

@HiltViewModel
class RouteViewModel @Inject constructor(
    private val mapRepository: MapRepository
) : ViewModel() {
    
    private val _routeData = MutableStateFlow<Resource<OptimizedRouteResponse>>(Resource.Loading())
    val routeData: StateFlow<Resource<OptimizedRouteResponse>> = _routeData.asStateFlow()
    
    fun loadOptimizedRoute(
        deliveryIds: List<String>,
        startLocation: LocationCoordinates? = null
    ) {
        viewModelScope.launch {
            mapRepository.getOptimizedRoute(deliveryIds, startLocation).collect { result ->
                _routeData.value = result
            }
        }
    }
}
