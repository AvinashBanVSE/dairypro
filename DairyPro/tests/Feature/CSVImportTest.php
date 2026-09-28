<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;

class CSVImportTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        
        $this->branch = $this->createBranch(['code' => 'MAIN']);
        $this->user = $this->createUser($this->branch, ['manager']);
        
        $this->actingAsUser($this->user);
    }

    #[Test]
    public function csv_validation_returns_errors_for_invalid_data()
    {
        // Create CSV with errors
        $csvContent = "name,phone,address,branch_code,customer_type\n";
        $csvContent .= "Valid Customer,9876543210,123 Street,MAIN,retail\n";
        $csvContent .= ",9876543211,456 Avenue,MAIN,retail\n"; // Missing name
        $csvContent .= "Another Customer,12345,789 Road,MAIN,retail\n"; // Invalid phone
        $csvContent .= "Third Customer,9876543212,999 Lane,INVALID,retail\n"; // Invalid branch

        $file = UploadedFile::fake()->createWithContent('customers.csv', $csvContent);

        $response = $this->postJson('/api/v1/customers/import/validate', [
            'file' => $file,
        ]);

        $response->assertStatus(200)
                ->assertJsonPath('data.valid', false)
                ->assertJsonPath('data.total_rows', 4)
                ->assertJsonPath('data.valid_rows', 1);

        $errors = $response->json('data.errors');
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Row 3', $errors[0]); // Missing name
        $this->assertStringContainsString('Row 4', $errors[1]); // Invalid phone
        $this->assertStringContainsString('Row 5', $errors[2]); // Invalid branch
    }

    #[Test]
    public function csv_validation_passes_for_valid_data()
    {
        $csvContent = "name,phone,address,branch_code,customer_type\n";
        $csvContent .= "Ram Kumar,9876543210,123 Street,MAIN,retail\n";
        $csvContent .= "Priya Sharma,9876543211,456 Avenue,MAIN,wholesale\n";

        $file = UploadedFile::fake()->createWithContent('customers.csv', $csvContent);

        $response = $this->postJson('/api/v1/customers/import/validate', [
            'file' => $file,
        ]);

        $response->assertStatus(200)
                ->assertJsonPath('data.valid', true)
                ->assertJsonPath('data.total_rows', 2)
                ->assertJsonPath('data.valid_rows', 2)
                ->assertJsonPath('data.invalid_rows', 0);

        $errors = $response->json('data.errors');
        $this->assertEmpty($errors);
    }

    #[Test]
    public function csv_import_creates_customers_after_validation()
    {
        $csvContent = "name,phone,address,branch_code,customer_type,alternate_phone\n";
        $csvContent .= "Ram Kumar,9876543210,123 Street Mumbai,MAIN,retail,9876543299\n";
        $csvContent .= "Priya Sharma,9876543211,456 Avenue Mumbai,MAIN,wholesale,\n";

        $file = UploadedFile::fake()->createWithContent('customers.csv', $csvContent);

        $response = $this->postJson('/api/v1/customers/import', [
            'file' => $file,
        ]);

        $response->assertStatus(201)
                ->assertJsonPath('data.imported', 2)
                ->assertJsonPath('data.skipped', 0);

        // Verify customers created
        $this->assertDatabaseHas('customers', [
            'name' => 'Ram Kumar',
            'phone' => '9876543210',
            'branch_id' => $this->branch->id,
        ]);

        $this->assertDatabaseHas('customers', [
            'name' => 'Priya Sharma',
            'phone' => '9876543211',
            'customer_type' => 'wholesale',
        ]);
    }

    #[Test]
    public function csv_import_skips_duplicate_phone_numbers()
    {
        // Create existing customer
        $this->createCustomer($this->branch, [
            'phone' => '9876543210',
        ]);

        $csvContent = "name,phone,address,branch_code,customer_type\n";
        $csvContent .= "Ram Kumar,9876543210,123 Street,MAIN,retail\n"; // Duplicate
        $csvContent .= "Priya Sharma,9876543211,456 Avenue,MAIN,retail\n"; // New

        $file = UploadedFile::fake()->createWithContent('customers.csv', $csvContent);

        $response = $this->postJson('/api/v1/customers/import', [
            'file' => $file,
        ]);

        $response->assertStatus(201)
                ->assertJsonPath('data.imported', 1)
                ->assertJsonPath('data.skipped', 1);

        // Only new customer should be created
        $count = Customer::where('phone', '9876543210')->count();
        $this->assertEquals(1, $count); // Still only 1 (not duplicated)
    }

    #[Test]
    public function csv_import_auto_generates_customer_codes()
    {
        $csvContent = "name,phone,address,branch_code,customer_type\n";
        $csvContent .= "Customer One,9876543210,Address 1,MAIN,retail\n";
        $csvContent .= "Customer Two,9876543211,Address 2,MAIN,retail\n";

        $file = UploadedFile::fake()->createWithContent('customers.csv', $csvContent);

        $response = $this->postJson('/api/v1/customers/import', [
            'file' => $file,
        ]);

        $response->assertStatus(201);

        // Verify customer codes generated
        $customer1 = Customer::where('phone', '9876543210')->first();
        $customer2 = Customer::where('phone', '9876543211')->first();

        $this->assertNotNull($customer1->customer_code);
        $this->assertNotNull($customer2->customer_code);
        $this->assertNotEquals($customer1->customer_code, $customer2->customer_code);
    }

    #[Test]
    public function csv_addresses_stored_as_plain_text()
    {
        $csvContent = "name,phone,address,branch_code,customer_type\n";
        $csvContent .= "Ram Kumar,9876543210,123 Main Street Mumbai Maharashtra 400001,MAIN,retail\n";

        $file = UploadedFile::fake()->createWithContent('customers.csv', $csvContent);

        $response = $this->postJson('/api/v1/customers/import', [
            'file' => $file,
        ]);

        $response->assertStatus(201);

        // Verify address stored as plain text (no geocoding during import)
        $customer = Customer::where('phone', '9876543210')->first();
        $this->assertEquals('123 Main Street Mumbai Maharashtra 400001', $customer->address);

        // Geo columns exist but are not populated by CSV import
        $this->assertNull($customer->latitude);
        $this->assertNull($customer->longitude);
    }

    #[Test]
    public function can_download_csv_template()
    {
        $response = $this->get('/api/v1/customers/import/template');

        $response->assertStatus(200)
                ->assertHeader('Content-Disposition');

        // Check Content-Type header (may include charset)
        $contentType = $response->headers->get('Content-Type');
        $this->assertStringContainsString('text/csv', $contentType);

        $content = $response->getContent();
        $this->assertStringContainsString('name,phone,address,branch_code', $content);
    }

    #[Test]
    public function csv_validation_detects_missing_required_fields()
    {
        $csvContent = "name,phone,address,branch_code\n";
        $csvContent .= "Ram Kumar,,123 Street,MAIN\n"; // Missing phone
        $csvContent .= "Priya Sharma,9876543211,,MAIN\n"; // Missing address

        $file = UploadedFile::fake()->createWithContent('customers.csv', $csvContent);

        $response = $this->postJson('/api/v1/customers/import/validate', [
            'file' => $file,
        ]);

        $response->assertStatus(200)
                ->assertJsonPath('data.valid', false);

        $errors = $response->json('data.errors');
        $this->assertNotEmpty($errors);
    }
}
