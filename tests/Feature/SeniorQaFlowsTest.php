<?php

namespace Tests\Feature;

use App\Enums\CheckStatus;
use App\Enums\ExpenseCategory;
use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Models\Check;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Receipt;
use App\Models\RentCharge;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Services\RentScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SeniorQaFlowsTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
        Carbon::setTestNow('2026-11-29 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_unit_list_exposes_row_number_start(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $property = Property::query()->create([
            'name' => 'عمارة الترقيم',
            'kind' => PropertyKind::Building->value,
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'النهدة',
            'plot_number' => '1',
            'address' => 'شارع 1',
        ]);

        foreach (range(1, 16) as $number) {
            Unit::query()->create([
                'property_id' => $property->id,
                'label' => (string) $number,
                'kind' => UnitKind::Apartment->value,
            ]);
        }

        $this->actingAs($admin)
            ->get('/units')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('units.from', 1)
                ->where('units.total', 16)
                ->where('units.data.0.label', '1')
                ->has('units.data', 15));

        $this->actingAs($admin)
            ->get('/units?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('units.from', 16)
                ->where('units.data.0.label', '9'));

        $this->actingAs($admin)
            ->get('/units?dir=desc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('units.from', 1)
                ->where('units.total', 16)
                ->where('units.data.0.label', '9')
                ->where('filters.dir', 'desc'));
    }

    public function test_search_and_pagination_work_on_lists(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        for ($i = 1; $i <= 13; $i++) {
            $property = Property::query()->create([
                'name' => 'عمارة رقم '.$i,
                'kind' => PropertyKind::Building->value,
                'emirate' => 'sharjah',
                'city' => 'الشارقة',
                'area' => 'النهدة',
                'plot_number' => (string) $i,
                'address' => 'شارع '.$i,
            ]);
            Unit::query()->create([
                'property_id' => $property->id,
                'label' => (string) (100 + $i),
                'kind' => UnitKind::Apartment->value,
            ]);
        }

        $needle = Property::query()->where('name', 'عمارة رقم 7')->firstOrFail();
        Tenant::query()->create(['name' => 'خالد البحث', 'kind' => 'person', 'phone' => '0502220007']);
        Tenant::query()->create(['name' => 'سارة أخرى', 'kind' => 'person', 'phone' => '0502220008']);

        $this->actingAs($admin)
            ->get('/properties?q='.urlencode('رقم 7'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Properties/Index')
                ->has('properties.data', 1)
                ->where('properties.data.0.id', $needle->id)
                ->where('properties.last', 1));

        $this->actingAs($admin)
            ->get('/properties?q='.urlencode('لا يوجد هذا الاسم'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('properties.data', 0));

        $this->actingAs($admin)
            ->get('/properties')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('properties.current', 1)
                ->where('properties.last', 2)
                ->where('properties.next', fn ($url) => is_string($url) && str_contains($url, 'page=2')));

        $this->actingAs($admin)
            ->get('/properties?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('properties.current', 2)
                ->where('properties.prev', fn ($url) => is_string($url)));

        $this->actingAs($admin)
            ->get('/units?q=107')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('units.data', 1)->where('units.data.0.label', '107'));

        $this->actingAs($admin)
            ->get('/tenants?q='.urlencode('خالد'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('tenants.data', 1)->where('tenants.data.0.name', 'خالد البحث'));
    }

    public function test_lease_collection_check_cash_print_and_delete(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $property = Property::query()->create([
            'name' => 'عمارة الفحص',
            'kind' => PropertyKind::Building->value,
            'emirate' => 'dubai',
            'city' => 'دبي',
            'area' => 'القوز',
            'plot_number' => 'QA-1',
            'address' => 'القوز',
        ]);
        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => '201',
            'kind' => UnitKind::Apartment->value,
        ]);
        $vacant = Unit::query()->create([
            'property_id' => $property->id,
            'label' => '202',
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => 'مستأجر الفحص',
            'kind' => 'person',
            'phone' => '0503330001',
        ]);
        $spareTenant = Tenant::query()->create([
            'name' => 'بدون عقد',
            'kind' => 'person',
            'phone' => '0503330002',
        ]);

        $this->actingAs($admin)->post('/leases', [
            'unit_id' => $unit->id,
            'tenant_mode' => 'existing',
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'annual_rent' => '12000',
            'payment_count' => 12,
            'due_day' => 1,
            'contract_number' => 'QA-LEASE-1',
            'notes' => '',
            'instrument' => 'later',
        ])->assertRedirect();

        $lease = Lease::query()->where('contract_number', 'QA-LEASE-1')->firstOrFail();
        $this->assertSame(12, $lease->charges()->count());

        $this->actingAs($admin)
            ->get('/leases?q='.urlencode('مستأجر الفحص'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('leases.data', 1));

        $charge = $lease->charges()->orderBy('due_date')->firstOrFail();
        $this->actingAs($admin)->post('/collections', [
            'lease_id' => $lease->id,
            'amount' => (string) $charge->amount,
            'method' => 'check',
            'paid_on' => '2026-01-01',
            'receiver_signature' => self::PNG,
            'checks' => [[
                'number' => 'QA-CHK-1',
                'bank' => 'بنك الشارقة',
                'amount' => (string) $charge->amount,
                'due_on' => '2026-11-01',
            ]],
        ])->assertRedirect();

        $check = Check::query()->where('number', 'QA-CHK-1')->firstOrFail();
        $this->assertSame(CheckStatus::Pending, $check->status);

        $this->actingAs($admin)
            ->get('/checks/'.$check->id.'/cash')
            ->assertOk();

        $this->actingAs($admin)->post('/checks/'.$check->id.'/cash', [
            'mode' => 'full',
            'paid_on' => '2026-11-29',
            'receiver_signature' => self::PNG,
        ])->assertRedirect();

        $check->refresh();
        $this->assertTrue(in_array($check->status, [CheckStatus::CashedInstead, CheckStatus::Partial], true));

        $receipt = Receipt::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->get('/receipts/'.$receipt->id.'/print')->assertOk();
        $this->actingAs($admin)->get('/receipts/'.$receipt->id.'/download')->assertOk();
        $this->actingAs($admin)->get('/profit-report/print')->assertOk()->assertSee('Yaqoob Ahmed Hasan Building', false);
        $this->actingAs($admin)->get('/units/'.$unit->id.'/statement/print')->assertOk();

        $expense = Expense::query()->create([
            'property_id' => $property->id,
            'category' => ExpenseCategory::Paint,
            'title' => 'صبغ للفحص',
            'payee' => 'مقاول',
            'amount' => '200.00',
            'spent_on' => '2026-11-02',
        ]);
        $this->actingAs($admin)->get('/expenses/'.$expense->id.'/print')->assertOk();
        $this->actingAs($admin)->delete('/expenses/'.$expense->id)->assertRedirect();
        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);

        $this->actingAs($admin)->delete('/units/'.$vacant->id)->assertRedirect();
        $this->assertDatabaseMissing('units', ['id' => $vacant->id]);

        $this->actingAs($admin)->delete('/units/'.$unit->id)->assertRedirect();
        $this->assertDatabaseHas('units', ['id' => $unit->id]);

        $this->actingAs($admin)->delete('/tenants/'.$spareTenant->id)->assertRedirect();
        $this->assertDatabaseMissing('tenants', ['id' => $spareTenant->id]);
    }

    public function test_viewer_cannot_mutate_and_collections_filter_by_tenant(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $viewer = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['dashboard', 'collections', 'leases', 'units', 'properties', 'tenants'],
        ]);
        [$lease] = $this->leaseWithCharge($admin);

        $this->actingAs($viewer)->get('/collections/create')->assertForbidden();
        $this->actingAs($viewer)->delete('/units/'.$lease->unit_id)->assertForbidden();

        $this->actingAs($admin)
            ->get('/collections?tenant='.$lease->tenant_id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Collections/Index')
                ->has('overdue')
                ->where('filters.tenant', (string) $lease->tenant_id));
    }

    /**
     * @return array{0: Lease, 1: RentCharge}
     */
    private function leaseWithCharge(User $admin): array
    {
        $property = Property::query()->create([
            'name' => 'عمارة فلاتر',
            'kind' => PropertyKind::Building->value,
            'emirate' => 'ajman',
            'city' => 'عجمان',
            'area' => 'الراشدية',
            'plot_number' => 'F-1',
            'address' => 'عجمان',
        ]);
        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => '301',
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => 'فلتر مستأجر',
            'kind' => 'person',
            'phone' => '0504440001',
        ]);
        $lease = Lease::query()->create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'monthly_rent' => '1000.00',
            'annual_rent' => '12000.00',
            'payment_count' => 12,
            'due_day' => 1,
            'status' => LeaseStatus::Active,
        ]);
        app(RentScheduleService::class)->generate($lease);
        $charge = $lease->charges()->orderBy('due_date')->firstOrFail();

        return [$lease, $charge];
    }
}
