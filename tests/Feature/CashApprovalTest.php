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
use App\Services\IncomeService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CashApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
    }

    public function test_accountant_cash_waits_for_approval_before_it_enters_the_books(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'المشرف']);
        $accountant = User::factory()->create([
            'is_admin' => false,
            'name' => 'المحاسب',
            'permissions' => ['collections', 'receipts'],
        ]);
        [$lease, $charge] = $this->leaseWithCharge();

        $this->actingAs($accountant);
        $payment = app(PaymentService::class)->collect($lease, $this->cash('400.00'));

        $charge->refresh();
        $this->assertNull($payment->approved_at);
        $this->assertSame('0.00', (string) $charge->paid_amount);
        $this->assertSame('1000.00', $lease->fresh()->outstandingAmount());
        $this->assertSame('0.00', app(IncomeService::class)->between('2026-10-01', '2026-10-31'));
        $this->assertSame('قيد الانتظار، ولم يدخل الحساب بعد', $payment->receipt->coverage);
        $this->assertNull($payment->withdrawn_at);

        $this->actingAs($admin)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reversed_collections.count', 0)
                ->where('alerts.0.title', 'بانتظار الاعتماد')
                ->where('alerts.0.href', '/approvals?status=waiting'));

        $this->actingAs($accountant)->get('/approvals')->assertForbidden();

        $this->actingAs($admin)->post('/approvals/'.$payment->id.'/approve')->assertRedirect();

        $charge->refresh();
        $payment->refresh();
        $this->assertNotNull($payment->approved_at);
        $this->assertSame('400.00', (string) $charge->paid_amount);
        $this->assertSame('600.00', $lease->fresh()->outstandingAmount());
        $this->assertSame('400.00', app(IncomeService::class)->between('2026-10-01', '2026-10-31'));

        $this->actingAs($admin)
            ->get('/approvals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'waiting')
                ->where('summary.waiting_count', 0)
                ->where('summary.approved_count', 1)
                ->where('approvals.data', []));

        $this->actingAs($admin)
            ->get('/approvals?status=approved&q='.urlencode('سالم'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Approvals/Index')
                ->where('approvals.data.0.status', 'approved')
                ->where('approvals.data.0.status_label', 'معتمد')
                ->where('summary.approved_count', 1)
                ->where('summary.waiting_count', 0));

        $this->post('/approvals/'.$payment->id.'/withdraw')->assertRedirect();

        $charge->refresh();
        $payment->refresh();
        $this->assertNull($payment->approved_at);
        $this->assertSame('0.00', (string) $charge->paid_amount);
        $this->assertSame('0.00', app(IncomeService::class)->between('2026-10-01', '2026-10-31'));
        $this->assertSame(0, $payment->allocations()->count());
        $this->assertNotNull($payment->withdrawn_at);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reversed_collections.count', 1)
                ->where('reversed_collections.href', '/approvals?status=waiting&focus='.$payment->id));

        $this->get('/approvals?status=waiting&focus='.$payment->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('approvals.data.0.id', $payment->id)
                ->where('approvals.data.0.withdrawn', true)
                ->where('filters.focus', (string) $payment->id)
                ->where('filters.status', 'waiting'));

        $this->post('/approvals/'.$payment->id.'/approve')->assertRedirect();
        $payment->refresh();
        $this->assertNotNull($payment->approved_at);
        $this->assertNull($payment->withdrawn_at);
        $this->assertSame('400.00', (string) $charge->fresh()->paid_amount);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reversed_collections.count', 0));
    }

    public function test_approved_totals_follow_the_chosen_month(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $accountant = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['collections'],
        ]);
        [$lease] = $this->leaseWithCharge();

        $this->actingAs($accountant);
        $old = app(PaymentService::class)->collect($lease, $this->cash('100.00'));
        $fresh = app(PaymentService::class)->collect($lease, $this->cash('200.00'));

        $this->actingAs($admin);
        $this->travelTo('2026-09-15 10:00:00');
        $this->post('/approvals/'.$old->id.'/approve')->assertRedirect();
        $this->travelTo('2026-10-20 10:00:00');
        $this->post('/approvals/'.$fresh->id.'/approve')->assertRedirect();
        $this->travelTo('2026-10-31 12:00:00');

        $this->get('/approvals?status=approved')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.from', '2026-10-01')
                ->where('filters.to', '2026-10-31')
                ->where('summary.approved_count', 1)
                ->where('summary.approved_amount', '200.00')
                ->where('approvals.data.0.id', $fresh->id));

        $this->get('/approvals?status=approved&from=2026-09-01&to=2026-09-30')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.approved_count', 1)
                ->where('summary.approved_amount', '100.00')
                ->where('approvals.data.0.id', $old->id));
    }

    public function test_a_scoped_user_cannot_open_property_types(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create([
            'is_admin' => false,
            'name' => 'احمد',
            'permissions' => ['dashboard', 'properties'],
            'property_ids' => [1],
        ]);

        $this->actingAs($user)->get('/property-types')->assertForbidden();
        $this->actingAs($admin)->get('/property-types')->assertOk();
    }

    public function test_admin_cash_enters_the_books_immediately_and_pending_cash_reserves_the_balance(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $accountant = User::factory()->create(['is_admin' => false, 'permissions' => ['collections']]);
        [$lease] = $this->leaseWithCharge();

        $this->actingAs($admin);
        $own = app(PaymentService::class)->collect($lease, $this->cash('200.00'));
        $this->assertNotNull($own->approved_at);
        $this->assertSame('800.00', $lease->fresh()->outstandingAmount());

        $this->actingAs($accountant);
        app(PaymentService::class)->collect($lease, $this->cash('800.00'));

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(PaymentService::class)->collect($lease, $this->cash('1.00'));
    }

    /**
     * @return array{0: Lease, 1: RentCharge}
     */
    private function leaseWithCharge(): array
    {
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
            'name' => 'سالم',
            'phone' => '0501234567',
            'kind' => 'person',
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
        $charge = RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2026,
            'month' => 10,
            'due_date' => '2026-10-01',
            'amount' => '1000.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        return [$lease, $charge];
    }

    /**
     * @return array<string, string>
     */
    private function cash(string $amount): array
    {
        return [
            'amount' => $amount,
            'method' => 'cash',
            'paid_on' => '2026-10-25',
            'receiver_signature' => self::PNG,
        ];
    }
}
