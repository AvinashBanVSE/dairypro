<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Helpers\DateHelper;
use App\Jobs\PopulateBranchDataJob;
use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Setup Multi-Tenant Test Data Command
 *
 * This command orchestrates the complete setup of multi-tenant test data:
 * 1. Creates 3 businesses with unique codes
 * 2. Creates 2 branches per business (6 total)
 * 3. Creates 1 business owner per business (3 total)
 * 4. Dispatches worker jobs to populate each branch with data
 *
 * Usage: php artisan test:multi-tenant-setup
 */
class SetupMultiTenantTestData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'test:multi-tenant-setup 
                            {--fresh : Refresh database before setup}
                            {--sync : Process jobs synchronously instead of queuing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Setup comprehensive multi-tenant test data with 3 businesses, 6 branches, and workers';

    protected array $businessesData = [];

    protected int $jobsDispatched = 0;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('🚀 Starting comprehensive multi-tenant setup...');
        $this->newLine();

        if ($this->option('fresh')) {
            $this->warn('⚠️  Refreshing database...');
            $this->call('migrate:fresh', ['--seed' => true]);
            $this->newLine();
        }

        // Step 1: Create Portal Owner if doesn't exist
        $this->createPortalOwner();

        // Step 2: Create 3 Businesses
        $this->createBusinesses();

        // Step 3: Create Branches (2 per business)
        $this->createBranches();

        // Step 4: Create Business Owners
        $this->createBusinessOwners();

        // Step 5: Dispatch worker jobs for data population
        $this->dispatchWorkerJobs();

        $this->newLine();
        $this->info('✅ Multi-tenant setup complete!');
        $this->newLine();

        $this->displaySummary();

        return Command::SUCCESS;
    }

    protected function createPortalOwner(): void
    {
        $this->info('👤 Creating Portal Owner...');

        $portalOwner = User::where('phone', '7507980750')->first();

        if (! $portalOwner) {
            $portalOwner = User::create([
                'name' => 'Portal Owner',
                'phone' => '7507980750',
                'email' => 'portal@dairypro.com',
                'password' => bcrypt('Avinash@1003'),
                'is_active' => true,
            ]);

            // Ensure portal_owner role exists
            if (! Role::where('name', 'portal_owner')->exists()) {
                Role::create(['name' => 'portal_owner', 'guard_name' => 'web']);
            }

            $portalOwner->assignRole('portal_owner');
            $this->line('  ✓ Portal Owner created: 7507980750');
        } else {
            $this->line('  ℹ Portal Owner already exists');
        }
    }

    protected function createBusinesses(): void
    {
        $this->info('🏢 Creating 3 Businesses...');

        $this->businessesData = [
            [
                'business_name' => 'Golden Dairy Co',
                'business_code' => 'GDC-001',
                'contact_person' => 'Priya Patel',
                'email' => 'priya@goldendairy.com',
                'phone' => '9988776655',
                'address' => 'Golden Plaza, MG Road, Bangalore, Karnataka - 560001',
                'branches' => [
                    [
                        'name' => 'Main Branch',
                        'code' => 'MAIN001',
                        'address' => 'Golden Plaza, MG Road, Bangalore',
                        'phone' => '9988776655',
                        'data' => [
                            'brand' => 'Golden Fresh',
                            'category' => 'Liquid Milk',
                            'subcategory' => 'Full Cream',
                            'products' => [
                                ['name' => 'Golden Full Cream 1L', 'retail_price' => 55, 'wholesale_price' => 50],
                                ['name' => 'Golden Full Cream 500ml', 'retail_price' => 30, 'wholesale_price' => 27],
                            ],
                            'customers' => [
                                ['name' => 'Amit Kumar', 'phone' => '9876501001'],
                                ['name' => 'Sneha Reddy', 'phone' => '9876501002'],
                            ],
                        ],
                    ],
                    [
                        'name' => 'South Branch',
                        'code' => 'SOUTH001',
                        'address' => 'South Wing, Golden Plaza, Jayanagar, Bangalore',
                        'phone' => '9988776656',
                        'data' => [
                            'brand' => 'Golden Premium',
                            'category' => 'Flavored Milk',
                            'subcategory' => 'Chocolate',
                            'products' => [
                                ['name' => 'Golden Chocolate 200ml', 'retail_price' => 25, 'wholesale_price' => 22],
                                ['name' => 'Golden Chocolate 500ml', 'retail_price' => 60, 'wholesale_price' => 55],
                            ],
                            'customers' => [
                                ['name' => 'Raj Sharma', 'phone' => '9876501003'],
                                ['name' => 'Anita Desai', 'phone' => '9876501004'],
                            ],
                        ],
                    ],
                ],
                'owner' => [
                    'name' => 'Priya Patel',
                    'phone' => '9988776655',
                    'email' => 'priya@goldendairy.com',
                    'password' => 'Priya@123',
                ],
            ],
            [
                'business_name' => 'Fresh Valley Farms',
                'business_code' => 'FVF-001',
                'contact_person' => 'Vikram Singh',
                'email' => 'vikram@freshvalley.com',
                'phone' => '9988771122',
                'address' => 'Valley Road, Pune, Maharashtra - 411001',
                'branches' => [
                    [
                        'name' => 'North Branch',
                        'code' => 'NORTH001',
                        'address' => 'North Valley Road, Pune',
                        'phone' => '9988771123',
                        'data' => [
                            'brand' => 'Valley Fresh',
                            'category' => 'Curd Products',
                            'subcategory' => 'Plain Curd',
                            'products' => [
                                ['name' => 'Valley Plain Curd 500g', 'retail_price' => 40, 'wholesale_price' => 36],
                                ['name' => 'Valley Plain Curd 1kg', 'retail_price' => 75, 'wholesale_price' => 70],
                            ],
                            'customers' => [
                                ['name' => 'Pradeep Joshi', 'phone' => '9876502001'],
                                ['name' => 'Meera Nair', 'phone' => '9876502002'],
                            ],
                        ],
                    ],
                    [
                        'name' => 'East Branch',
                        'code' => 'EAST001',
                        'address' => 'East Valley Road, Pune',
                        'phone' => '9988771124',
                        'data' => [
                            'brand' => 'Valley Premium',
                            'category' => 'Paneer',
                            'subcategory' => 'Fresh Paneer',
                            'products' => [
                                ['name' => 'Valley Fresh Paneer 200g', 'retail_price' => 80, 'wholesale_price' => 75],
                                ['name' => 'Valley Fresh Paneer 500g', 'retail_price' => 190, 'wholesale_price' => 180],
                            ],
                            'customers' => [
                                ['name' => 'Suresh Patel', 'phone' => '9876502003'],
                                ['name' => 'Kavita Rao', 'phone' => '9876502004'],
                            ],
                        ],
                    ],
                ],
                'owner' => [
                    'name' => 'Vikram Singh',
                    'phone' => '9988771122',
                    'email' => 'vikram@freshvalley.com',
                    'password' => 'Vikram@123',
                ],
            ],
            [
                'business_name' => 'Pure Milk Enterprises',
                'business_code' => 'PME-001',
                'contact_person' => 'Ramesh Iyer',
                'email' => 'ramesh@puremilk.com',
                'phone' => '9988773344',
                'address' => 'Industrial Estate, Chennai, Tamil Nadu - 600001',
                'branches' => [
                    [
                        'name' => 'Central Branch',
                        'code' => 'CENTRAL001',
                        'address' => 'Central Industrial Estate, Chennai',
                        'phone' => '9988773345',
                        'data' => [
                            'brand' => 'Pure Gold',
                            'category' => 'Ghee',
                            'subcategory' => 'Cow Ghee',
                            'products' => [
                                ['name' => 'Pure Cow Ghee 500ml', 'retail_price' => 450, 'wholesale_price' => 430],
                                ['name' => 'Pure Cow Ghee 1L', 'retail_price' => 880, 'wholesale_price' => 850],
                            ],
                            'customers' => [
                                ['name' => 'Ganesh Kumar', 'phone' => '9876503001'],
                                ['name' => 'Lakshmi Menon', 'phone' => '9876503002'],
                            ],
                        ],
                    ],
                    [
                        'name' => 'West Branch',
                        'code' => 'WEST001',
                        'address' => 'West Industrial Estate, Chennai',
                        'phone' => '9988773346',
                        'data' => [
                            'brand' => 'Pure Premium',
                            'category' => 'Butter',
                            'subcategory' => 'Salted Butter',
                            'products' => [
                                ['name' => 'Pure Salted Butter 100g', 'retail_price' => 60, 'wholesale_price' => 55],
                                ['name' => 'Pure Salted Butter 500g', 'retail_price' => 280, 'wholesale_price' => 270],
                            ],
                            'customers' => [
                                ['name' => 'Arjun Das', 'phone' => '9876503003'],
                                ['name' => 'Divya Krishnan', 'phone' => '9876503004'],
                            ],
                        ],
                    ],
                ],
                'owner' => [
                    'name' => 'Ramesh Iyer',
                    'phone' => '9988773344',
                    'email' => 'ramesh@puremilk.com',
                    'password' => 'Ramesh@123',
                ],
            ],
        ];

        foreach ($this->businessesData as &$businessData) {
            $business = Business::create([
                'business_name' => $businessData['business_name'],
                'business_code' => $businessData['business_code'],
                'contact_person' => $businessData['contact_person'],
                'email' => $businessData['email'],
                'phone' => $businessData['phone'],
                'address' => $businessData['address'],
                'business_type' => 'dairy',
                'subscription_plan' => 'basic',
                'subscription_status' => 'trial',
                'trial_ends_at' => now()->addDays(14),
            ]);

            $businessData['model'] = $business;
            $this->line("  ✓ {$business->business_name} ({$business->business_code})");
        }

        $this->line('  ✓ Created 3 businesses');
    }

    protected function createBranches(): void
    {
        $this->info('🏪 Creating Branches (2 per business)...');

        foreach ($this->businessesData as &$businessData) {
            $business = $businessData['model'];

            foreach ($businessData['branches'] as &$branchData) {
                $branch = Branch::create([
                    'business_id' => $business->id,
                    'name' => $branchData['name'],
                    'code' => $branchData['code'],
                    'address' => $branchData['address'],
                    'phone' => $branchData['phone'],
                    'timezone' => DateHelper::TIMEZONE,
                    'is_active' => true,
                ]);

                $branchData['model'] = $branch;
                $this->line("  ✓ {$business->business_code} - {$branch->name} ({$branch->code})");
            }
        }

        $this->line('  ✓ Created 6 branches');
    }

    protected function createBusinessOwners(): void
    {
        $this->info('👥 Creating Business Owners...');

        // Note: business_owner role is handled via user_roles table, no need to create role entity

        foreach ($this->businessesData as $businessData) {
            $business = $businessData['model'];
            $ownerData = $businessData['owner'];
            $primaryBranch = $businessData['branches'][0]['model'];

            $owner = User::create([
                'name' => $ownerData['name'],
                'phone' => $ownerData['phone'],
                'email' => $ownerData['email'],
                'password' => bcrypt($ownerData['password']),
                'business_id' => $business->id,
                'branch_id' => $primaryBranch->id,
                'is_active' => true,
            ]);

            // Assign business_owner role using custom role system
            DB::table('user_roles')->insert([
                'user_id' => $owner->id,
                'role' => 'business_owner',
                'created_at' => now(),
            ]);
            $this->line("  ✓ {$owner->name} ({$owner->phone}) → {$business->business_name}");
        }

        $this->line('  ✓ Created 3 business owners');
    }

    protected function dispatchWorkerJobs(): void
    {
        $this->info('⚙️  Dispatching worker jobs for data population...');

        foreach ($this->businessesData as $businessData) {
            foreach ($businessData['branches'] as $branchData) {
                $branch = $branchData['model'];
                $data = $branchData['data'];

                if ($this->option('sync')) {
                    // Process synchronously for testing
                    $job = new PopulateBranchDataJob($branch->id, $data);
                    $job->handle();
                } else {
                    // Dispatch to queue
                    PopulateBranchDataJob::dispatch($branch->id, $data);
                }

                $this->jobsDispatched++;
                $this->line("  ✓ Job queued for: {$branch->code}");
            }
        }

        $this->line("  ✓ Queued {$this->jobsDispatched} worker jobs");
    }

    protected function displaySummary(): void
    {
        $this->table(
            ['Metric', 'Count'],
            [
                ['Businesses Created', '3'],
                ['Branches Created', '6'],
                ['Business Owners Created', '3'],
                ['Worker Jobs Dispatched', $this->jobsDispatched],
                ['Expected Customers', '12 (2 per branch)'],
                ['Expected Products', '12 (2 per branch)'],
                ['Expected Subscriptions', '12 (2 per branch)'],
            ]
        );

        $this->newLine();
        $this->info('📝 Test Credentials:');
        $this->line('  Portal Owner: 7507980750 / Avinash@1003');
        $this->line('  Golden Dairy: 9988776655 / Priya@123');
        $this->line('  Fresh Valley: 9988771122 / Vikram@123');
        $this->line('  Pure Milk:    9988773344 / Ramesh@123');

        $this->newLine();
        $this->info('🔄 Next Steps:');
        if (! $this->option('sync')) {
            $this->line('  1. Process queue: php artisan queue:work');
            $this->line('  2. Monitor jobs: php artisan queue:monitor');
        }
        $this->line('  3. Run tests: php artisan test --filter=ComprehensiveMultiTenantTest');
        $this->line('  4. Check database: Verify all data populated correctly');
    }
}
