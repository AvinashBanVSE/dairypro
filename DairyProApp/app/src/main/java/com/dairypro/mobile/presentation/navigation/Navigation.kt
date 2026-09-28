package com.dairypro.mobile.presentation.navigation

import androidx.compose.runtime.*
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.dairypro.mobile.presentation.auth.LoginScreen
import com.dairypro.mobile.presentation.auth.LoginViewModel
import com.dairypro.mobile.presentation.delivery.DeliveryDetailScreen
import com.dairypro.mobile.presentation.delivery.DeliveryListScreen
import com.dairypro.mobile.presentation.delivery.DeliveryViewModel
import com.dairypro.mobile.presentation.pos.CheckoutScreen
import com.dairypro.mobile.presentation.pos.CustomerSearchScreen
import com.dairypro.mobile.presentation.pos.POSMainScreen
import com.dairypro.mobile.presentation.pos.POSViewModel
import com.dairypro.mobile.presentation.pos.ProductSearchScreen
import com.dairypro.mobile.presentation.pos.ReceiptScreen
import com.dairypro.mobile.utils.LocationManager

sealed class Screen(val route: String) {
    object Login : Screen("login")
    object DeliveryList : Screen("delivery_list")
    object DeliveryDetail : Screen("delivery_detail/{deliveryId}") {
        fun createRoute(deliveryId: String) = "delivery_detail/$deliveryId"
    }
    object POSMain : Screen("pos_main")
    object ProductSearch : Screen("product_search")
    object CustomerSearch : Screen("customer_search")
    object Checkout : Screen("checkout")
    object Receipt : Screen("receipt/{saleId}") {
        fun createRoute(saleId: String) = "receipt/$saleId"
    }
}

@Composable
fun Navigation(
    navController: NavHostController = rememberNavController()
) {
    val loginViewModel: LoginViewModel = hiltViewModel()
    val isLoggedIn by loginViewModel.isLoggedIn.collectAsState(initial = false)
    val userRole by loginViewModel.userRole.collectAsState()
    
    NavHost(
        navController = navController,
        startDestination = if (isLoggedIn) {
            when (userRole) {
                "delivery_staff" -> Screen.DeliveryList.route
                "counter_staff" -> Screen.POSMain.route
                else -> Screen.Login.route
            }
        } else {
            Screen.Login.route
        }
    ) {
        composable(Screen.Login.route) {
            LoginScreen(
                viewModel = loginViewModel,
                onLoginSuccess = { role ->
                    when (role) {
                        "delivery_staff" -> navController.navigate(Screen.DeliveryList.route) {
                            popUpTo(Screen.Login.route) { inclusive = true }
                        }
                        "counter_staff" -> navController.navigate(Screen.POSMain.route) {
                            popUpTo(Screen.Login.route) { inclusive = true }
                        }
                    }
                }
            )
        }
        
        composable(Screen.DeliveryList.route) {
            val deliveryViewModel: DeliveryViewModel = hiltViewModel()
            DeliveryListScreen(
                viewModel = deliveryViewModel,
                onLogout = {
                    navController.navigate(Screen.Login.route) {
                        popUpTo(0) { inclusive = true }
                    }
                },
                onDeliveryClick = { delivery ->
                    navController.navigate(Screen.DeliveryDetail.createRoute(delivery.id))
                }
            )
        }
        
        composable(
            route = Screen.DeliveryDetail.route,
            arguments = listOf(navArgument("deliveryId") { type = NavType.StringType })
        ) { backStackEntry ->
            val deliveryId = backStackEntry.arguments?.getString("deliveryId") ?: return@composable
            val deliveryViewModel: DeliveryViewModel = hiltViewModel()
            val locationManager: LocationManager = hiltViewModel()
            
            // Get delivery from viewModel
            val deliveries by deliveryViewModel.deliveries.collectAsState()
            val delivery = (deliveries as? com.dairypro.mobile.utils.Resource.Success)?.data?.find { it.id == deliveryId }
            
            if (delivery != null) {
                DeliveryDetailScreen(
                    delivery = delivery,
                    onBack = { navController.popBackStack() },
                    onStatusUpdate = { status, quantity, lat, lon, note ->
                        deliveryViewModel.updateDeliveryStatus(deliveryId, status, quantity, lat, lon, note)
                        navController.popBackStack()
                    },
                    locationManager = locationManager
                )
            }
        }
        
        composable(Screen.POSMain.route) {
            val posViewModel: POSViewModel = hiltViewModel()
            
            POSMainScreen(
                viewModel = posViewModel,
                onLogout = {
                    navController.navigate(Screen.Login.route) {
                        popUpTo(0) { inclusive = true }
                    }
                },
                onNavigateToProductSearch = {
                    navController.navigate(Screen.ProductSearch.route)
                },
                onNavigateToCustomerSearch = {
                    navController.navigate(Screen.CustomerSearch.route)
                },
                onNavigateToCheckout = {
                    navController.navigate(Screen.Checkout.route)
                }
            )
        }
        
        composable(Screen.ProductSearch.route) {
            val posViewModel: POSViewModel = hiltViewModel()
            ProductSearchScreen(
                viewModel = posViewModel,
                onBack = { navController.popBackStack() },
                onProductSelect = { product ->
                    posViewModel.addToCart(product)
                }
            )
        }
        
        composable(Screen.CustomerSearch.route) {
            val posViewModel: POSViewModel = hiltViewModel()
            CustomerSearchScreen(
                onBack = { navController.popBackStack() },
                onCustomerSelect = { customer ->
                    posViewModel.setCustomer(customer)
                },
                onCreateCustomer = {
                    // Navigate to create customer form if needed
                }
            )
        }
        
        composable(Screen.Checkout.route) {
            val posViewModel: POSViewModel = hiltViewModel()
            val cart by posViewModel.cart.collectAsState()
            val customer by posViewModel.customer.collectAsState()
            val cartTotal by posViewModel.cartTotal.collectAsState()
            val saleResult by posViewModel.saleResult.collectAsState()
            
            // Handle sale success
            LaunchedEffect(saleResult) {
                if (saleResult is Resource.Success) {
                    val saleResponse = (saleResult as Resource.Success).data
                    if (saleResponse != null) {
                        posViewModel.clearCart()
                        posViewModel.resetSaleResult()
                        navController.navigate(Screen.Receipt.createRoute(saleResponse.saleId)) {
                            popUpTo(Screen.POSMain.route) { inclusive = false }
                        }
                    }
                }
            }
            
            CheckoutScreen(
                cartItems = cart,
                customer = customer,
                cartTotal = cartTotal,
                onBack = { navController.popBackStack() },
                onPaymentComplete = { paymentMethod, usePrepaid, prepaidAmount ->
                    posViewModel.createSale(paymentMethod, usePrepaid, prepaidAmount)
                }
            )
        }
        
        composable(
            route = Screen.Receipt.route,
            arguments = listOf(navArgument("saleId") { type = NavType.StringType })
        ) { backStackEntry ->
            val saleId = backStackEntry.arguments?.getString("saleId") ?: return@composable
            val posViewModel: POSViewModel = hiltViewModel()
            
            // TODO: Fetch receipt from repository
            // For now, create a dummy receipt
            val dummyReceipt = com.dairypro.mobile.data.model.Receipt(
                saleId = saleId,
                saleDate = java.time.LocalDateTime.now().toString(),
                branchName = "Main Branch",
                customerName = "Walk-in Customer",
                customerPhone = null,
                items = emptyList(),
                totalAmount = 0.0,
                paymentMethod = "CASH",
                paymentStatus = "PAID"
            )
            
            ReceiptScreen(
                receipt = dummyReceipt,
                onBack = { navController.popBackStack() },
                onNewSale = {
                    navController.navigate(Screen.POSMain.route) {
                        popUpTo(Screen.POSMain.route) { inclusive = true }
                    }
                }
            )
        }
    }
}