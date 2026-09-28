package com.dairypro.mobile.data.local

import androidx.room.Database
import androidx.room.RoomDatabase
import com.dairypro.mobile.data.model.*

@Database(
    entities = [
        User::class,
        Delivery::class,
        Product::class,
        Customer::class
    ],
    version = 1,
    exportSchema = false
)
abstract class DairyProDatabase : RoomDatabase() {
    abstract fun userDao(): UserDao
    abstract fun deliveryDao(): DeliveryDao
    abstract fun productDao(): ProductDao
    abstract fun customerDao(): CustomerDao
}