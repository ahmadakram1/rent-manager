<?php

namespace Tests\Feature;

use App\Enums\ChargeStatus;
use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Receipt;
use App\Models\ReceiptSignLink;
use App\Models\RentCharge;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReceiptSignLinkTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not installed.');
        }

        parent::setUp();
        Carbon::setTestNow('2026-10-25 10:00:00');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_receipts_are_a_separate_permission_from_collections(): void
    {
        $collector = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['collections'],
        ]);
        $clerk = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['receipts'],
        ]);

        $this->actingAs($collector)->get('/receipts')->assertForbidden();
        $this->actingAs($clerk)->get('/receipts')->assertOk();
        $this->actingAs($clerk)->get('/collections')->assertForbidden();
    }

    public function test_the_receipts_screen_lists_this_month_receipts_above_all_receipts(): void
    {
        Carbon::setTestNow('2026-10-28 12:00:00');
        $admin = User::factory()->create(['is_admin' => true]);
        $this->receipt();

        $this->actingAs($admin)
            ->get('/receipts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('recent_title', 'آخر السندات — أكتوبر 2026')
                ->has('recent_month', 1)
                ->where('recent_month.0.number', '00001')
                ->has('receipts.data', 1));

        Carbon::setTestNow();
    }

    public function test_the_receipts_screen_lists_a_receipt_for_someone_who_collects(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $receipt = $this->receipt();

        $this->actingAs($admin)
            ->get('/receipts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('recent_month')
                ->where('receipts.data.0.number', '00001')
                ->where('receipts.data.0.sign_label', 'غير موقّع')
                ->where('receipts.data.0.payer_name', $receipt->payer_name));
    }

    public function test_filters_keep_unsigned_receipts_for_the_chosen_tenant(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $open = $this->receipt();
        $signed = $open->replicate();
        $signed->number = 2;
        $signed->payer_signature_path = 'signatures/receipt-2-payer.png';
        $signed->save();

        $this->actingAs($admin)
            ->get('/receipts?sign=unsigned')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('receipts.data', 1)
                ->where('receipts.data.0.number', '00001')
                ->where('receipts.data.0.sign_label', 'غير موقّع')
                ->where('counts.unsigned', 1)
                ->where('counts.signed', 1));

        $this->get('/receipts?property='.$open->payment->unit->property_id.'&tenant='.$open->payment->tenant_id.'&sign=signed')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('receipts.data', 1)
                ->where('receipts.data.0.number', '00002'));
    }

    public function test_a_tenant_signs_once_and_the_link_closes(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $receipt = $this->receipt();

        $this->actingAs($admin)
            ->post('/receipts/'.$receipt->id.'/sign-link', ['duration' => '24h'])
            ->assertRedirect('/receipts/'.$receipt->id);

        $link = ReceiptSignLink::query()->first();
        $this->assertNotNull($link);
        $this->assertSame(64, strlen($link->token));

        $this->actingAs($admin)
            ->get('/receipts/'.$receipt->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sign.status', 'pending')
                ->where('sign.url', url('/sign/'.$link->token)));

        $this->get('/sign/'.$link->token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('state', 'open')
                ->where('receipt.number', '00001')
                ->where('receipt.payer_name', 'مستأجر الاختبار'));

        $this->post('/sign/'.$link->token, ['signature' => self::PNG])->assertRedirect('/sign/'.$link->token);

        $receipt->refresh();
        $this->assertSame('signatures/receipt-'.$receipt->id.'-payer.png', $receipt->payer_signature_path);
        Storage::disk('local')->assertExists($receipt->payer_signature_path);
        $this->assertNotNull($link->refresh()->used_at);

        $this->get('/sign/'.$link->token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('state', 'used'));

        $this->post('/sign/'.$link->token, ['signature' => self::PNG])
            ->assertSessionHasErrors('signature');
    }

    public function test_an_expired_or_replaced_link_cannot_sign(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $receipt = $this->receipt();

        $this->actingAs($admin)->post('/receipts/'.$receipt->id.'/sign-link', ['duration' => '24h']);
        $first = ReceiptSignLink::query()->first()->token;

        Carbon::setTestNow('2026-10-26 10:00:01');
        $this->get('/sign/'.$first)->assertInertia(fn (Assert $page) => $page->where('state', 'expired'));
        $this->post('/sign/'.$first, ['signature' => self::PNG])->assertSessionHasErrors('signature');

        Carbon::setTestNow('2026-10-25 10:00:00');
        $this->actingAs($admin)->post('/receipts/'.$receipt->id.'/sign-link', ['duration' => '3d']);
        $second = ReceiptSignLink::query()->latest('id')->first();

        $this->get('/sign/'.$first)->assertInertia(fn (Assert $page) => $page->where('state', 'closed')->where('receipt', null));
        $this->post('/sign/'.$first, ['signature' => self::PNG])->assertSessionHasErrors('signature');
        $this->post('/sign/'.$second->token, ['signature' => self::PNG])->assertRedirect();
        $this->assertNotNull($second->refresh()->used_at);
    }

    public function test_the_chosen_end_date_is_limited_and_a_signed_receipt_gets_no_new_link(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $receipt = $this->receipt();

        $this->actingAs($admin)
            ->post('/receipts/'.$receipt->id.'/sign-link', ['duration' => 'until', 'until' => '2026-12-25'])
            ->assertSessionHasErrors('until');

        $this->actingAs($admin)
            ->post('/receipts/'.$receipt->id.'/sign-link', ['duration' => 'until', 'until' => '2026-11-20'])
            ->assertRedirect();

        $this->assertSame('2026-11-20', ReceiptSignLink::query()->first()->expires_at->timezone('Asia/Dubai')->toDateString());

        $receipt->update(['payer_signature_path' => 'signatures/receipt-'.$receipt->id.'-payer.png']);
        $this->actingAs($admin)
            ->post('/receipts/'.$receipt->id.'/sign-link', ['duration' => '24h'])
            ->assertSessionHasErrors('duration');
    }

    public function test_a_user_outside_the_property_cannot_create_a_link(): void
    {
        $receipt = $this->receipt();
        $other = Property::query()->create([
            'name' => 'عقار آخر',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '2',
        ]);
        $user = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['collections', 'receipts', 'edit'],
            'property_ids' => [$other->id],
        ]);

        $this->actingAs($user)->post('/receipts/'.$receipt->id.'/sign-link', ['duration' => '24h'])->assertForbidden();
        $this->get('/sign/'.str_repeat('a', 64))->assertNotFound();
    }

    public function test_staff_can_sign_the_receipt_on_its_page_and_the_remote_link_closes(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $receipt = $this->receipt();

        $this->actingAs($admin)
            ->post('/receipts/'.$receipt->id.'/sign-link', ['duration' => '24h'])
            ->assertRedirect();
        $token = ReceiptSignLink::query()->value('token');

        $this->actingAs($admin)
            ->post('/receipts/'.$receipt->id.'/sign', ['signature' => self::PNG])
            ->assertRedirect();

        $receipt->refresh();
        $this->assertSame('signatures/receipt-'.$receipt->id.'-payer.png', $receipt->payer_signature_path);
        Storage::disk('local')->assertExists($receipt->payer_signature_path);
        $this->assertNotNull(ReceiptSignLink::query()->where('token', $token)->value('revoked_at'));

        $this->post('/sign/'.$token, ['signature' => self::PNG])->assertSessionHasErrors('signature');
        $this->actingAs($admin)
            ->post('/receipts/'.$receipt->id.'/sign', ['signature' => self::PNG])
            ->assertSessionHasErrors('signature');
    }

    public function test_collection_can_issue_a_tenant_sign_link_instead_of_the_pad(): void
    {
        $lease = $this->dueLease();
        $accountant = User::factory()->create([
            'is_admin' => false,
            'permissions' => ['collections', 'receipts', 'edit'],
            'property_ids' => [$lease->unit->property_id],
        ]);

        $this->actingAs($accountant)
            ->post('/collections', [
                'lease_id' => $lease->id,
                'amount' => '100.00',
                'method' => 'cash',
                'paid_on' => '2026-10-25',
                'receiver_signature' => self::PNG,
                'accountant_signature' => self::PNG,
            ])
            ->assertSessionHasErrors('payer_signature');

        $this->actingAs($accountant)
            ->post('/collections', [
                'lease_id' => $lease->id,
                'amount' => '100.00',
                'method' => 'cash',
                'paid_on' => '2026-10-25',
                'payer_sign_mode' => 'link',
                'sign_duration' => '24h',
                'accountant_signature' => self::PNG,
            ])
            ->assertSessionHasErrors('receiver_signature');

        $this->actingAs($accountant)
            ->post('/collections', [
                'lease_id' => $lease->id,
                'amount' => '100.00',
                'method' => 'cash',
                'paid_on' => '2026-10-25',
                'payer_sign_mode' => 'link',
                'sign_duration' => '24h',
                'receiver_signature' => self::PNG,
                'accountant_signature' => self::PNG,
            ])
            ->assertRedirect();

        $receipt = Receipt::query()->first();
        $this->assertNotNull($receipt);
        $this->assertNull($receipt->payer_signature_path);
        $this->assertNotNull($receipt->signature_path);
        $this->assertNotNull($receipt->accountant_signature_path);
        $link = ReceiptSignLink::query()->where('receipt_id', $receipt->id)->first();
        $this->assertNotNull($link);
        $this->assertNull($link->used_at);
        $this->assertNull($link->revoked_at);

        $this->post('/sign/'.$link->token, ['signature' => self::PNG])->assertRedirect();
        $receipt->refresh();
        $this->assertSame('signatures/receipt-'.$receipt->id.'-payer.png', $receipt->payer_signature_path);
        Storage::disk('local')->assertExists($receipt->payer_signature_path);
    }

    private function dueLease(): Lease
    {
        $property = Property::query()->create([
            'name' => 'عمارة التحصيل',
            'kind' => PropertyKind::Building->value,
            'address' => 'عنوان',
            'emirate' => 'sharjah',
            'city' => 'الشارقة',
            'area' => 'المنطقة',
            'plot_number' => '9',
        ]);
        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => 'شقة 9',
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => 'مستأجر التحصيل',
            'phone' => '0507654321',
            'kind' => 'person',
        ]);
        $lease = Lease::query()->create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'monthly_rent' => '1000.00',
            'annual_rent' => '12000.00',
            'due_day' => 1,
            'status' => LeaseStatus::Active,
        ]);
        RentCharge::query()->create([
            'lease_id' => $lease->id,
            'year' => 2026,
            'month' => 10,
            'due_date' => '2026-10-01',
            'amount' => '1000.00',
            'paid_amount' => '0.00',
            'status' => ChargeStatus::Due,
        ]);

        return $lease;
    }

    private function receipt(): Receipt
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
            'label' => 'شقة 1',
            'kind' => UnitKind::Apartment->value,
        ]);
        $tenant = Tenant::query()->create([
            'name' => 'مستأجر الاختبار',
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
            'due_day' => 1,
            'status' => LeaseStatus::Active,
        ]);
        $payment = Payment::query()->create([
            'lease_id' => $lease->id,
            'tenant_id' => $tenant->id,
            'unit_id' => $unit->id,
            'amount' => '1000.00',
            'method' => 'cash',
            'paid_on' => '2026-10-25',
        ]);

        return Receipt::query()->create([
            'number' => 1,
            'kind' => 'collection',
            'payment_id' => $payment->id,
            'amount' => '1000.00',
            'issued_on' => '2026-10-25',
            'signature_path' => 'signatures/payment-1-receiver.png',
            'payer_name' => $tenant->name,
            'property_name' => $property->name,
            'unit_label' => $unit->label,
            'method_label' => 'نقد',
            'coverage' => 'أكتوبر 2026',
        ]);
    }
}
