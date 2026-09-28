package com.dairypro.mobile.data.local

import androidx.room.*
import com.dairypro.mobile.data.model.Product
import kotlinx.coroutines.flow.Flow

@Dao
interface ProductDao {
    @Query("SELECT * FROM products WHERE isActive = 1 AND name LIKE '%' || :search || '%' ORDER BY name")
    fun searchProducts(search: String): Flow<List<Product>>
    
    @Query("SELECT * FROM products WHERE isActive = 1 ORDER BY name LIMIT :limit OFFSET :offset")
    suspend fun getProducts(limit: Int, offset: Int): List<Product>
    
    @Query("SELECT * FROM products WHERE id = :productId")
    suspend fun getProductById(productId: String): Product?
    
    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insertProduct(product: Product)
    
    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun insertProducts(products: List<Product>)
    
    @Update
    suspend fun updateProduct(product: Product)
    
    @Query("DELETE FROM products")
    suspend fun deleteAllProducts()
}