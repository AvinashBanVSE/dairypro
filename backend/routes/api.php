<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\BusinessProfileController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\GoodsReceiptController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\MobileController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\PortalBusinessController;
use App\Http\Controllers\Api\POSController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\RawMaterialProcessingController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RouteController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SupplierMonthlyPaymentController;
use App\Http\Controllers\Api\SupplierMonthlyStatementController;
use App\Http\Controllers\Api\SupplierPaymentController;
use App\Http\Controllers\Api\SystemSettingController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// API root: friendly JSON introspection instead of a bare 404.
Route::get('/', function () {
    return response()->json([
        'success' => true,
        'message' => 'DairyPro API is running',
        'api_base' => '/api/v1',
    ]);
});

// Version 1 API routes
Route::prefix('v1')->group(function () {

    // Portal Owner routes - Specific routes FIRST, then parameterized routes
    Route::middleware(['auth:sanctum', 'user.active', 'portal.owner'])->group(function () {
        // Static routes first
        Route::get('/portal/businesses', [PortalBusinessController::class, 'index']);
        Route::post('/portal/businesses', [PortalBusinessController::class, 'store']);
        Route::get('/portal/businesses/statistics', [PortalBusinessController::class, 'statistics']);

        // System Settings Management (Portal Owners only)
        Route::get('/system-settings', [SystemSettingController::class, 'index']);
        Route::post('/system-settings/bulk-update', [SystemSettingController::class, 'bulkUpdate']);
        Route::post('/system-settings/test-ola-maps', [SystemSettingController::class, 'testOlaMapsConnection']);
        Route::get('/system-settings/{key}', [SystemSettingController::class, 'show']);
        Route::put('/system-settings/{key}', [SystemSettingController::class, 'update']);

        // Parameterized routes last
        Route::get('/portal/businesses/{business}', [PortalBusinessController::class, 'show']);
        Route::put('/portal/businesses/{business}', [PortalBusinessController::class, 'update']);
        Route::delete('/portal/businesses/{business}', [PortalBusinessController::class, 'destroy']);
        Route::post('/portal/businesses/{business}/owners', [PortalBusinessController::class, 'createOwner']);
    });

    // Authentication routes (no auth required)
    // Rate limit: 5 attempts per minute per (phone, IP) pair — the 'login'
    // named limiter is defined in AppServiceProvider and keys by
    // `$request->input('phone').'|'.$request->ip()`, so different accounts
    // have independent buckets and concurrent logins for distinct users
    // do not share a quota. This matters for the E2E suite, which logs in
    // as many different users; a plain `throttle:5,1` (IP-only) would
    // throttle unrelated accounts once they collide on the runner IP.
    Route::middleware('throttle:login')->group(function () {
        Route::post('/auth/login', [AuthController::class, 'login']);
    });

    // Customer Import - Rate limited to prevent abuse (10 per hour per user)
    Route::middleware(['auth:sanctum', 'user.active', 'user.role:business_owner,manager,portal_owner', 'enforce.business', 'enforce.branch', 'throttle:import.customers'])->group(function () {
        Route::post('/customers/import/validate', [\App\Http\Controllers\Api\CustomerImportController::class, 'validateCsv']);
        Route::post('/customers/import', [\App\Http\Controllers\Api\CustomerImportController::class, 'import']);
    });

    // Protected routes with comprehensive business and branch validation.
    // The generic 'api' limiter caps normal traffic at 300 requests/min per
    // authenticated user (60/min for unauthenticated callers, keyed by IP) so
    // dashboard and page-load calls cannot be hammered without bound.
    Route::middleware(['auth:sanctum', 'user.active', 'enforce.business', 'enforce.branch', 'throttle:api'])->group(function () {

        // Authentication
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/profile', [AuthController::class, 'updateProfile']);

        // Business Profile (self-service for business owner; portal owner can pass ?business_id=)
        Route::get('/business-profile', [BusinessProfileController::class, 'show']);
        Route::put('/business-profile', [BusinessProfileController::class, 'update']);
        Route::post('/business-profile/logo', [BusinessProfileController::class, 'uploadLogo']);
        Route::post('/business-profile/signature', [BusinessProfileController::class, 'uploadSignature']);
        Route::delete('/business-profile/logo', [BusinessProfileController::class, 'deleteLogo']);
        Route::delete('/business-profile/signature', [BusinessProfileController::class, 'deleteSignature']);

        // Dashboard Statistics
        Route::get('/dashboard/statistics', [DashboardController::class, 'statistics']);

        // Branch Management
        Route::get('/branches/available', [BranchController::class, 'availableBranches']);
        Route::post('/branches/switch', [BranchController::class, 'switchBranch']);
        Route::apiResource('branches', BranchController::class);
        Route::get('/branches/{branch}/statistics', [BranchController::class, 'statistics']);

        // User Management
        Route::get('/users/statistics', [UserController::class, 'statistics']);
        Route::get('/users/permissions', [UserController::class, 'checkPermissions']);
        Route::get('/users/accessible-resources', [UserController::class, 'accessibleResources']);
        Route::get('/users/available-branches', [UserController::class, 'availableBranches']);
        Route::get('/users/delivery-staff', [UserController::class, 'deliveryStaff']);
        Route::apiResource('users', UserController::class);

        // Permission Management (Dynamic Permissions)
        Route::get('/permissions/resources', [PermissionController::class, 'getAvailableResources']);
        Route::get('/permissions/resources/{resource}', [PermissionController::class, 'getAvailablePermissions']);
        Route::get('/permissions/users/{user}', [PermissionController::class, 'getUserPermissions']);
        Route::post('/permissions/users/{user}/grant', [PermissionController::class, 'grantPermission']);
        Route::post('/permissions/users/{user}/revoke', [PermissionController::class, 'revokePermission']);
        Route::post('/permissions/users/{user}/deny', [PermissionController::class, 'denyPermission']);
        Route::post('/permissions/users/{user}/clear-denial', [PermissionController::class, 'clearDenial']);
        Route::post('/permissions/users/{user}/bulk-grant', [PermissionController::class, 'bulkGrantPermissions']);

        // Deliveries
        // Place specific routes BEFORE the apiResource to avoid conflicts with {delivery}
        Route::get('/deliveries/stats/summary', [DeliveryController::class, 'stats']);
        Route::post('/deliveries/generate', [DeliveryController::class, 'generateForDate'])->middleware('throttle:deliveries.generate', 'can:assign-deliveries');
        Route::get('/deliveries/{delivery}/pdf', [DeliveryController::class, 'pdf']);
        Route::post('/deliveries/{id}/assign', [DeliveryController::class, 'assign'])->middleware('can:assign-deliveries');
        Route::post('/deliveries/{id}/reassign', [DeliveryController::class, 'reassign'])->middleware('can:assign-deliveries');
        Route::post('/deliveries/auto-assign', [DeliveryController::class, 'autoAssign'])->middleware('can:assign-deliveries');
        Route::apiResource('deliveries', DeliveryController::class)->only(['index', 'store', 'show', 'update']);

        // Customers - Custom routes BEFORE apiResource to avoid conflicts
        Route::post('/customers/check-phone', [CustomerController::class, 'checkPhone']);
        Route::get('/customers/search/query', [CustomerController::class, 'search']);
        Route::get('/customers/outstanding/balances', [CustomerController::class, 'outstanding']);
        Route::post('/customers/{id}/restore', [CustomerController::class, 'restore'])->middleware('user.role:business_owner');
        Route::get('/customers/{id}/ledger', [CustomerController::class, 'ledger']);
        Route::get('/customers/{id}/history', [CustomerController::class, 'history']);
        Route::post('/customers/{customer}/adjustments', [CustomerController::class, 'adjustment']);
        Route::get('/customers/{customer}/statement-pdf', [CustomerController::class, 'statementPdf']);
        Route::apiResource('customers', CustomerController::class);

        // Customer Import template download (no rate limit on template)
        Route::get('/customers/import/template', [\App\Http\Controllers\Api\CustomerImportController::class, 'downloadTemplate']);

        // Subscriptions
        Route::get('/subscriptions/all', [SubscriptionController::class, 'all']);
        Route::get('/subscriptions/analytics', [SubscriptionController::class, 'analytics']);
        Route::get('/subscriptions/expired', [SubscriptionController::class, 'expired']);
        Route::apiResource('subscriptions', SubscriptionController::class);
        Route::put('/subscriptions/{subscription}/pause', [SubscriptionController::class, 'pause']);
        Route::put('/subscriptions/{subscription}/resume', [SubscriptionController::class, 'resume']);
        Route::get('/subscriptions/{subscription}/logs', [SubscriptionController::class, 'logs']);

        // Products & Pricing
        Route::apiResource('products', ProductController::class);
        Route::post('/products/{product}/prices', [ProductController::class, 'setPrice']);
        Route::get('/products/{product}/price-history', [ProductController::class, 'priceHistory']);
        Route::get('/products/{product}/history', [ProductController::class, 'history']);
        Route::get('/products-permissions/can-view-history', [ProductController::class, 'canViewHistory']);
        Route::get('/brands', [ProductController::class, 'brands']);
        Route::post('/brands', [ProductController::class, 'storeBrand']);
        Route::put('/brands/{brand}', [ProductController::class, 'updateBrand']);
        Route::delete('/brands/{brand}', [ProductController::class, 'destroyBrand']);
        Route::get('/categories', [ProductController::class, 'categories']);
        Route::post('/categories', [ProductController::class, 'storeCategory']);
        Route::put('/categories/{category}', [ProductController::class, 'updateCategory']);
        Route::delete('/categories/{category}', [ProductController::class, 'destroyCategory']);
        Route::get('/subcategories', [ProductController::class, 'subcategories']);
        Route::post('/subcategories', [ProductController::class, 'storeSubcategory']);
        Route::put('/subcategories/{subcategory}', [ProductController::class, 'updateSubcategory']);
        Route::delete('/subcategories/{subcategory}', [ProductController::class, 'destroySubcategory']);

        // Brand-Category Association Management (NEW)
        Route::get('/categories/{category}/brands', [ProductController::class, 'getBrandsByCategory']);
        Route::post('/brand-categories', [ProductController::class, 'associateBrandCategory']);
        Route::delete('/brand-categories', [ProductController::class, 'dissociateBrandCategory']);

        // Taxonomy Portal Summary
        Route::get('/taxonomy/summary', [ProductController::class, 'getTaxonomySummary']);

        // POS / Counter Sales (restricted)
        // NOTE: explicit routes only (apiResource would shadow daily-summary,
        // search/sales, analytics/report with its /pos/{id} show route, and
        // would 500 on update/destroy because POSController does not define
        // those methods — see POSControllerTest).
        // check-customer is POST by contract: the Android client declares it
        // @POST and sends the phone number in the JSON body, which the
        // controller validates. GET would return 405 Method Not Allowed for
        // both clients and tests (verified by 3 failing tests).
        Route::middleware('can:process-counter-sales')->group(function () {
            Route::get('/pos', [POSController::class, 'index']);
            Route::post('/pos', [POSController::class, 'store'])->middleware('enforce.body.branch');
            Route::post('/pos/check-customer', [POSController::class, 'checkCustomer']);
            Route::get('/pos/daily-summary', [POSController::class, 'dailySummary']);
            Route::get('/pos/search/sales', [POSController::class, 'search']);
            Route::get('/pos/analytics/report', [POSController::class, 'analytics']);
            Route::get('/pos/{id}/receipt', [POSController::class, 'receipt']);
            Route::get('/pos/{id}', [POSController::class, 'show']);
        });

        // Inventory
        Route::get('/inventory', [InventoryController::class, 'index']);
        Route::post('/inventory/add-stock', [InventoryController::class, 'addStock'])->middleware('enforce.body.branch');
        Route::post('/inventory/adjust-stock', [InventoryController::class, 'adjustStock'])->middleware('enforce.body.branch');
        Route::get('/inventory/movements', [InventoryController::class, 'movements']);
        Route::get('/inventory/alerts', [InventoryController::class, 'alerts']);
        Route::get('/inventory/dashboard', [InventoryController::class, 'dashboard']);
        Route::get('/inventory/report', [InventoryController::class, 'report']);

        // Payments
        Route::get('/payments', [PaymentController::class, 'index']);
        Route::post('/payments', [PaymentController::class, 'store'])->middleware('enforce.body.branch');
        Route::get('/payments/outstanding-invoices/{customer}', [PaymentController::class, 'outstandingInvoices']);
        Route::get('/payments/customers/outstanding', [PaymentController::class, 'customersWithOutstanding']);
        Route::get('/payments/summary', [PaymentController::class, 'summary']);

        // Invoices
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show']);
        // Invoice generation rate limited (20 per hour)
        Route::post('/invoices/generate-monthly', [InvoiceController::class, 'generateMonthly'])->middleware('throttle:invoices.generate');
        Route::post('/invoices/{invoice}/issue', [InvoiceController::class, 'issue']);
        Route::post('/invoices/{invoice}/payment', [InvoiceController::class, 'recordPayment']);
        Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf']);
        Route::get('/customers/{customer}/invoices', [InvoiceController::class, 'customerInvoices']);

        // Reports (view-reports gate)
        Route::middleware('can:view-reports')->group(function () {
            // Dashboard & Analytics
            Route::get('/reports/stats', [ReportController::class, 'stats']);
            Route::get('/reports/sales-trend', [ReportController::class, 'salesTrend']);
            Route::get('/reports/delivery-status', [ReportController::class, 'deliveryStatus']);
            Route::get('/reports/top-products', [ReportController::class, 'topProducts']);

            // Detailed Reports
            Route::get('/reports/deliveries', [ReportController::class, 'deliveries']);
            Route::get('/reports/sales', [ReportController::class, 'sales']);
            Route::get('/reports/stock-movements', [ReportController::class, 'stockMovements']);
            Route::get('/reports/customer-aging', [ReportController::class, 'customerAging']);
            Route::get('/reports/stock-levels', [ReportController::class, 'stockLevels']);
            Route::get('/reports/invoices', [ReportController::class, 'invoices']);
            Route::post('/reports/export', [ReportController::class, 'export']);
        });

        // Mobile API (for delivery staff)
        Route::prefix('mobile')->middleware('user.role:delivery_staff,manager,business_owner')->group(function () {
            Route::get('/deliveries/assigned', [MobileController::class, 'assignedDeliveries']);
            Route::put('/deliveries/{id}/update-status', [MobileController::class, 'updateDeliveryStatus']);
            Route::post('/deliveries/sync-batch', [MobileController::class, 'syncBatch']);
            Route::get('/statistics', [MobileController::class, 'statistics']);

            // Route & Map Services (Ola Maps integration)
            Route::prefix('routes')->group(function () {
                Route::post('/optimize', [RouteController::class, 'optimizeRoute']);
                Route::get('/delivery/{id}', [RouteController::class, 'getDeliveryRoute']);
            });

            // Geocoding
            Route::get('/geocode/reverse', [RouteController::class, 'reverseGeocode']);
        });

        // Purchase Management
        // Statistics routes MUST come before apiResource to avoid route conflicts
        Route::get('/suppliers/statistics', [SupplierController::class, 'statistics']);
        Route::get('/suppliers/outstanding', [SupplierController::class, 'outstanding']);
        Route::get('/suppliers/search', [SupplierController::class, 'search']);
        Route::get('/suppliers/{supplier}/ledger', [SupplierController::class, 'ledger']);
        Route::get('/suppliers/{supplier}/purchase-history', [SupplierController::class, 'purchaseHistory']);
        Route::get('/suppliers/{supplier}/performance', [SupplierController::class, 'performance']);
        Route::apiResource('suppliers', SupplierController::class);

        // Supplier Monthly Billing
        Route::prefix('supplier-monthly')->group(function () {
            // Monthly Statements
            Route::get('/statements', [SupplierMonthlyStatementController::class, 'index']);
            // Statement generation rate limited (15 per hour)
            Route::post('/statements/generate', [SupplierMonthlyStatementController::class, 'generate'])->middleware('throttle:statements.generate');
            Route::post('/statements/generate-all', [SupplierMonthlyStatementController::class, 'generateAll'])->middleware('throttle:statements.generate-all');
            Route::get('/statements/{statement}', [SupplierMonthlyStatementController::class, 'show']);
            Route::get('/statements/{statement}/details', [SupplierMonthlyStatementController::class, 'details']);
            Route::put('/statements/{statement}/status', [SupplierMonthlyStatementController::class, 'updateStatus']);
            Route::get('/statements/supplier/{supplierId}', [SupplierMonthlyStatementController::class, 'supplierStatements']);
            Route::get('/statements/branch/all', [SupplierMonthlyStatementController::class, 'branchStatements']);

            // Monthly Payments
            Route::get('/payments', [SupplierMonthlyPaymentController::class, 'index']);
            Route::post('/payments', [SupplierMonthlyPaymentController::class, 'store']);
            Route::get('/payments/{payment}', [SupplierMonthlyPaymentController::class, 'show']);
            Route::get('/payments/statement/{statementId}', [SupplierMonthlyPaymentController::class, 'statementPayments']);
            Route::get('/payments/supplier/{supplierId}', [SupplierMonthlyPaymentController::class, 'supplierPayments']);
        });

        Route::get('/purchase-orders/statistics', [PurchaseOrderController::class, 'statistics']);
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->middleware('enforce.body.branch');
        Route::apiResource('purchase-orders', PurchaseOrderController::class)->except(['store']);
        Route::post('/purchase-orders/{purchaseOrder}/send', [PurchaseOrderController::class, 'send']);
        Route::post('/purchase-orders/{purchaseOrder}/confirm', [PurchaseOrderController::class, 'confirm']);
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel']);
        Route::get('/purchase-orders/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'pdf']);

        Route::get('/goods-receipts/statistics', [GoodsReceiptController::class, 'statistics']);
        Route::get('/goods-receipts/pending-purchase-orders', [GoodsReceiptController::class, 'pendingPurchaseOrders']);
        Route::post('/goods-receipts', [GoodsReceiptController::class, 'store'])->middleware('enforce.body.branch');
        Route::post('/goods-receipts/create-and-process', [GoodsReceiptController::class, 'storeAndProcess'])->middleware('enforce.body.branch');
        Route::apiResource('goods-receipts', GoodsReceiptController::class)->except(['store']);
        Route::post('/goods-receipts/{goodsReceipt}/process', [GoodsReceiptController::class, 'process']);
        Route::post('/goods-receipts/{goodsReceipt}/cancel', [GoodsReceiptController::class, 'cancel']);
        Route::post('/goods-receipts/{goodsReceipt}/reverse', [GoodsReceiptController::class, 'reverse']);
        Route::get('/goods-receipts/{goodsReceipt}/matching', [GoodsReceiptController::class, 'matching']);

        // Raw Material Processing - custom routes BEFORE apiResource to avoid route conflicts
        Route::get('/raw-material-processings/statistics', [RawMaterialProcessingController::class, 'statistics']);
        Route::get('/raw-material-processings/conversion-efficiency', [RawMaterialProcessingController::class, 'conversionEfficiency']);
        Route::get('/raw-material-processings/optimal-rates', [RawMaterialProcessingController::class, 'optimalRates']);
        Route::apiResource('raw-material-processings', RawMaterialProcessingController::class);

        Route::middleware('user.role:business_owner,manager,accountant')->group(function () {
            // Statistics route BEFORE apiResource to avoid route conflicts
            Route::get('/supplier-payments/statistics', [SupplierPaymentController::class, 'statistics']);
            Route::apiResource('supplier-payments', SupplierPaymentController::class);
        });

        // Test route
        Route::get('/user', function (Request $request) {
            return $request->user();
        });

    });
});
