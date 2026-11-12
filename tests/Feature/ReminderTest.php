<?php

namespace Tests\Feature;

use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Enums\ChargeStatus;
use App\Models\Lease;
use App\Models\Property;
use App\Models\RentCharge;
use App\Models\ReminderContact;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\LeaseReminder;
use App\Services\ContractImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
        Carbon::setTestNow('2026-10-24 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_active_lease_becomes_a_reminder_and_a_bad_phone_cannot_open_contact(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lease = $this->lease('0501234567', '2026-01-01', '2026-10-01');

        $this->actingAs($admin)
            ->get('/reminders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cards.overdue', 1)
                ->where('reminders.data.0.tenant', $lease->tenant->name)
                ->where('reminders.data.0.status', 'overdue')
                ->where('reminders.data.0.tel', '+971501234567')
                ->where('reminders.data.0.whatsapp', '971501234567'));

        $id = LeaseReminder::query()->value('id');
        $lease->tenant->update(['phone' => '12']);

        $this->actingAs($admin)
            ->get('/reminders')
            ->assertInertia(fn (Assert $page) => $page
                ->where('reminders.data.0.status', 'missing')
                ->where('reminders.data.0.status_label', 'الهاتف غير صالح')
                ->where('reminders.data.0.fix_href', '/tenants/'.$lease->tenant_id.'/edit'));

        $this->actingAs($admin)
            ->post('/reminders/'.$id.'/contacts', ['channel' => 'whatsapp'])
            ->assertSessionHasErrors('phone');

        $this->actingAs($admin)->post('/reminders/'.$id.'/complete')->assertRedirect();
        $this->actingAs($admin)
            ->get('/reminders')
            ->assertInertia(fn (Assert $page) => $page->where('cards.completed', 1)->where('cards.overdue', 0));

        $this->assertSame(0, ReminderContact::query()->count());
    }

    public function test_repeated_contact_clicks_do_not_duplicate_the_attempt(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->lease('0501234567', '2026-01-01', '2026-12-01');
        $this->actingAs($admin)->get('/reminders');

        $this->actingAs($admin)->post('/reminders/1/contacts', ['channel' => 'call'])->assertRedirect();
        $this->actingAs($admin)->post('/reminders/1/contacts', ['channel' => 'call'])->assertRedirect();

        $this->assertSame(1, ReminderContact::query()->count());
    }

    public function test_a_missing_contract_number_points_edit_at_the_lease(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lease = $this->lease('0501234567', '2026-01-01', '2026-12-31');
        $lease->update(['contract_number' => null]);

        $this->actingAs($admin)
            ->get('/reminders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reminders.data.0.status', 'missing')
                ->where('reminders.data.0.status_label', 'رقم العقد ناقص')
                ->where('reminders.data.0.fix_href', '/leases/'.$lease->id.'/edit'));
    }

    public function test_an_unpaid_rent_charge_keeps_the_reminder_overdue(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $lease = $this->lease('0501234567', '2026-01-01', '2026-12-31');
        RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2026,
            'month' => 9,
            'due_date' => '2026-09-01',
            'amount' => '1000.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        $this->actingAs($admin)
            ->get('/reminders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cards.overdue', 1)
                ->where('reminders.data.0.status', 'overdue')
                ->where('reminders.data.0.status_label', 'متأخر قسط')
                ->where('reminders.data.0.rent_overdue', true));
    }

    public function test_a_user_without_lease_access_cannot_open_reminders(): void
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['dashboard'],
        ]);

        $this->actingAs($user)->get('/reminders')->assertForbidden();
    }

    public function test_a_scoped_user_cannot_contact_another_property_reminder(): void
    {
        $owned = $this->property('عقار مسموح');
        $other = $this->property('عقار آخر');
        $lease = $this->lease('0501234567', '2026-01-01', '2026-12-01', $other);
        $user = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['reminders', 'edit'],
            'property_ids' => [$owned->id],
        ]);

        $this->actingAs($user)
            ->get('/reminders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('cards.total', 0)->where('reminders.data', []));
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/reminders');

        $this->actingAs($user)
            ->post('/reminders/1/contacts', ['channel' => 'sms'])
            ->assertForbidden();
    }

    public function test_missing_phone_is_named_before_confirmation(): void
    {
        $draft = [
            'tenant' => ['name' => 'مستأجر', 'phone' => '', 'national_id' => ''],
            'property' => ['emirate' => 'dubai', 'plot_number' => '1'],
            'unit' => ['label' => 'شقة 1', 'kind' => 'apartment'],
            'lease' => ['start_date' => '2026-01-01', 'end_date' => '2026-12-01'],
            'known_unit_type' => true,
        ];

        $review = app(ContractImportService::class)->inspect($draft, '100');
        $phone = collect($review['fields'])->firstWhere('key', 'phone');

        $this->assertSame('missing', $phone['state']);
        $this->assertTrue(collect($review['notices'])->contains(fn (string $notice) => str_contains($notice, 'هاتف المستأجر')));
        $this->assertSame('warning', collect($review['fields'])->firstWhere('key', 'emirate')['state']);
    }

    public function test_a_non_pdf_upload_is_rejected_with_a_specific_message(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $file = UploadedFile::fake()->createWithContent('contract.pdf', 'this is not a pdf');

        $this->actingAs($admin)
            ->post('/leases/import', ['contract' => $file])
            ->assertSessionHasErrors('contract');
    }

    private function property(string $name): Property
    {
        return Property::query()->create([
            'name' => $name,
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '1',
        ]);
    }

    private function lease(string $phone, string $start, string $end, ?Property $property = null): Lease
    {
        $property ??= $this->property('عمارة');
        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => 'شقة 1',
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => 'مستأجر الاختبار',
            'phone' => $phone,
            'kind' => 'person',
        ]);

        return Lease::query()->create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => $start,
            'end_date' => $end,
            'monthly_rent' => '1000.00',
            'annual_rent' => '12000.00',
            'due_day' => 1,
            'status' => LeaseStatus::Active,
            'contract_number' => '555',
        ]);
    }
}
