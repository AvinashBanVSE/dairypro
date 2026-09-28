package com.dairypro.mobile.data.repository

import com.dairypro.mobile.data.local.UserDao
import com.dairypro.mobile.data.model.LoginRequest
import com.dairypro.mobile.data.remote.ApiService
import com.dairypro.mobile.utils.NetworkUtils
import com.dairypro.mobile.utils.PreferencesManager
import com.dairypro.mobile.utils.Resource
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.flow
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class AuthRepository @Inject constructor(
    private val apiService: ApiService,
    private val userDao: UserDao,
    private val preferencesManager: PreferencesManager,
    private val networkUtils: NetworkUtils
) {
    suspend fun login(email: String, password: String): Flow<Resource<Boolean>> = flow {
        emit(Resource.Loading())
        
        try {
            if (!networkUtils.isNetworkAvailable()) {
                emit(Resource.Error("No internet connection"))
                return@flow
            }
            
            val response = apiService.login(LoginRequest(email, password))
            
            if (response.isSuccessful && response.body()?.success == true) {
                val data = response.body()?.data
                if (data != null) {
                    // Save token and user info
                    preferencesManager.saveToken(data.token)
                    preferencesManager.saveUserId(data.user.id)
                    preferencesManager.saveUserRole(data.user.role)
                    preferencesManager.saveBusinessId(data.user.businessId)
                    preferencesManager.saveBranchId(data.user.branchId)
                    
                    // Save user to local database
                    userDao.insertUser(data.user)
                    
                    emit(Resource.Success(true))
                } else {
                    emit(Resource.Error("Invalid response from server"))
                }
            } else {
                val errorMessage = response.body()?.message ?: "Login failed"
                emit(Resource.Error(errorMessage))
            }
        } catch (e: Exception) {
            emit(Resource.Error(e.localizedMessage ?: "An error occurred"))
        }
    }
    
    suspend fun logout(): Flow<Resource<Boolean>> = flow {
        emit(Resource.Loading())
        
        try {
            if (networkUtils.isNetworkAvailable()) {
                apiService.logout()
            }
            
            // Clear all local data
            userDao.deleteAllUsers()
            preferencesManager.clearAll()
            
            emit(Resource.Success(true))
        } catch (e: Exception) {
            // Still clear local data even if API call fails
            userDao.deleteAllUsers()
            preferencesManager.clearAll()
            emit(Resource.Success(true))
        }
    }
    
    suspend fun isLoggedIn(): Boolean {
        return !preferencesManager.getToken().isNullOrEmpty()
    }
    
    suspend fun getUserRole(): String? {
        return preferencesManager.getUserRole()
    }
}