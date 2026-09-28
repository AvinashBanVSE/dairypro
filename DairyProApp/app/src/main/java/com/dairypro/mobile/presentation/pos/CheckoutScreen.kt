package com.dairypro.mobile.presentation.pos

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
import com.dairypro.mobile.data.model.CartItem
import com.dairypro.mobile.data.model.Customer
import com.dairypro.mobile.data.model.PaymentMethod

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CheckoutScreen(
    cartItems: List<CartItem>,
    customer: Customer?,
    cartTotal: Double,
    onBack: () -> Unit,
    onPaymentComplete: (PaymentMethod?, Boolean, Double?) -> Unit
) {
    var selectedPaymentMethod by remember { mutableStateOf<PaymentMethod?>(null) }
    var usePrepaidBalance by remember { mutableStateOf(false) }
    var prepaidAmount by remember { mutableStateOf("") }
    var isProcessing by remember { mutableStateOf(false) }
    
    val availablePrepaidBalance = customer?.prepaidBalance ?: 0.0
    val prepaidToUse = if (usePrepaidBalance) {
        prepaidAmount.toDoubleOrNull() ?: minOf(availablePrepaidBalance, cartTotal)
    } else {
        0.0
    }
    val remainingAmount = maxOf(0.0, cartTotal - prepaidToUse)
    
    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("Checkout") },
                navigationIcon = {
                    IconButton(onClick = onBack) {
                        Icon(Icons.Default.ArrowBack, contentDescription = "Back")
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
            // Order Summary
            Card(modifier = Modifier.fillMaxWidth()) {
                Column(
                    modifier = Modifier.padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Text(
                        text = "Order Summary",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold
                    )
                    
                    Divider(modifier = Modifier.padding(vertical = 4.dp))
                    
                    cartItems.forEach { item ->
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween
                        ) {
                            Column(modifier = Modifier.weight(1f)) {
                                Text(
                                    text = item.product.name,
                                    style = MaterialTheme.typography.bodyMedium
                                )
                                Text(
                                    text = "${item.quantity} × ₹${String.format("%.2f", item.product.currentPrice)}",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = MaterialTheme.colorScheme.onSurfaceVariant
                                )
                            }
                            Text(
                                text = "₹${String.format("%.2f", item.totalPrice)}",
                                style = MaterialTheme.typography.bodyMedium,
                                fontWeight = FontWeight.Medium
                            )
                        }
                    }
                    
                    Divider(modifier = Modifier.padding(vertical = 4.dp))
                    
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween
                    ) {
                        Text(
                            text = "Subtotal",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold
                        )
                        Text(
                            text = "₹${String.format("%.2f", cartTotal)}",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold,
                            color = MaterialTheme.colorScheme.primary
                        )
                    }
                }
            }
            
            // Customer Information
            if (customer != null) {
                Card(modifier = Modifier.fillMaxWidth()) {
                    Column(
                        modifier = Modifier.padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        Text(
                            text = "Customer",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold
                        )
                        
                        Divider(modifier = Modifier.padding(vertical = 4.dp))
                        
                        Text(text = customer.name, style = MaterialTheme.typography.bodyMedium)
                        Text(
                            text = customer.phone,
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant
                        )
                        
                        if (availablePrepaidBalance > 0) {
                            Spacer(modifier = Modifier.height(8.dp))
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Column {
                                    Text(
                                        text = "Prepaid Balance",
                                        style = MaterialTheme.typography.labelMedium
                                    )
                                    Text(
                                        text = "₹${String.format("%.2f", availablePrepaidBalance)}",
                                        style = MaterialTheme.typography.titleMedium,
                                        color = MaterialTheme.colorScheme.primary,
                                        fontWeight = FontWeight.Bold
                                    )
                                }
                                Switch(
                                    checked = usePrepaidBalance,
                                    onCheckedChange = { usePrepaidBalance = it }
                                )
                            }
                            
                            if (usePrepaidBalance) {
                                Spacer(modifier = Modifier.height(8.dp))
                                OutlinedTextField(
                                    value = prepaidAmount,
                                    onValueChange = { value ->
                                        if (value.isEmpty() || value.toDoubleOrNull() != null) {
                                            prepaidAmount = value
                                        }
                                    },
                                    label = { Text("Amount to use") },
                                    modifier = Modifier.fillMaxWidth(),
                                    placeholder = { Text("Max: ₹${String.format("%.2f", minOf(availablePrepaidBalance, cartTotal))}") },
                                    prefix = { Text("₹ ") },
                                    singleLine = true
                                )
                            }
                        }
                    }
                }
            }
            
            // Payment Method Selection
            if (remainingAmount > 0) {
                Card(modifier = Modifier.fillMaxWidth()) {
                    Column(
                        modifier = Modifier.padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        Text(
                            text = "Payment Method",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold
                        )
                        
                        Divider(modifier = Modifier.padding(vertical = 4.dp))
                        
                        PaymentMethod.entries.forEach { method ->
                            PaymentMethodOption(
                                method = method,
                                selected = selectedPaymentMethod == method,
                                onSelect = { selectedPaymentMethod = method }
                            )
                        }
                    }
                }
            }
            
            // Amount Breakdown
            Card(
                modifier = Modifier.fillMaxWidth(),
                colors = CardDefaults.cardColors(
                    containerColor = MaterialTheme.colorScheme.primaryContainer
                )
            ) {
                Column(
                    modifier = Modifier.padding(16.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Text(
                        text = "Payment Summary",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold
                    )
                    
                    Divider(modifier = Modifier.padding(vertical = 4.dp))
                    
                    if (prepaidToUse > 0) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween
                        ) {
                            Text("Prepaid Amount")
                            Text(
                                "- ₹${String.format("%.2f", prepaidToUse)}",
                                fontWeight = FontWeight.Medium,
                                color = MaterialTheme.colorScheme.tertiary
                            )
                        }
                    }
                    
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween
                    ) {
                        Text(
                            text = if (remainingAmount > 0) "Amount to Pay" else "Total Paid",
                            style = MaterialTheme.typography.titleMedium,
                            fontWeight = FontWeight.Bold
                        )
                        Text(
                            text = "₹${String.format("%.2f", if (remainingAmount > 0) remainingAmount else cartTotal)}",
                            style = MaterialTheme.typography.titleLarge,
                            fontWeight = FontWeight.Bold,
                            color = MaterialTheme.colorScheme.primary
                        )
                    }
                    
                    if (selectedPaymentMethod != null && remainingAmount > 0) {
                        Text(
                            text = "via ${getPaymentMethodLabel(selectedPaymentMethod!!)}",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.onPrimaryContainer
                        )
                    }
                }
            }
            
            // Process Payment Button
            Button(
                onClick = {
                    isProcessing = true
                    onPaymentComplete(
                        if (remainingAmount > 0) selectedPaymentMethod else null,
                        usePrepaidBalance,
                        if (usePrepaidBalance) prepaidToUse else null
                    )
                },
                modifier = Modifier.fillMaxWidth(),
                enabled = !isProcessing && (remainingAmount == 0.0 || selectedPaymentMethod != null)
            ) {
                if (isProcessing) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(24.dp),
                        color = MaterialTheme.colorScheme.onPrimary,
                        strokeWidth = 2.dp
                    )
                } else {
                    Icon(Icons.Default.CheckCircle, contentDescription = null)
                }
                Spacer(modifier = Modifier.width(8.dp))
                Text(
                    text = if (isProcessing) "Processing..." else "Complete Payment",
                    style = MaterialTheme.typography.titleMedium
                )
            }
        }
    }
}

@Composable
private fun PaymentMethodOption(
    method: PaymentMethod,
    selected: Boolean,
    onSelect: () -> Unit
) {
    Card(
        modifier = Modifier
            .fillMaxWidth(),
        colors = if (selected) {
            CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer)
        } else {
            CardDefaults.cardColors()
        },
        onClick = onSelect
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(16.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween
        ) {
            Row(
                verticalAlignment = Alignment.CenterVertically
            ) {
                Icon(
                    when (method) {
                        PaymentMethod.CASH -> Icons.Default.Money
                        PaymentMethod.UPI -> Icons.Default.PhoneAndroid
                        PaymentMethod.CARD -> Icons.Default.CreditCard
                        PaymentMethod.CHEQUE -> Icons.Default.Description
                        PaymentMethod.BANK_TRANSFER -> Icons.Default.AccountBalance
                    },
                    contentDescription = null,
                    tint = if (selected) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurface
                )
                Spacer(modifier = Modifier.width(12.dp))
                Text(
                    text = getPaymentMethodLabel(method),
                    style = MaterialTheme.typography.bodyLarge,
                    fontWeight = if (selected) FontWeight.Bold else FontWeight.Normal
                )
            }
            
            RadioButton(
                selected = selected,
                onClick = onSelect
            )
        }
    }
}

private fun getPaymentMethodLabel(method: PaymentMethod): String {
    return when (method) {
        PaymentMethod.CASH -> "Cash"
        PaymentMethod.UPI -> "UPI"
        PaymentMethod.CARD -> "Card"
        PaymentMethod.CHEQUE -> "Cheque"
        PaymentMethod.BANK_TRANSFER -> "Bank Transfer"
    }
}
