<?php

namespace Tests\Feature;

use App\Enums\ChargeStatus;
use App\Enums\ExpenseCategory;
use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\Property;
use App\Models\RentCharge;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QaAuditTest extends TestCase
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

    public function test_admin_can_open_every_section_page(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin);
        foreach (Access::paths() as $path) {
            $this->get($path)->assertOk();
        }

        $this->get('/users')->assertOk();
        $this->get('/password')->assertOk();
        $this->get('/approvals')->assertOk();
    }

    public function test_users_list_separates_sections_from_edit_and_delete(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->create([
            'name' => 'محاسب',
            'username' => 'clerk1',
            'is_admin' => false,
            'permissions' => ['collections', 'receipts', 'edit'],
        ]);

        $this->actingAs($admin)
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Users/Index')
                ->where('users.1.sections', ['التحصيل', 'السندات'])
                ->where('users.1.actions', ['التعديل'])
                ->where('users.0.actions', ['التعديل', 'الحذف']));
    }

    public function test_statement_index_still_shows_an_ended_lease_with_a_balance(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lease = $this->lease(LeaseStatus::Ended);
        RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2026,
            'month' => 10,
            'due_date' => '2026-10-01',
            'amount' => '1000.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        $this->actingAs($admin)
            ->get('/statements')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('units.0.has_lease', true)
                ->where('units.0.tenant', 'مستأجر الكشف')
                ->where('units.0.remaining', '1000.00'));
    }

    public function test_collection_form_offers_the_next_installment_when_closing(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lease = $this->lease();
        $overdue = RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2026,
            'month' => 10,
            'due_date' => '2026-10-01',
            'amount' => '1000.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);
        RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2026,
            'month' => 12,
            'due_date' => '2026-12-01',
            'amount' => '1000.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        $this->actingAs($admin)
            ->get('/collections/create?lease='.$lease->id.'&closing=1&charge='.$overdue->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('suggested', '1000.00')
                ->where('next_month', '1000.00')
                ->where('closing', true));
    }

    public function test_collections_clerk_sees_overdue_alerts_on_the_dashboard(): void
    {
        $lease = $this->lease();
        $clerk = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['dashboard', 'collections'],
            'property_ids' => [$lease->unit->property_id],
        ]);
        RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2026,
            'month' => 9,
            'due_date' => '2026-09-01',
            'amount' => '800.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        $this->actingAs($clerk)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('alerts.0.title', 'متأخر')
                ->where('alerts.0.href', '/collections'));
    }

    public function test_expense_show_stays_on_the_list_without_edit(): void
    {
        $property = Property::query()->create([
            'name' => 'عمارة',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '9',
        ]);
        $viewer = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['expenses'],
            'property_ids' => [$property->id],
        ]);
        $editor = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['expenses', 'edit'],
            'property_ids' => [$property->id],
        ]);
        $expense = Expense::query()->create([
            'property_id' => $property->id,
            'category' => ExpenseCategory::Paint->value,
            'title' => 'صبغ',
            'amount' => '100.00',
            'spent_on' => '2026-07-01',
        ]);

        $this->actingAs($viewer)
            ->get('/expenses/'.$expense->id)
            ->assertRedirect(route('expenses.index'));
        $this->actingAs($editor)
            ->get('/expenses/'.$expense->id)
            ->assertRedirect(route('expenses.edit', $expense));
    }

    private function lease(LeaseStatus $status = LeaseStatus::Active): Lease
    {
        $property = Property::query()->create([
            'name' => 'عمارة فحص',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => fake()->unique()->numerify('###'),
        ]);
        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => '101',
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => 'مستأجر الكشف',
            'phone' => '0501234567',
            'kind' => 'person',
        ]);

        return Lease::query()->create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'monthly_rent' => '1000.00',
            'annual_rent' => '12000.00',
            'due_day' => 1,
            'status' => $status,
            'contract_number' => 'QA-1',
        ]);
    }
}
