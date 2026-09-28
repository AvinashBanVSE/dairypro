package com.dairypro.mobile.presentation.delivery

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.dairypro.mobile.data.model.Delivery
import com.dairypro.mobile.utils.LocationManager
import com.google.accompanist.permissions.ExperimentalPermissionsApi
import com.google.accompanist.permissions.rememberPermissionState
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class, ExperimentalPermissionsApi::class)
@Composable
fun DeliveryDetailScreen(
    delivery: Delivery,
    onBack: () -> Unit,
    onStatusUpdate: (String, Int?, Double?, Double?, String?) -> Unit,
    locationManager: LocationManager,
    onCapturePhoto: () -> Unit = {}
) {
    val scope = rememberCoroutineScope()
    var showStatusDialog by remember { mutableStateOf(false) }
    var currentLocation by remember { mutableStateOf<Pair<Double, Double>?>(null) }
    var isCapturingLocation by remember { mutableStateOf(false) }
    var photoUri by remember { mutableStateOf<android.net.Uri?>(null) }
    
    val locationPermission = rememberPermissionState(
        android.Manifest.permission.ACCESS_FINE_LOCATION
    )
    
    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("Delivery Details") },
                navigationIcon = {
                    IconButton(onClick = onBack) {
                        Icon(Icons.Default.ArrowBack, contentDescription = "Back")
                    }
                },
                actions = {
                    IconButton(
                        onClick = { showStatusDialog = true },
                        enabled = delivery.status == "assigned" || delivery.status == "pending"
                    ) {
                        Icon(Icons.Default.Edit, contentDescription = "Update Status")
                    }
                }
            )
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
                .verticalScroll(rememberScrollState())
                .padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            // Status Card
            Card(
                modifier = Modifier.fillMaxWidth(),
                colors = CardDefaults.cardColors(
                    containerColor = when (delivery.status) {
                        "delivered" -> MaterialTheme.colorScheme.primaryContainer
                        "failed" -> MaterialTheme.colorScheme.errorContainer
                        "cancelled" -> MaterialTheme.colorScheme.errorContainer
                        "assigned" -> MaterialTheme.colorScheme.secondaryContainer
                        else -> MaterialTheme.colorScheme.surfaceVariant
                    }
                )
            ) {
                Column(
                    modifier = Modifier.padding(16.dp)
                ) {
                    Text(
                        text = "Status",
                        style = MaterialTheme.typography.labelMedium
                    )
                    Text(
                        text = delivery.status.uppercase(),
                        style = MaterialTheme.typography.titleLarge,
                        fontWeight = FontWeight.Bold
                    )
                }
            }
            
            // Customer Information
            Card(modifier = Modifier.fillMaxWidth()) {
                Column(
                    modifier = Modifier.padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Text(
                        text = "Customer Information",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold
                    )
                    
                    Divider(modifier = Modifier.padding(vertical = 4.dp))
                    
                    InfoRow("Name", delivery.customerName)
                    InfoRow("Phone", delivery.customerPhone)
                    InfoRow("Address", delivery.customerAddress)
                    
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        OutlinedButton(
                            onClick = { /* Call customer */ },
                            modifier = Modifier.weight(1f)
                        ) {
                            Icon(Icons.Default.Call, contentDescription = null)
                            Spacer(modifier = Modifier.width(4.dp))
                            Text("Call")
                        }
                        
                        OutlinedButton(
                            onClick = { /* Navigate to address */ },
                            modifier = Modifier.weight(1f)
                        ) {
                            Icon(Icons.Default.LocationOn, contentDescription = null)
                            Spacer(modifier = Modifier.width(4.dp))
                            Text("Navigate")
                        }
                    }
                }
            }
            
            // Product Information
            Card(modifier = Modifier.fillMaxWidth()) {
                Column(
                    modifier = Modifier.padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Text(
                        text = "Product Information",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold
                    )
                    
                    Divider(modifier = Modifier.padding(vertical = 4.dp))
                    
                    InfoRow("Product", delivery.productName)
                    InfoRow("Quantity", "${delivery.packageQuantity} packages")
                    if (delivery.deliveredPackageCount != null) {
                        InfoRow("Delivered", "${delivery.deliveredPackageCount} packages")
                    }
                    InfoRow("Unit Price", "₹${String.format("%.2f", delivery.unitPrice)}")
                    InfoRow("Total Amount", "₹${String.format("%.2f", delivery.totalAmount)}")
                }
            }
            
            // Delivery Information
            Card(modifier = Modifier.fillMaxWidth()) {
                Column(
                    modifier = Modifier.padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Text(
                        text = "Delivery Information",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold
                    )
                    
                    Divider(modifier = Modifier.padding(vertical = 4.dp))
                    
                    InfoRow("Date", delivery.deliveryDate)
                    InfoRow("Slot", delivery.deliverySlot.uppercase())
                    InfoRow("Payment Status", delivery.paymentStatus.uppercase())
                    
                    if (delivery.deliveryNote != null) {
                        Spacer(modifier = Modifier.height(8.dp))
                        Text(
                            text = "Delivery Note",
                            style = MaterialTheme.typography.labelMedium
                        )
                        Text(
                            text = delivery.deliveryNote,
                            style = MaterialTheme.typography.bodyMedium
                        )
                    }
                }
            }
            
            // GPS Information
            Card(modifier = Modifier.fillMaxWidth()) {
                Column(
                    modifier = Modifier.padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Text(
                        text = "GPS Information",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold
                    )
                    
                    Divider(modifier = Modifier.padding(vertical = 4.dp))
                    
                    if (delivery.gpsCaptured && delivery.gpsLatitude != null && delivery.gpsLongitude != null) {
                        InfoRow("Latitude", delivery.gpsLatitude.toString())
                        InfoRow("Longitude", delivery.gpsLongitude.toString())
                        InfoRow("Status", "✓ GPS Captured")
                    } else if (currentLocation != null) {
                        InfoRow("Latitude", currentLocation!!.first.toString())
                        InfoRow("Longitude", currentLocation!!.second.toString())
                        InfoRow("Status", "✓ Current Location")
                    } else {
                        Text(
                            text = "No GPS coordinates captured",
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.error
                        )
                        
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            Button(
                                onClick = {
                                    if (locationPermission.hasPermission) {
                                        isCapturingLocation = true
                                        scope.launch {
                                            val location = locationManager.getCurrentLocation()
                                            if (location != null) {
                                                currentLocation = Pair(location.latitude, location.longitude)
                                            }
                                            isCapturingLocation = false
                                        }
                                    } else {
                                        locationPermission.launchPermissionRequest()
                                    }
                                },
                                modifier = Modifier.weight(1f),
                                enabled = !isCapturingLocation
                            ) {
                                if (isCapturingLocation) {
                                    CircularProgressIndicator(
                                        modifier = Modifier.size(16.dp),
                                        color = MaterialTheme.colorScheme.onPrimary,
                                        strokeWidth = 2.dp
                                    )
                                } else {
                                    Icon(Icons.Default.MyLocation, contentDescription = null)
                                }
                                Spacer(modifier = Modifier.width(4.dp))
                                Text("GPS")
                            }
                            
                            OutlinedButton(
                                onClick = onCapturePhoto,
                                modifier = Modifier.weight(1f)
                            ) {
                                Icon(Icons.Default.CameraAlt, contentDescription = null)
                                Spacer(modifier = Modifier.width(4.dp))
                                Text("Photo")
                            }
                        }
                    }
                }
            }
            
            // Photo Section (if photo captured)
            if (photoUri != null) {
                Card(modifier = Modifier.fillMaxWidth()) {
                    Column(
                        modifier = Modifier.padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        Text(
                            text = "Delivery Photo",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold
                        )
                        
                        Divider(modifier = Modifier.padding(vertical = 4.dp))
                        
                        Text(
                            text = "✓ Photo captured successfully",
                            style = MaterialTheme.typography.bodyMedium,
                            color = MaterialTheme.colorScheme.primary
                        )
                    }
                }
            }
        }
        
        if (showStatusDialog) {
            UpdateStatusDialog(
                delivery = delivery,
                currentLocation = currentLocation,
                onDismiss = { showStatusDialog = false },
                onConfirm = { status, quantity, note ->
                    onStatusUpdate(
                        status,
                        quantity,
                        currentLocation?.first ?: delivery.gpsLatitude,
                        currentLocation?.second ?: delivery.gpsLongitude,
                        note
                    )
                    showStatusDialog = false
                }
            )
        }
    }
}

@Composable
private fun InfoRow(label: String, value: String) {
    Row(
        modifier = Modifier.fillMaxWidth(),
        horizontalArrangement = Arrangement.SpaceBetween
    ) {
        Text(
            text = label,
            style = MaterialTheme.typography.bodyMedium,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
        Text(
            text = value,
            style = MaterialTheme.typography.bodyMedium,
            fontWeight = FontWeight.Medium
        )
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun UpdateStatusDialog(
    delivery: Delivery,
    currentLocation: Pair<Double, Double>?,
    onDismiss: () -> Unit,
    onConfirm: (status: String, quantity: Int?, note: String?) -> Unit
) {
    var selectedStatus by remember { mutableStateOf("delivered") }
    var deliveredQuantity by remember { mutableStateOf(delivery.packageQuantity.toString()) }
    var note by remember { mutableStateOf("") }
    
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Update Delivery Status") },
        text = {
            Column(
                verticalArrangement = Arrangement.spacedBy(16.dp)
            ) {
                Text("Update the status of this delivery:")
                
                // Status Selection
                Column {
                    Text(
                        text = "Status",
                        style = MaterialTheme.typography.labelMedium
                    )
                    Spacer(modifier = Modifier.height(8.dp))
                    
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        FilterChip(
                            selected = selectedStatus == "delivered",
                            onClick = { selectedStatus = "delivered" },
                            label = { Text("Delivered") },
                            leadingIcon = {
                                Icon(Icons.Default.CheckCircle, contentDescription = null)
                            }
                        )
                        FilterChip(
                            selected = selectedStatus == "failed",
                            onClick = { selectedStatus = "failed" },
                            label = { Text("Failed") },
                            leadingIcon = {
                                Icon(Icons.Default.Cancel, contentDescription = null)
                            }
                        )
                    }
                }
                
                // Quantity Input (only for delivered status)
                if (selectedStatus == "delivered") {
                    OutlinedTextField(
                        value = deliveredQuantity,
                        onValueChange = { deliveredQuantity = it },
                        label = { Text("Delivered Quantity") },
                        modifier = Modifier.fillMaxWidth(),
                        singleLine = true,
                        suffix = { Text("packages") }
                    )
                }
                
                // Note Input
                OutlinedTextField(
                    value = note,
                    onValueChange = { note = it },
                    label = { Text("Delivery Note (Optional)") },
                    modifier = Modifier.fillMaxWidth(),
                    maxLines = 3
                )
                
                // GPS Warning
                if (currentLocation == null && !delivery.gpsCaptured) {
                    Card(
                        colors = CardDefaults.cardColors(
                            containerColor = MaterialTheme.colorScheme.errorContainer
                        )
                    ) {
                        Row(
                            modifier = Modifier.padding(12.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(
                                Icons.Default.Warning,
                                contentDescription = null,
                                tint = MaterialTheme.colorScheme.error
                            )
                            Spacer(modifier = Modifier.width(8.dp))
                            Text(
                                text = "GPS not captured. Please capture location first.",
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onErrorContainer
                            )
                        }
                    }
                }
            }
        },
        confirmButton = {
            Button(
                onClick = {
                    val qty = if (selectedStatus == "delivered") deliveredQuantity.toIntOrNull() else null
                    onConfirm(selectedStatus, qty, note.ifBlank { null })
                },
                enabled = if (selectedStatus == "delivered") {
                    deliveredQuantity.toIntOrNull() != null && deliveredQuantity.toInt() > 0
                } else {
                    true
                }
            ) {
                Text("Confirm")
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) {
                Text("Cancel")
            }
        }
    )
}
