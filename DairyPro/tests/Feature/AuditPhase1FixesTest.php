<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression tests for Phase 1 audit fixes:
 * - C1: optional GST billing (applied only when business has GST details)
 * - C2: invoice data source (covered via PDF template wiring)
 * - C3: cross-tenant isolation of the X-Business-Context / X-Branch-Context headers
 */
#[Group('audit-fixes')]
#[Group('phase1')]
class AuditPhase1FixesTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $manager;

    protected Customer $customer;

    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->manager);
        $this->createInventory($this->branch, $this->product, 1000.0);

        $this->actingAsUser($this->manager);
    }

    /**
     * Helper: create one delivered delivery for the test customer.
     */
    private function createDeliveredDelivery(float $unitPrice = 60.00, int $packages = 1): Delivery
    {
        return Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => $packages,
            'unit_price' => $unitPrice,
            'total_amount' => $unitPrice * $packages,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function gst_not_applied_when_business_has_no_gst_details()
    {
        // Business has no GST details (default) -> tax must be zero and
        // total_amount must stay exactly equal to the subtotal (legacy behaviour).
        $this->createDeliveredDelivery(60.00, 2); // subtotal = 120

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ]);

        $response->assertStatus(201);

        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertNotNull($invoice);
        $this->assertEquals(120.00, (float) $invoice->total_amount);
        $this->assertEquals(0.00, (float) $invoice->tax_amount);
        $this->assertNull($invoice->gst_rate);
    }

    #[Test]
    public function gst_applied_when_business_has_gst_details()
    {
        // Register GST details on the business: GSTIN + 5% rate.
        DB::table('businesses')
            ->where('id', $this->branch->business_id)
            ->update([
                'settings' => json_encode([
                    'gstin' => '27ABCDE1234F1Z5',
                    'gst_rate' => 5,
                ]),
            ]);

        $this->createDeliveredDelivery(60.00, 2); // subtotal = 120

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ]);

        $response->assertStatus(201);

        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertNotNull($invoice);
        // tax = 120 * 5% = 6.00; total = 126.00
        $this->assertEquals(6.00, (float) $invoice->tax_amount);
        $this->assertEquals(126.00, (float) $invoice->total_amount);
        $this->assertEquals(5.00, (float) $invoice->gst_rate);
        $this->assertEquals(126.00, (float) $invoice->balance);
    }

    #[Test]
    public function business_owner_cannot_read_other_business_invoices_via_forged_header()
    {
        // Business A has an invoice; business_owner of business B must not see it
        // even when sending X-Business-Context: <business A id>.
        $branchA = $this->branch; // business A (already has invoice data)
        $this->createDeliveredDelivery(60.00, 1);

        $this->actingAsUser($this->manager);
        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        // Business B with its own business_owner.
        $branchB = $this->createBranch();
        $ownerB = $this->createUser($branchB, ['business_owner'], ['phone' => '9899990001']);
        $this->actingAsUser($ownerB); // sets X-Business-Context/X-Branch-Context to business B

        // Enter Business Mode (no branch) and forge the business header to business A.
        $this->withoutHeader('X-Branch-Context');
        $this->withHeader('X-Business-Context', $branchA->business_id);

        $response = $this->getJson('/api/v1/invoices');

        $response->assertStatus(200);

        // Business B has no invoices; even with the forged header the summary must
        // reflect business B only (grand total zero), never business A's invoice.
        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertEquals(0, $response->json('grand_total.total_invoices'));

        // No row may reference business A.
        $businessIds = collect($data)->pluck('business_id')->unique()->values();
        $this->assertFalse(
            $businessIds->contains($branchA->business_id),
            'Forged X-Business-Context leaked another business\'s data'
        );
    }

    #[Test]
    public function business_owner_cannot_use_branch_of_another_business()
    {
        $branchA = $this->branch;

        $branchB = $this->createBranch();
        $ownerB = $this->createUser($branchB, ['business_owner'], ['phone' => '9899990002']);
        $this->actingAsUser($ownerB);

        // Forge only the branch context to a branch of business A.
        $this->withHeader('X-Branch-Context', $branchA->id);

        $response = $this->getJson('/api/v1/invoices');

        // Middleware must reject a branch that does not belong to the user's business.
        $response->assertStatus(403);
    }

    #[Test]
    public function invoice_pdf_template_renders_without_gst_and_without_placeholders()
    {
        // Business has no GST details; ensure the rendered invoice shows the real
        // business name, a plain (tax-free) total, and no placeholder/fake data.
        $this->createDeliveredDelivery(60.00, 2); // subtotal = 120

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        $invoice = \App\Models\Invoice::with(['customer', 'invoiceItems', 'business'])
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->firstOrFail();

        $html = view('pdfs.invoice-enhanced', ['invoice' => $invoice])->render();

        $business = $invoice->business;
        $this->assertStringContainsString($business->business_name, $html);
        $this->assertStringContainsString('₹120.00', $html);
        // No fake GST / placeholder data may leak onto the invoice.
        $this->assertStringNotContainsString('YOUR DAIRY NAME', $html);
        $this->assertStringNotContainsString('12ABCDE1234F1Z5', $html);
        $this->assertStringNotContainsString('yourdairy@upi', $html);
        $this->assertStringNotContainsString('1234567890', $html);
        // GST lines only render when a rate was applied.
        $this->assertStringNotContainsString('GST @', $html);
    }

    #[Test]
    public function invoice_pdf_template_renders_gst_total_matching_system_balance()
    {
        // Register GST details on the business: GSTIN + 5% rate.
        DB::table('businesses')
            ->where('id', $this->branch->business_id)
            ->update([
                'settings' => json_encode([
                    'gstin' => '27ABCDE1234F1Z5',
                    'gst_rate' => 5,
                ]),
            ]);

        $this->createDeliveredDelivery(60.00, 2); // subtotal = 120, tax = 6, total = 126

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        $invoice = \App\Models\Invoice::with(['customer', 'invoiceItems', 'business'])
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->firstOrFail();

        $html = view('pdfs.invoice-enhanced', ['invoice' => $invoice])->render();

        // The PDF must show the exact amount the system tracks (invoice.balance),
        // never the old x1.17 inflated figure.
        $this->assertStringContainsString('GST @ 5%', $html);
        $this->assertStringContainsString('₹6.00', $html);
        $this->assertStringContainsString('₹126.00', $html);
        $this->assertStringNotContainsString('₹147.42', $html); // 126 * 1.17 would be 147.42
        $this->assertStringContainsString($invoice->business->settings['gstin'], $html);
    }
}
