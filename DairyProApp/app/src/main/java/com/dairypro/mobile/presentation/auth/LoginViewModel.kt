package com.dairypro.mobile.presentation.auth

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dairypro.mobile.data.repository.AuthRepository
import com.dairypro.mobile.utils.PreferencesManager
import com.dairypro.mobile.utils.Resource
import dagger.hilt.android.lifecycle.HiltViewModel
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch
import javax.inject.Inject

@HiltViewModel
class LoginViewModel @Inject constructor(
    private val authRepository: AuthRepository,
    private val preferencesManager: PreferencesManager
) : ViewModel() {
    
    private val _loginState = MutableStateFlow<Resource<Boolean>>(Resource.Loading())
    val loginState: StateFlow<Resource<Boolean>> = _loginState.asStateFlow()
    
    val isLoggedIn: Flow<Boolean> = preferencesManager.isLoggedInFlow()
    
    private val _userRole = MutableStateFlow<String?>(null)
    val userRole: StateFlow<String?> = _userRole.asStateFlow()
    
    init {
        viewModelScope.launch {
            _userRole.value = preferencesManager.getUserRole()
        }
    }
    
    fun login(email: String, password: String) {
        viewModelScope.launch {
            authRepository.login(email, password).collect { result ->
                _loginState.value = result
                if (result is Resource.Success) {
                    _userRole.value = preferencesManager.getUserRole()
                }
            }
        }
    }
    
    fun logout() {
        viewModelScope.launch {
            authRepository.logout().collect { _ ->
                _userRole.value = null
            }
        }
    }
    
    fun saveBaseUrl(url: String) {
        viewModelScope.launch {
            preferencesManager.saveBaseUrl(url)
        }
    }
}