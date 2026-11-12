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

class CollectionOverdueVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
        Carbon::setTestNow('2026-11-12 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_overdue_from_earlier_months_stays_visible_and_current_late_dues_are_overdue(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $late = $this->lease('متأخر', '103');
        $upcoming = $this->lease('قادم', '102');
        RentCharge::query()->create([
            'lease_id' => $late->id,
            'year' => 2026,
            'month' => 9,
            'due_date' => '2026-09-01',
            'amount' => '2500.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);
        RentCharge::query()->create([
            'lease_id' => $late->id,
            'year' => 2026,
            'month' => 11,
            'due_date' => '2026-11-01',
            'amount' => '2500.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);
        RentCharge::query()->create([
            'lease_id' => $upcoming->id,
            'year' => 2026,
            'month' => 11,
            'due_date' => '2026-11-28',
            'amount' => '2500.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        $this->actingAs($admin)
            ->get('/collections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Collections/Index')
                ->where('filters.from', '1')
                ->where('filters.to', '11')
                ->has('overdue', 2)
                ->where('overdue.0.due_date', '2026-09-01')
                ->where('overdue.1.due_date', '2026-11-01')
                ->has('due_month', 1)
                ->where('due_month.0.due_date', '2026-11-28'));
    }

    public function test_overdue_from_a_previous_year_stays_visible(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lease = $this->lease('سنة سابقة', '201');
        RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2025,
            'month' => 12,
            'due_date' => '2025-12-01',
            'amount' => '2500.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        $this->actingAs($admin)
            ->get('/collections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('overdue', 1)
                ->where('overdue.0.due_date', '2025-12-01'));
    }

    private function lease(string $name, string $label): Lease
    {
        $property = Property::query()->create([
            'name' => 'عمارة '.$label,
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => $label,
        ]);
        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => $label,
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => $name,
            'phone' => '0501234567',
            'kind' => 'person',
        ]);

        return Lease::query()->create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'monthly_rent' => '2500.00',
            'annual_rent' => '30000.00',
            'due_day' => 1,
            'status' => LeaseStatus::Active,
            'contract_number' => $label,
        ]);
    }
}
