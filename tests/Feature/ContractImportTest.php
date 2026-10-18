<?php

namespace Tests\Feature;

use App\Enums\Emirate;
use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\TenantKind;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Services\ContractImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
    }

    public function test_existing_tenant_can_be_linked_to_a_new_unit(): void
    {
        $tenant = $this->tenant();
        $property = $this->property();
        $unit = $this->unit($property, 'شقة 102');
        $this->lease($unit, $tenant);

        $review = app(ContractImportService::class)->inspect($this->draft('شقة 205'), '202600009999999');

        $this->assertSame('create', $review['mode']);
        $this->assertSame($tenant->id, $review['tenant_match']['id']);
        $this->assertSame('identity', $review['tenant_match']['strength']);
        $this->assertNull($review['unit_match']);
        $this->assertSame($property->id, $review['property_match']['id']);
    }

    public function test_same_person_on_the_same_unit_is_blocked(): void
    {
        $tenant = $this->tenant();
        $property = $this->property();
        $unit = $this->unit($property, 'شقة 102');
        $this->lease($unit, $tenant);

        $review = app(ContractImportService::class)->inspect($this->draft('شقة 102'), '202600006800386');

        $this->assertSame('blocked', $review['mode']);
        $this->assertStringContainsString('نفس الوحدة', $review['blockers'][0]);
    }

    public function test_occupied_unit_with_another_tenant_is_blocked(): void
    {
        $property = $this->property();
        $unit = $this->unit($property, 'شقة 102');
        $this->lease($unit, $this->tenant());

        $draft = $this->draft('شقة 102');
        $draft['tenant']['national_id'] = '784199999999999';
        $draft['tenant']['name'] = 'شخص آخر';
        $draft['tenant']['phone'] = '0500000000';

        $review = app(ContractImportService::class)->inspect($draft, '202600001111111');

        $this->assertSame('blocked', $review['mode']);
        $this->assertNotEmpty($review['blockers']);
    }

    private function draft(string $label): array
    {
        return [
            'tenant' => [
                'name' => 'Dinesh Roopchand Jaiswal',
                'kind' => 'person',
                'phone' => '0501788719',
                'email' => 'dinesh@gmail.com',
                'national_id' => '784198921709907',
                'trade_name' => '',
                'license_number' => '',
                'notes' => '',
            ],
            'property' => [
                'name' => 'عقار 102 حي الشرق',
                'kind' => 'building',
                'emirate' => 'sharjah',
                'city' => 'خورفكان',
                'area' => 'الخالدية، حي الشرق',
                'plot_number' => '463',
                'address' => '',
                'notes' => '',
            ],
            'unit' => [
                'label' => $label,
                'kind' => 'apartment',
                'notes' => '',
            ],
            'lease' => [
                'start_date' => '2026-03-25',
                'end_date' => '2027-03-24',
                'monthly_rent' => '2500.00',
                'due_day' => 25,
                'notes' => '',
            ],
            'annual_rent' => '30000.00',
            'total_rent' => '27500.00',
            'rent_from_total' => false,
            'multiple_rent' => false,
            'due_day_adjusted' => false,
            'known_unit_type' => true,
            'unit_type_raw' => 'Apartment',
        ];
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->create([
            'name' => 'دينيش روبشاند جايسوال',
            'kind' => TenantKind::Person,
            'phone' => '0501788719',
            'email' => 'dinesh@gmail.com',
            'national_id' => '784198921709907',
        ]);
    }

    private function property(): Property
    {
        return Property::query()->create([
            'name' => 'عقار 102 حي الشرق',
            'kind' => PropertyKind::Building,
            'emirate' => Emirate::Sharjah,
            'city' => 'خورفكان',
            'area' => 'الخالدية، حي الشرق',
            'plot_number' => '463',
            'address' => 'الخالدية، حي الشرق',
        ]);
    }

    private function unit(Property $property, string $label): Unit
    {
        return Unit::query()->create([
            'property_id' => $property->id,
            'label' => $label,
            'kind' => UnitKind::Apartment,
        ]);
    }

    private function lease(Unit $unit, Tenant $tenant): Lease
    {
        return Lease::query()->create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-03-25',
            'end_date' => '2027-03-24',
            'monthly_rent' => '2500.00',
            'due_day' => 25,
            'status' => LeaseStatus::Active,
        ]);
    }
}
