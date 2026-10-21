<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CodeGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

class CodeGeneratorServiceTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    private CodeGeneratorService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->service = app(CodeGeneratorService::class);
    }

    private function makeBusiness(string $code): Business
    {
        return Business::create([
            'business_name' => 'Anand Dairy',
            'business_code' => $code,
            'contact_person' => 'Ramesh Patil',
            'phone' => '9000000001',
            'business_type' => 'dairy',
            'subscription_plan' => 'standard',
            'subscription_status' => 'active',
            'is_active' => true,
        ]);
    }

    #[Test]
    public function business_code_uses_name_acronym_with_sequence()
    {
        $code = $this->service->businessCode('Anand Dairy');

        $this->assertMatchesRegularExpression('/^AD-\d{3}$/', $code, "got: {$code}");
    }

    #[Test]
    public function business_code_sequences_per_acronym()
    {
        $first = $this->service->businessCode('Anand Dairy');

        Business::create([
            'business_name' => 'Anand Dairy',
            'business_code' => $first,
            'contact_person' => 'A',
            'business_type' => 'dairy',
            'subscription_plan' => 'standard',
            'is_active' => true,
        ]);

        $second = $this->service->businessCode('Anand Dairy');

        $this->assertSame(1, (int) substr($first, -3));
        $this->assertSame(2, (int) substr($second, -3));
    }

    #[Test]
    public function business_code_never_collides_with_existing_rows()
    {
        $this->makeBusiness('AD-001');

        $code = $this->service->businessCode('Anand Dairy');

        $this->assertNotSame('AD-001', $code);
        $this->assertMatchesRegularExpression('/^AD-\d{3}$/', $code);
    }

    #[Test]
    public function branch_code_is_scoped_to_business_with_main_suffix()
    {
        $biz = $this->makeBusiness('AD-001');

        $code = $this->service->branchCode($biz);

        $this->assertSame('AD-001-MAIN-001', $code);
    }

    #[Test]
    public function branch_code_accepts_custom_suffix_and_sequences_per_business()
    {
        $biz = $this->makeBusiness('AD-001');
        $other = $this->makeBusiness('GB-001');

        $first = $this->service->branchCode($biz, 'Extension Counter');
        $firstBranch = Branch::create([
            'business_id' => $biz->id,
            'name' => 'Extension Counter',
            'code' => $first,
            'is_active' => true,
        ]);

        $second = $this->service->branchCode($biz, 'Extension Counter 2');

        Branch::create([
            'business_id' => $other->id,
            'name' => 'Main Branch',
            'code' => $this->service->branchCode($other),
            'is_active' => true,
        ]);
        $otherBranch = $this->service->branchCode($other, 'Main Branch Two');

        $this->assertMatchesRegularExpression('/^AD-001-EC-\d{3}$/', $first, "got: {$first}");
        $this->assertSame('AD-001-EC-002', $second);
        $this->assertSame('GB-001-MAIN-002', $otherBranch);
    }

    #[Test]
    public function customer_and_supplier_codes_are_readable_and_per_business()
    {
        $biz = $this->makeBusiness('AD-001');
        $branch = $this->createBranch(['business_id' => $biz->id]);
        // CustomerObserver writes to customer_history.changed_by (NOT NULL) → provide an actor
        Auth::setUser($this->createUser($branch));

        $c1 = $this->service->customerCode($biz);
        Customer::create([
            'business_id' => $biz->id,
            'branch_id' => $branch->id,
            'customer_code' => $c1,
            'name' => 'Customer One',
            'phone' => '9000000002',
            'customer_type' => 'retail',
            'address' => 'Test Address',
        ]);

        $c2 = $this->service->customerCode($biz);

        $s1 = $this->service->supplierCode($biz);
        Supplier::create([
            'business_id' => $biz->id,
            'branch_id' => $branch->id,
            'supplier_code' => $s1,
            'name' => 'Supplier One',
            'phone' => '9000000003',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
            'address' => 'Test Address',
        ]);

        $s2 = $this->service->supplierCode($biz);

        $this->assertSame('CUST-AD-001-0001', $c1);
        $this->assertSame('CUST-AD-001-0002', $c2);
        $this->assertSame('SUP-AD-001-0001', $s1);
        $this->assertSame('SUP-AD-001-0002', $s2);
    }

    #[Test]
    public function duplicate_supplier_code_is_skipped_by_sequence_lookup()
    {
        $biz = $this->makeBusiness('AD-001');

        // Simulate a manually-entered supplier code that occupies sequence slot 1
        Supplier::create([
            'business_id' => $biz->id,
            'branch_id' => $this->createBranch(['business_id' => $biz->id])->id,
            'supplier_code' => 'SUP-AD-001-0001',
            'name' => 'Manual Supplier',
            'phone' => '9000000099',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
            'address' => 'Test Address',
        ]);

        $code = $this->service->supplierCode($biz);

        $this->assertSame('SUP-AD-001-0002', $code);
    }

    #[Test]
    public function customer_code_skips_existing_rows_after_manual_override()
    {
        $biz = $this->makeBusiness('AD-001');
        // CustomerObserver writes to customer_history.changed_by (NOT NULL) → provide an actor
        Auth::setUser($this->createUser($this->createBranch(['business_id' => $biz->id])));

        Customer::create([
            'business_id' => $biz->id,
            'branch_id' => $this->createBranch(['business_id' => $biz->id])->id,
            'customer_code' => 'CUST-AD-001-0001',
            'name' => 'Manual Customer',
            'phone' => '9000000088',
            'customer_type' => 'retail',
            'address' => 'Test',
        ]);

        $code = $this->service->customerCode($biz);

        $this->assertSame('CUST-AD-001-0002', $code);
    }

    #[Test]
    public function normalizes_name_with_special_characters_to_uppercase()
    {
        $code = $this->service->businessCode('Shri Sant Gajanan Maharaj Dairy');

        $this->assertMatchesRegularExpression('/^SSG-\d{3}$/', $code, "got: {$code}");
    }

    #[Test]
    public function empty_name_falls_back_to_biz()
    {
        $code = $this->service->businessCode();

        $this->assertMatchesRegularExpression('/^BIZ-\d{3}$/', $code, "got: {$code}");
    }
}