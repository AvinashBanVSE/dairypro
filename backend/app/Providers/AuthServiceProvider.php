<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CounterSale;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\GoodsReceipt;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\RawMaterialProcessing;
use App\Models\Subcategory;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\SupplierMonthlyPayment;
use App\Models\SupplierMonthlyStatement;
use App\Models\User;
use App\Policies\BranchPolicy;
use App\Policies\CounterSalePolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DeliveryPolicy;
use App\Policies\GoodsReceiptPolicy;
use App\Policies\InventoryPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\PaymentPolicy;
use App\Policies\ProductVariantPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\RawMaterialProcessingPolicy;
use App\Policies\SubscriptionPolicy;
use App\Policies\SupplierMonthlyPaymentPolicy;
use App\Policies\SupplierMonthlyStatementPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\TaxonomyPolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        User::class => UserPolicy::class,
        Customer::class => CustomerPolicy::class,
        Delivery::class => DeliveryPolicy::class,
        Inventory::class => InventoryPolicy::class,
        Branch::class => BranchPolicy::class,
        Supplier::class => SupplierPolicy::class,
        ProductVariant::class => ProductVariantPolicy::class,
        Subscription::class => SubscriptionPolicy::class,
        CounterSale::class => CounterSalePolicy::class,
        Invoice::class => InvoicePolicy::class,
        Payment::class => PaymentPolicy::class,
        SupplierMonthlyStatement::class => SupplierMonthlyStatementPolicy::class,
        SupplierMonthlyPayment::class => SupplierMonthlyPaymentPolicy::class,
        PurchaseOrder::class => PurchaseOrderPolicy::class,
        GoodsReceipt::class => GoodsReceiptPolicy::class,
        RawMaterialProcessing::class => RawMaterialProcessingPolicy::class,
        // TaxonomyPolicy spans Brand/Category/Subcategory; each model must be
        // registered explicitly so $this->authorize('createBrand', Brand::class)
        // style calls resolve to the policy.
        Brand::class => TaxonomyPolicy::class,
        Category::class => TaxonomyPolicy::class,
        Subcategory::class => TaxonomyPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // Define custom gates for specific permissions
        Gate::define('manage-branches', function (User $user) {
            return $user->hasAnyRole(['business_owner', 'portal_owner']);
        });

        Gate::define('view-reports', function (User $user) {
            return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'portal_owner']);
        });

        Gate::define('process-counter-sales', function (User $user) {
            return $user->hasAnyRole(['business_owner', 'manager', 'counter_staff', 'portal_owner']);
        });

        Gate::define('manage-subscriptions', function (User $user) {
            return $user->hasAnyRole(['business_owner', 'manager', 'portal_owner']);
        });

        Gate::define('view-financial-data', function (User $user) {
            return $user->hasAnyRole(['business_owner', 'accountant', 'portal_owner']);
        });

        Gate::define('assign-deliveries', function (User $user) {
            return $user->hasAnyRole(['business_owner', 'manager', 'portal_owner']);
        });
    }
}
