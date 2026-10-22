<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the System Settings endpoints (portal-owner only):
 * - GET    /api/v1/system-settings
 * - GET    /api/v1/system-settings/{key}
 * - PUT    /api/v1/system-settings/{key}
 * - POST   /api/v1/system-settings/bulk-update
 * - POST   /api/v1/system-settings/test-ola-maps
 *
 * These routes are covered by no other test file (previously 0/5).
 */
#[Group('system-settings')]
class SystemSettingControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    private function createPortalOwner(): User
    {
        $owner = User::factory()->create([
            'business_id' => null,
            'branch_id' => null,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $owner->id,
            'role' => 'portal_owner',
            'created_at' => now(),
        ]);

        return $owner;
    }

    private function createManager(): User
    {
        $manager = User::factory()->create([
            'business_id' => null,
            'branch_id' => null,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $manager->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);

        return $manager;
    }

    #[Test]
    public function portal_owner_can_list_all_settings(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->getJson('/api/v1/system-settings');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'ola_maps_client_id' => ['value', 'type', 'description', 'metadata'],
                ],
            ]);

        $data = $response->json('data');

        // Migration seeds 6 default Ola Maps settings
        $this->assertGreaterThanOrEqual(6, count($data));
        $this->assertArrayHasKey('ola_maps_enabled', $data);
        $this->assertArrayHasKey('ola_maps_auth_method', $data);
    }

    #[Test]
    public function portal_owner_can_filter_settings_by_category(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->getJson('/api/v1/system-settings?category=integrations');

        $response->assertOk()
            ->assertJsonPath('success', true);

        // All returned settings belong to the integrations category
        foreach ($response->json('data') as $setting) {
            $this->assertSame('integrations', $setting['metadata']['category'] ?? null);
        }
    }

    #[Test]
    public function non_portal_user_is_forbidden_from_listing_settings(): void
    {
        $this->actingAs($this->createManager());

        $response = $this->getJson('/api/v1/system-settings');

        $response->assertStatus(403)
            ->assertJsonPath('error', 'Access denied');
    }

    #[Test]
    public function portal_owner_can_show_specific_setting(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->getJson('/api/v1/system-settings/ola_maps_enabled');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.key', 'ola_maps_enabled')
            ->assertJsonPath('data.type', 'boolean')
            ->assertJsonPath('data.value', false);
    }

    #[Test]
    public function show_returns_404_for_unknown_setting(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->getJson('/api/v1/system-settings/does_not_exist');

        $response->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function portal_owner_can_update_a_setting(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->putJson('/api/v1/system-settings/ola_maps_enabled', [
            'value' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.key', 'ola_maps_enabled')
            ->assertJsonPath('data.value', true);

        // Verify the value is actually persisted
        $this->assertSame(
            'true',
            SystemSetting::where('setting_key', 'ola_maps_enabled')
                ->whereNull('business_id')
                ->first()->setting_value
        );
    }

    #[Test]
    public function update_persists_typed_value_via_model(): void
    {
        $this->actingAs($this->createPortalOwner());

        // number-typed setting
        $this->putJson('/api/v1/system-settings/ola_maps_cache_minutes', [
            'value' => '120',
        ])->assertOk();

        $setting = SystemSetting::where('setting_key', 'ola_maps_cache_minutes')
            ->whereNull('business_id')
            ->first();

        $this->assertSame('number', $setting->setting_type);
        $this->assertSame(120.0, $setting->getTypedValue());
    }

    #[Test]
    public function update_rejects_invalid_boolean_value(): void
    {
        $this->actingAs($this->createPortalOwner());

        // 'ola_maps_enabled' is a boolean setting; 'not-a-boolean' should fail validation
        $response = $this->putJson('/api/v1/system-settings/ola_maps_enabled', [
            'value' => 'not-a-boolean',
        ]);

        $response->assertStatus(422);
    }

    #[Test]
    public function update_returns_404_for_unknown_setting(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->putJson('/api/v1/system-settings/does_not_exist', [
            'value' => 'x',
        ]);

        $response->assertStatus(404);
    }

    #[Test]
    public function non_portal_user_cannot_update_settings(): void
    {
        $this->actingAs($this->createManager());

        $response = $this->putJson('/api/v1/system-settings/ola_maps_enabled', [
            'value' => 'true',
        ]);

        $response->assertStatus(403);

        // Value unchanged in DB
        $this->assertSame(
            'false',
            SystemSetting::where('setting_key', 'ola_maps_enabled')
                ->whereNull('business_id')
                ->first()->setting_value
        );
    }

    #[Test]
    public function portal_owner_can_bulk_update_settings(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->postJson('/api/v1/system-settings/bulk-update', [
            'settings' => [
                ['key' => 'ola_maps_enabled', 'value' => true],
                ['key' => 'ola_maps_cache_minutes', 'value' => '90'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.updated', [
                'ola_maps_enabled',
                'ola_maps_cache_minutes',
            ])
            ->assertJsonPath('data.errors', []);

        $this->assertSame(
            'true',
            SystemSetting::where('setting_key', 'ola_maps_enabled')
                ->whereNull('business_id')
                ->first()->setting_value
        );
        $this->assertSame(
            '90',
            SystemSetting::where('setting_key', 'ola_maps_cache_minutes')
                ->whereNull('business_id')
                ->first()->setting_value
        );
    }

    #[Test]
    public function bulk_update_reports_partial_errors(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->postJson('/api/v1/system-settings/bulk-update', [
            'settings' => [
                ['key' => 'ola_maps_enabled', 'value' => true],
                ['key' => 'unknown_key', 'value' => 'x'],
            ],
        ]);

        // 207 Multi-Status: partial success
        $response->assertStatus(207)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.updated', ['ola_maps_enabled'])
            ->assertJsonPath('data.errors.0', "Setting 'unknown_key' not found");
    }

    #[Test]
    public function bulk_update_validates_missing_keys(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->postJson('/api/v1/system-settings/bulk-update', [
            'settings' => [
                ['value' => 'x'],
            ],
        ]);

        $response->assertStatus(422);
    }

    #[Test]
    public function test_ola_maps_returns_400_when_no_credentials_configured(): void
    {
        $this->actingAs($this->createPortalOwner());

        $response = $this->postJson('/api/v1/system-settings/test-ola-maps');

        // No client_id/secret/api_key configured in test env -> 400 with clear message
        $response->assertStatus(400)
            ->assertJsonPath('success', false);
    }
}
