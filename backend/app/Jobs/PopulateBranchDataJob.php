<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\ProductVariant;
use App\Models\Subcategory;
use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * PopulateBranchDataJob
 *
 * Worker job to populate a specific branch with:
 * - Taxonomy (Brand, Category, Subcategory)
 * - Products (2 unique products per branch)
 * - Inventory (50 units per product)
 * - Customers (2 unique customers per branch)
 * - Subscriptions (2 subscriptions per branch)
 *
 * This job runs asynchronously to efficiently populate multiple branches in parallel.
 */
class PopulateBranchDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 3;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 300; // 5 minutes

    protected string $branchId;

    protected array $data;

    /**
     * Create a new job instance.
     */
    public function __construct(string $branchId, array $data)
    {
        $this->branchId = $branchId;
        $this->data = $data;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $branch = Branch::with('business')->findOrFail($this->branchId);

        Log::info("Starting data population for branch: {$branch->name} ({$branch->code})");

        try {
            // 1. Create Taxonomy
            $taxonomy = $this->createTaxonomy($branch);
            Log::info("✓ Created taxonomy for {$branch->code}");

            // 2. Create Products
            $products = $this->createProducts($branch, $taxonomy);
            Log::info("✓ Created {$products->count()} products for {$branch->code}");

            // 3. Add Inventory
            $this->addInventory($branch, $products);
            Log::info("✓ Added inventory for {$branch->code}");

            // 4. Create Customers
            $customers = $this->createCustomers($branch);
            Log::info("✓ Created {$customers->count()} customers for {$branch->code}");

            // 5. Create Subscriptions
            $subscriptions = $this->createSubscriptions($branch, $customers, $products);
            Log::info("✓ Created {$subscriptions->count()} subscriptions for {$branch->code}");

            Log::info("✅ Successfully populated branch: {$branch->name}");

        } catch (\Exception $e) {
            Log::error("Failed to populate branch {$branch->code}: ".$e->getMessage());
            throw $e;
        }
    }

    /**
     * Create taxonomy (Brand, Category, Subcategory) for the branch
     */
    protected function createTaxonomy(Branch $branch): array
    {
        $business = $branch->business;

        // Create Brand
        $brand = Brand::create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'name' => $this->data['brand'],
            'description' => "Premium {$this->data['brand']} products",
            'is_active' => true,
        ]);

        // Create Category
        $category = Category::create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'name' => $this->data['category'],
            'description' => "High quality {$this->data['category']}",
            'is_active' => true,
        ]);

        // Link Brand to Category (many-to-many) with proper branch context
        \App\Models\BrandCategory::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'branch_id' => $branch->id,
            'business_id' => $business->id,
        ]);

        // Create Subcategory
        $subcategory = Subcategory::create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'category_id' => $category->id,
            'name' => $this->data['subcategory'],
            'description' => "Fresh {$this->data['subcategory']}",
            'is_active' => true,
        ]);

        return [
            'brand' => $brand,
            'category' => $category,
            'subcategory' => $subcategory,
        ];
    }

    /**
     * Create products for the branch
     */
    protected function createProducts(Branch $branch, array $taxonomy): \Illuminate\Support\Collection
    {
        $business = $branch->business;
        $products = collect();

        foreach ($this->data['products'] as $productData) {
            // Generate SKU
            $sku = strtoupper(
                str_replace(' ', '-', $taxonomy['category']->name).'-'.
                str_replace(' ', '-', $taxonomy['subcategory']->name).'-'.
                str_replace(' ', '-', $productData['name'])
            );

            $product = ProductVariant::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'subcategory_id' => $taxonomy['subcategory']->id,
                'name' => $productData['name'],
                'sku' => $sku,
                'content_quantity' => 1.0, // Required field
                'content_unit' => 'liter', // Required field
                'reorder_level' => 10,
                'is_active' => true,
            ]);

            $products->push($product);
        }

        return $products;
    }

    /**
     * Add inventory for products
     */
    protected function addInventory(Branch $branch, \Illuminate\Support\Collection $products): void
    {
        foreach ($products as $product) {
            Inventory::create([
                'business_id' => $branch->business_id,
                'branch_id' => $branch->id,
                'product_variant_id' => $product->id,
                'package_count' => 50, // 50 units
                'loose_unit_count' => 0,
                'batch_number' => 'BATCH-'.date('Ymd').'-'.strtoupper(substr($product->sku, -4)),
                'expiry_date' => now()->addMonths(6),
            ]);
        }
    }

    /**
     * Create customers for the branch
     */
    protected function createCustomers(Branch $branch): \Illuminate\Support\Collection
    {
        $business = $branch->business;
        $customers = collect();

        // Set authenticated user for audit trail (use portal owner)
        $portalOwner = \App\Models\User::where('phone', '7507980750')->first();
        if ($portalOwner) {
            \Illuminate\Support\Facades\Auth::login($portalOwner);
        }

        foreach ($this->data['customers'] as $index => $customerData) {
            $customer = Customer::create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'customer_code' => 'CUST-'.strtoupper(substr($branch->code, 0, 3)).'-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT), // Required field
                'name' => $customerData['name'],
                'phone' => $customerData['phone'],
                'customer_type' => 'retail',
                'address' => "Address for {$customerData['name']}, {$branch->address}",
                'is_active' => true,
                'current_balance' => 0,
            ]);

            $customers->push($customer);
        }

        return $customers;
    }

    /**
     * Create subscriptions for customers
     */
    protected function createSubscriptions(Branch $branch, \Illuminate\Support\Collection $customers, \Illuminate\Support\Collection $products): \Illuminate\Support\Collection
    {
        $subscriptions = collect();
        $deliverySchedules = ['daily', 'alternate_days', 'weekly_once', 'weekly_twice', 'weekly_thrice'];
        $deliverySlots = ['morning', 'evening'];

        // Create one subscription per customer
        foreach ($customers as $index => $customer) {
            $product = $products->get($index % $products->count()); // Cycle through products

            $subscription = Subscription::create([
                'business_id' => $branch->business_id,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'product_variant_id' => $product->id, // Required field
                'package_quantity' => 1, // Required field
                'start_date' => now(),
                'end_date' => now()->addMonths(12),
                'delivery_schedule_type' => $deliverySchedules[$index % count($deliverySchedules)],
                'delivery_slot' => $deliverySlots[$index % count($deliverySlots)],
                'billing_type' => 'postpaid',
                'is_active' => true,
            ]);

            $subscriptions->push($subscription);
        }

        return $subscriptions;
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Failed to populate branch {$this->branchId}: ".$exception->getMessage());
    }
}
