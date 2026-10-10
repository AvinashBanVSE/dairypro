<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Customer;
use App\Services\Accounting\InvoiceGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * InvoiceController - Monthly customer invoice generation and management
 * 
 * Invoices aggregate monthly deliveries into billing documents.
 * Core financial component integrating delivery data with payment tracking.
 * 
 * Features: Monthly generation, PDF export, payment recording, status tracking.
 * Authorization: Accountants and managers control invoice lifecycle.
 * Multi-Tenancy: Branch-scoped, business_id isolation enforced.
 * 
 * @package App\Http\Controllers\Api
 * @see App\Services\Accounting\InvoiceGeneratorService
 * @see App\Policies\InvoicePolicy
 */
class InvoiceController extends Controller
{
    use ApiResponse;
    public function __construct(
        private InvoiceGeneratorService $invoiceService
    ) {}

    /**
     * Get branch ID based on user role and context
     * 
     * Helper method to determine which branch ID to use for invoice operations.
     * Handles portal owner/business owner context switching.
     * 
     * Logic:
     * - Portal/Business Owners: Use selected branch from context (if available)
     * - Regular Staff: Always use their assigned branch_id
     * 
     * Context Source:
     * - portal_branch_context: Set by HandlePortalOwnerContext middleware
     * - Allows owners to operate in specific branch context
     * 
     * @param Request $request HTTP request with user and context
     * @return string Branch UUID to use for invoice operations
     */
    private function getBranchId(Request $request): string
    {
        $user = $request->user();
        
        // For portal owners and business owners, use selected branch context
        if ($user->hasRole('portal_owner') || $user->hasRole('business_owner')) {
            $branchId = $request->attributes->get('portal_branch_context');
            if ($branchId) {
                return $branchId;
            }
            $paramBranch = $request->input('branch_id');
            if ($paramBranch) {
                return $paramBranch;
            }
            abort(400, 'Branch context required for this operation');
        }
        
        // For regular staff, use their assigned branch
        return $user->branch_id;
    }

    /**
     * Generate monthly invoice for customer
     * 
     * Creates consolidated monthly invoice aggregating all delivered orders for a customer
     * in the specified month. Essential for monthly billing cycle.
     * 
     * Authorization:
     * - Uses create policy (InvoicePolicy::create)
     * - Portal Owner: Can generate for any branch
     * - Business Owner: Can generate for any branch in their business
     * - Manager: Can generate for their branch customers
     * - Accountant: Can generate for their branch customers
     * 
     * Validation:
     * - customer_id: Required, UUID, must exist in customers table
     * - month: Required, format YYYY-MM (e.g., "2024-01")
     * 
     * Security Checks:
     * 1. Policy authorization (can create invoices)
     * 2. Branch ownership verification (customer belongs to user's branch)
     * 3. Returns 403 if customer from different branch
     * 
     * Invoice Generation Process:
     * 1. Find all delivered orders for customer in specified month
     * 2. Calculate total amount from delivery items
     * 3. Apply any adjustments (credits/debits)
     * 4. Create invoice record with line items
     * 5. Set status to 'draft'
     * 6. Generate unique invoice number
     * 
     * Multi-Tenancy:
     * - Validates customer.branch_id matches user's context branch
     * - Critical security check to prevent cross-branch invoice generation
     * - business_id enforced at query level
     * 
     * Invoice Structure:
     * - invoice_number: Auto-generated (format: INV-YYYYMM-XXXXX)
     * - invoice_month: Billing period (YYYY-MM)
     * - customer_id: Customer being invoiced
     * - branch_id: Branch generating invoice
     * - business_id: Business context
     * - total_amount: Sum of all delivery charges
     * - paid_amount: 0.00 (new invoice)
     * - balance: total_amount (unpaid)
     * - status: 'draft'
     * - invoice_items: Line items from deliveries
     * 
     * Use Cases:
     * - End of month billing
     * - Generate statements for customers
     * - Automated invoice generation (scheduled job)
     * - Manual invoice creation for specific month
     * 
     * Important Notes:
     * - Does NOT regenerate if invoice already exists for that month
     * - Service handles duplicate prevention
     * - Invoice can be regenerated if status is 'draft'
     * - Cannot regenerate 'pending' or 'paid' invoices
     * 
     * @param Request $request HTTP request with customer_id and month
     * @return \Illuminate\Http\JsonResponse Created invoice with items (201)
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see InvoiceGeneratorService::generateMonthly() for generation logic
     * @see InvoicePolicy::create() for authorization
     */
    public function generateMonthly(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'required|uuid|exists:customers,id',
            'month' => 'required|date_format:Y-m',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $customer = Customer::findOrFail($request->customer_id);
        
        // Authorize - check if user can create invoices
        $this->authorize('create', Invoice::class);

        // Verify customer belongs to user's branch (critical security check)
        $branchId = $this->getBranchId($request);
        if ($customer->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized: Customer belongs to different branch');
        }

        try {
            $invoice = $this->invoiceService->generateMonthly($customer, $request->month);
        } catch (\App\Exceptions\InvoiceGenerationException $e) {
            return $this->errorResponse($e->getMessage(), 400);
        }

        return $this->createdResponse(
            new InvoiceResource($invoice->load(['customer', 'invoiceItems'])),
            'Invoice generated successfully'
        );
    }

    /**
     * Get invoices list with filtering and pagination
     * 
     * Retrieves paginated list of invoices for the authenticated user's branch context.
     * Supports filtering by customer, month, and status.
     * 
     * Authorization:
     * - Implicit via InvoicePolicy::viewAny
     * - Portal Owner: Can view all invoices (context-dependent)
     * - Business Owner: Can view all invoices in their business
     * - Manager: Can view invoices from their branch
     * - Accountant: Can view invoices from their branch
     * 
     * Multi-Tenancy:
     * - Automatically filtered by branch_id (from getBranchId)
     * - Portal/Business owners use context branch if selected
     * - Regular staff see only their branch invoices
     * 
     * Filters:
     * - customer_id: Optional, UUID - filter by specific customer
     * - month: Optional, YYYY-MM format - filter by billing month
     * - status: Optional, enum (draft, pending, paid, cancelled, overdue)
     * 
     * Sorting:
     * - Ordered by invoice_month DESC (most recent first)
     * 
     * Relationships Loaded:
     * - customer: Invoice customer (eager loaded)
     * 
     * Pagination:
     * - 20 records per page (hardcoded)
     * 
     * Response Structure:
     * {
     *   "data": [{ invoice resources }],
     *   "meta": { pagination info }
     * }
     * 
     * Use Cases:
     * - Invoice listing page
     * - Customer invoice history
     * - Monthly billing review
     * - Outstanding invoices dashboard
     * - Payment collection interface
     * 
     * @param Request $request HTTP request with optional filters
     * @return \Illuminate\Http\JsonResponse Paginated invoice list
     * @see InvoiceResource for response structure
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Invoice::class);

        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // MODE 1: Portal Mode (portal owner, no business selected)
        if ($user->hasRole('portal_owner') && !$businessId) {
            return $this->getPortalInvoiceSummary($request);
        }
        
        // MODE 2: Business Mode (portal/business owner, business selected, no branch)
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) 
            && $businessId && !$branchId) {
            return $this->getPortalInvoiceSummary($request, $businessId);
        }
        
        // MODE 3: Branch Mode - existing logic
        $branchId = $this->getBranchId($request);
        $query = Invoice::query()
            ->with(['customer'])
            ->where('branch_id', $branchId)
            ->orderBy('invoice_month', 'desc');

        if ($request->has('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->has('month')) {
            $query->where('invoice_month', $request->month);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $invoices = $query->paginate(20);

        return $this->successResponse(
            InvoiceResource::collection($invoices)->response()->getData(true),
            'Invoices retrieved successfully'
        );
    }

    /**
     * Get portal-level invoice summary
     * 
     * Returns aggregated invoice data with financial metrics.
     * Includes status breakdown and outstanding amounts.
     * 
     * @param Request $request
     * @param string|null $businessId Optional business UUID filter
     * @return \Illuminate\Http\JsonResponse
     */
    private function getPortalInvoiceSummary(Request $request, ?string $businessId = null)
    {
        $query = \DB::table('branches as b')
            ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
            ->leftJoin('invoices as i', function($join) {
                $join->on('b.id', '=', 'i.branch_id');
            })
            ->select([
                'bus.id as business_id',
                'bus.business_name',
                'bus.business_code',
                'b.id as branch_id',
                'b.name as branch_name',
                'b.code as branch_code',
                \DB::raw('COUNT(i.id) as total_invoices'),
                \DB::raw('SUM(CASE WHEN i.status = \'draft\' THEN 1 ELSE 0 END) as draft'),
                \DB::raw('SUM(CASE WHEN i.status = \'pending\' THEN 1 ELSE 0 END) as pending'),
                \DB::raw('SUM(CASE WHEN i.status = \'paid\' THEN 1 ELSE 0 END) as paid'),
                \DB::raw('SUM(CASE WHEN i.status = \'partially_paid\' THEN 1 ELSE 0 END) as partially_paid'),
                \DB::raw('SUM(CASE WHEN i.status = \'overdue\' THEN 1 ELSE 0 END) as overdue'),
                \DB::raw('SUM(CASE WHEN i.status = \'cancelled\' THEN 1 ELSE 0 END) as cancelled'),
                \DB::raw('SUM(i.total_amount) as total_amount'),
                \DB::raw('SUM(i.paid_amount) as paid_amount'),
                \DB::raw('SUM(i.total_amount - i.paid_amount) as outstanding_amount'),
            ]);
        
        // Filter by business if provided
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
                'total_invoices' => $summary->sum('total_invoices'),
                'draft' => $summary->sum('draft'),
                // removed 'issued' key; 'pending' is the enum-compliant status
                'pending' => $summary->sum('pending'),
                'paid' => $summary->sum('paid'),
                'partially_paid' => $summary->sum('partially_paid'),
                'overdue' => $summary->sum('overdue'),
                'cancelled' => $summary->sum('cancelled'),
                'total_amount' => $summary->sum('total_amount'),
                'paid_amount' => $summary->sum('paid_amount'),
                'outstanding_amount' => $summary->sum('outstanding_amount'),
            ]
        ], 'Portal-level invoice summary');
    }

    /**
     * Get single invoice with complete details and line items
     * 
     * Retrieves full invoice details including customer info and itemized breakdown.
     * 
     * Authorization:
     * - Uses view policy (InvoicePolicy::view)
     * - Portal Owner: Can view any invoice
     * - Business Owner: Can view invoices in their business
     * - Manager/Accountant: Can view invoices from their branch only
     * - Returns 403 if invoice from different branch
     * 
     * Relationships Loaded:
     * - customer: Invoice customer details
     * - invoiceItems: Line items breakdown
     * - invoiceItems.productVariant: Product details for each item
     * 
     * Invoice Details Include:
     * - invoice_number: Unique identifier
     * - invoice_month: Billing period
     * - issued_at: Date invoice was finalized/issued (if pending)
     * - due_date: Payment due date
     * - total_amount: Gross invoice amount
     * - paid_amount: Amount paid so far
     * - balance: Outstanding amount
     * - status: Current status (draft/pending/paid/cancelled/overdue)
     * - customer: Full customer resource
     * - invoice_items: Array of line items with:
     *   - product_variant: Product name, unit
     *   - quantity: Number of deliveries
     *   - unit_price: Price per delivery
     *   - total_amount: Line total
     * 
     * Use Cases:
     * - Invoice detail page
     * - Before payment recording
     * - Customer invoice review
     * - Dispute resolution
     * - PDF generation preparation
     * 
     * @param Invoice $invoice Invoice model (route model binding)
     * @return \Illuminate\Http\JsonResponse Invoice resource with details
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see InvoicePolicy::view() for authorization
     * @see InvoiceResource for response structure
     */
    public function show(Invoice $invoice)
    {
        // Authorize - check if user can view this invoice
        $this->authorize('view', $invoice);
        
        $invoice->load(['customer', 'invoiceItems.productVariant']);

        return $this->successResponse(
            new InvoiceResource($invoice),
            'Invoice retrieved successfully'
        );
    }

    /**
     * Issue invoice - finalize draft
     * 
     * Finalizes draft invoice, setting issue date and changing status to 'pending'.
     * Once finalized, invoice becomes official and can be sent to customer.
     * 
     * Authorization:
     * - Uses update policy (InvoicePolicy::update)
     * - Portal Owner: Can issue any invoice
     * - Business Owner: Can issue any invoice in their business
     * - Manager: Can issue invoices from their branch
     * - Accountant: Can issue invoices from their branch
     * 
     * Status Transition:
     * - draft → pending: Sets issued_at to now
     * - Cannot issue if already pending, paid, or cancelled
     * - Policy prevents updates to paid/cancelled invoices
     * 
     * Issue Process:
     * 1. Verify invoice is in 'draft' status
     * 2. Set issued_at = now
     * 3. Calculate due_date (issued_at + payment_terms days)
     * 4. Change status to 'pending'
     * 5. Log activity
     * 
     * After Issuance:
     * - Invoice can be sent to customer (email/SMS)
     * - Appears in customer statements
     * - Payment can be recorded against it
     * - Cannot be edited (only paid/cancelled)
     * 
     * Use Cases:
     * - Finalize draft invoice
     * - Send to customer for payment
     * - Start payment tracking
     * - Official record creation
     * 
     * @param Invoice $invoice Invoice model (route model binding)
     * @return \Illuminate\Http\JsonResponse Updated invoice resource
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see InvoiceGeneratorService::issueInvoice() for logic
     * @see InvoicePolicy::update() for authorization
     */
    public function issue(Invoice $invoice)
    {
        // Authorize - check if user can update this invoice
        $this->authorize('update', $invoice);

        try {
            $invoice = $this->invoiceService->issueInvoice($invoice->id);
        } catch (\App\Exceptions\InvoiceGenerationException $e) {
            return $this->errorResponse($e->getMessage(), 400);
        }

        return $this->successResponse(
            $invoice->load(['customer']),
            'Invoice finalized successfully'
        );
    }

    /**
     * Record payment against invoice - partial or full payment
     * 
     * Records customer payment against invoice, updating paid_amount and balance.
     * Supports partial payments with automatic status management.
     * 
     * Authorization:
     * - Uses update policy (InvoicePolicy::update)
     * - Portal Owner: Can record payment for any invoice
     * - Business Owner: Can record for any invoice in their business
     * - Manager: Can record for invoices from their branch
     * - Accountant: Can record for invoices from their branch
     * 
     * Validation:
     * - amount: Required, numeric, min 0.01, max invoice.balance
     * - Cannot exceed outstanding balance
     * - Cannot pay already paid invoice (balance = 0)
     * 
     * Payment Processing:
     * 1. Validate payment amount <= invoice.balance
     * 2. Record payment in invoice_payments table
     * 3. Update invoice.paid_amount += payment amount
     * 4. Recalculate invoice.balance = total_amount - paid_amount
     * 5. Update status:
     *    - If balance = 0: status = 'paid'
     *    - If balance > 0: status remains 'pending' or 'overdue'
     * 6. Create ledger entry (credit customer account)
     * 7. Log payment activity
     * 
     * Payment ID:
     * - payment_id: Optional, external payment reference
     * - If not provided: Generates 'manual-{timestamp}'
     * - Links to Payment record if payment system used
     * 
     * Partial Payments:
     * - Supported: Customer can pay in installments
     * - Invoice tracks total paid_amount
     * - Balance automatically calculated
     * - Status updates when fully paid
     * 
     * Financial Integration:
     * - Creates credit entry in customer ledger
     * - Updates customer.current_balance
     * - Links payment to invoice for tracking
     * - Permanent audit trail
     * 
     * Use Cases:
     * - Record cash payment
     * - Record online payment
     * - Record cheque payment
     * - Partial payment recording
     * - Payment reconciliation
     * 
     * @param Request $request HTTP request with payment amount
     * @param Invoice $invoice Invoice model (route model binding)
     * @return \Illuminate\Http\JsonResponse Updated invoice with payment
     * @throws \Illuminate\Validation\ValidationException if amount invalid
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see InvoiceGeneratorService::recordInvoicePayment() for logic
     * @see InvoicePolicy::update() for authorization
     */
    public function recordPayment(Request $request, Invoice $invoice)
    {
        // Authorize - check if user can update this invoice
        $this->authorize('update', $invoice);
        
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01|max:' . $invoice->balance,
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $this->invoiceService->recordInvoicePayment(
                $invoice->id,
                $request->amount,
                $request->payment_id ?? 'manual-' . now()->timestamp
            );
        } catch (\App\Exceptions\InvoiceGenerationException $e) {
            return $this->errorResponse($e->getMessage(), 400);
        }

        $invoice->refresh();

        return $this->successResponse(
            $invoice->load(['customer']),
            'Payment recorded successfully'
        );
    }

    /**
     * Get invoice PDF - downloadable invoice document
     * 
     * Generates professional PDF invoice document for printing or emailing to customer.
     * 
     * Authorization:
     * - Implicit via route policy
     * - Same access as show() - uses InvoicePolicy::download
     * 
     * PDF Content:
     * - Business/Branch information (letterhead)
     * - Invoice number and date
     * - Customer details (name, address, phone)
     * - Itemized list of deliveries
     * - Subtotal, taxes, total
     * - Payment information
     * - Terms and conditions
     * 
     * Relationships Loaded:
     * - customer: Customer details for invoice header
     * - invoiceItems: Line items breakdown
     * - invoiceItems.productVariant: Product names and units
     * 
     * PDF Generation:
     * - Library: Spatie Laravel PDF
     * - Template: resources/views/pdfs/invoice-enhanced.blade.php
     * - Format: A4 paper size
     * - Margins: 10mm on all sides
     * - Filename: invoice-{invoice_number}.pdf
     * 
     * Template Data:
     * - invoice: Full invoice object with relationships
     * - Blade template handles formatting and layout
     * 
     * Response:
     * - Content-Type: application/pdf
     * - Content-Disposition: attachment (triggers download)
     * - Binary PDF data
     * 
     * Use Cases:
     * - Download invoice for records
     * - Email to customer
     * - Print hard copy
     * - Archive for accounting
     * - Legal documentation
     * 
     * Performance:
     * - Synchronous generation (1-2 seconds)
     * - Eager loads relationships to prevent N+1
     * - Chrome/Chromium required serverside
     * 
     * @param Invoice $invoice Invoice model (route model binding)
     * @return \Spatie\LaravelPdf\PdfBuilder PDF download response
     * @see InvoicePolicy::download() for authorization
     */
    public function pdf(Invoice $invoice)
    {
        $invoice->load(['customer', 'invoiceItems.productVariant', 'branch', 'business']);
        
        // Generate PDF using enhanced template
        $pdf = Pdf::view('pdfs.invoice-enhanced', ['invoice' => $invoice])
            ->format('a4')
            ->margins(10, 10, 10, 10)
            ->name('invoice-' . $invoice->invoice_number . '.pdf');
            
        return $pdf;
    }
    

    /**
     * Get all invoices for specific customer
     * 
     * Retrieves paginated list of invoices for a specific customer,
     * useful for customer invoice history and outstanding balance review.
     * 
     * Authorization:
     * - Implicit via route policy
     * - Uses same policy as index() - viewAny
     * 
     * Route Model Binding:
     * - customer: Auto-loaded from route parameter
     * 
     * Filters:
     * - Automatically filtered by customer_id
     * - status: Optional - filter by invoice status
     * 
     * Relationships Loaded:
     * - invoiceItems: Line items for each invoice
     * 
     * Sorting:
     * - Ordered by invoice_month DESC (most recent first)
     * 
     * Pagination:
     * - 20 records per page
     * 
     * Response Structure:
     * {
     *   "data": [{ invoice resources }],
     *   "meta": { pagination info }
     * }
     * 
     * Use Cases:
     * - Customer detail page invoice tab
     * - Customer payment history
     * - Outstanding invoice review
     * - Customer statement preparation
     * - Payment follow-up
     * 
     * @param Customer $customer Customer model (route model binding)
     * @param Request $request HTTP request with optional status filter
     * @return \Illuminate\Http\JsonResponse Paginated customer invoices
     * @see InvoiceResource for response structure
     */
    public function customerInvoices(Customer $customer, Request $request)
    {
        $query = Invoice::query()
            ->where('customer_id', $customer->id)
            ->with(['invoiceItems'])
            ->orderBy('invoice_month', 'desc');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $invoices = $query->paginate(20);

        return $this->successResponse(
            InvoiceResource::collection($invoices)->response()->getData(true),
            'Customer invoices retrieved successfully'
        );
    }
}
