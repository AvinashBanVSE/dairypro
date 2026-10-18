<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Http\Traits\ApiResponse;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Accounting\InvoiceGeneratorService;
use App\Services\Accounting\LedgerService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * PaymentController - Customer payment recording and tracking
 *
 * Handles payment transactions, customer ledger integration, and invoice settlement.
 * Supports prepaid advances and direct invoice payments.
 *
 * Features: Multiple payment methods, ledger integration, invoice allocation, outstanding tracking.
 * Authorization: Counter staff record, accountants verify, managers manage.
 * Multi-Tenancy: Branch-scoped via business_id and branch_id.
 *
 * @see App\Services\Accounting\LedgerService
 * @see App\Policies\PaymentPolicy
 */
class PaymentController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private LedgerService $ledgerService,
        private InvoiceGeneratorService $invoiceService
    ) {}

    /**
     * Get branch ID based on user role and context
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
     * Record customer payment with ledger and invoice integration
     *
     * Records payment transaction, updates customer ledger, and optionally applies to invoice.
     * Supports both prepaid advances and direct invoice payments.
     *
     * Authorization:
     * - Uses create policy (PaymentPolicy::create)
     * - Portal Owner: Can record for any branch
     * - Business Owner: Can record for any branch in their business
     * - Manager: Can record for their branch
     * - Accountant: Can record for their branch
     * - Counter Staff: Can record for their branch
     *
     * Validation:
     * - customer_id: Required, UUID, must exist
     * - amount: Required, numeric, min 0.01
     * - payment_method: Required, enum (cash, card, upi, bank_transfer, cheque)
     * - payment_date: Optional, date, must be <= today (defaults to today)
     * - reference_number: Optional, string, max 100 (cheque number, transaction ID)
     * - notes: Optional, string, max 500 characters
     * - is_prepaid: Optional, boolean (marks as prepaid advance)
     * - invoice_id: Optional, UUID (apply payment to specific invoice)
     *
     * Payment Types:
     *
     * PREPAID ADVANCE (is_prepaid=true):
     * - Customer pays in advance without specific invoice
     * - Credits customer ledger (negative balance)
     * - Used for subsequent deliveries
     * - Common in subscription-based businesses
     *
     * INVOICE PAYMENT (is_prepaid=false, default):
     * - Payment against deliveries/invoices
     * - Credits customer ledger (reduces outstanding)
     * - If invoice_id provided, applies to specific invoice
     * - Updates invoice paid_amount and balance
     *
     * Transaction Processing:
     * 1. Create payment record in payments table
     * 2. Record in ledger:
     *    - Prepaid: LedgerService::recordPrepaidAdvance()
     *    - Regular: LedgerService::recordPayment()
     * 3. If invoice_id provided:
     *    - InvoiceService::recordInvoicePayment()
     *    - Updates invoice paid_amount
     *    - Updates invoice status if fully paid
     * 4. Update customer.current_balance
     *
     * Transaction Safety:
     * - Wrapped in DB transaction
     * - Ensures atomicity (payment + ledger + invoice all succeed or all rollback)
     * - Prevents partial updates on failure
     *
     * Auto-Set Fields:
     * - business_id: From authenticated user
     * - branch_id: From context or user's branch
     * - recorded_by: Authenticated user ID (audit trail)
     * - payment_date: Defaults to today if not provided
     *
     * Multi-Tenancy:
     * - Uses getBranchId() for context-aware branch selection
     * - Cannot record payment for customer in different branch
     *
     * Use Cases:
     * - Customer pays cash at counter
     * - Record online payment received
     * - Record bank transfer
     * - Customer prepays for upcoming deliveries
     * - Partial invoice payment
     * - Full invoice settlement
     *
     * @param  Request  $request  HTTP request with payment details
     * @return \Illuminate\Http\JsonResponse Created payment resource (201)
     *
     * @throws \Illuminate\Validation\ValidationException if validation fails
     *
     * @see LedgerService::recordPayment()
     * @see LedgerService::recordPrepaidAdvance()
     * @see InvoiceGeneratorService::recordInvoicePayment()
     */
    public function store(Request $request)
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        // Authorize - check if user can create payments
        $this->authorize('create', Payment::class);

        $validator = Validator::make($request->all(), [
            'customer_id' => 'required|uuid|exists:customers,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => ['required', PaymentMethod::validationRule()],
            'payment_date' => 'date|before_or_equal:today',
            'reference_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
            'is_prepaid' => 'boolean',
            'invoice_id' => 'nullable|uuid|exists:invoices,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branchId = $this->getBranchId($request);

        // Audit M4: the customer must belong to the branch (and, when the actor
        // has one, to the same business) that the payment is being recorded for.
        $customer = Customer::find($request->customer_id);
        if (! $customer || $customer->branch_id !== $branchId) {
            return $this->forbiddenResponse('Customer does not belong to the selected branch');
        }
        $user = $request->user();
        if ($user->business_id && $customer->business_id !== $user->business_id) {
            return $this->forbiddenResponse('Customer does not belong to your business');
        }

        // Audit H1: an invoice payment must be applied to an invoice of the SAME
        // customer in the SAME branch — never to another customer's invoice.
        if ($request->invoice_id) {
            $invoice = Invoice::find($request->invoice_id);
            if (! $invoice
                || $invoice->customer_id !== $request->customer_id
                || $invoice->branch_id !== $branchId) {
                return $this->forbiddenResponse('Invoice does not belong to this customer');
            }
        }

        try {
            $payment = DB::transaction(function () use ($request, $branchId) {
                $payment = Payment::create([
                    'business_id' => $request->user()->business_id,
                    'branch_id' => $branchId,
                    'customer_id' => $request->customer_id,
                    'amount' => $request->amount,
                    'payment_method' => $request->payment_method,
                    'payment_date' => $request->payment_date ?? now()->toDateString(),
                    'reference_number' => $request->reference_number,
                    'notes' => $request->notes,
                    'recorded_by' => auth()->id(),
                ]);

                // Record in ledger
                if ($request->boolean('is_prepaid', false)) {
                    $this->ledgerService->recordPrepaidAdvance(
                        $request->customer_id,
                        $payment->id,
                        (float) $request->amount,
                        \Carbon\Carbon::parse($payment->payment_date)
                    );
                } else {
                    $this->ledgerService->recordPayment(
                        $request->customer_id,
                        $payment->id,
                        (float) $request->amount,
                        \Carbon\Carbon::parse($payment->payment_date)
                    );
                }

                // If specific invoice provided, record against it
                if ($request->invoice_id) {
                    $this->invoiceService->recordInvoicePayment(
                        $request->invoice_id,
                        (float) $request->amount,
                        $payment->id
                    );
                }

                return $payment;
            });
        } catch (\App\Exceptions\InvoiceGenerationException $e) {
            return $this->errorResponse($e->getMessage(), 400);
        }

        return $this->createdResponse(
            new PaymentResource($payment->load(['customer'])),
            'Payment recorded successfully'
        );
    }

    /**
     * Get customer payments list with filtering
     *
     * Retrieves paginated list of payment transactions for the branch.
     * Supports portal summary mode for aggregated payment data.
     *
     * Authorization:
     * - Portal Owner: Can view payments (context-dependent)
     * - Business Owner: Can view payments in their business
     * - Manager: Can view payments from their branch
     * - Accountant: Can view payments from their branch
     *
     * Modes:
     * - Portal Mode: No business selected → getPortalPaymentSummary()
     * - Business Mode: Business selected, no branch → getPortalPaymentSummary($businessId)
     * - Branch Mode: Both selected or user is staff → normal paginated list
     *
     * Multi-Tenancy:
     * - Uses getBranchId() for context-aware branch
     * - Automatically filtered by branch_id
     *
     * Filters:
     * - customer_id: Optional, UUID - filter by specific customer
     * - date_from: Optional, date - payments >= this date
     * - date_to: Optional, date - payments <= this date
     * - payment_method: Optional, enum (cash, card, upi, etc.)
     *
     * Relationships Loaded:
     * - customer: Payment customer details
     *
     * Sorting:
     * - Ordered by payment_date DESC (most recent first)
     *
     * Pagination:
     * - 20 records per page (hardcoded)
     *
     * Use Cases:
     * - Payment history review
     * - Daily payment summary
     * - Customer payment tracking
     * - Reconciliation with bank statements
     * - Cash collection report
     *
     * @param  Request  $request  HTTP request with filter parameters
     * @return \Illuminate\Http\JsonResponse Paginated list of payments or portal summary
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');

        // MODE 1: Portal Mode (portal owner, no business selected)
        if ($user->hasRole('portal_owner') && ! $businessId) {
            return $this->getPortalPaymentSummary($request);
        }

        // MODE 2: Business Mode (portal/business owner, business selected, no branch)
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner'))
            && $businessId && ! $branchId) {
            return $this->getPortalPaymentSummary($request, $businessId);
        }

        // MODE 3: Branch Mode - normal query
        $branchId = $this->getBranchId($request);

        $query = Payment::query()
            ->where('branch_id', $branchId)
            ->with(['customer']);

        // Optional filters
        if ($request->has('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->has('date_from')) {
            $query->whereDate('payment_date', '>=', $request->date_from);
        }

        if ($request->has('date_to')) {
            $query->whereDate('payment_date', '<=', $request->date_to);
        }

        if ($request->has('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        $payments = $query->orderBy('payment_date', 'DESC')
            ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            \App\Http\Resources\PaymentResource::collection($payments)->response()->getData(true),
            'Payments retrieved successfully'
        );
    }

    /**
     * Get portal-level payment summary
     *
     * Returns aggregated payment data grouped by business and branch.
     * Includes payment method breakdown and totals.
     *
     * @param  string|null  $businessId  Optional business UUID filter
     * @return \Illuminate\Http\JsonResponse
     */
    private function getPortalPaymentSummary(Request $request, ?string $businessId = null)
    {
        try {
            $query = \DB::table('branches as b')
                ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
                ->leftJoin('payments as p', function ($join) {
                    $join->on('b.id', '=', 'p.branch_id');
                })
                ->select([
                    'bus.id as business_id',
                    'bus.business_name',
                    'bus.business_code',
                    'b.id as branch_id',
                    'b.name as branch_name',
                    'b.code as branch_code',
                    \DB::raw('COUNT(p.id) as total_payments'),
                    \DB::raw('COALESCE(SUM(p.amount), 0) as total_amount'),
                    \DB::raw('COALESCE(SUM(CASE WHEN p.payment_method = \'cash\' THEN p.amount ELSE 0 END), 0) as cash_amount'),
                    \DB::raw('COALESCE(SUM(CASE WHEN p.payment_method = \'upi\' THEN p.amount ELSE 0 END), 0) as upi_amount'),
                    \DB::raw('COALESCE(SUM(CASE WHEN p.payment_method = \'card\' THEN p.amount ELSE 0 END), 0) as credit_card_amount'),
                    \DB::raw('COALESCE(SUM(CASE WHEN p.payment_method = \'bank_transfer\' THEN p.amount ELSE 0 END), 0) as bank_transfer_amount'),
                    \DB::raw('COALESCE(SUM(CASE WHEN p.payment_method = \'cheque\' THEN p.amount ELSE 0 END), 0) as check_amount'),
                    \DB::raw('COALESCE(SUM(CASE WHEN p.payment_date = CURRENT_DATE THEN p.amount ELSE 0 END), 0) as today_amount'),
                ]);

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
                    'total_payments' => $summary->sum('total_payments'),
                    'total_amount' => $summary->sum('total_amount'),
                    'cash_amount' => $summary->sum('cash_amount'),
                    'upi_amount' => $summary->sum('upi_amount'),
                    'credit_card_amount' => $summary->sum('credit_card_amount'),
                    'bank_transfer_amount' => $summary->sum('bank_transfer_amount'),
                    'check_amount' => $summary->sum('check_amount'),
                    'today_amount' => $summary->sum('today_amount'),
                ],
            ], 'Portal-level payment summary');
        } catch (\Exception $e) {
            return $this->errorResponse('Failed to retrieve payment summary', 500);
        }
    }

    /**
     * Get customer outstanding invoices
     *
     * Retrieves list of invoices for a customer that still have balance due.
     *
     * @param  Customer  $customer  Customer model (route binding)
     * @return \Illuminate\Http\JsonResponse Outstanding invoices
     */
    public function outstandingInvoices(Customer $customer)
    {
        $invoices = Invoice::query()
            ->where('customer_id', $customer->id)
            ->where('balance', '>', 0)
            ->where('status', '!=', 'paid')
            ->orderBy('due_date')
            ->get();

        return $this->successResponse(
            \App\Http\Resources\InvoiceResource::collection($invoices),
            'Outstanding invoices retrieved successfully'
        );
    }

    /**
     * Get customers with outstanding balances
     *
     * Retrieves list of customers who owe money (for collections).
     *
     * Authorization:
     * - Implicit via policy
     *
     * Data Source:
     * - LedgerService::getCustomersWithOutstandingBalances()
     * - Calculates from ledger entries
     * - Real-time balance calculation
     *
     * Response:
     * - Array of customers with balance > 0
     * - Includes customer details and outstanding amount
     *
     * Use Cases:
     * - Accounts receivable dashboard
     * - Collection prioritization
     * - Payment follow-up list
     *
     * @return \Illuminate\Http\JsonResponse Customers with outstanding
     *
     * @see LedgerService::getCustomersWithOutstandingBalances()
     */
    public function customersWithOutstanding()
    {
        $customers = $this->ledgerService->getCustomersWithOutstandingBalances();

        return $this->successResponse(
            $customers,
            'Customers with outstanding balances retrieved successfully'
        );
    }

    /**
     * Get payment summary for date range
     *
     * Provides aggregated payment statistics grouped by payment method.
     * Essential for daily/weekly/monthly financial reporting.
     *
     * Authorization:
     * - Implicit via policy (financial staff only)
     *
     * Validation:
     * - date_from: Required, valid date
     * - date_to: Required, valid date, must be >= date_from
     *
     * Multi-Tenancy:
     * - Uses getBranchId() for context-aware branch
     * - Automatically filtered by branch_id
     *
     * Aggregations:
     * - Grouped by payment_method
     * - For each method:
     *   - total_amount: SUM of all payments
     *   - count: Number of payments
     *
     * Summary Totals:
     * - total_amount: Grand total across all methods
     * - total_payments: Total count across all methods
     * - date_range: Confirmation of requested range
     *
     * Response Structure:
     * {
     *   "payments_by_method": [
     *     {"payment_method": "cash", "total_amount": 15000, "count": 45},
     *     {"payment_method": "upi", "total_amount": 8500, "count": 23}
     *   ],
     *   "summary": {
     *     "total_amount": 23500,
     *     "total_payments": 68,
     *     "date_range": {"from": "2024-01-01", "to": "2024-01-31"}
     *   }
     * }
     *
     * Use Cases:
     * - Daily cash reconciliation
     * - Weekly payment report
     * - Monthly financial summary
     * - Payment method analysis
     * - Cash vs digital payment tracking
     *
     * @param  Request  $request  HTTP request with date range
     * @return \Illuminate\Http\JsonResponse Payment summary with aggregations
     *
     * @throws \Illuminate\Validation\ValidationException if validation fails
     */
    public function summary(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branchId = $this->getBranchId($request);
        $payments = Payment::query()
            ->where('branch_id', $branchId)
            ->whereBetween('payment_date', [$request->date_from, $request->date_to])
            ->selectRaw('payment_method, SUM(amount) as total_amount, COUNT(*) as count')
            ->groupBy('payment_method')
            ->get();

        $totalAmount = Payment::query()
            ->where('branch_id', $branchId)
            ->whereBetween('payment_date', [$request->date_from, $request->date_to])
            ->sum('amount');

        $totalCount = Payment::query()
            ->where('branch_id', $branchId)
            ->whereBetween('payment_date', [$request->date_from, $request->date_to])
            ->count();

        return $this->successResponse([
            'payments_by_method' => $payments,
            'summary' => [
                'total_amount' => $totalAmount,
                'total_payments' => $totalCount,
                'date_range' => [
                    'from' => $request->date_from,
                    'to' => $request->date_to,
                ],
            ],
        ], 'Payment summary retrieved successfully');
    }
}
