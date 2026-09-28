package com.dairypro.mobile.di

import android.content.Context
import androidx.room.Room
import com.dairypro.mobile.data.local.*
import com.dairypro.mobile.data.remote.ApiService
import com.dairypro.mobile.data.remote.AuthInterceptor
import com.dairypro.mobile.utils.PreferencesManager
import com.google.gson.Gson
import com.google.gson.GsonBuilder
import dagger.Module
import dagger.Provides
import dagger.hilt.InstallIn
import dagger.hilt.android.qualifiers.ApplicationContext
import dagger.hilt.components.SingletonComponent
import kotlinx.coroutines.runBlocking
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit
import javax.inject.Singleton

@Module
@InstallIn(SingletonComponent::class)
object AppModule {
    
    @Provides
    @Singleton
    fun provideGson(): Gson = GsonBuilder()
        .setLenient()
        .create()
    
    @Provides
    @Singleton
    fun provideOkHttpClient(
        authInterceptor: AuthInterceptor
    ): OkHttpClient {
        val loggingInterceptor = HttpLoggingInterceptor().apply {
            level = HttpLoggingInterceptor.Level.BODY
        }
        
        return OkHttpClient.Builder()
            .addInterceptor(authInterceptor)
            .addInterceptor(loggingInterceptor)
            .connectTimeout(30, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .writeTimeout(30, TimeUnit.SECONDS)
            .build()
    }
    
    @Provides
    @Singleton
    fun provideRetrofit(
        okHttpClient: OkHttpClient,
        gson: Gson,
        preferencesManager: PreferencesManager
    ): Retrofit {
        // Get base URL from preferences or use default
        val baseUrl = runBlocking {
            preferencesManager.getBaseUrl() ?: "https://api.dairypro.com"
        }
        
        return Retrofit.Builder()
            .baseUrl(baseUrl)
            .client(okHttpClient)
            .addConverterFactory(GsonConverterFactory.create(gson))
            .build()
    }
    
    @Provides
    @Singleton
    fun provideApiService(retrofit: Retrofit): ApiService {
        return retrofit.create(ApiService::class.java)
    }
    
    @Provides
    @Singleton
    fun provideDairyProDatabase(
        @ApplicationContext context: Context
    ): DairyProDatabase {
        return Room.databaseBuilder(
            context,
            DairyProDatabase::class.java,
            "dairy_pro_db"
        )
            .fallbackToDestructiveMigration()
            .build()
    }
    
    @Provides
    @Singleton
    fun provideUserDao(database: DairyProDatabase): UserDao {
        return database.userDao()
    }
    
    @Provides
    @Singleton
    fun provideDeliveryDao(database: DairyProDatabase): DeliveryDao {
        return database.deliveryDao()
    }
    
    @Provides
    @Singleton
    fun provideProductDao(database: DairyProDatabase): ProductDao {
        return database.productDao()
    }
    
    @Provides
    @Singleton
    fun provideCustomerDao(database: DairyProDatabase): CustomerDao {
        return database.customerDao()
    }
}