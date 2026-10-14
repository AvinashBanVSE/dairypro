<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

class BusinessProfileTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $businessOwner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = $this->createBranch();
        $this->businessOwner = $this->createUser($this->branch, ['business_owner']);
    }

    #[Test]
    public function business_owner_can_view_business_profile(): void
    {
        Sanctum::actingAs($this->businessOwner);

        $response = $this->getJson('/api/v1/business-profile');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.business_name', $this->branch->business->business_name)
            ->assertJsonPath('data.id', $this->branch->business_id);
    }

    #[Test]
    public function business_owner_can_update_gstin_and_bank_details(): void
    {
        Sanctum::actingAs($this->businessOwner);

        $response = $this->putJson('/api/v1/business-profile', [
            'gstin' => '27ABCDE1234F1Z5',
            'gst_rate' => 5.00,
            'pan' => 'ABCDE1234F',
            'bank_name' => 'HDFC Bank',
            'bank_account_number' => '12345678901234',
            'bank_ifsc' => 'HDFC0123456',
            'upi_id' => 'business@upi',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.gstin', '27ABCDE1234F1Z5')
            ->assertJsonPath('data.gst_rate', 5)
            ->assertJsonPath('data.pan', 'ABCDE1234F')
            ->assertJsonPath('data.bank_name', 'HDFC Bank')
            ->assertJsonPath('data.upi_id', 'business@upi');

        // Bank account number should be masked, not returned in full.
        $response->assertJsonPath('data.bank_account_number_masked', '**********1234');

        // Verify audit log entry
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'business_profile',
            'entity_id' => $this->branch->business_id,
            'action' => 'update',
        ]);
    }

    #[Test]
    public function invalid_gstin_is_rejected(): void
    {
        Sanctum::actingAs($this->businessOwner);

        $response = $this->putJson('/api/v1/business-profile', [
            'gstin' => 'INVALID123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['gstin']);
    }

    #[Test]
    public function invalid_pan_is_rejected(): void
    {
        Sanctum::actingAs($this->businessOwner);

        $response = $this->putJson('/api/v1/business-profile', [
            'pan' => 'INVALIDPAN',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['pan']);
    }

    #[Test]
    public function invalid_ifsc_is_rejected(): void
    {
        Sanctum::actingAs($this->businessOwner);

        $response = $this->putJson('/api/v1/business-profile', [
            'bank_ifsc' => 'INVALID123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['bank_ifsc']);
    }

    #[Test]
    public function unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/business-profile')->assertStatus(401);
    }

    #[Test]
    public function invoice_uses_product_gst_rate_when_business_has_gstin(): void
    {
        $business = $this->branch->business;
        $business->update(['gstin' => '27ABCDE1234F1Z5']);

        $manager = $this->createUser($this->branch, ['manager']);
        $customer = $this->createCustomer($this->branch);

        $product = $this->createProduct(['gst_rate' => 12.00]);
        $this->createPrice($product, $manager);
        $this->createInventory($this->branch, $product, 1000.0);

        Delivery::create([
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        Sanctum::actingAs($manager);

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $customer->id,
            'month' => '2025-06',
        ]);

        $response->assertStatus(201);

        $invoice = DB::table('invoices')
            ->where('customer_id', $customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertNotNull($invoice);
        // Subtotal 120, tax 12% = 14.40, total = 134.40
        $this->assertEquals(120.00, (float) $invoice->total_amount - (float) $invoice->tax_amount);
        $this->assertEquals(14.40, (float) $invoice->tax_amount);
        $this->assertEquals(134.40, (float) $invoice->total_amount);

        $invoiceItem = DB::table('invoice_items')
            ->where('invoice_id', $invoice->id)
            ->first();

        $this->assertNotNull($invoiceItem);
        $this->assertEquals(12.00, (float) $invoiceItem->gst_rate);
        $this->assertEquals(14.40, (float) $invoiceItem->tax_amount);
    }

    #[Test]
    public function invoice_is_tax_free_when_business_has_no_gstin(): void
    {
        $manager = $this->createUser($this->branch, ['manager']);
        $customer = $this->createCustomer($this->branch);

        $product = $this->createProduct(['gst_rate' => 12.00]);
        $this->createPrice($product, $manager);
        $this->createInventory($this->branch, $product, 1000.0);

        Delivery::create([
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        Sanctum::actingAs($manager);

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $customer->id,
            'month' => '2025-06',
        ]);

        $response->assertStatus(201);

        $invoice = DB::table('invoices')
            ->where('customer_id', $customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertNotNull($invoice);
        $this->assertEquals(120.00, (float) $invoice->total_amount);
        $this->assertEquals(0.00, (float) $invoice->tax_amount);
    }

    #[Test]
    public function invoice_uses_business_gst_rate_when_product_rate_is_null(): void
    {
        $business = $this->branch->business;
        $business->update(['gstin' => '27ABCDE1234F1Z5', 'gst_rate' => 5.00]);

        $manager = $this->createUser($this->branch, ['manager']);
        $customer = $this->createCustomer($this->branch);

        $product = $this->createProduct(['gst_rate' => null]);
        $this->createPrice($product, $manager);
        $this->createInventory($this->branch, $product, 1000.0);

        Delivery::create([
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        Sanctum::actingAs($manager);

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $customer->id,
            'month' => '2025-06',
        ]);

        $response->assertStatus(201);

        $invoice = DB::table('invoices')
            ->where('customer_id', $customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertNotNull($invoice);
        $this->assertEquals(6.00, (float) $invoice->tax_amount);
        $this->assertEquals(126.00, (float) $invoice->total_amount);
    }
}
