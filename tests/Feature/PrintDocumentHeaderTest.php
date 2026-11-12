<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Models\Expense;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintDocumentHeaderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
    }

    public function test_expense_print_uses_the_receipt_office_header(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $property = Property::query()->create([
            'name' => 'عمارة الاختبار',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '1',
        ]);
        $expense = Expense::query()->create([
            'property_id' => $property->id,
            'category' => ExpenseCategory::Paint->value,
            'title' => 'صبغ البناية',
            'amount' => '5000.00',
            'spent_on' => '2026-07-30',
        ]);

        $this->actingAs($admin)
            ->get('/expenses/'.$expense->id.'/print')
            ->assertOk()
            ->assertSee('Yaqoob Ahmed Hasan Building', false)
            ->assertSee('بناية ومحلات يعقوب أحمد حسن', false)
            ->assertSee('Expense', false)
            ->assertSee('فاتورة مصروف', false)
            ->assertDontSee('إدارة العقارات والإيجارات', false);
    }

    public function test_profit_print_uses_the_receipt_office_header(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $first = Property::query()->create([
            'name' => 'فيلا الاختبار',
            'kind' => PropertyKind::House->value,
            'address' => 'عنوان',
            'emirate' => 'abu_dhabi',
            'city' => 'أبوظبي',
            'area' => 'المنطقة',
            'plot_number' => '1',
        ]);
        $second = Property::query()->create([
            'name' => 'عمارة الاختبار',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '2',
        ]);
        Expense::query()->create([
            'property_id' => $first->id,
            'category' => ExpenseCategory::Guard->value,
            'title' => 'حارس',
            'amount' => '200.00',
            'spent_on' => '2026-03-01',
        ]);
        Expense::query()->create([
            'property_id' => $second->id,
            'category' => ExpenseCategory::Paint->value,
            'title' => 'صبغ',
            'amount' => '500.00',
            'spent_on' => '2026-03-02',
        ]);

        $this->actingAs($admin)
            ->get('/profit-report/print?from=2026-01-01&to=2026-10-31')
            ->assertOk()
            ->assertSee('Yaqoob Ahmed Hasan Building', false)
            ->assertSee('بناية ومحلات يعقوب أحمد حسن', false)
            ->assertSee('Profit report', false)
            ->assertSee('تقرير الربح', false)
            ->assertSee('class="split"', false)
            ->assertSee('فيلا الاختبار', false)
            ->assertSee('عمارة الاختبار', false);
    }
}
