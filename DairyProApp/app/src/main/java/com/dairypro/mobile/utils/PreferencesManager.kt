package com.dairypro.mobile.utils

import android.content.Context
import androidx.datastore.core.DataStore
import androidx.datastore.preferences.core.Preferences
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.map
import javax.inject.Inject
import javax.inject.Singleton

private val Context.dataStore: DataStore<Preferences> by preferencesDataStore(name = "dairy_pro_prefs")

@Singleton
class PreferencesManager @Inject constructor(
    @ApplicationContext private val context: Context
) {
    private object Keys {
        val TOKEN = stringPreferencesKey("auth_token")
        val USER_ID = stringPreferencesKey("user_id")
        val USER_ROLE = stringPreferencesKey("user_role")
        val BUSINESS_ID = stringPreferencesKey("business_id")
        val BRANCH_ID = stringPreferencesKey("branch_id")
        val BASE_URL = stringPreferencesKey("base_url")
    }
    
    suspend fun saveToken(token: String) {
        context.dataStore.edit { preferences ->
            preferences[Keys.TOKEN] = token
        }
    }
    
    suspend fun getToken(): String? {
        return context.dataStore.data.map { preferences ->
            preferences[Keys.TOKEN]
        }.first()
    }
    
    suspend fun saveUserId(userId: String) {
        context.dataStore.edit { preferences ->
            preferences[Keys.USER_ID] = userId
        }
    }
    
    suspend fun getUserId(): String? {
        return context.dataStore.data.map { preferences ->
            preferences[Keys.USER_ID]
        }.first()
    }
    
    suspend fun saveUserRole(role: String) {
        context.dataStore.edit { preferences ->
            preferences[Keys.USER_ROLE] = role
        }
    }
    
    suspend fun getUserRole(): String? {
        return context.dataStore.data.map { preferences ->
            preferences[Keys.USER_ROLE]
        }.first()
    }
    
    suspend fun saveBusinessId(businessId: String) {
        context.dataStore.edit { preferences ->
            preferences[Keys.BUSINESS_ID] = businessId
        }
    }
    
    suspend fun getBusinessId(): String? {
        return context.dataStore.data.map { preferences ->
            preferences[Keys.BUSINESS_ID]
        }.first()
    }
    
    suspend fun saveBranchId(branchId: String) {
        context.dataStore.edit { preferences ->
            preferences[Keys.BRANCH_ID] = branchId
        }
    }
    
    suspend fun getBranchId(): String? {
        return context.dataStore.data.map { preferences ->
            preferences[Keys.BRANCH_ID]
        }.first()
    }
    
    suspend fun saveBaseUrl(url: String) {
        context.dataStore.edit { preferences ->
            preferences[Keys.BASE_URL] = url
        }
    }
    
    suspend fun getBaseUrl(): String? {
        return context.dataStore.data.map { preferences ->
            preferences[Keys.BASE_URL]
        }.first()
    }
    
    suspend fun clearAll() {
        context.dataStore.edit { preferences ->
            preferences.clear()
        }
    }
    
    fun isLoggedInFlow(): Flow<Boolean> {
        return context.dataStore.data.map { preferences ->
            preferences[Keys.TOKEN] != null
        }
    }
}