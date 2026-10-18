<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Permission Catalog - SINGLE SOURCE OF TRUTH
|--------------------------------------------------------------------------
| Consumed by:
|   - App\Models\User::canAccessResource() / getAccessibleResources()
|   - App\Http\Controllers\Api\PermissionController (getAvailablePermissions / getAvailableResources)
|   - App\Policies\Traits\ChecksDynamicPermissions::getAvailablePermissions()
|
| 'roles'   => default roles allowed for the resource (enforcement fallback)
| 'actions' => action => human-readable label (permission-management UI catalogs)
*/

return [
    'resources' => [
        'customer' => ['label' => 'Customers', 'roles' => ['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff'],
            'actions' => ['viewAny' => 'View All Customers', 'view' => 'View Customer Details', 'create' => 'Create Customer', 'update' => 'Update Customer', 'delete' => 'Delete Customer', 'viewLedger' => 'View Customer Ledger', 'recordPayment' => 'Record Payment']],
        'delivery' => ['label' => 'Deliveries', 'roles' => ['portal_owner', 'business_owner', 'manager', 'delivery_staff'],
            'actions' => ['viewAny' => 'View All Deliveries', 'view' => 'View Delivery Details', 'create' => 'Create Delivery', 'update' => 'Update Delivery', 'delete' => 'Delete Delivery', 'assign' => 'Assign', 'updateStatus' => 'Update Status']],
        'product' => ['label' => 'Products', 'roles' => ['portal_owner', 'business_owner', 'manager', 'delivery_staff', 'counter_staff'],
            'actions' => ['viewAny' => 'View All Products', 'view' => 'View Product Details', 'create' => 'Create Product', 'update' => 'Update Product', 'delete' => 'Delete Product', 'setPrice' => 'Set Price', 'viewPriceHistory' => 'View Price History', 'toggleActive' => 'Activate/Deactivate', 'viewHistory' => 'View History']],
        'inventory' => ['label' => 'Inventory', 'roles' => ['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff'],
            'actions' => ['viewAny' => 'View All Inventory', 'view' => 'View Inventory Details', 'create' => 'Create Inventory', 'update' => 'Update Inventory', 'delete' => 'Delete Inventory', 'addStock' => 'Add Stock', 'adjustStock' => 'Adjust Stock', 'viewMovements' => 'View Movements', 'viewAlerts' => 'View Alerts']],
        'subscription' => ['label' => 'Subscriptions', 'roles' => ['portal_owner', 'business_owner', 'manager', 'counter_staff', 'delivery_staff'],
            'actions' => ['viewAny' => 'View All Subscriptions', 'view' => 'View Subscription Details', 'create' => 'Create Subscription', 'update' => 'Update Subscription', 'delete' => 'Delete Subscription', 'pause' => 'Pause', 'resume' => 'Resume', 'manageAlternateDeliveries' => 'Manage Alternate Deliveries', 'viewHistory' => 'View History']],
        'counter_sale' => ['label' => 'POS/Counter Sales', 'roles' => ['portal_owner', 'business_owner', 'manager', 'counter_staff'],
            'actions' => ['viewAny' => 'View All Counter Sales', 'view' => 'View Counter Sale Details', 'create' => 'Create Counter Sale', 'update' => 'Update Counter Sale', 'delete' => 'Delete Counter Sale', 'void' => 'Void/Cancel', 'viewDailySummary' => 'View Daily Summary', 'viewStaffPerformance' => 'View Staff Performance', 'processPayment' => 'Process Payment']],
        'invoice' => ['label' => 'Invoices', 'roles' => ['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff'],
            'actions' => ['viewAny' => 'View All Invoices', 'view' => 'View Invoice Details', 'create' => 'Create Invoice', 'update' => 'Update Invoice', 'delete' => 'Delete Invoice', 'send' => 'Send', 'download' => 'Download', 'markAsPaid' => 'Mark as Paid', 'viewFinancialData' => 'View Financial Data']],
        'payment' => ['label' => 'Payments', 'roles' => ['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff'],
            'actions' => ['viewAny' => 'View All Payments', 'view' => 'View Payment Details', 'create' => 'Create Payment', 'update' => 'Update Payment', 'delete' => 'Delete Payment', 'refund' => 'Process Refund', 'viewSensitiveData' => 'View Sensitive Data', 'downloadReceipt' => 'Download Receipt', 'verify' => 'Verify', 'reconcile' => 'Reconcile']],
        'report' => ['label' => 'Reports', 'roles' => ['portal_owner', 'business_owner', 'manager', 'accountant'],
            'actions' => ['viewAny' => 'View All Reports', 'view' => 'View Report Details']],
        'user' => ['label' => 'Users', 'roles' => ['portal_owner', 'business_owner', 'manager'],
            'actions' => ['viewAny' => 'View All Users', 'view' => 'View User Details', 'create' => 'Create User', 'update' => 'Update User', 'delete' => 'Delete User', 'assignRoles' => 'Assign Roles', 'createInBranch' => 'Create in Branch']],
        'branch' => ['label' => 'Branches', 'roles' => ['portal_owner', 'business_owner'],
            'actions' => ['viewAny' => 'View All Branches', 'view' => 'View Branch Details', 'create' => 'Create Branch', 'update' => 'Update Branch', 'delete' => 'Delete Branch']],
        'supplier' => ['label' => 'Suppliers', 'roles' => ['portal_owner', 'business_owner', 'manager', 'accountant'],
            'actions' => ['viewAny' => 'View All Suppliers', 'view' => 'View Supplier Details', 'create' => 'Create Supplier', 'update' => 'Update Supplier', 'delete' => 'Delete Supplier', 'viewLedger' => 'View Ledger', 'recordPayment' => 'Record Payment']],
        'purchase_order' => ['label' => 'Purchase Orders', 'roles' => ['portal_owner', 'business_owner', 'manager', 'accountant'],
            'actions' => ['viewAny' => 'View All Purchase Orders', 'view' => 'View Purchase Order Details', 'create' => 'Create Purchase Order', 'update' => 'Update Purchase Order', 'delete' => 'Delete Purchase Order', 'send' => 'Send', 'confirm' => 'Confirm', 'cancel' => 'Cancel']],
        'goods_receipt' => ['label' => 'Goods Receipts', 'roles' => ['portal_owner', 'business_owner', 'manager', 'accountant'],
            'actions' => ['viewAny' => 'View All Goods Receipts', 'view' => 'View Goods Receipt Details', 'create' => 'Create Goods Receipt', 'update' => 'Update Goods Receipt', 'delete' => 'Delete Goods Receipt', 'process' => 'Process', 'reverse' => 'Reverse']],
        'taxonomy' => ['label' => 'Taxonomy', 'roles' => ['portal_owner', 'business_owner', 'manager'],
            'actions' => ['viewAny' => 'View All Taxonomy', 'view' => 'View Taxonomy Details', 'create' => 'Create Taxonomy', 'update' => 'Update Taxonomy', 'delete' => 'Delete Taxonomy']],
        'business_profile' => ['label' => 'Business Profile', 'roles' => ['portal_owner', 'business_owner'],
            'actions' => ['viewAny' => 'View Business Profile', 'view' => 'View Business Profile Details', 'update' => 'Update Business Profile']],
    ],
];
