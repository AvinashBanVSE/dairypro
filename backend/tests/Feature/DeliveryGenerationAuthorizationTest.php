<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Delivery;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression: POST /api/v1/deliveries/generate must be authorized.
 *
 * The route previously applied only `throttle:deliveries.generate`, while its
 * three siblings (assign, reassign, auto-assign) were already guarded by
 * `can:assign-deliveries`. Any delivery_staff could therefore generate the
 * day's delivery queue.
 *
 * The existing `assign-deliveries` gate already permits exactly business_owner,
 * manager and portal_owner, so it is applied rather than a new gate being
 * introduced.
 */
class DeliveryGenerationAuthorizationTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    private User $manager;

    private User $businessOwner;

    private User $portalOwner;

    private User $deliveryStaff;

    private User $counterStaff;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();

        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->businessOwner = $this->createUser($this->branch, ['business_owner']);
        $this->portalOwner = $this->createUser($this->branch, ['owner'], [
            'branch_id' => null,
            'business_id' => null,
            'name' => 'Portal Owner (no tenant)',
        ]);
        $this->deliveryStaff = $this->createUser($this->branch, ['delivery_staff']);
        $this->counterStaff = $this->createUser($this->branch, ['counter_staff']);

        $this->date = Carbon::now()->addDays(3)->format('Y-m-d');
    }

    private function generateAs(User $user): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user, 'sanctum')
            ->withHeader('X-Business-Context', $this->branch->business_id)
            ->withHeader('X-Branch-Context', $this->branch->id)
            ->postJson('/api/v1/deliveries/generate', [
                'date' => $this->date,
                'slot' => 'both',
                'branch_id' => $this->branch->id,
            ]);
    }

    private function deliveriesGenerated(): int
    {
        return Delivery::where('branch_id', $this->branch->id)
            ->whereDate('delivery_date', $this->date)
            ->count();
    }

    #[Test]
    public function delivery_staff_cannot_generate_deliveries(): void
    {
        $this->generateAs($this->deliveryStaff)->assertStatus(403);
        $this->assertEquals(0, $this->deliveriesGenerated());
    }

    #[Test]
    public function counter_staff_cannot_generate_deliveries(): void
    {
        $this->generateAs($this->counterStaff)->assertStatus(403);
        $this->assertEquals(0, $this->deliveriesGenerated());
    }

    #[Test]
    public function manager_can_generate_deliveries(): void
    {
        $response = $this->generateAs($this->manager);

        // Generation succeeds with or without eligible subscriptions; the
        // important assertion is that the role is still permitted.
        $response->assertStatus(200);
    }

    #[Test]
    public function business_owner_can_generate_deliveries(): void
    {
        $this->generateAs($this->businessOwner)->assertStatus(200);
    }

    #[Test]
    public function portal_owner_can_generate_deliveries(): void
    {
        $this->generateAs($this->portalOwner)->assertStatus(200);
    }

    #[Test]
    public function denied_request_leaves_no_partial_deliveries(): void
    {
        $this->generateAs($this->deliveryStaff);
        $this->generateAs($this->counterStaff);

        $this->assertEquals(0, $this->deliveriesGenerated());
        $this->assertEquals(0, Delivery::count());
    }
}
