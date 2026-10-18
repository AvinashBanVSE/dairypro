<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateUser extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:create
                            {--name= : The name of the user}
                            {--email= : The email address of the user}
                            {--phone= : The phone number of the user}
                            {--password= : The password for the user}
                            {--branch= : The branch ID or code}
                            {--roles=* : The roles to assign (portal_owner, business_owner, manager, accountant, delivery_staff, counter_staff)}
                            {--active : Set user as active (default: true)}
                            {--interactive : Run in interactive mode}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new user account with roles';

    /**
     * Available roles in the system
     */
    protected array $availableRoles = [
        'portal_owner',
        'business_owner',
        'manager',
        'accountant',
        'delivery_staff',
        'counter_staff',
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('🚀 DairyPro User Creation Tool');
        $this->newLine();

        // Check if interactive mode
        if ($this->option('interactive')) {
            return $this->interactiveMode();
        }

        // Non-interactive mode - validate all required options
        $data = $this->gatherData();

        if (! $data) {
            return Command::FAILURE;
        }

        return $this->createUser($data);
    }

    /**
     * Interactive mode for user creation
     */
    protected function interactiveMode(): int
    {
        $this->info('📝 Interactive User Creation Mode');
        $this->newLine();

        // Get user details
        $name = $this->ask('Enter user name');
        $email = $this->ask('Enter email address (optional)', null);
        $phone = $this->ask('Enter phone number');
        $password = $this->secret('Enter password (min 8 characters)');
        $passwordConfirmation = $this->secret('Confirm password');

        if ($password !== $passwordConfirmation) {
            $this->error('❌ Passwords do not match!');

            return Command::FAILURE;
        }

        // Select branch
        $branches = Branch::where('is_active', true)->get();

        if ($branches->isEmpty()) {
            $this->error('❌ No active branches found. Please create a branch first.');

            return Command::FAILURE;
        }

        $this->info('Available Branches:');
        foreach ($branches as $index => $branch) {
            $this->line("  [{$index}] {$branch->name} ({$branch->code})");
        }

        $branchIndex = $this->ask('Select branch (enter number)', 0);
        $branch = $branches->get($branchIndex);

        if (! $branch) {
            $this->error('❌ Invalid branch selection!');

            return Command::FAILURE;
        }

        // Select roles
        $this->info('Available Roles:');
        foreach ($this->availableRoles as $index => $role) {
            $this->line("  [{$index}] {$role}");
        }

        $roleIndices = $this->ask('Select roles (comma-separated numbers, e.g., 0,1)', '0');
        $selectedRoles = [];

        foreach (explode(',', $roleIndices) as $index) {
            $index = (int) trim($index);
            if (isset($this->availableRoles[$index])) {
                $selectedRoles[] = $this->availableRoles[$index];
            }
        }

        if (empty($selectedRoles)) {
            $this->error('❌ At least one role must be selected!');

            return Command::FAILURE;
        }

        $isActive = $this->confirm('Set user as active?', true);

        $data = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => $password,
            'branch_id' => $branch->id,
            'roles' => $selectedRoles,
            'is_active' => $isActive,
        ];

        // Confirm creation
        $this->newLine();
        $this->info('📋 User Details:');
        $this->table(
            ['Field', 'Value'],
            [
                ['Name', $data['name']],
                ['Email', $data['email'] ?? 'N/A'],
                ['Phone', $data['phone']],
                ['Branch', $branch->name.' ('.$branch->code.')'],
                ['Roles', implode(', ', $data['roles'])],
                ['Active', $data['is_active'] ? 'Yes' : 'No'],
            ]
        );

        if (! $this->confirm('Create this user?', true)) {
            $this->warn('⚠️  User creation cancelled.');

            return Command::SUCCESS;
        }

        return $this->createUser($data);
    }

    /**
     * Gather data from command options
     */
    protected function gatherData(): ?array
    {
        $name = $this->option('name');
        $email = $this->option('email');
        $phone = $this->option('phone');
        $password = $this->option('password');
        $branchInput = $this->option('branch');
        $roles = $this->option('roles');
        $isActive = $this->option('active') ?? true;

        // Validate required fields
        if (! $name || ! $phone || ! $password || ! $branchInput) {
            $this->error('❌ Missing required options. Use --interactive mode or provide all required options.');
            $this->info('Required: --name, --phone, --password, --branch');
            $this->info('Example: php artisan user:create --name="John Doe" --phone="9876543210" --password="secret123" --branch="MAIN" --roles=manager');

            return null;
        }

        // Find branch
        $branch = Branch::where('id', $branchInput)
            ->orWhere('code', $branchInput)
            ->first();

        if (! $branch) {
            $this->error("❌ Branch not found: {$branchInput}");
            $this->info('Available branches:');
            Branch::all()->each(fn ($b) => $this->line("  - {$b->name} (Code: {$b->code}, ID: {$b->id})"));

            return null;
        }

        // Validate roles
        if (empty($roles)) {
            $roles = ['counter_staff']; // Default role
        }

        foreach ($roles as $role) {
            if (! in_array($role, $this->availableRoles)) {
                $this->error("❌ Invalid role: {$role}");
                $this->info('Available roles: '.implode(', ', $this->availableRoles));

                return null;
            }
        }

        return [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => $password,
            'branch_id' => $branch->id,
            'roles' => $roles,
            'is_active' => $isActive,
        ];
    }

    /**
     * Create the user with validation
     */
    protected function createUser(array $data): int
    {
        // Validate data
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email',
            'phone' => 'required|string|unique:users,phone',
            'password' => 'required|string|min:8',
            'branch_id' => 'required|exists:branches,id',
            'roles' => 'required|array|min:1',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            $this->error('❌ Validation failed:');
            foreach ($validator->errors()->all() as $error) {
                $this->line("  • {$error}");
            }

            return Command::FAILURE;
        }

        try {
            DB::beginTransaction();

            // Create user
            $user = User::create([
                'branch_id' => $data['branch_id'],
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => Hash::make($data['password']),
                'is_active' => $data['is_active'],
            ]);

            // Assign roles
            foreach ($data['roles'] as $role) {
                DB::table('user_roles')->insert([
                    'user_id' => $user->id,
                    'role' => $role,
                    'created_at' => now(),
                ]);
            }

            DB::commit();

            $this->newLine();
            $this->info('✅ User created successfully!');
            $this->newLine();

            $this->table(
                ['Field', 'Value'],
                [
                    ['ID', $user->id],
                    ['Name', $user->name],
                    ['Email', $user->email ?? 'N/A'],
                    ['Phone', $user->phone],
                    ['Branch', $user->branch->name],
                    ['Roles', implode(', ', $data['roles'])],
                    ['Active', $user->is_active ? 'Yes' : 'No'],
                    ['Created', $user->created_at->format('Y-m-d H:i:s')],
                ]
            );

            $this->newLine();
            $this->info('🔐 Login Credentials:');
            $this->line("  Phone: {$user->phone}");
            $this->line("  Password: {$data['password']}");
            $this->newLine();
            $this->warn('⚠️  Please save these credentials securely!');

            return Command::SUCCESS;

        } catch (\Exception $e) {
            DB::rollBack();
            $this->error('❌ Failed to create user: '.$e->getMessage());

            return Command::FAILURE;
        }
    }
}
