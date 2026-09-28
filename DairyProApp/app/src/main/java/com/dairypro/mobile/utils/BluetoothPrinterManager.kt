package com.dairypro.mobile.utils

import android.Manifest
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothDevice
import android.bluetooth.BluetoothSocket
import android.content.Context
import android.content.pm.PackageManager
import androidx.core.app.ActivityCompat
import com.dairypro.mobile.data.model.Receipt
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.IOException
import java.io.OutputStream
import java.nio.charset.Charset
import java.util.*
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class BluetoothPrinterManager @Inject constructor(
    @ApplicationContext private val context: Context
) {
    private val bluetoothAdapter: BluetoothAdapter? = BluetoothAdapter.getDefaultAdapter()
    private var bluetoothSocket: BluetoothSocket? = null
    private var outputStream: OutputStream? = null
    
    companion object {
        private val PRINTER_UUID: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")
        
        // ESC/POS Commands
        private val ESC = byteArrayOf(0x1B)
        private val INIT = byteArrayOf(0x1B, 0x40)
        private val FEED_LINE = byteArrayOf(0x0A)
        private val SELECT_BOLD = byteArrayOf(0x1B, 0x45, 0x01)
        private val CANCEL_BOLD = byteArrayOf(0x1B, 0x45, 0x00)
        private val SELECT_CENTER = byteArrayOf(0x1B, 0x61, 0x01)
        private val SELECT_LEFT = byteArrayOf(0x1B, 0x61, 0x00)
        private val CUT_PAPER = byteArrayOf(0x1D, 0x56, 0x00)
    }
    
    fun isBluetoothAvailable(): Boolean {
        return bluetoothAdapter != null && bluetoothAdapter.isEnabled
    }
    
    fun getPairedDevices(): List<BluetoothDevice> {
        if (!isBluetoothAvailable()) return emptyList()
        
        if (ActivityCompat.checkSelfPermission(
                context,
                Manifest.permission.BLUETOOTH_CONNECT
            ) != PackageManager.PERMISSION_GRANTED
        ) {
            return emptyList()
        }
        
        return bluetoothAdapter?.bondedDevices?.toList() ?: emptyList()
    }
    
    suspend fun connectToPrinter(device: BluetoothDevice): Boolean = withContext(Dispatchers.IO) {
        try {
            disconnect()
            
            if (ActivityCompat.checkSelfPermission(
                    context,
                    Manifest.permission.BLUETOOTH_CONNECT
                ) != PackageManager.PERMISSION_GRANTED
            ) {
                return@withContext false
            }
            
            bluetoothSocket = device.createRfcommSocketToServiceRecord(PRINTER_UUID)
            bluetoothSocket?.connect()
            outputStream = bluetoothSocket?.outputStream
            
            true
        } catch (e: IOException) {
            e.printStackTrace()
            disconnect()
            false
        }
    }
    
    fun disconnect() {
        try {
            outputStream?.close()
            bluetoothSocket?.close()
        } catch (e: IOException) {
            e.printStackTrace()
        } finally {
            outputStream = null
            bluetoothSocket = null
        }
    }
    
    suspend fun printReceipt(receipt: Receipt): Boolean = withContext(Dispatchers.IO) {
        if (outputStream == null) {
            return@withContext false
        }
        
        try {
            val output = outputStream ?: return@withContext false
            
            // Initialize printer
            output.write(INIT)
            
            // Print header
            output.write(SELECT_CENTER)
            output.write(SELECT_BOLD)
            printText(output, "DairyPro")
            output.write(FEED_LINE)
            output.write(CANCEL_BOLD)
            printText(output, receipt.branchName)
            output.write(FEED_LINE)
            output.write(FEED_LINE)
            
            // Print receipt details
            output.write(SELECT_LEFT)
            printLine(output, "Sale ID: ${receipt.saleId.takeLast(8).uppercase()}")
            printLine(output, "Date: ${receipt.saleDate}")
            
            if (!receipt.customerName.isNullOrEmpty()) {
                printLine(output, "Customer: ${receipt.customerName}")
                if (!receipt.customerPhone.isNullOrEmpty()) {
                    printLine(output, "Phone: ${receipt.customerPhone}")
                }
            }
            
            output.write(FEED_LINE)
            printLine(output, "--------------------------------")
            
            // Print items
            receipt.items.forEach { item ->
                printLine(output, item.productName)
                printLine(output, "  ${item.packageQuantity} x Rs.${String.format("%.2f", item.unitPrice)} = Rs.${String.format("%.2f", item.totalAmount)}")
            }
            
            printLine(output, "--------------------------------")
            output.write(FEED_LINE)
            
            // Print total
            output.write(SELECT_BOLD)
            printLine(output, "TOTAL: Rs.${String.format("%.2f", receipt.totalAmount)}")
            output.write(CANCEL_BOLD)
            
            // Print payment details
            if (!receipt.paymentMethod.isNullOrEmpty()) {
                printLine(output, "Payment: ${receipt.paymentMethod}")
            }
            printLine(output, "Status: ${receipt.paymentStatus}")
            
            output.write(FEED_LINE)
            output.write(FEED_LINE)
            
            // Print footer
            output.write(SELECT_CENTER)
            printLine(output, "Thank you for your business!")
            output.write(FEED_LINE)
            output.write(FEED_LINE)
            output.write(FEED_LINE)
            
            // Cut paper
            output.write(CUT_PAPER)
            output.flush()
            
            true
        } catch (e: IOException) {
            e.printStackTrace()
            false
        }
    }
    
    private fun printText(output: OutputStream, text: String) {
        output.write(text.toByteArray(Charset.forName("UTF-8")))
    }
    
    private fun printLine(output: OutputStream, text: String) {
        printText(output, text)
        output.write(FEED_LINE)
    }
}
