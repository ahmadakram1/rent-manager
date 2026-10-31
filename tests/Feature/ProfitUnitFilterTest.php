<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Models\Expense;
use App\Models\Property;
use App\Models\ServiceContract;
use App\Models\Unit;
use App\Services\IncomeService;
use App\Services\ProfitReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfitUnitFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
    }

    public function test_property_service_fees_are_not_deducted_from_a_single_unit(): void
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

        ServiceContract::query()->create([
            'property_id' => $property->id,
            'title' => 'مصعد',
            'provider_name' => 'شركة',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'annual_fee' => '1200.00',
            'payment_due_on' => '2026-03-01',
            'payment_settled' => true,
        ]);

        Expense::query()->create([
            'property_id' => $property->id,
            'unit_id' => null,
            'category' => ExpenseCategory::Guard,
            'title' => 'حارس',
            'amount' => '500.00',
            'spent_on' => '2026-03-10',
        ]);

        Expense::query()->create([
            'property_id' => $property->id,
            'unit_id' => $unit->id,
            'category' => ExpenseCategory::Maintenance,
            'title' => 'صيانة الشقة',
            'amount' => '80.00',
            'spent_on' => '2026-03-12',
        ]);

        $income = app(IncomeService::class);

        $this->assertSame('1200.00', $income->servicesBetween('2026-01-01', '2026-12-31', $property->id));
        $this->assertSame('0.00', $income->servicesBetween('2026-01-01', '2026-12-31', $property->id, $unit->id));
        $this->assertSame('580.00', $income->expensesBetween('2026-01-01', '2026-12-31', $property->id));
        $this->assertSame('80.00', $income->expensesBetween('2026-01-01', '2026-12-31', $property->id, $unit->id));
    }

    public function test_profit_detail_skips_properties_with_no_movement_in_the_period(): void
    {
        $active = Property::query()->create([
            'name' => 'عمارة الكورنيش',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '10',
        ]);
        Property::query()->create([
            'name' => 'شقة بلا حركة',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '11',
        ]);

        Expense::query()->create([
            'property_id' => $active->id,
            'unit_id' => null,
            'category' => ExpenseCategory::Guard,
            'title' => 'حارس',
            'amount' => '300.00',
            'spent_on' => '2026-03-10',
        ]);

        $report = app(ProfitReportService::class)->build('2026-03-01', '2026-03-31');

        $this->assertCount(1, $report['rows']);
        $this->assertSame('عمارة الكورنيش', $report['rows'][0]['name']);
        $this->assertSame('300.00', $report['rows'][0]['expenses']);
        $this->assertSame('300.00', $report['totals']['expenses']);
    }
}
