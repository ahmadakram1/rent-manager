<?php

namespace Tests\Feature;

use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeaseExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
        Carbon::setTestNow('2026-10-25 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_lease_past_its_end_date_is_shown_as_ended_and_does_not_hold_the_unit(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $property = Property::query()->create([
            'name' => 'عمارة',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '1',
        ]);
        $expiredUnit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => '303',
            'kind' => UnitKind::Apartment->value,
        ]);
        $currentUnit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => '101',
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => 'علي',
            'phone' => '0501234567',
            'kind' => 'person',
        ]);
        $expired = $this->lease($expiredUnit, $tenant, '2025-06-25', '2026-06-24');
        $current = $this->lease($currentUnit, $tenant, '2026-01-01', '2026-12-31');

        $this->actingAs($admin)
            ->get('/leases')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('leases.data', function ($rows) use ($expired, $current) {
                    $byId = collect($rows)->keyBy('id');

                    return $byId[$expired->id]['status_label'] === 'منتهي'
                        && $byId[$expired->id]['active'] === false
                        && $byId[$current->id]['status_label'] === 'ساري'
                        && $byId[$current->id]['active'] === true;
                }));

        $this->get('/leases/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('units', function ($units) use ($expiredUnit, $currentUnit) {
                $ids = collect($units)->pluck('id');

                return $ids->contains($expiredUnit->id) && ! $ids->contains($currentUnit->id);
            }));
    }

    private function lease(Unit $unit, Tenant $tenant, string $start, string $end): Lease
    {
        return Lease::query()->create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => $start,
            'end_date' => $end,
            'monthly_rent' => '1000.00',
            'annual_rent' => '12000.00',
            'payment_count' => 12,
            'due_day' => 1,
            'status' => LeaseStatus::Active,
        ]);
    }
}
