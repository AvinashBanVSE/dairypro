<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Helpers\DateHelper;
use App\Helpers\PortalContextResolver;
use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductVariantResource;
use App\Http\Resources\SubcategoryResource;
use App\Http\Traits\ApiResponse;
use App\Models\Brand;
use App\Models\BrandCategory;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Models\Subcategory;
use App\Services\Billing\PriceCalculatorService;
use App\Traits\ValidateBranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * ProductController - Product variant and pricing management
 *
 * Manages the complete product catalog including variants, pricing strategies,
 * taxonomy (brand/category/subcategory), and comprehensive price history tracking.
 * CRITICAL for dairy operations - handles product availability, pricing, and SKU management.
 *
 * Product Structure:
 * - Taxonomy Hierarchy: Brand → Category → Subcategory → Product Variant
 * - Product Variants: Specific SKUs with packaging type, content quantity/unit
 * - Multi-Brand Categories: Categories can belong to multiple brands (M:N relationship)
 * - Pricing: Dual pricing (retail/wholesale) with effective date management
 * - History Tracking: Complete audit trail of product changes (portal/business owners only)
 *
 * Pricing System:
 * - Retail Price: Standard customer pricing (used in subscriptions/deliveries)
 * - Wholesale Price: Bulk/wholesale customer pricing
 * - Effective Dating: Future price changes with effective_from dates
 * - Price History: Immutable audit trail of all price changes
 * - Price Calculator Service: Handles price lookups and historical queries
 *
 * SKU Generation:
 * - Auto-generated from: Category + Subcategory + Content Quantity + Unit
 * - Format: CATEGORY-SUBCATEGORY-QTYunit (e.g., DAIRY-MILK-1L)
 * - Uniqueness: Enforced with sequential suffixes (-001, -002, etc.)
 * - Manual Override: Optional manual SKU entry with uniqueness validation
 *
 * Authorization Principles:
 * Tier 1 - Global Access:
 *   Portal Owner: Can manage all products across all businesses/branches
 *   Business Owner: Can manage products across their business branches
 *
 * Tier 2 - Branch Management:
 *   Manager: Can create/update/delete products in their branch
 *   Can view product history: NO (unless portal/business owner)
 *
 * Tier 3 - View Only:
 *   Accountant: View products for pricing/invoicing purposes
 *   Delivery Staff: View products for delivery assignments
 *   Counter Staff: View products for POS sales
 *
 * Multi-Tenancy:
 * - Business Isolation: business_id prevents cross-business access
 * - Branch Isolation: branch_id scopes products to specific branch
 * - Product Creation: Automatically inherits user's business_id and branch_id
 * - Portal Owner Context: Can switch between businesses/branches for management
 *
 * Taxonomy Management:
 * - Brands: Top-level product brands (e.g., Amul, Mother Dairy)
 * - Categories: Product categories within brands (e.g., Milk, Yogurt, Paneer)
 * - M:N Brand-Category: Categories can span multiple brands
 * - Subcategories: Specific product types (e.g., Full Cream, Toned, Skimmed)
 * - Product Variants: Individual SKUs with specific packaging/quantity
 *
 * Business Rules:
 * - Cannot delete products with active subscriptions
 * - Cannot delete products with pending deliveries
 * - Cannot delete taxonomy nodes with children (cascade prevention)
 * - Price changes require manager approval (no backdating allowed)
 * - Product deactivation retains history for reporting
 *
 * Integration Points:
 * - Inventory System: Product variants tracked in inventory
 * - Subscription System: Products linked to recurring deliveries
 * - Delivery System: Products referenced in delivery records
 * - POS System: Products available for counter sales
 * - Reporting: Product-level sales and movement analysis
 *
 * @see App\Models\ProductVariant
 * @see App\Models\Brand
 * @see App\Models\Category
 * @see App\Models\Subcategory
 * @see App\Models\ProductPrice
 * @see App\Services\Billing\PriceCalculatorService
 * @see App\Policies\ProductVariantPolicy
 */
class ProductController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private PriceCalculatorService $priceCalculator
    ) {}

    /**
     * Get all products with current prices
     *
     * Retrieves paginated list of product variants with their current retail and wholesale prices.
     * Supports filtering by brand, category, subcategory, active status, and text search.
     *
     * Authorization:
     * - Portal Owner: Can view all products across all businesses/branches
     * - Business Owner: Can view products in their business
     * - Manager/Accountant/Delivery Staff/Counter Staff: Can view products in their branch
     * - Policy Check: ProductVariantPolicy::viewAny()
     *
     * Multi-Tenancy:
     * - Automatically filtered by user's branch_id
     * - Prevents cross-branch product visibility
     * - Portal owners can view all products (no branch filter)
     *
     * Query Parameters:
     *
     * @queryParam is_active boolean Filter by active status. If omitted, returns all products.
     * @queryParam brand_id uuid Filter products by brand (uses M:N relationship).
     * @queryParam category_id uuid Filter products by category.
     * @queryParam subcategory_id uuid Filter products by subcategory.
     * @queryParam search string Search products by name (case-insensitive ILIKE).
     *
     * Response Structure:
     * - Paginated product list (20 per page)
     * - Each product includes: variant details, taxonomy (subcategory → category → brand)
     * - Current retail_price: Retrieved from PriceCalculatorService (effective as of today)
     * - Current wholesale_price: Retrieved from PriceCalculatorService (effective as of today)
     *
     * Price Calculation:
     * - Uses PriceCalculatorService::getCurrentPrice() for real-time price lookup
     * - Prices based on effective_from dates (returns price effective today)
     * - Null prices indicate no price set for product yet
     *
     * Use Cases:
     * - Product catalog display for POS/counter sales
     * - Product selection for subscription creation
     * - Inventory management product list
     * - Product search and filtering in admin panel
     *
     * @param  Request  $request  HTTP request with optional filters
     * @return JsonResponse Paginated product collection with current prices
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', ProductVariant::class);

        $resolver = new PortalContextResolver($request);
        $user = $request->user();

        // MODE 1: Portal Mode (portal owner, no business selected)
        // Returns aggregated summary stats, not individual products
        if ($user->hasRole('portal_owner') && $resolver->isPortalMode()) {
            return $this->getPortalProductSummary($request);
        }

        // MODE 2: Business Mode (portal/business owner, business selected, no branch)
        // Returns aggregated summary for that business's branches (matches Payments/Deliveries/Invoices pattern)
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner'))
            && $resolver->isBusinessMode()) {
            return $this->getPortalProductSummary($request, $resolver->resolveBusinessId());
        }

        // MODE 3: Branch Mode - filtered by branch
        // Default for all users, uses branch from context or user's assigned branch
        $query = ProductVariant::query()
            ->with(['subcategory.category']);

        // Filter by active status if specified
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        // If no is_active parameter is provided, show all products (both active and inactive)

        // Filter by branch using context resolver
        $branchId = $resolver->resolveBranchId();
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        if ($request->has('brand_id')) {
            $query->whereHas('subcategory.category.brands', function ($q) use ($request) {
                $q->where('brands.id', $request->brand_id);
            });
        }

        if ($request->has('category_id')) {
            $query->whereHas('subcategory', function ($q) use ($request) {
                $q->where('category_id', $request->category_id);
            });
        }

        if ($request->has('subcategory_id')) {
            $query->where('subcategory_id', $request->subcategory_id);
        }

        if ($request->has('search')) {
            $query->where('name', 'ILIKE', '%'.$request->search.'%');
        }

        $products = $query->paginate($this->resolvePerPage($request));

        // Add current prices to response
        $products->getCollection()->transform(function ($product) {
            $product->retail_price = $this->priceCalculator->getCurrentPrice($product->id, 'retail')?->price;
            $product->wholesale_price = $this->priceCalculator->getCurrentPrice($product->id, 'wholesale')?->price;
            $product->purchase_price = $this->priceCalculator->getCurrentPrice($product->id, 'purchase')?->price;

            return $product;
        });

        return $this->successResponse(
            ProductVariantResource::collection($products)->response()->getData(true),
            'Products retrieved successfully'
        );
    }

    /**
     * Resolve the per-page limit for product listing.
     *
     * The frontend requests up to 100 products so that valid products are not
     * silently excluded by a fixed 20-item cap. Defaults to 20 for backwards
     * compatibility when no per_page parameter is supplied.
     */
    private function resolvePerPage(Request $request): int
    {
        $perPage = (int) $request->get('per_page', 20);

        return max(1, min($perPage, 100));
    }

    /**
     * Get portal-level product summary
     *
     * Returns aggregated product data grouped by business and branch.
     * Used for portal owners in Portal Mode and Business Mode.
     *
     * @param  string|null  $businessId  Optional business UUID filter
     * @return JsonResponse
     */
    private function getPortalProductSummary(Request $request, ?string $businessId = null)
    {
        try {
            $query = \DB::table('branches as b')
                ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
                ->leftJoin('product_variants as p', function ($join) {
                    $join->on('b.id', '=', 'p.branch_id')
                        ->whereNull('p.deleted_at');
                })
                ->select([
                    'bus.id as business_id',
                    'bus.business_name',
                    'bus.business_code',
                    'b.id as branch_id',
                    'b.name as branch_name',
                    'b.code as branch_code',
                    \DB::raw('COUNT(p.id) as total_products'),
                    \DB::raw('COALESCE(SUM(CASE WHEN p.is_active = true THEN 1 ELSE 0 END), 0) as active_products'),
                    \DB::raw('COALESCE(SUM(CASE WHEN p.is_active = false THEN 1 ELSE 0 END), 0) as inactive_products'),
                ])
                ->whereNull('b.deleted_at')
                ->where('bus.is_active', true);

            // Filter by business if provided
            if ($businessId) {
                $query->where('bus.id', $businessId);
            }

            $summary = $query->groupBy('bus.id', 'bus.business_name', 'bus.business_code', 'b.id', 'b.name', 'b.code')
                ->orderBy('bus.business_name')
                ->orderBy('b.name')
                ->get();

            return $this->successResponse([
                'mode' => 'portal_summary',
                'data' => $summary,
                'total_businesses' => $summary->groupBy('business_id')->count(),
                'total_branches' => $summary->count(),
                'grand_total' => [
                    'total_products' => (int) $summary->sum('total_products'),
                    'active' => (int) $summary->sum('active_products'),
                    'inactive' => (int) $summary->sum('inactive_products'),
                ],
            ], 'Portal-level product summary');
        } catch (\Exception $e) {
            \Log::error('Product portal summary error: '.$e->getMessage());

            return $this->errorResponse(
                'Failed to generate product summary',
                500,
                ['error' => $e->getMessage()]
            );
        }
    }

    /**
     * Get products in Business Mode
     *
     * Returns all products across all branches within the specified business.
     * Used for business owners and portal owners who want to see company-wide inventory.
     *
     * @param  string  $businessId  Business UUID
     * @return JsonResponse
     */
    private function getBusinessProducts(Request $request, string $businessId)
    {
        $query = ProductVariant::query()
            ->where('business_id', $businessId)
            ->with(['subcategory.category']);

        // Filter by active status if specified
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Apply all the same filters as Branch Mode
        if ($request->has('brand_id')) {
            $query->whereHas('subcategory.category.brands', function ($q) use ($request) {
                $q->where('brands.id', $request->brand_id);
            });
        }

        if ($request->has('category_id')) {
            $query->whereHas('subcategory', function ($q) use ($request) {
                $q->where('category_id', $request->category_id);
            });
        }

        if ($request->has('subcategory_id')) {
            $query->where('subcategory_id', $request->subcategory_id);
        }

        if ($request->has('search')) {
            $query->where('name', 'ILIKE', '%'.$request->search.'%');
        }

        $products = $query->paginate($this->resolvePerPage($request));

        // Add current prices to response
        $products->getCollection()->transform(function ($product) {
            $product->retail_price = $this->priceCalculator->getCurrentPrice($product->id, 'retail')?->price;
            $product->wholesale_price = $this->priceCalculator->getCurrentPrice($product->id, 'wholesale')?->price;
            $product->purchase_price = $this->priceCalculator->getCurrentPrice($product->id, 'purchase')?->price;

            return $product;
        });

        return $this->successResponse(
            ProductVariantResource::collection($products)->response()->getData(true),
            'Business products retrieved successfully'
        );
    }

    /**
     * Get product details with price history
     *
     * Retrieves complete details of a specific product variant including comprehensive
     * price history for retail pricing. Used for product detail pages and price auditing.
     *
     * Authorization:
     * - Portal Owner: Can view any product across all businesses/branches
     * - Business Owner: Can view products in their business only
     * - Branch Staff: Can view products in their branch only
     * - Policy Check: ProductVariantPolicy::view($product)
     *
     * Multi-Tenancy:
     * - Policy automatically validates branch_id access
     * - Prevents viewing products from other branches (except global/business owners)
     *
     * Response Data:
     * 1. Product Details:
     *    - Complete variant information (SKU, name, packaging, content quantity/unit)
     *    - Taxonomy hierarchy (subcategory → category → brand)
     *    - Active status, HSN code, timestamps
     *
     * 2. Price History:
     *    - Retail price history: All historical prices with effective dates
     *    - Sorted by effective_from date (most recent first)
     *    - Includes: price amount, effective_from, created_by user, timestamps
     *    - Use Case: Price change auditing, historical price analysis
     *
     * 3. Current Prices:
     *    - current_retail_price: Price effective as of today
     *    - current_wholesale_price: Price effective as of today
     *    - Retrieved via PriceCalculatorService for accuracy
     *
     * Use Cases:
     * - Product detail page display
     * - Price history auditing and analysis
     * - Product information for order processing
     * - Price verification during invoicing
     *
     * @param  ProductVariant  $product  Product variant model (route model binding)
     * @return JsonResponse Product details with price history
     */
    public function show(ProductVariant $product)
    {
        $this->authorize('view', $product);

        $product->load(['subcategory.category.brands']);

        // Get price history
        $priceHistory = $this->priceCalculator->getPriceHistory($product->id, 'retail');

        return $this->successResponse([
            'product' => new ProductVariantResource($product),
            'price_history' => $priceHistory,
            'current_retail_price' => $this->priceCalculator->getCurrentPrice($product->id, 'retail')?->price,
            'current_wholesale_price' => $this->priceCalculator->getCurrentPrice($product->id, 'wholesale')?->price,
            'current_purchase_price' => $this->priceCalculator->getCurrentPrice($product->id, 'purchase')?->price,
        ], 'Product retrieved successfully');
    }

    /**
     * Create product variant
     *
     * Creates a new product variant with automatic SKU generation and branch/business assignment.
     * CRITICAL for product catalog management - ensures proper multi-tenancy and data integrity.
     *
     * Authorization:
     * - Portal Owner: Can create products in any branch
     * - Business Owner: Can create products in any branch within their business
     * - Manager: Can create products in their assigned branch only
     * - Policy Check: ProductVariantPolicy::create()
     * - Denied: Accountants, Delivery Staff, Counter Staff (view-only roles)
     *
     * Multi-Tenancy:
     * - Automatically assigns business_id from authenticated user
     * - Automatically assigns branch_id from authenticated user
     * - Prevents creating products in other branches/businesses
     * - Portal owners inherit context from current branch selection
     *
     * Validation Rules:
     * - subcategory_id: Required, must exist in subcategories table
     * - sku: Optional, unique across all products, max 100 characters
     *   If not provided, auto-generated from category + subcategory + quantity + unit
     * - name: Required, product display name, max 255 characters
     * - packaging_type: Optional, enum: pouch, bottle, can, cup, block, tub, carton
     * - content_unit: Required, enum: liter, milliliter, kilogram, gram
     * - content_quantity: Required, numeric, minimum 0.001 (supports decimals)
     *
     * SKU Auto-Generation:
     * - If SKU not provided, generates from taxonomy and content:
     *   Format: CATEGORY-SUBCATEGORY-QTYunit (e.g., DAIRY-MILK-1L)
     * - Normalizes text: Uppercase, replaces non-alphanumeric with hyphens
     * - Ensures uniqueness: Adds sequential suffix if duplicate (-001, -002, etc.)
     * - Max attempts: 999 sequential suffixes, then uses random hex
     * - Truncates to 100 characters max
     *
     * Business Rules:
     * - Product created in inactive state by default (can be changed)
     * - No initial price set (prices added separately via setPrice endpoint)
     * - Subcategory must belong to user's branch (validated via policy)
     * - Product immediately available for inventory tracking
     *
     * Post-Creation Requirements:
     * After creating product, typically need to:
     * 1. Set retail and wholesale prices via setPrice endpoint
     * 2. Create initial inventory record (if tracking stock)
     * 3. Add to relevant subscriptions (if applicable)
     * 4. Configure product for POS (if selling at counter)
     *
     * Use Cases:
     * - Adding new products to catalog
     * - Expanding product portfolio
     * - Seasonal product additions
     * - New product variant creation (different sizes/packaging)
     *
     * @param  Request  $request  HTTP request with product data
     * @return JsonResponse Created product variant with taxonomy details
     */
    public function store(Request $request)
    {
        $this->authorize('create', ProductVariant::class);

        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        $validator = Validator::make($request->all(), [
            'subcategory_id' => 'required|uuid|exists:subcategories,id',
            'sku' => [
                'nullable', 'string', 'max:100',
                Rule::unique('product_variants', 'sku')
                    ->where(function ($q) use ($request) {
                        $q->where('branch_id', $this->getBranchId($request))
                            ->whereNull('deleted_at');
                    }),
            ],
            'name' => 'required|string|max:255',
            'packaging_type' => 'nullable|in:pouch,bottle,can,cup,block,tub,carton',
            'content_unit' => 'required|in:liter,milliliter,kilogram,gram',
            'content_quantity' => 'required|numeric|min:0.001',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $data = $request->only([
            'subcategory_id',
            'sku',
            'name',
            'packaging_type',
            'content_unit',
            'content_quantity',
            'is_active',
        ]);

        // Assign branch_id and business_id from the validated branch context.
        // Portal owners carry no business_id on the user row, so resolving it
        // from the selected branch keeps the tenant key correct.
        $branchId = $this->getBranchId($request);
        $data['business_id'] = $this->getBusinessId($request, $branchId);
        $data['branch_id'] = $branchId;

        // Verify subcategory belongs to the user's branch (mirrors storeCategory/
        // storeSubcategory) — prevents linking a product to another branch's
        // taxonomy node while stamping it with this branch's id.
        $subcategory = Subcategory::where('id', $data['subcategory_id'])
            ->where('branch_id', $branchId)
            ->first();

        if (! $subcategory) {
            return $this->notFoundResponse('Subcategory not found in your branch');
        }

        // Auto-generate SKU if not provided
        if (empty($data['sku'])) {
            $data['sku'] = $this->generateSku(
                $data['subcategory_id'],
                (float) $data['content_quantity'],
                (string) $data['content_unit']
            );
        }

        $product = ProductVariant::create($data);

        return $this->createdResponse(
            new ProductVariantResource($product->load(['subcategory.category.brands'])),
            'Product variant created successfully'
        );
    }

    /**
     * Update product variant
     *
     * Updates product variant details and optionally sets new prices.
     * Supports partial updates - only provided fields are modified.
     * Price updates are optional and processed separately with validation.
     *
     * Authorization:
     * - Portal Owner: Can update any product across all businesses/branches
     * - Business Owner: Can update products in their business
     * - Manager: Can update products in their assigned branch only
     * - Policy Check: ProductVariantPolicy::update($product)
     * - Additional Check: Verifies product belongs to user's branch (unless portal/business owner)
     *
     * Multi-Tenancy:
     * - Branch validation: Ensures user can only update products in their branch
     * - Portal/Business owners bypass branch check
     * - Cannot transfer product to different branch (branch_id immutable)
     * - Cannot change business_id (business isolation)
     *
     * Validation Rules:
     * Product Fields (all optional):
     * - subcategory_id: Must exist in subcategories table
     * - sku: Unique within branch, max 100 characters, excludes deleted products
     * - name: Product display name, max 255 characters
     * - packaging_type: Enum: pouch, bottle, can, cup, block, tub, carton
     * - content_unit: Enum: liter, milliliter, kilogram, gram
     * - content_quantity: Numeric, minimum 0.001
     * - is_active: Boolean (deactivate/reactivate product)
     *
     * Price Fields (optional, processed separately):
     * - retail_price: Numeric, minimum 0.01
     * - wholesale_price: Numeric, minimum 0.01
     * - effective_from: Date, cannot be in past (today or future only)
     *
     * Price Update Logic:
     * - Prices only updated if provided AND different from current prices
     * - Compares against current effective prices via PriceCalculatorService
     * - If either price changed, creates new price records with effective date
     * - Default effective_from: today (if not specified)
     * - Uses PriceCalculatorService::addNewPrice() for immutable price history
     * - If price update fails, product still updated (returns partial success message)
     *
     * Business Rules:
     * - SKU uniqueness enforced only within same branch
     * - Cannot backdate prices (effective_from >= today)
     * - Deactivating product (is_active = false) does NOT affect:
     *   - Existing subscriptions (continue with current deliveries)
     *   - Historical data (product remains in reports)
     *   - Inventory records (stock preserved for auditing)
     * - Product deactivation prevents:
     *   - New subscriptions using this product
     *   - Product selection in POS
     *   - Product appearing in active catalog
     *
     * Response:
     * - Updated product details with taxonomy hierarchy
     * - price_updated flag: Indicates if prices were changed
     * - Success message includes price update status if applicable
     *
     * Use Cases:
     * - Updating product information (name, packaging, content)
     * - Changing product SKU
     * - Activating/deactivating products
     * - Setting new prices with effective dates
     * - Bulk price updates (can update both retail and wholesale together)
     *
     * @param  Request  $request  HTTP request with update data
     * @param  ProductVariant  $product  Product variant to update (route model binding)
     * @return JsonResponse Updated product details with price update status
     */
    public function update(Request $request, ProductVariant $product)
    {
        $this->authorize('update', $product);

        // Ensure user can only update products from their branch
        if ($request->user()->branch_id && $product->branch_id !== $request->user()->branch_id) {
            return $this->forbiddenResponse('You can only update products from your branch');
        }

        $validator = Validator::make($request->all(), [
            'subcategory_id' => 'uuid|exists:subcategories,id',
            'sku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('product_variants', 'sku')
                    ->ignore($product->id)
                    ->where('branch_id', $product->branch_id)
                    ->whereNull('deleted_at'),
            ],
            'name' => 'string|max:255',
            'packaging_type' => 'nullable|in:pouch,bottle,can,cup,block,tub,carton',
            'content_unit' => 'in:liter,milliliter,kilogram,gram',
            'content_quantity' => 'numeric|min:0.001',
            'is_active' => 'boolean',
            // Price fields (optional - only processed if changed)
            'retail_price' => 'nullable|numeric|min:0.01',
            'wholesale_price' => 'nullable|numeric|min:0.01',
            'purchase_price' => 'nullable|numeric|min:0.01',
            'effective_from' => 'nullable|date|after_or_equal:today',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Update product details
        $product->update($request->only([
            'subcategory_id',
            'sku',
            'name',
            'packaging_type',
            'content_unit',
            'content_quantity',
            'is_active',
        ]));

        // Handle price updates only if prices are provided and have changed
        $priceUpdated = false;
        $priceMessages = [];

        if ($request->has('retail_price') || $request->has('wholesale_price') || $request->has('purchase_price')) {
            // Get current prices
            $currentRetailPrice = $this->priceCalculator->getCurrentPrice($product->id, 'retail');
            $currentWholesalePrice = $this->priceCalculator->getCurrentPrice($product->id, 'wholesale');
            $currentPurchasePrice = $this->priceCalculator->getCurrentPrice($product->id, 'purchase');

            $currentRetail = $currentRetailPrice ? (float) $currentRetailPrice->price : null;
            $currentWholesale = $currentWholesalePrice ? (float) $currentWholesalePrice->price : null;
            $currentPurchase = $currentPurchasePrice ? (float) $currentPurchasePrice->price : null;

            $newRetail = $request->filled('retail_price') ? (float) $request->retail_price : $currentRetail;
            $newWholesale = $request->filled('wholesale_price') ? (float) $request->wholesale_price : $currentWholesale;
            $newPurchase = $request->filled('purchase_price') ? (float) $request->purchase_price : $currentPurchase;

            // Check if any price has changed
            $retailChanged = $newRetail !== null && $newRetail !== $currentRetail;
            $wholesaleChanged = $newWholesale !== null && $newWholesale !== $currentWholesale;
            $purchaseChanged = $newPurchase !== null && $newPurchase !== $currentPurchase;

            if ($retailChanged || $wholesaleChanged || $purchaseChanged) {
                $effectiveFrom = $request->filled('effective_from')
                    ? DateHelper::parse($request->effective_from)
                    : DateHelper::today();

                try {
                    // Update retail price if provided
                    if ($newRetail !== null) {
                        $this->priceCalculator->addNewPrice(
                            $product->id,
                            'retail',
                            $newRetail,
                            $effectiveFrom,
                            auth()->id(),
                            $product->branch_id,
                            $product->business_id
                        );
                        $priceMessages[] = 'Retail price updated';
                    }

                    // Update wholesale price if provided
                    if ($newWholesale !== null) {
                        $this->priceCalculator->addNewPrice(
                            $product->id,
                            'wholesale',
                            $newWholesale,
                            $effectiveFrom,
                            auth()->id(),
                            $product->branch_id,
                            $product->business_id
                        );
                        $priceMessages[] = 'Wholesale price updated';
                    }

                    // Update purchase price if provided
                    if ($newPurchase !== null) {
                        $this->priceCalculator->addNewPrice(
                            $product->id,
                            'purchase',
                            $newPurchase,
                            $effectiveFrom,
                            auth()->id(),
                            $product->branch_id,
                            $product->business_id
                        );
                        $priceMessages[] = 'Purchase price updated';
                    }

                    $priceUpdated = true;
                } catch (\Exception $e) {
                    return $this->validationErrorResponse(
                        ['price' => ['Product updated but price update failed: '.$e->getMessage()]],
                        'Product updated but price update failed'
                    );
                }
            }
        }

        $message = 'Product variant updated successfully';
        if ($priceUpdated && ! empty($priceMessages)) {
            $message .= '. '.implode(', ', $priceMessages);
        }

        $data = $product->load(['subcategory.category.brands']);
        $data->price_updated = $priceUpdated;

        return $this->successResponse($data, $message);
    }

    /**
     * Set product price
     *
     * Sets or updates retail or wholesale price for a product variant with effective date.
     * Creates immutable price record for audit trail - prices are NEVER modified, only added.
     * CRITICAL for pricing integrity - prevents price backdating and maintains price history.
     *
     * Authorization:
     * - Portal Owner: Can set prices for any product
     * - Business Owner: Can set prices for products in their business
     * - Manager: Can set prices for products in their branch
     * - Policy Check: ProductVariantPolicy::setPrice($product)
     * - Additional Security: Validates product belongs to user's branch
     *
     * Multi-Tenancy:
     * - Branch validation: Ensures user can only set prices for products in their branch
     * - Price records inherit product's branch_id and business_id
     * - Portal/Business owners validated via policy, then by branch context
     *
     * Validation Rules:
     * - price_type: Required, enum: 'retail' or 'wholesale'
     * - price: Required, numeric, minimum 0.01 (prevents zero/negative pricing)
     * - effective_from: Required, date, must be today or future (no backdating)
     *
     * Price Backdating Prevention:
     * - Effective date MUST be >= today
     * - Cannot create historical prices (would affect past invoices/reports)
     * - Double validation: Laravel validator + manual Carbon date check
     * - Prevents manipulation of historical pricing data
     *
     * Immutability Principle:
     * - New price record created (not updated)
     * - Previous prices preserved in database
     * - Complete audit trail maintained
     * - PriceCalculatorService handles price lookups based on effective dates
     *
     * Price Application:
     * - Price becomes effective on specified date at 00:00:00
     * - Until effective date, previous price remains active
     * - After effective date, new price applies to all transactions
     * - Multiple future prices can be scheduled
     *
     * Use Cases:
     * - Setting initial product price (retail and/or wholesale)
     * - Scheduling future price increases/decreases
     * - Seasonal pricing adjustments
     * - Promotional pricing with end dates (set original price with future effective_from)
     * - Bulk price updates (call endpoint multiple times for multiple products)
     *
     * Audit Trail:
     * - Price record includes:
     *   - product_variant_id
     *   - price_type (retail/wholesale)
     *   - price amount
     *   - effective_from date
     *   - created_by (user_id who set the price)
     *   - branch_id and business_id (multi-tenancy)
     *   - created_at timestamp
     *
     * @param  Request  $request  HTTP request with price data
     * @param  ProductVariant  $product  Product variant to set price for
     * @return JsonResponse Created price record
     */
    public function setPrice(Request $request, ProductVariant $product)
    {
        $this->authorize('setPrice', $product);

        $validator = Validator::make($request->all(), [
            'price_type' => 'required|in:retail,wholesale,purchase',
            'price' => 'required|numeric|min:0.01',
            'effective_from' => 'required|date|after_or_equal:today',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // 🔴 CRITICAL SECURITY CHECK: Validate branch access
        // Use getBranchId() to get the correct branch context (selected branch for business owners)
        $branchId = $this->getBranchId($request);
        if ($branchId && $product->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized: You can only set prices for products in your branch.');
        }

        // Block past date price updates completely
        $effectiveFrom = DateHelper::parse($request->effective_from);
        $today = DateHelper::today();

        if ($effectiveFrom->isBefore($today)) {
            return $this->validationErrorResponse(
                ['effective_from' => ['Cannot update prices for past dates']]
            );
        }

        try {
            // Always create new price using the price calculator
            // This ensures immutability and proper audit trail
            $price = $this->priceCalculator->addNewPrice(
                $product->id,
                $request->price_type,
                (float) $request->price,
                Carbon::parse($request->effective_from),
                auth()->id(),
                $product->branch_id,  // 🔴 CRITICAL: Pass branch_id
                $product->business_id  // 🔴 CRITICAL: Pass business_id
            );

            return $this->createdResponse($price, 'Price set successfully');
        } catch (\Exception $e) {
            return $this->validationErrorResponse(
                ['price' => [$e->getMessage()]],
                $e->getMessage()
            );
        }
    }

    /**
     * Get product price history
     *
     * Retrieves complete chronological history of price changes for a product variant.
     * Shows all historical prices with effective dates for auditing and analysis.
     *
     * Authorization:
     * - All authenticated users can view price history (via policy)
     * - Policy Check: ProductVariantPolicy::viewPriceHistory($product)
     * - Branch-level access control applied via policy
     *
     * Query Parameters:
     *
     * @queryParam price_type string Optional. Filter by 'retail' or 'wholesale'. Default: 'retail'
     *
     * Response Data:
     * - Chronological list of all price changes
     * - Each record includes:
     *   - price: Amount
     *   - effective_from: Date price became/becomes active
     *   - created_by: User who set the price
     *   - created_at: When price record was created
     *   - branch_id and business_id: Multi-tenancy context
     * - Sorted by effective_from date (most recent first)
     *
     * Use Cases:
     * - Price change auditing and compliance
     * - Historical price analysis and trends
     * - Verifying who changed prices and when
     * - Price strategy review and planning
     * - Customer inquiry support ("What was the price on X date?")
     *
     * @param  ProductVariant  $product  Product variant (route model binding)
     * @param  Request  $request  HTTP request with optional price_type filter
     * @return JsonResponse Price history collection
     */
    public function priceHistory(ProductVariant $product, Request $request)
    {
        $this->authorize('viewPriceHistory', $product);

        $validator = Validator::make($request->all(), [
            'price_type' => 'nullable|in:retail,wholesale,purchase',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $priceType = $request->get('price_type', 'retail');

        $history = $this->priceCalculator->getPriceHistory($product->id, $priceType);

        return $this->successResponse($history, 'Price history retrieved successfully');
    }

    /**
     * Get product variant change history
     *
     * Retrieves complete audit trail of all changes made to product variant.
     * RESTRICTED to Portal Owners and Business Owners only - contains sensitive operational data.
     * Provides detailed field-level change tracking with before/after values.
     *
     * Authorization:
     * - Portal Owner: Can view history for any product across all businesses
     * - Business Owner: Can view history for products in their business only
     * - DENIED: Managers, Accountants, Delivery Staff, Counter Staff
     * - Rationale: Change history contains strategic pricing and product decisions
     *
     * Multi-Tenancy Validation:
     * - Portal owners: No restrictions (global access)
     * - Business owners: Must match product.business_id === user.business_id
     * - Branch check: If user has branch_id, validates product.branch_id === user.branch_id
     * - Triple-layer security: Role check + Business check + Branch check
     *
     * History Record Structure:
     * Each change record includes:
     * - id: Unique history record ID
     * - action: Type of change (created, updated, deleted, restored)
     * - description: Human-readable change description
     * - changed_by: User who made the change (id, name, phone)
     * - changed_fields: Array of field names that were modified
     * - old_values: Original values before change
     * - new_values: New values after change
     * - formatted_changes: Human-readable change descriptions
     * - ip_address: IP address of user who made change
     * - reason: Optional reason for change (if provided)
     * - created_at: Timestamp of change (ISO 8601 format)
     *
     * Tracked Changes:
     * - Product name, SKU updates
     * - Packaging type, content quantity/unit changes
     * - HSN code modifications
     * - Active status changes (activation/deactivation)
     * - Subcategory reassignment
     * - Soft deletes and restores
     *
     * Use Cases:
     * - Compliance auditing and regulatory requirements
     * - Investigating product data discrepancies
     * - Tracking who made changes and when
     * - Quality control and error prevention
     * - Reverting unauthorized changes
     * - Understanding product evolution over time
     *
     * Note: Price changes tracked separately in price_history table
     *
     * @param  ProductVariant  $product  Product variant (route model binding)
     * @return JsonResponse Complete change history with user details
     */
    public function history(ProductVariant $product)
    {
        $user = auth()->user();

        // Only Portal Owners and Business Owners can view history
        if (! $user->hasAnyRole(['portal_owner', 'business_owner'])) {
            return $this->forbiddenResponse('Access denied. Only Portal Owners and Business Owners can view product history.');
        }

        // Ensure user can only view history for products from their branch
        if ($user->branch_id && $product->branch_id !== $user->branch_id) {
            return $this->forbiddenResponse('You can only view history for products in your branch');
        }

        // Business owners can only view history for products in their business
        if ($user->hasRole('business_owner') && $product->business_id !== $user->business_id) {
            return $this->forbiddenResponse('You can only view history for products in your business');
        }

        $history = $product->history()
            ->with('changedBy:id,name,phone')
            ->get()
            ->map(function ($record) {
                return [
                    'id' => $record->id,
                    'action' => $record->action,
                    'description' => $record->description,
                    'changed_by' => $record->changedBy ? [
                        'id' => $record->changedBy->id,
                        'name' => $record->changedBy->name,
                        'phone' => $record->changedBy->phone,
                    ] : null,
                    'changed_fields' => $record->changed_fields,
                    'old_values' => $record->old_values,
                    'new_values' => $record->new_values,
                    'formatted_changes' => $record->formatted_changes,
                    'ip_address' => $record->ip_address,
                    'reason' => $record->reason,
                    'created_at' => $record->created_at->toIso8601String(),
                ];
            });

        return $this->successResponse($history, 'Product history retrieved successfully');
    }

    /**
     * Check if current user can view product history
     *
     * Permission check endpoint for frontend to determine if history tab should be displayed.
     * Lightweight authorization check without data fetching.
     *
     * Authorization:
     * - Returns true: Portal owners and business owners
     * - Returns false: All other roles (managers, accountants, delivery staff, counter staff)
     *
     * Use Cases:
     * - Frontend conditional rendering (show/hide history tab)
     * - UI permission checks before making history API calls
     * - Reducing unnecessary API calls for unauthorized users
     * - Dynamic menu/button visibility
     *
     * Response:
     * - can_view_history: boolean indicating permission status
     *
     * @param  Request  $request  HTTP request
     * @return JsonResponse Permission status
     */
    public function canViewHistory(Request $request)
    {
        $user = $request->user();

        return $this->successResponse([
            'can_view_history' => $user->hasAnyRole(['portal_owner', 'business_owner']),
        ], 'Permission checked successfully');
    }

    /**
     * Get brands
     *
     * Retrieves all product brands for taxonomy management and product filtering.
     * Brands are the top level of product taxonomy hierarchy.
     *
     * Multi-Tenancy:
     * - Automatically filtered by user's branch_id
     * - Each brand belongs to specific branch
     * - Portal owners without branch_id see all brands (global view)
     *
     * Response:
     * - Array of brand resources
     * - Each brand includes: id, name, branch_id, business_id, timestamps
     * - Formatted via BrandResource
     *
     * Use Cases:
     * - Populating brand dropdown in product creation/edit forms
     * - Brand filter in product catalog
     * - Brand management interface
     * - Multi-brand category associations
     *
     * Taxonomy Hierarchy:
     * Brand → Category (M:N) → Subcategory → Product Variant
     *
     * @param  Request  $request  HTTP request
     * @return JsonResponse Collection of brands
     */
    public function brands(Request $request)
    {
        $query = Brand::with(['branch', 'business']);

        // Filter by branch context
        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');

        // MODE 1: Portal Owner, no business selected - show all brands
        if ($user->hasRole('portal_owner') && ! $businessId) {
            // No filter - show all brands
        }
        // MODE 2: Business Mode - show brands from all branches of selected business
        elseif (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) && $businessId && ! $branchId) {
            $query->where('business_id', $businessId);
        }
        // MODE 3: Branch Mode - show brands from selected branch
        else {
            $branchIdToUse = $this->getBranchId($request);
            $query->where('branch_id', $branchIdToUse);
        }

        $brands = $query->get()->map(fn ($b) => (new BrandResource($b))->toArray($request));

        return $this->successResponse($brands, 'Brands retrieved successfully');
    }

    /**
     * Get categories by brand (optional filter)
     *
     * Retrieves product categories with optional brand filtering.
     * Categories can belong to multiple brands (M:N relationship).
     * If no brand filter provided, returns all categories in user's branch.
     *
     * Multi-Tenancy:
     * - Automatically filtered by user's branch_id
     * - Each category belongs to specific branch
     * - Portal owners without branch_id see all categories
     *
     * Query Parameters:
     *
     * @queryParam brand_id uuid Optional. Filter categories by brand using M:N relationship
     *
     * Response:
     * - Array of category resources with associated brands
     * - Each category includes: id, name, brands (array), branch_id, business_id
     * - Categories with multiple brands shown with all brand associations
     * - Formatted via CategoryResource
     *
     * M:N Relationship:
     * - Categories linked to brands via brand_category junction table
     * - One category can belong to multiple brands
     * - One brand can have multiple categories
     * - Junction table includes branch_id and business_id for multi-tenancy
     *
     * Use Cases:
     * - Populating category dropdown (with or without brand context)
     * - Brand-specific category filtering
     * - Category management interface
     * - Product creation workflow (brand → category → subcategory)
     *
     * Taxonomy Hierarchy:
     * Brand ← (M:N) → Category → Subcategory → Product Variant
     *
     * @param  Request  $request  HTTP request with optional brand_id filter
     * @return JsonResponse Collection of categories with brand associations
     */
    public function categories(Request $request)
    {
        $query = Category::query();

        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');

        // Resolve effective branch id: handles staff roles (locked to their own
        // branch) and owner/branch-context combinations. Returns null in Portal
        // and Business viewing modes where we must NOT filter by branch.
        $branchIdToUse = $this->getBranchId($request);

        if ($branchIdToUse) {
            // Branch Mode - categories + only brands belonging to the same branch.
            $query->where('branch_id', $branchIdToUse)
                ->with([
                    'branch',
                    'business',
                    'brands' => fn ($q) => $q->where('brands.branch_id', $branchIdToUse),
                ]);
        } elseif ($user->hasRole('portal_owner') && ! $businessId) {
            // Portal Mode - no context: unfiltered eager load.
            $query->with(['brands', 'branch', 'business']);
        } elseif ($businessId) {
            // Business Mode - all branches of the selected business.
            $query->where('business_id', $businessId)
                ->with([
                    'branch',
                    'business',
                    'brands' => fn ($q) => $q->where('brands.business_id', $businessId),
                ]);
        } else {
            // No business context (should be prevented by middleware) - fall back
            // to a scoped eager load to keep the response well-formed.
            $query->with(['branch', 'business']);
        }

        if ($request->has('brand_id')) {
            $query->whereHas('brands', function ($q) use ($request) {
                $q->where('brands.id', $request->brand_id);
            });
        }

        $categories = $query->get()->map(fn ($c) => (new CategoryResource($c))->toArray($request));

        return $this->successResponse($categories, 'Categories retrieved successfully');
    }

    /**
     * Get subcategories by category
     *
     * Retrieves product subcategories with optional category filtering.
     * Subcategories are the final level before product variants in taxonomy hierarchy.
     *
     * Multi-Tenancy:
     * - Automatically filtered by user's branch_id
     * - Each subcategory belongs to specific branch
     * - Portal owners without branch_id see all subcategories
     *
     * Query Parameters:
     *
     * @queryParam category_id uuid Optional. Filter subcategories by parent category
     *
     * Response:
     * - Array of subcategory resources with parent category and brand
     * - Each subcategory includes: id, name, category (with brand), branch_id, business_id
     * - Formatted via SubcategoryResource
     *
     * Use Cases:
     * - Populating subcategory dropdown in product creation/edit
     * - Category-specific subcategory filtering
     * - Subcategory management interface
     * - Product creation workflow (brand → category → subcategory → variant)
     *
     * Taxonomy Hierarchy:
     * Brand ← (M:N) → Category → Subcategory → Product Variant
     *
     * @param  Request  $request  HTTP request with optional category_id filter
     * @return JsonResponse Collection of subcategories
     */
    public function subcategories(Request $request)
    {
        $query = Subcategory::query();

        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');

        // Resolve effective branch id: staff roles are locked to their own
        // branch; owners use X-Branch-Context. Null in Portal/Business modes.
        $branchIdToUse = $this->getBranchId($request);

        if ($branchIdToUse) {
            // Branch Mode - subcategories + brands of the same branch only.
            $query->where('branch_id', $branchIdToUse)
                ->with([
                    'branch',
                    'business',
                    'category.brands' => fn ($q) => $q->where('brands.branch_id', $branchIdToUse),
                ]);
        } elseif ($user->hasRole('portal_owner') && ! $businessId) {
            // Portal Mode - no context: unfiltered eager load.
            $query->with(['category.brands', 'branch', 'business']);
        } elseif ($businessId) {
            // Business Mode - all branches of the selected business.
            $query->where('business_id', $businessId)
                ->with([
                    'branch',
                    'business',
                    'category.brands' => fn ($q) => $q->where('brands.business_id', $businessId),
                ]);
        } else {
            $query->with(['branch', 'business']);
        }

        if ($request->has('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        $subcategories = $query->get()->map(fn ($s) => (new SubcategoryResource($s))->toArray($request));

        return $this->successResponse($subcategories, 'Subcategories retrieved successfully');
    }

    /**
     * Get portal-level summary of taxonomy across all businesses or specific business
     * This shows aggregated counts without exposing individual item details
     *
     * @param  string|null  $businessId  Optional business ID to filter branches
     */
    public function getTaxonomySummary(Request $request)
    {
        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');

        // Portal/business owners: Return summary data unless BOTH business AND branch are selected
        if ($user->hasRole('portal_owner') || $user->hasRole('business_owner')) {
            // MODE 1: Portal Mode (no business selected) - show all business/branch cards
            if ($user->hasRole('portal_owner') && ! $businessId) {
                return $this->getTaxonomyPortalSummary($request);
            }

            // MODE 2: Business Mode (business selected, no branch) - show only that business's branch cards
            if ($businessId && ! $branchId) {
                return $this->getTaxonomyPortalSummary($request, $businessId);
            }
        }

        // MODE 3: Branch Mode (business + branch selected) - return normal list (handled by frontend)
        return $this->successResponse(['mode' => 'normal'], 'Use standard taxonomy endpoints');
    }

    /**
     * Get portal-level summary grouped by business and branch
     */
    private function getTaxonomyPortalSummary(Request $request, ?string $businessId = null)
    {
        // Start with branches and left join taxonomy items
        $query = \DB::table('branches as b')
            ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
            ->leftJoin('brands as br', 'b.id', '=', 'br.branch_id')
            ->leftJoin('categories as c', 'b.id', '=', 'c.branch_id')
            ->leftJoin('subcategories as s', 'b.id', '=', 's.branch_id')
            ->select([
                'bus.id as business_id',
                'bus.business_name',
                'bus.business_code',
                'b.id as branch_id',
                'b.name as branch_name',
                'b.code as branch_code',
                \DB::raw('COUNT(DISTINCT br.id) as total_brands'),
                \DB::raw('COUNT(DISTINCT c.id) as total_categories'),
                \DB::raw('COUNT(DISTINCT s.id) as total_subcategories'),
            ]);

        // If business ID provided, filter to only that business's branches
        if ($businessId) {
            $query->whereRaw('bus.id::text = ?', [$businessId]);
        }

        $summary = $query->groupBy('bus.id', 'bus.business_name', 'bus.business_code', 'b.id', 'b.name', 'b.code')
            ->orderBy('bus.business_name')
            ->orderBy('b.name')
            ->get();

        return $this->successResponse([
            'mode' => 'portal_summary',
            'data' => $summary,
            'total_businesses' => $summary->groupBy('business_id')->count(),
            'total_branches' => $summary->count(),
            'grand_total' => [
                'total_brands' => $summary->sum('total_brands'),
                'total_categories' => $summary->sum('total_categories'),
                'total_subcategories' => $summary->sum('total_subcategories'),
            ],
        ], 'Portal-level taxonomy summary');
    }

    /**
     * Create a brand
     *
     * Creates new product brand in taxonomy hierarchy.
     * Brands are top-level taxonomy nodes that organize product categories.
     *
     * Multi-Tenancy:
     * - Automatically assigns business_id from authenticated user
     * - Automatically assigns branch_id from authenticated user
     * - Brand name must be unique within branch (not globally)
     *
     * Validation:
     * - name: Required, max 255 characters
     * - Uniqueness check: Brand name unique within same branch
     * - Duplicate names allowed across different branches
     *
     * Business Rules:
     * - Brand name uniqueness scoped to branch level
     * - Brand automatically available for category associations
     * - No products attached at creation (added via categories/subcategories)
     *
     * Use Cases:
     * - Adding new product brands to catalog
     * - Expanding multi-brand operations
     * - Organizing products by manufacturer/brand
     *
     * @param  Request  $request  HTTP request with brand data
     * @return JsonResponse Created brand resource
     */
    public function storeBrand(Request $request)
    {
        $this->authorize('createBrand', Brand::class);

        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        $request->validate([
            'name' => 'required|string|max:255',
        ]);

        // Check uniqueness within the same branch
        $branchId = $this->getBranchId($request);
        $existingBrand = Brand::where('branch_id', $branchId)
            ->where('name', $request->name)
            ->exists();

        if ($existingBrand) {
            return $this->validationErrorResponse(
                ['name' => ['Brand name already exists in this branch']]
            );
        }

        $brand = Brand::create([
            'business_id' => $this->getBusinessId($request, $branchId),
            'branch_id' => $branchId,
            'name' => $request->name,
        ]);

        return $this->createdResponse(
            new BrandResource($brand),
            'Brand created successfully'
        );
    }

    /**
     * Update a brand
     *
     * Updates brand name. Brand associations (categories) remain unchanged.
     *
     * Validation:
     * - name: Required, max 255 characters, unique across all brands (global uniqueness)
     *
     * Business Rules:
     * - Cannot rename to existing brand name anywhere in system
     * - Updating brand name affects all associated categories
     * - All products under this brand's categories inherit new brand name
     *
     * Note: More strict than creation - global uniqueness enforced
     *
     * @param  Request  $request  HTTP request with updated name
     * @param  Brand  $brand  Brand model (route model binding)
     * @return JsonResponse Updated brand resource
     */
    public function updateBrand(Request $request, Brand $brand)
    {
        $this->authorize('updateBrand', $brand);

        $request->validate([
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('brands', 'name')
                    ->ignore($brand->id)
                    ->where(fn ($q) => $q->whereNull('deleted_at')),
            ],
        ]);

        $brand->update(['name' => $request->name]);

        return $this->successResponse(
            new BrandResource($brand),
            'Brand updated successfully'
        );
    }

    /**
     * Create a category
     *
     * Creates new product category and associates it with one or more brands.
     * Supports M:N relationship - categories can belong to multiple brands.
     *
     * Multi-Tenancy:
     * - Automatically assigns business_id and branch_id from user
     * - All selected brands must belong to user's branch
     * - Junction table records include branch_id and business_id
     *
     * Validation:
     * - brand_ids: Required array, minimum 1 brand, each must exist in user's branch
     * - name: Required, max 255 characters, unique within branch
     *
     * M:N Association:
     * - Category linked to brands via brand_category junction table
     * - Junction records include: brand_id, category_id, branch_id, business_id
     * - One category can belong to multiple brands
     * - Enables cross-brand categorization (e.g., "Milk" for Amul and Mother Dairy)
     *
     * Business Rules:
     * - At least one brand required
     * - All brands must be from same branch
     * - Category name unique within branch (different branches can have same category names)
     * - Category immediately available for subcategory creation
     *
     * Use Cases:
     * - Creating product categories with multi-brand support
     * - Organizing products across multiple brands
     * - Setting up taxonomy hierarchy
     *
     * @param  Request  $request  HTTP request with category data and brand associations
     * @return JsonResponse Created category with associated brands
     */
    public function storeCategory(Request $request)
    {
        $this->authorize('createCategory', Category::class);

        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        $request->validate([
            'brand_ids' => 'required|array|min:1',
            'brand_ids.*' => 'uuid|exists:brands,id',
            'name' => 'required|string|max:255',
        ]);

        // Verify all brands belong to current user's branch
        $branchId = $this->getBranchId($request);
        $brands = Brand::whereIn('id', $request->brand_ids)
            ->where('branch_id', $branchId)
            ->get();

        if ($brands->count() !== count($request->brand_ids)) {
            return $this->notFoundResponse('One or more brands not found in your branch');
        }

        // Check uniqueness within the same branch
        $existingCategory = Category::where('branch_id', $branchId)
            ->where('name', $request->name)
            ->exists();

        if ($existingCategory) {
            return $this->validationErrorResponse(
                ['name' => ['Category name already exists in this branch']]
            );
        }

        // Create category
        $category = Category::create([
            'business_id' => $this->getBusinessId($request, $branchId),
            'branch_id' => $branchId,
            'name' => $request->name,
        ]);

        // Associate with brands via junction table
        // Using BrandCategory::create() instead of attach() to trigger audit trail
        foreach ($request->brand_ids as $brandId) {
            BrandCategory::create([
                'brand_id' => $brandId,
                'category_id' => $category->id,
                'branch_id' => $branchId,
                'business_id' => $this->getBusinessId($request, $branchId),
            ]);
        }

        return $this->createdResponse(
            (new CategoryResource($category->load('brands')))->toArray($request),
            'Category created successfully'
        );
    }

    /**
     * Update a category (name only)
     *
     * Updates category name. Brand associations managed separately via
     * associateBrandCategory and dissociateBrandCategory endpoints.
     *
     * Validation:
     * - name: Required, max 255 characters
     * - Uniqueness: Scoped to branch (category.branch_id)
     * - Existing category_id excluded from uniqueness check
     *
     * Business Rules:
     * - Only category name updated, brand associations unchanged
     * - Name must be unique within same branch
     * - Updates cascade to all subcategories and products display
     *
     * Note: To modify brand associations, use separate associate/dissociate endpoints
     *
     * @param  Request  $request  HTTP request with updated name
     * @param  Category  $category  Category model (route model binding)
     * @return JsonResponse Updated category with current brand associations
     */
    public function updateCategory(Request $request, Category $category)
    {
        $this->authorize('updateCategory', $category);

        $request->validate([
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('categories', 'name')
                    ->where(fn ($q) => $q->where('branch_id', $category->branch_id)->whereNull('deleted_at'))
                    ->ignore($category->id),
            ],
        ]);

        $category->update(['name' => $request->name]);

        return $this->successResponse(
            (new CategoryResource($category->load('brands')))->toArray($request),
            'Category updated successfully'
        );
    }

    /**
     * Create a subcategory under a category
     *
     * Creates new subcategory linked to parent category.
     * Subcategories are final taxonomy level before product variants.
     *
     * Multi-Tenancy:
     * - Automatically assigns business_id and branch_id from user
     * - Parent category must belong to user's branch
     * - Enforces branch-level isolation
     *
     * Validation:
     * - category_id: Required, must exist in user's branch
     * - name: Required, max 255 characters
     * - Uniqueness: Scoped to branch AND category (same name allowed in different categories)
     *
     * Business Rules:
     * - Parent category must exist in same branch
     * - Subcategory name unique within category and branch combination
     * - Same subcategory name allowed across different categories
     * - Example: "Full Cream" can exist under "Milk" and "Yogurt" categories
     * - Subcategory immediately available for product variant creation
     *
     * Use Cases:
     * - Creating specific product types within categories
     * - Organizing product variants by subcategory
     * - Setting up complete taxonomy before adding products
     *
     * Taxonomy Hierarchy:
     * Brand ← (M:N) → Category → Subcategory → Product Variant
     *
     * @param  Request  $request  HTTP request with subcategory data
     * @return JsonResponse Created subcategory resource
     */
    public function storeSubcategory(Request $request)
    {
        $this->authorize('createSubcategory', Subcategory::class);

        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        $request->validate([
            'category_id' => 'required|uuid|exists:categories,id',
            'name' => 'required|string|max:255',
        ]);

        // Verify category belongs to current user's branch
        $branchId = $this->getBranchId($request);
        $category = Category::where('id', $request->category_id)
            ->where('branch_id', $branchId)
            ->first();

        if (! $category) {
            return $this->notFoundResponse('Category not found in your branch');
        }

        // Check uniqueness within the same branch and category
        $existingSubcategory = Subcategory::where('branch_id', $branchId)
            ->where('category_id', $request->category_id)
            ->where('name', $request->name)
            ->exists();

        if ($existingSubcategory) {
            return $this->validationErrorResponse(
                ['name' => ['Subcategory name already exists for this category in this branch']]
            );
        }

        $subcategory = Subcategory::create([
            'business_id' => $this->getBusinessId($request, $branchId),
            'branch_id' => $branchId,
            'category_id' => $request->category_id,
            'name' => $request->name,
        ]);

        return $this->createdResponse(
            $subcategory,
            'Subcategory created successfully'
        );
    }

    /**
     * Update a subcategory (name only)
     *
     * Updates subcategory name. Parent category remains unchanged.
     *
     * Validation:
     * - name: Required, max 255 characters
     * - Uniqueness: Scoped to parent category_id (must be unique within same category)
     * - Existing subcategory_id excluded from uniqueness check
     *
     * Business Rules:
     * - Only subcategory name updated
     * - Name must be unique within same parent category
     * - Updates affect all product variants under this subcategory
     *
     * @param  Request  $request  HTTP request with updated name
     * @param  Subcategory  $subcategory  Subcategory model (route model binding)
     * @return JsonResponse Updated subcategory resource
     */
    public function updateSubcategory(Request $request, Subcategory $subcategory)
    {
        $this->authorize('updateSubcategory', $subcategory);

        $request->validate([
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('subcategories', 'name')
                    ->where(fn ($q) => $q->where('category_id', $subcategory->category_id)->whereNull('deleted_at'))
                    ->ignore($subcategory->id),
            ],
        ]);

        $subcategory->update(['name' => $request->name]);

        return $this->successResponse(
            $subcategory,
            'Subcategory updated successfully'
        );
    }

    /**
     * Delete a brand if it has no category associations
     *
     * Deletes brand only if no categories are associated with it.
     * Prevents orphaning categories and maintains referential integrity.
     *
     * Pre-Deletion Validation:
     * - Checks if brand has any category associations via brand_category junction table
     * - If associations exist, deletion blocked with error message
     *
     * Business Rules:
     * - Cannot delete brand with active category associations
     * - Must dissociate all categories first (via dissociateBrandCategory endpoint)
     * - Soft delete (sets deleted_at timestamp)
     * - Brand can be restored if needed
     *
     * Use Cases:
     * - Removing unused brands from taxonomy
     * - Cleaning up test/duplicate brands
     * - Brand consolidation/reorganization
     *
     * @param  Brand  $brand  Brand model (route model binding)
     * @return JsonResponse Success message or validation error
     */
    public function destroyBrand(Brand $brand)
    {
        $this->authorize('deleteBrand', $brand);

        $hasCategories = $brand->categories()->exists();
        if ($hasCategories) {
            return $this->validationErrorResponse(
                ['brand' => ['Cannot delete brand that has category associations. Remove associations first.']]
            );
        }

        $brand->delete();

        return $this->successResponse(null, 'Brand deleted successfully');
    }

    /**
     * Delete a category if it has no subcategories
     *
     * Deletes category only if no subcategories exist under it.
     * Prevents cascade deletion of taxonomy tree and maintains data integrity.
     *
     * Pre-Deletion Validation:
     * - Checks if category has any subcategories
     * - If subcategories exist, deletion blocked with error message
     *
     * Business Rules:
     * - Cannot delete category with existing subcategories
     * - Must delete or move all subcategories first
     * - Brand associations automatically removed (junction table cascade)
     * - Soft delete (sets deleted_at timestamp)
     * - Category can be restored if needed
     *
     * Use Cases:
     * - Removing empty categories
     * - Taxonomy cleanup and reorganization
     * - Consolidating product hierarchies
     *
     * @param  Category  $category  Category model (route model binding)
     * @return JsonResponse Success message or validation error
     */
    public function destroyCategory(Category $category)
    {
        $this->authorize('deleteCategory', $category);

        $hasSubcategories = Subcategory::where('category_id', $category->id)->exists();
        if ($hasSubcategories) {
            return $this->validationErrorResponse(
                ['category' => ['Cannot delete category that has subcategories. Delete subcategories first.']]
            );
        }

        $category->delete();

        return $this->successResponse(null, 'Category deleted successfully');
    }

    /**
     * Delete a product variant
     *
     * Deletes product variant with strict validation to prevent data inconsistency.
     * CRITICAL operation - ensures no active business operations depend on this product.
     *
     * Authorization:
     * - Portal Owner: Can delete any product
     * - Business Owner: Can delete products in their business
     * - Manager: Can delete products in their branch
     * - Policy Check: ProductVariantPolicy::delete($product)
     * - Additional Check: Validates product belongs to user's branch
     *
     * Pre-Deletion Validation:
     * 1. Active Subscriptions Check:
     *    - Queries subscriptions table for is_active = true
     *    - If active subscriptions exist, deletion blocked
     *    - Protects recurring revenue and customer commitments
     *
     * 2. Pending Deliveries Check:
     *    - Queries deliveries table for status in ['pending', 'assigned']
     *    - If pending/assigned deliveries exist, deletion blocked
     *    - Prevents delivery failures and operational disruptions
     *
     * Business Rules:
     * - Cannot delete product with active subscriptions
     * - Cannot delete product with pending/assigned deliveries
     * - Can delete if only completed/cancelled deliveries exist
     * - Can delete if subscriptions are inactive/paused
     * - Soft delete (sets deleted_at timestamp)
     * - Preserves historical data for reporting
     *
     * Deletion Impact:
     * - Product removed from active catalog
     * - Not available for new subscriptions/sales
     * - Historical data preserved:
     *   - Past deliveries remain in database
     *   - Completed subscriptions keep product reference
     *   - Inventory history maintained
     *   - Price history preserved
     *
     * Alternative to Deletion:
     * - Consider deactivating product (is_active = false) instead
     * - Deactivation preserves product while removing from active use
     * - Can be reactivated later if needed
     *
     * Use Cases:
     * - Removing discontinued products (after subscriptions end)
     * - Deleting test/duplicate products
     * - Product catalog cleanup
     *
     * @param  Request  $request  HTTP request
     * @param  ProductVariant  $product  Product variant to delete (route model binding)
     * @return JsonResponse Success message or validation error
     */
    public function destroy(Request $request, ProductVariant $product)
    {
        $this->authorize('delete', $product);

        // Ensure user can only delete products from their branch
        if ($request->user()->branch_id && $product->branch_id !== $request->user()->branch_id) {
            return $this->forbiddenResponse('You can only delete products from your branch');
        }

        // Check if product has active subscriptions or deliveries
        $hasActiveSubscriptions = $product->subscriptions()->where('is_active', true)->exists();
        $hasPendingDeliveries = Delivery::where('product_variant_id', $product->id)
            ->whereIn('status', ['pending', 'assigned'])
            ->exists();

        if ($hasActiveSubscriptions || $hasPendingDeliveries) {
            return $this->validationErrorResponse(
                ['product' => ['Cannot delete product with active subscriptions or pending deliveries']]
            );
        }

        $product->delete();

        return $this->successResponse(null, 'Product deleted successfully');
    }

    /**
     * Delete a subcategory if it has no product variants
     *
     * Deletes subcategory only if no product variants exist under it.
     * Prevents orphaning products and maintains taxonomy integrity.
     *
     * Pre-Deletion Validation:
     * - Checks if subcategory has any product variants
     * - If products exist, deletion blocked with error message
     *
     * Business Rules:
     * - Cannot delete subcategory with existing products
     * - Must delete or move all products first
     * - Soft delete (sets deleted_at timestamp)
     * - Subcategory can be restored if needed
     *
     * Use Cases:
     * - Removing empty subcategories
     * - Taxonomy simplification
     * - Consolidating product hierarchies
     *
     * @param  Subcategory  $subcategory  Subcategory model (route model binding)
     * @return JsonResponse Success message or validation error
     */
    public function destroySubcategory(Subcategory $subcategory)
    {
        $this->authorize('deleteSubcategory', $subcategory);

        $hasProducts = ProductVariant::where('subcategory_id', $subcategory->id)->exists();
        if ($hasProducts) {
            return $this->validationErrorResponse(
                ['subcategory' => ['Cannot delete subcategory that has products. Move or delete products first.']]
            );
        }

        $subcategory->delete();

        return $this->successResponse(null, 'Subcategory deleted successfully');
    }

    /**
     * Get brands for a specific category
     *
     * Retrieves all brands associated with a specific category via M:N relationship.
     * Shows which brands this category belongs to.
     *
     * Multi-Tenancy:
     * - Validates category belongs to user's branch
     * - Only returns brands from user's branch
     * - Portal owners can access all categories/brands
     *
     * Response:
     * - Array of brand resources associated with the category
     * - Brands retrieved via brand_category junction table
     * - Formatted via BrandResource
     *
     * Use Cases:
     * - Viewing brand associations for a category
     * - Category detail page showing associated brands
     * - Brand-category relationship management
     *
     * @param  Request  $request  HTTP request
     * @param  Category  $category  Category model (route model binding)
     * @return JsonResponse Collection of associated brands
     */
    public function getBrandsByCategory(Request $request, Category $category)
    {
        // Verify category belongs to user's branch
        if ($request->user()->branch_id && $category->branch_id !== $request->user()->branch_id) {
            return $this->notFoundResponse('Category not found in your branch');
        }

        $brands = $category->brands()
            ->where('brands.branch_id', $request->user()->branch_id)
            ->get()
            ->map(fn ($b) => (new BrandResource($b))->toArray($request));

        return $this->successResponse($brands, 'Brands for category retrieved successfully');
    }

    /**
     * Associate a brand with a category
     *
     * Creates M:N association between brand and category via junction table.
     * Enables multi-brand categories (category can belong to multiple brands).
     *
     * Multi-Tenancy:
     * - Both brand and category must belong to user's branch
     * - Junction record includes branch_id and business_id
     * - Enforces branch-level isolation
     *
     * Validation:
     * - brand_id: Required, must exist in user's branch
     * - category_id: Required, must exist in user's branch
     * - Duplicate check: Prevents re-associating already linked brand-category
     *
     * Business Rules:
     * - Brand and category must be from same branch
     * - Cannot create duplicate associations
     * - Association immediately visible in category.brands queries
     * - Enables cross-brand product organization
     *
     * Use Cases:
     * - Adding category to additional brands
     * - Multi-brand category setup
     * - Expanding product taxonomy across brands
     * - Example: Adding "Milk" category to both "Amul" and "Mother Dairy" brands
     *
     * @param  Request  $request  HTTP request with brand_id and category_id
     * @return JsonResponse Success message
     */
    public function associateBrandCategory(Request $request)
    {
        $this->authorize('manageAssociations', Brand::class);

        $request->validate([
            'brand_id' => 'required|uuid|exists:brands,id',
            'category_id' => 'required|uuid|exists:categories,id',
        ]);

        // Verify brand and category belong to the user's branch
        // (resolved via the portal-aware resolver: portal owners carry no
        // branch_id on their user row and select their branch via context)
        $branchId = $this->getBranchId($request);

        $brand = Brand::where('id', $request->brand_id)
            ->where('branch_id', $branchId)
            ->first();

        $category = Category::where('id', $request->category_id)
            ->where('branch_id', $branchId)
            ->first();

        if (! $brand || ! $category) {
            return $this->notFoundResponse('Brand or category not found in your branch');
        }

        // Check if already associated
        if ($category->brands()->where('brands.id', $brand->id)->exists()) {
            return $this->validationErrorResponse(
                ['association' => ['Brand is already associated with this category']]
            );
        }

        // Create association
        // Using BrandCategory::create() instead of attach() to trigger audit trail
        BrandCategory::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'branch_id' => $branchId,
            'business_id' => $this->getBusinessId($request, $branchId),
        ]);

        return $this->createdResponse(null, 'Brand associated with category successfully');
    }

    /**
     * Remove association between brand and category
     *
     * Removes M:N association between brand and category.
     * Validates no products exist before allowing dissociation.
     *
     * Multi-Tenancy:
     * - Both brand and category must belong to user's branch
     * - Only removes association for specified brand-category pair
     *
     * Validation:
     * - brand_id: Required, must exist in user's branch
     * - category_id: Required, must exist in user's branch
     * - Product existence check: Prevents breaking taxonomy with existing products
     *
     * Pre-Dissociation Validation:
     * - Checks if any subcategories under this category have products
     * - If products exist, dissociation blocked with error message
     * - Prevents orphaning products (products would lose brand reference)
     *
     * Business Rules:
     * - Cannot dissociate if category has products (via subcategories)
     * - Must move/delete products first before dissociating
     * - Safe to dissociate if category has no products yet
     * - Junction record deleted from brand_category table
     *
     * Use Cases:
     * - Removing category from brands during reorganization
     * - Fixing incorrect brand-category associations
     * - Simplifying taxonomy structure
     * - Consolidating brands
     *
     * Note: If category becomes brandless (no brand associations), it becomes inaccessible
     * in brand-filtered queries but still exists in database.
     *
     * @param  Request  $request  HTTP request with brand_id and category_id
     * @return JsonResponse Success message or validation error
     */
    public function dissociateBrandCategory(Request $request)
    {
        $this->authorize('manageAssociations', Brand::class);

        $request->validate([
            'brand_id' => 'required|uuid|exists:brands,id',
            'category_id' => 'required|uuid|exists:categories,id',
        ]);

        // Branch resolved via the portal-aware resolver (portal owners select
        // their branch through context rather than via a user row branch_id)
        $branchId = $this->getBranchId($request);

        $brand = Brand::where('id', $request->brand_id)
            ->where('branch_id', $branchId)
            ->first();

        $category = Category::where('id', $request->category_id)
            ->where('branch_id', $branchId)
            ->first();

        if (! $brand || ! $category) {
            return $this->notFoundResponse('Brand or category not found in your branch');
        }

        // Check if products exist under this brand-category combination
        $hasProducts = Subcategory::where('category_id', $category->id)
            ->whereHas('productVariants')
            ->exists();

        if ($hasProducts) {
            return $this->validationErrorResponse(
                ['association' => ['Cannot remove association - products exist under subcategories in this category']]
            );
        }

        // Check if this is the last brand association
        $brandCount = $category->brands()->count();
        if ($brandCount <= 1) {
            return $this->validationErrorResponse(
                ['association' => ['Cannot remove the last brand. Category must belong to at least one brand.']]
            );
        }

        // Delete association using BrandCategory model to trigger audit trail
        // Must use first()->delete() instead of query delete() to trigger model events
        $brandCategory = BrandCategory::where('brand_id', $brand->id)
            ->where('category_id', $category->id)
            ->first();

        if ($brandCategory) {
            $brandCategory->delete();
        }

        return $this->successResponse(null, 'Brand dissociated from category successfully');
    }

    /**
     * Generate a unique SKU from brand + subcategory + content quantity + content unit
     * NOTE: Since categories now have many brands, SKU uses category name instead
     */
    private function generateSku(string $subcategoryId, float $contentQuantity, string $contentUnit): string
    {
        $subcategory = Subcategory::with(['category'])->findOrFail($subcategoryId);
        $categoryName = $subcategory->category?->name ?? 'CAT';
        $subName = $subcategory->name ?? 'PRODUCT';

        $catPart = $this->skuPart($categoryName);
        $subPart = $this->skuPart($subName);

        // Map content unit to short
        $unitMap = [
            'liter' => 'L',
            'milliliter' => 'ML',
            'kilogram' => 'KG',
            'gram' => 'G',
        ];
        $unitShort = $unitMap[$contentUnit] ?? strtoupper($contentUnit);

        // Normalize quantity: keep up to 3 decimals, trim trailing zeros
        $qty = rtrim(rtrim(number_format($contentQuantity, 3, '.', ''), '0'), '.');
        if ($qty === '') {
            $qty = '0';
        }

        $base = trim($catPart.'-'.$subPart.'-'.$qty.$unitShort, '-');
        $base = $base !== '' ? $base : 'SKU';

        // Ensure uniqueness, append -001, -002, ... if needed
        $sku = substr($base, 0, 100);
        $i = 1;
        while (ProductVariant::where('sku', $sku)->exists()) {
            $suffix = '-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $sku = substr($base, 0, 100 - strlen($suffix)).$suffix;
            $i++;
            if ($i > 999) { // fallback
                $sku = substr($base, 0, 92).'-'.substr(strtoupper(bin2hex(random_bytes(4))), 0, 7);
                break;
            }
        }

        return $sku;
    }

    /**
     * Normalize a string to an uppercase SKU segment with hyphens
     */
    private function skuPart(string $text): string
    {
        $upper = strtoupper($text);
        // Replace non-alphanumeric with hyphens, collapse multiples, trim
        $part = preg_replace('/[^A-Z0-9]+/', '-', $upper);
        $part = preg_replace('/-+/', '-', $part);

        return trim($part, '-');
    }
}
