<?php

namespace Tests\Feature;

use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaseFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
    }

    public function test_a_new_contract_can_create_the_tenant_and_store_the_contract_number(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $unit = $this->unit();

        $this->actingAs($admin)->post('/leases', $this->leasePayload($unit, [
            'tenant_mode' => 'new',
            'tenant_id' => null,
            'contract_number' => 'CN-88',
            'tenant' => [
                'name' => 'سالم',
                'kind' => 'person',
                'phone' => '0501112233',
                'national_id' => '784199012345671',
                'nationality' => 'الإمارات',
                'email' => '',
                'trade_name' => '',
                'license_number' => '',
                'unified_number' => '',
                'notes' => '',
            ],
        ]))->assertRedirect();

        $tenant = Tenant::query()->where('name', 'سالم')->first();
        $lease = Lease::query()->where('unit_id', $unit->id)->first();

        $this->assertNotNull($tenant);
        $this->assertNotNull($lease);
        $this->assertSame($tenant->id, $lease->tenant_id);
        $this->assertSame('CN-88', $lease->contract_number);
        $this->assertSame('784-1990-1234567-1', $tenant->national_id);
    }

    public function test_an_existing_tenant_can_still_be_chosen(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $unit = $this->unit();
        $tenant = Tenant::query()->create([
            'name' => 'مستأجر موجود',
            'phone' => '0501234567',
            'kind' => 'person',
        ]);

        $this->actingAs($admin)->post('/leases', $this->leasePayload($unit, [
            'tenant_mode' => 'existing',
            'tenant_id' => $tenant->id,
            'contract_number' => 'CN-89',
        ]))->assertRedirect();

        $this->assertSame(1, Tenant::query()->count());
        $this->assertSame('CN-89', Lease::query()->where('unit_id', $unit->id)->value('contract_number'));
    }

    public function test_arabic_keyboard_digits_are_stored_as_english_digits(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $unit = $this->unit();

        $this->actingAs($admin)->post('/leases', $this->leasePayload($unit, [
            'tenant_mode' => 'new',
            'tenant_id' => null,
            'contract_number' => 'ع-١٢٣',
            'annual_rent' => '٢٤٠٠٠٫٥٠',
            'payment_count' => '١٢',
            'due_day' => '٥',
            'tenant' => [
                'name' => 'خالد',
                'kind' => 'person',
                'phone' => '٠٥٠١١١٢٢٣٣',
                'national_id' => '٧٨٤١٩٩٠١٢٣٤٥٦٧١',
                'nationality' => 'الإمارات',
                'email' => '',
                'trade_name' => '',
                'license_number' => '',
                'unified_number' => '',
                'notes' => 'شقة ٥٠٢',
            ],
        ]))->assertRedirect();

        $tenant = Tenant::query()->where('name', 'خالد')->first();
        $lease = Lease::query()->where('unit_id', $unit->id)->first();

        $this->assertNotNull($tenant);
        $this->assertNotNull($lease);
        $this->assertSame('0501112233', $tenant->phone);
        $this->assertSame('784-1990-1234567-1', $tenant->national_id);
        $this->assertSame('شقة 502', $tenant->notes);
        $this->assertSame('ع-123', $lease->contract_number);
        $this->assertSame('24000.50', $lease->annual_rent);
        $this->assertSame(5, $lease->due_day);
        $this->assertSame(12, $lease->payment_count);
        $this->assertSame($tenant->id, Lease::query()->where('unit_id', $unit->id)->value('tenant_id'));
    }

    public function test_a_paid_lease_still_accepts_a_contract_number(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $unit = $this->unit();
        $tenant = Tenant::query()->create([
            'name' => 'مستأجر موجود',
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
        Payment::query()->create([
            'lease_id' => $lease->id,
            'tenant_id' => $tenant->id,
            'unit_id' => $unit->id,
            'amount' => '1000.00',
            'method' => 'cash',
            'paid_on' => '2026-10-25',
        ]);

        $this->actingAs($admin)->put('/leases/'.$lease->id, $this->leasePayload($unit, [
            'tenant_id' => $tenant->id,
            'contract_number' => 'LOCKED-1',
            'tenant_phone' => '0509998877',
            'start_date' => '2027-01-01',
            'notes' => 'ملاحظة بعد القبض',
        ]))->assertRedirect();

        $lease->refresh();
        $tenant->refresh();
        $this->assertSame('LOCKED-1', $lease->contract_number);
        $this->assertSame('0509998877', $tenant->phone);
        $this->assertSame('ملاحظة بعد القبض', $lease->notes);
        $this->assertSame('2026-01-01', $lease->start_date->toDateString());
    }

    private function unit(): Unit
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

        return Unit::query()->create([
            'property_id' => $property->id,
            'label' => '101',
            'kind' => UnitKind::Apartment->value,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function leasePayload(Unit $unit, array $overrides): array
    {
        return array_merge([
            'unit_id' => $unit->id,
            'tenant_mode' => 'existing',
            'tenant_id' => null,
            'start_date' => '2026-11-01',
            'end_date' => '2027-10-31',
            'annual_rent' => '24000',
            'payment_count' => 12,
            'due_day' => 5,
            'contract_number' => '',
            'notes' => '',
            'instrument' => 'later',
        ], $overrides);
    }
}
