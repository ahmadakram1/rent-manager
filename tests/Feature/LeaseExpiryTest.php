<?php

namespace Tests\Feature;

use App\Enums\ChargeStatus;
use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\Property;
use App\Models\RentCharge;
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
                        && $byId[$expired->id]['closed'] === false
                        && $byId[$expired->id]['remaining'] === '0.00'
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

    public function test_an_expired_lease_offers_renewal_and_settles_the_balance_before_ending(): void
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
        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => '101',
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => 'حسن',
            'phone' => '0501234567',
            'kind' => 'person',
        ]);
        $lease = $this->lease($unit, $tenant, '2025-10-01', '2026-09-30');
        RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2026,
            'month' => 9,
            'due_date' => '2026-09-01',
            'amount' => '1500.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        $this->actingAs($admin)
            ->get('/leases')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('leases.data', function ($rows) use ($lease) {
                $row = collect($rows)->firstWhere('id', $lease->id);

                return $row
                    && $row['status_label'] === 'منتهي'
                    && $row['remaining'] === '1500.00'
                    && $row['closed'] === false;
            }));

        $this->get('/collections/create?lease='.$lease->id.'&finish=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('finish', true)
                ->where('suggested', '1500.00')
                ->where('selected', $lease->id));

        $this->get('/leases/'.$lease->id.'/renew')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Leases/Form')
                ->where('renewal.tenant', 'حسن')
                ->where('renewal.until', '2026-09-30')
                ->where('lease.tenant_id', $tenant->id)
                ->where('lease.unit_id', $unit->id)
                ->where('lease.start_date', '2026-10-01')
                ->where('lease.end_date', '2027-09-30')
                ->where('lease.contract_number', '')
                ->missing('lease.id'));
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
