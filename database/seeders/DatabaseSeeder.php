<?php

namespace Database\Seeders;

use App\Enums\Emirate;
use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\TenantKind;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Services\RentScheduleService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->create([
            'name' => 'المشرف',
            'username' => 'Admin',
            'password' => 'ChangeMe!Local',
            'is_admin' => true,
        ]);

        $property = Property::query()->create([
            'name' => 'عقار 102 حي الشرق',
            'kind' => PropertyKind::Building,
            'emirate' => Emirate::Sharjah,
            'city' => 'خورفكان',
            'area' => 'الخالدية، حي الشرق',
            'plot_number' => '463',
            'address' => 'بلدية مدينة خورفكان',
            'notes' => 'سند ملكية 8659 بتاريخ 12-03-2026. رقم حكومي 463، رقم العقار 102. المالك: يعقوب احمد حسن غريب الحوسنى، هوية 784194469504271، هاتف 0503140273، بريد Yaaqoub_4011@hotmail.com.',
        ]);

        $unit = Unit::query()->create([
            'property_id' => $property->id,
            'label' => 'شقة 102',
            'kind' => UnitKind::Apartment,
            'notes' => 'شقة عائلية، 3 غرف، مساحة 75 متر مربع. معرف سيوا 261190094.',
        ]);

        $tenant = Tenant::query()->create([
            'name' => 'دينيش روبشاند جايسوال',
            'kind' => TenantKind::Person,
            'phone' => '0501788719',
            'email' => 'dinesh@gmail.com',
            'national_id' => '784-1989-2170990-7',
            'notes' => 'الجنسية الهند. الرقم الموحد 223566473. قاطن واحد، سكن عائلي.',
        ]);

        $lease = Lease::query()->create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-03-25',
            'end_date' => '2027-03-24',
            'monthly_rent' => '2500.00',
            'due_day' => 25,
            'status' => LeaseStatus::Active,
            'notes' => 'عقد إيجار سكني رقم 202600006800386 بتاريخ 24-03-2026. الإيجار السنوي 30000 درهم، والقيمة الإجمالية في العقد 27500 درهم دفعة نقدية واحدة. فترة سماح 30 يومًا. الكهرباء والماء ورسوم العقد والتجديد والصيانة على المستأجر.',
        ]);

        app(RentScheduleService::class)->generate($lease);
    }
}
