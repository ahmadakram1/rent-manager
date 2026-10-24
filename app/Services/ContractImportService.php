<?php

namespace App\Services;

use App\Enums\LeaseStatus;
use App\Enums\PropertyKind;
use App\Enums\TenantKind;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Enums\Emirate;
use App\Support\EmiratesId;
use App\Support\PhoneNumber;
use App\Support\Nationalities;
use App\Support\PropertyScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ContractImportService
{
    public function __construct(
        private RentScheduleService $schedules,
        private PaymentService $payments,
    ) {}

    /**
     * @param  array<string, mixed>  $parsed
     * @return array<string, mixed>
     */
    public function draft(array $parsed): array
    {
        $kinds = $this->kinds((string) ($parsed['unit']['type'] ?? ''));
        $propertyNo = $parsed['property']['property_no'] ?: $parsed['unit']['number'];
        $areaParts = array_values(array_filter([
            $parsed['property']['suburb'],
            $parsed['property']['area'],
        ]));
        $area = implode('، ', array_unique($areaParts));
        $place = $parsed['property']['area'] ?: $parsed['property']['suburb'] ?: $parsed['property']['city'];

        $tenantNotes = array_values(array_filter([
            $parsed['residence'] ? $this->residence($parsed['residence']) : null,
            ($parsed['tenant']['passport'] ?? null) ? 'جواز '.$parsed['tenant']['passport'] : null,
        ]));

        $lessor = $parsed['lessor'];
        $propertyNotes = array_values(array_filter([
            $lessor['name'] ? 'المالك: '.$lessor['name'] : null,
            $lessor['national_id'] ? 'هوية المالك '.$lessor['national_id'] : null,
            $lessor['phone'] ? 'هاتف المالك '.$lessor['phone'] : null,
            $lessor['email'] ? 'بريد المالك '.$lessor['email'] : null,
        ]));

        $unitNotes = array_values(array_filter([
            $parsed['unit']['type'] !== '' ? 'النوع في العقد: '.$parsed['unit']['type'] : null,
            empty($parsed['unit']['rooms']) && ! empty($parsed['unit']['measure_raw'])
                ? 'الغرف والمساحة ظهرتا متلاصقتين في الملف: '.$parsed['unit']['measure_raw'].' — افصل العدد قبل الحفظ'
                : null,
        ]));

        return [
            'contract_number' => $parsed['contract_number'],
            'unit_type_raw' => $parsed['unit']['type'],
            'known_unit_type' => $kinds['known'],
            'annual_rent' => $parsed['annual_rent'],
            'total_rent' => $parsed['total_rent'],
            'rent_from_total' => $parsed['rent_from_total'],
            'multiple_rent' => $parsed['multiple_rent'],
            'due_day_adjusted' => $parsed['due_day_adjusted'],
            'payments_assumed' => (bool) ($parsed['payments_assumed'] ?? false),
            'tenant' => [
                'name' => (string) $parsed['tenant']['name'],
                'kind' => TenantKind::Person->value,
                'phone' => (string) ($parsed['tenant']['phone'] ?? ''),
                'email' => (string) ($parsed['tenant']['email'] ?? ''),
                'national_id' => EmiratesId::present($parsed['tenant']['national_id'] ?? '') ?? '',
                'nationality' => Nationalities::match((string) ($parsed['tenant']['nationality'] ?? '')),
                'unified_number' => (string) ($parsed['tenant']['unified_no'] ?? ''),
                'trade_name' => '',
                'license_number' => '',
                'notes' => $this->clip(implode('، ', $tenantNotes)),
            ],
            'property' => [
                'name' => $this->clip($parsed['property']['name'] ?? ('عقار '.$propertyNo.($place ? ' '.$place : '')), 120),
                'kind' => $kinds['property'],
                'emirate' => (string) ($parsed['property']['emirate'] ?? ''),
                'city' => (string) ($parsed['property']['city'] ?? ''),
                'area' => $area,
                'municipality' => (string) ($parsed['property']['municipality'] ?? ''),
                'sector' => (string) ($parsed['property']['sector'] ?? ''),
                'plot_number' => (string) ($parsed['property']['government_no'] ?: $propertyNo),
                'property_number' => (string) ($parsed['property']['property_no'] ?? ''),
                'plot_address' => (string) ($parsed['property']['plot_address'] ?? ''),
                'deed_number' => (string) ($parsed['property']['deed_no'] ?? ''),
                'deed_date' => (string) ($parsed['property']['deed_date'] ?? ''),
                'address' => (string) ($parsed['property']['street'] ?: $this->composedAddress($parsed)),
                'notes' => $this->clip(implode('. ', $propertyNotes)),
            ],
            'unit' => [
                'label' => $kinds['label'].' '.$parsed['unit']['number'],
                'kind' => $kinds['unit'],
                'premise_number' => (string) ($parsed['unit']['sewa'] ?? ''),
                'floor' => (string) ($parsed['unit']['floor'] ?? ''),
                'rooms' => $parsed['unit']['rooms'] ? (string) $parsed['unit']['rooms'] : '',
                'area_sqm' => $parsed['unit']['sqm'] ? (string) $parsed['unit']['sqm'] : '',
                'notes' => $this->clip(implode('، ', array_filter([
                    ...$unitNotes,
                    ($parsed['unit']['sewage'] ?? null) ? 'الصرف الصحي '.$parsed['unit']['sewage'] : null,
                    ($parsed['unit']['measure_raw'] ?? null) && ! empty($parsed['unit']['rooms'])
                        ? 'المساحة في الملف: '.$parsed['unit']['measure_raw'].' — راجعها قبل الحفظ'
                        : null,
                ]))),
            ],
            'lease' => [
                'start_date' => $parsed['start_date'],
                'end_date' => $parsed['end_date'],
                'monthly_rent' => $this->installment($parsed),
                'annual_rent' => $parsed['annual_rent'] ?? $parsed['total_rent'],
                'payment_count' => $this->paymentCount($parsed),
                'due_day' => $parsed['due_day'],
                'notes' => $this->leaseNotes($parsed),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    public function inspect(array $draft, string $contractNumber): array
    {
        $blockers = [];
        $notices = [];
        $tenantMatch = $this->matchTenant($draft['tenant']);
        $property = $this->matchProperty($draft['property']);
        $plot = trim((string) ($draft['property']['plot_number'] ?? ''));
        if ($plot !== '' && $property === null && $this->visibleProperties()->where('plot_number', $plot)->count() > 1) {
            $blockers[] = 'أكثر من عقار على القطعة '.$plot.'. لا يمكن اختيار العقار تلقائيًا.';
        }
        $unit = $property ? $this->matchUnit($property, (string) $draft['unit']['label']) : null;
        $active = $unit?->leases()->where('status', LeaseStatus::Active)->with('tenant')->first();
        $byNumber = Lease::query()->where('contract_number', $contractNumber)->first();

        if ($draft['rent_from_total'] ?? false) {
            $notices[] = 'لم يُذكر الإيجار السنوي، وحُسب القسط الشهري من إجمالي الإيجار.';
        } elseif (($draft['annual_rent'] ?? null) && ($draft['total_rent'] ?? null) && bccomp((string) $draft['annual_rent'], (string) $draft['total_rent'], 2) !== 0) {
            $notices[] = 'الإيجار السنوي '.$this->money($draft['annual_rent']).' والإجمالي في العقد '.$this->money($draft['total_rent']).'. الأقساط الشهرية تُحسب من السنوي.';
        }

        if ($draft['multiple_rent'] ?? false) {
            $notices[] = 'العقد يذكر قيم إيجار متعددة. راجع القسط الشهري قبل الحفظ.';
        }

        if ($draft['due_day_adjusted'] ?? false) {
            $notices[] = 'يوم بداية العقد بعد 28، فضُبط الاستحقاق على يوم 28.';
        }

        if ($draft['payments_assumed'] ?? false) {
            $notices[] = 'العقد لا يذكر عدد الدفعات، ووُضعت دفعة واحدة. يمكن تغيير العدد قبل الحفظ.';
        }

        if ($this->expired($draft)) {
            $blockers[] = 'العقد منتهٍ بتاريخ '.$draft['lease']['end_date'].'. لا يمكن رفع عقد منتهٍ.';
        }

        if (! ($draft['known_unit_type'] ?? true)) {
            $notices[] = 'نوع الوحدة في العقد «'.($draft['unit_type_raw'] ?: 'غير مذكور').'». راجع نوع العقار والوحدة قبل الحفظ.';
        }

        if (! filled($draft['property']['plot_number'])) {
            $blockers[] = 'رقم القطعة غير موجود في العقد.';
        }

        $mode = 'create';

        $sameTenantOnUnit = $tenantMatch && $unit
            && $unit->leases()->where('tenant_id', $tenantMatch['id'])->where('status', LeaseStatus::Active)->exists();

        if ($byNumber) {
            $blockers[] = 'هذا العقد مرفوع مسبقًا برقم '.$contractNumber.'.';
            $mode = 'blocked';
        } elseif ($sameTenantOnUnit) {
            $blockers[] = 'المستأجر «'.$tenantMatch['name'].'» مسجّل على الوحدة «'.$unit->label.'». لا يمكن رفع العقد لنفس الشخص ونفس الوحدة. إذا كانت الوحدة مختلفة يمكن رفعه.';
            $mode = 'blocked';
        } elseif ($unit && $active) {
            $blockers[] = 'الوحدة '.$unit->label.' عليها عقد ساري للمستأجر '.$active->tenant->name.'. لا يمكن رفع عقد آخر على نفس الوحدة.';
            $mode = 'blocked';
        }

        if ($mode === 'create' && $property && ! $unit) {
            $kindError = $this->kindError($property, UnitKind::from($draft['unit']['kind']));
            if ($kindError !== null) {
                $blockers[] = $kindError;
                $mode = 'blocked';
            }
        }

        if ($blockers !== []) {
            $mode = 'blocked';
        }

        if ($tenantMatch) {
            $places = $tenantMatch['places'] === [] ? 'لا عقد ساري له الآن' : implode('، ', $tenantMatch['places']);
            $notices[] = 'المستأجر «'.$tenantMatch['name'].'» موجود. عقوده: '.$places.'.';
        }

        if ($mode === 'create' && $property) {
            $notices[] = $unit
                ? 'العقار «'.$property->name.'» والوحدة «'.$unit->label.'» موجودان، وسيُربط العقد بهما.'
                : 'العقار «'.$property->name.'» موجود. ستُضاف الوحدة «'.$draft['unit']['label'].'» إليه.';
        }

        if ($mode === 'create' && ! $property) {
            $notices[] = 'سيُنشأ عقار جديد ووحدة جديدة.';
        }

        if ($mode === 'create' && ! $tenantMatch) {
            $notices[] = 'سيُنشأ مستأجر جديد.';
        }

        $fields = $this->checklist($draft, $contractNumber);
        foreach ($fields as $field) {
            if ($field['state'] === 'missing') {
                $notices[] = $field['label'].' غير موجود في العقد. أكمله قبل التأكيد.';
            }
            if ($field['state'] === 'invalid') {
                $notices[] = $field['label'].' غير صالح.';
            }
            if ($field['state'] === 'warning' && $field['detail'] !== '') {
                $notices[] = $field['detail'];
            }
        }

        return [
            'mode' => $mode,
            'blockers' => array_values(array_unique($blockers)),
            'notices' => array_values(array_unique($notices)),
            'contract_number' => $contractNumber,
            'tenant_match' => $tenantMatch ? [
                'id' => $tenantMatch['id'],
                'name' => $tenantMatch['name'],
                'phone' => $tenantMatch['phone'],
                'national_id' => $tenantMatch['national_id'],
                'strength' => $tenantMatch['strength'],
                'places' => $tenantMatch['places'],
            ] : null,
            'property_match' => $property ? ['id' => $property->id, 'name' => $property->name] : null,
            'unit_match' => $unit ? ['id' => $unit->id, 'label' => $unit->label] : null,
            'existing_lease_id' => null,
            'fields' => $fields,
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<int, array{key: string, label: string, state: string, detail: string}>
     */
    private function checklist(array $draft, string $contractNumber): array
    {
        $name = trim((string) ($draft['tenant']['name'] ?? ''));
        $phone = trim((string) ($draft['tenant']['phone'] ?? ''));
        $emirate = (string) ($draft['property']['emirate'] ?? '');
        $known = Emirate::tryFrom($emirate);
        $readable = in_array($emirate, [Emirate::Sharjah->value, Emirate::AbuDhabi->value, Emirate::Ajman->value], true);
        $start = (string) ($draft['lease']['start_date'] ?? '');
        $end = (string) ($draft['lease']['end_date'] ?? '');
        $endState = $end === '' ? 'missing' : ($start !== '' && $end <= $start ? 'invalid' : 'valid');

        return [
            ['key' => 'name', 'label' => 'اسم المستأجر', 'state' => $name === '' ? 'missing' : 'valid', 'detail' => ''],
            ['key' => 'phone', 'label' => 'رقم جوال المستأجر', 'state' => $phone === '' ? 'missing' : (PhoneNumber::valid($phone) ? 'valid' : 'invalid'), 'detail' => ''],
            ['key' => 'number', 'label' => 'رقم العقد', 'state' => trim($contractNumber) === '' ? 'missing' : 'valid', 'detail' => ''],
            ['key' => 'emirate', 'label' => 'الإمارة', 'state' => $known === null ? 'missing' : ($readable ? 'valid' : 'warning'), 'detail' => $known !== null && ! $readable ? 'الإمارة '.$known->label().' تُحفظ كبيان، ولا يوجد قارئ آلي مخصص لعقودها. راجعها قبل التأكيد.' : ''],
            ['key' => 'start', 'label' => 'تاريخ البداية', 'state' => $start === '' ? 'missing' : 'valid', 'detail' => ''],
            ['key' => 'end', 'label' => 'تاريخ النهاية', 'state' => $endState, 'detail' => ''],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $session
     */
    public function commit(array $input, array $session): Lease
    {
        $draft = [
            'tenant' => $input['tenant'],
            'property' => $input['property'],
            'unit' => $input['unit'],
            'lease' => $input['lease'],
            'annual_rent' => $session['draft']['annual_rent'] ?? null,
            'total_rent' => $session['draft']['total_rent'] ?? null,
            'rent_from_total' => $session['draft']['rent_from_total'] ?? false,
            'multiple_rent' => $session['draft']['multiple_rent'] ?? false,
            'due_day_adjusted' => false,
            'known_unit_type' => true,
            'unit_type_raw' => $session['draft']['unit_type_raw'] ?? '',
        ];
        $draft['lease']['payment_count'] = max(1, min(12, (int) ($draft['lease']['payment_count'] ?? $session['draft']['lease']['payment_count'] ?? 12)));
        $draft['lease']['annual_rent'] = $draft['lease']['annual_rent'] ?? $session['draft']['annual_rent'] ?? $session['draft']['lease']['annual_rent'] ?? bcmul((string) $draft['lease']['monthly_rent'], (string) $draft['lease']['payment_count'], 2);
        $draft['lease']['monthly_rent'] = bcdiv((string) $draft['lease']['annual_rent'], (string) $draft['lease']['payment_count'], 2);
        $draft['tenant']['nationality'] = filled($draft['tenant']['nationality'] ?? null) ? $draft['tenant']['nationality'] : ($session['draft']['tenant']['nationality'] ?? null);
        $draft['tenant']['email'] = filled($draft['tenant']['email'] ?? null) ? $draft['tenant']['email'] : null;

        $review = $this->inspect($draft, (string) $session['contract_number']);

        if ($this->expired($session['draft'] ?? []) || $this->expired($draft)) {
            throw ValidationException::withMessages([
                'lease.end_date' => 'العقد منتهٍ. لا يمكن رفع عقد منتهٍ.',
            ]);
        }

        if ($review['mode'] === 'blocked') {
            throw ValidationException::withMessages([
                'lease.start_date' => $review['blockers'][0] ?? 'لا يمكن حفظ العقد.',
            ]);
        }

        if ($review['mode'] === 'attach') {
            return $this->attach($review['existing_lease_id'], $session);
        }

        if ($review['tenant_match'] && $review['tenant_match']['strength'] === 'identity' && $input['tenant_choice'] !== 'link') {
            throw ValidationException::withMessages([
                'tenant_choice' => 'المستأجر «'.$review['tenant_match']['name'].'» موجود. أكّد إضافته على هذه الوحدة، ولن يُنشأ مستأجر مكرر.',
            ]);
        }

        $lease = DB::transaction(function () use ($draft, $input, $session, $review) {
            $tenant = $this->resolveTenant($draft['tenant'], $review['tenant_match'], $input['tenant_choice']);
            $property = $this->resolveProperty($draft['property'], $review['property_match']['id'] ?? null);
            $unit = $this->resolveUnit($property, $draft['unit'], $review['unit_match']['id'] ?? null);
            $tenantWasNew = $tenant->wasRecentlyCreated;
            $propertyWasNew = $property->wasRecentlyCreated;
            $unitWasNew = $unit->wasRecentlyCreated;

            if ($unit->leases()->where('status', LeaseStatus::Active)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'unit.label' => 'هذه الوحدة عليها عقد ساري.',
                ]);
            }

            if (Lease::query()->where('contract_number', $session['contract_number'])->exists()) {
                throw ValidationException::withMessages([
                    'lease.start_date' => 'هذا العقد مرفوع مسبقًا.',
                ]);
            }

            $lease = Lease::query()->create([
                'unit_id' => $unit->id,
                'tenant_id' => $tenant->id,
                'start_date' => $draft['lease']['start_date'],
                'end_date' => $draft['lease']['end_date'],
                'monthly_rent' => $draft['lease']['monthly_rent'],
                'annual_rent' => bcadd((string) $draft['lease']['annual_rent'], '0', 2),
                'payment_count' => (int) $draft['lease']['payment_count'],
                'due_day' => (int) $draft['lease']['due_day'],
                'status' => LeaseStatus::Active,
                'notes' => $draft['lease']['notes'] ?: null,
                'contract_number' => $session['contract_number'],
            ]);

            $this->schedules->generate($lease);
            if (($input['instrument'] ?? 'later') === 'checks' && is_array($input['checks'] ?? null)) {
                $this->payments->recordContractChecks($lease, $input['checks']);
                ActivityLogger::record('created', 'check', 'سُجّلت '.count($input['checks']).' شيكات مع '.ActivityLogger::leaseLine($lease));
            }
            $this->storeFile($lease, (string) $session['path']);

            if ($tenantWasNew) {
                ActivityLogger::record('created', 'tenant', 'أُضيف المستأجر '.$tenant->name);
            }
            if ($propertyWasNew) {
                ActivityLogger::record('created', 'property', 'أُضيف العقار '.$property->name);
            }
            if ($unitWasNew) {
                ActivityLogger::record('created', 'unit', 'أُضيفت الوحدة '.$unit->label.' في '.$property->name);
            }
            ActivityLogger::record('created', 'lease', 'أُضيف '.ActivityLogger::leaseLine($lease));

            return $lease;
        });

        return $lease;
    }

    /**
     * @param  array<string, mixed>  $tenant
     * @return array{id: int, name: string, phone: ?string, national_id: ?string, strength: string, places: array<int, string>}|null
     */
    private function matchTenant(array $tenant): ?array
    {
        $id = $this->digits($tenant['national_id'] ?? null);
        $license = trim((string) ($tenant['license_number'] ?? ''));
        $phone = $this->digits($tenant['phone'] ?? null);
        $name = mb_strtolower(trim((string) ($tenant['name'] ?? '')));

        $found = null;
        $strength = null;

        if (strlen($id) >= 10) {
            $found = Tenant::query()->get()->first(fn (Tenant $row) => $this->digits($row->national_id) === $id);
            $strength = 'identity';
        }

        if (! $found && $license !== '') {
            $found = Tenant::query()->where('license_number', $license)->first();
            $strength = 'identity';
        }

        if (! $found && strlen($phone) >= 9) {
            $tail = substr($phone, -9);
            $found = Tenant::query()->get()->first(fn (Tenant $row) => str_ends_with($this->digits($row->phone), $tail));
            $strength = 'identity';
        }

        if (! $found && $name !== '') {
            $found = Tenant::query()->get()->first(fn (Tenant $row) => mb_strtolower(trim($row->name)) === $name);
            $strength = 'name';
        }

        if (! $found || $strength === null) {
            return null;
        }

        $places = PropertyScope::leases(
            Lease::query()->where('tenant_id', $found->id)->with('unit.property')->orderByDesc('start_date')
        )
            ->limit(4)
            ->get()
            ->map(fn (Lease $lease) => $lease->unit->placeLine().($lease->status === LeaseStatus::Active ? '' : ' (منتهٍ)'))
            ->all();

        return [
            'id' => $found->id,
            'name' => $found->name,
            'phone' => $found->phone,
            'national_id' => EmiratesId::present($found->national_id),
            'strength' => $strength,
            'places' => $places,
        ];
    }

    private function visibleProperties()
    {
        return PropertyScope::properties(Property::query());
    }

    /**
     * @param  array<string, mixed>  $property
     */
    private function matchProperty(array $property): ?Property
    {
        $plot = trim((string) ($property['plot_number'] ?? ''));
        if ($plot === '') {
            return null;
        }

        $rows = $this->visibleProperties()->where('plot_number', $plot)->get();
        if ($rows->count() === 1) {
            return $rows->first();
        }

        $city = trim((string) ($property['city'] ?? ''));
        $narrow = $rows->filter(fn (Property $row) => $row->city === $city)->values();

        return $narrow->count() === 1 ? $narrow->first() : null;
    }

    private function matchUnit(Property $property, string $label): ?Unit
    {
        $exact = $property->units()->where('label', $label)->first();
        if ($exact) {
            return $exact;
        }

        if (preg_match('/(\d+)\s*$/u', $label, $match) !== 1) {
            return null;
        }

        $number = $match[1];

        return $property->units->first(function (Unit $unit) use ($number) {
            return preg_match('/(?:^|\s)'.preg_quote($number, '/').'$/u', $unit->label) === 1;
        });
    }

    private function kindError(Property $property, UnitKind $kind): ?string
    {
        if ($property->singleUnit() && $property->units()->exists()) {
            return 'العقار «'.$property->name.'» يضم وحدة واحدة فقط.';
        }

        if ($property->behavior() === PropertyKind::Shops && $kind !== UnitKind::Shop) {
            return 'بناية المحلات لا تضم إلا محلات.';
        }

        if ($property->behavior() === PropertyKind::House && $kind !== UnitKind::House) {
            return 'وحدة البيت الشعبي تبقى بيتًا.';
        }

        if ($property->behavior() === PropertyKind::Standalone && $kind !== UnitKind::Shop) {
            return 'وحدة المحل المستقل تبقى محلًا.';
        }

        if ($property->behavior() === PropertyKind::Building && $kind === UnitKind::House) {
            return 'العمارة تضم شققًا ومحلات، لا بيتًا شعبيًا.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $match
     */
    private function resolveTenant(array $data, ?array $match, string $choice): Tenant
    {
        if ($match && ($match['strength'] === 'identity' || $choice === 'link')) {
            return Tenant::query()->findOrFail($match['id']);
        }

        return Tenant::query()->create([
            'name' => $data['name'],
            'kind' => $data['kind'],
            'phone' => $data['phone'],
            'email' => filled($data['email'] ?? null) ? $data['email'] : null,
            'trade_name' => filled($data['trade_name'] ?? null) ? $data['trade_name'] : null,
            'license_number' => filled($data['license_number'] ?? null) ? $data['license_number'] : null,
            'national_id' => filled($data['national_id'] ?? null) ? $data['national_id'] : null,
            'nationality' => filled($data['nationality'] ?? null) ? $data['nationality'] : null,
            'unified_number' => filled($data['unified_number'] ?? null) ? $data['unified_number'] : null,
            'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveProperty(array $data, ?int $propertyId): Property
    {
        if ($propertyId) {
            PropertyScope::authorizeProperty($propertyId);

            return Property::query()->lockForUpdate()->findOrFail($propertyId);
        }

        if (PropertyScope::ids() !== null) {
            throw ValidationException::withMessages([
                'property.name' => 'لا يمكن إضافة عقار جديد من هذا الحساب.',
            ]);
        }

        return Property::query()->create([
            'name' => $data['name'],
            'kind' => $data['kind'],
            'emirate' => $data['emirate'],
            'city' => $data['city'],
            'area' => $data['area'],
            'municipality' => filled($data['municipality'] ?? null) ? $data['municipality'] : null,
            'sector' => filled($data['sector'] ?? null) ? $data['sector'] : null,
            'plot_number' => $data['plot_number'],
            'property_number' => filled($data['property_number'] ?? null) ? $data['property_number'] : null,
            'plot_address' => filled($data['plot_address'] ?? null) ? $data['plot_address'] : null,
            'deed_number' => filled($data['deed_number'] ?? null) ? $data['deed_number'] : null,
            'deed_date' => filled($data['deed_date'] ?? null) ? $data['deed_date'] : null,
            'address' => filled($data['address'] ?? null) ? $data['address'] : '',
            'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveUnit(Property $property, array $data, ?int $unitId): Unit
    {
        if ($unitId) {
            $unit = Unit::query()->lockForUpdate()->findOrFail($unitId);
            PropertyScope::authorizeUnit($unit);
            if ((int) $unit->property_id !== (int) $property->id) {
                throw ValidationException::withMessages([
                    'unit.label' => 'هذه الوحدة ليست ضمن العقار المحدد.',
                ]);
            }

            return $unit;
        }

        $kind = UnitKind::from($data['kind']);
        $error = $this->kindError($property, $kind);
        if ($error !== null) {
            throw ValidationException::withMessages(['unit.kind' => $error]);
        }

        return Unit::query()->create([
            'property_id' => $property->id,
            'label' => $data['label'],
            'kind' => $kind,
            'floor' => filled($data['floor'] ?? null) ? $data['floor'] : null,
            'premise_number' => filled($data['premise_number'] ?? null) ? $data['premise_number'] : null,
            'rooms' => filled($data['rooms'] ?? null) ? (int) $data['rooms'] : null,
            'area_sqm' => filled($data['area_sqm'] ?? null) ? bcadd((string) $data['area_sqm'], '0', 2) : null,
            'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function attach(?int $leaseId, array $session): Lease
    {
        $lease = Lease::query()->findOrFail($leaseId);
        PropertyScope::authorizeLease($lease);

        if (filled($lease->contract_path)) {
            throw ValidationException::withMessages([
                'lease.start_date' => 'ملف هذا العقد مرفوع مسبقًا.',
            ]);
        }

        if ($lease->contract_number === null) {
            $lease->contract_number = $session['contract_number'];
            $lease->save();
        }

        $this->storeFile($lease, (string) $session['path']);
        ActivityLogger::record('updated', 'lease', 'عُدّل '.ActivityLogger::leaseLine($lease).' وأُرفق ملفه');

        return $lease;
    }

    /**
     * @param  array<string, mixed>  $draft
     */
    private function expired(array $draft): bool
    {
        $end = substr((string) ($draft['lease']['end_date'] ?? ''), 0, 10);

        return $end !== '' && $end < today()->toDateString();
    }

    private function storeFile(Lease $lease, string $temporaryPath): void
    {
        if (! preg_match('/^contract-imports\/[0-9a-fA-F-]{36}\.pdf$/', $temporaryPath)) {
            throw ValidationException::withMessages([
                'contract' => 'ملف العقد غير صالح.',
            ]);
        }

        Storage::disk('local')->makeDirectory('contracts');
        $final = 'contracts/lease-'.$lease->id.'.pdf';
        $created = $lease->wasRecentlyCreated;
        Storage::disk('local')->move($temporaryPath, $final);
        $lease->update(['contract_path' => $final]);
        $lease->wasRecentlyCreated = $created;
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function leaseNotes(array $parsed): string
    {
        $parts = array_filter([
            'عقد '.$parsed['contract_number'].($parsed['issue_date'] ? ' بتاريخ '.$parsed['issue_date'] : ''),
            $parsed['annual_rent'] ? 'السنوي '.$this->money($parsed['annual_rent']) : null,
            $parsed['total_rent'] ? 'الإجمالي '.$this->money($parsed['total_rent']) : null,
            $parsed['occupants'] ? 'قاطنون '.$parsed['occupants'] : null,
            $parsed['payment_count'] ? $parsed['payment_count'].' دفعة' : null,
            $parsed['payment_method'] ? 'الدفع '.$this->payment($parsed['payment_method']) : null,
            $parsed['grace_days'] ? 'سماح '.$parsed['grace_days'].' يوم' : null,
            ($parsed['security'] ?? null) ? 'تأمين '.$parsed['security'] : null,
            ($parsed['payments_assumed'] ?? false) ? 'عدد الدفعات غير مذكور، ووُضعت دفعة واحدة' : null,
            'كهرباء وماء ورسوم العقد والصيانة على المستأجر',
        ]);

        return $this->clip(implode('، ', $parts));
    }

    /**
     * @return array{property: string, unit: string, label: string, known: bool}
     */
    private function kinds(string $type): array
    {
        return match (strtolower(trim($type))) {
            'apartment', 'flat', 'studio' => ['property' => PropertyKind::Building->value, 'unit' => UnitKind::Apartment->value, 'label' => 'شقة', 'known' => true],
            'shop', 'store' => ['property' => PropertyKind::Shops->value, 'unit' => UnitKind::Shop->value, 'label' => 'محل', 'known' => true],
            'office', 'warehouse', 'showroom' => ['property' => PropertyKind::Shops->value, 'unit' => UnitKind::Shop->value, 'label' => 'محل', 'known' => false],
            'villa', 'house' => ['property' => PropertyKind::House->value, 'unit' => UnitKind::House->value, 'label' => 'بيت', 'known' => true],
            default => ['property' => PropertyKind::Building->value, 'unit' => UnitKind::Apartment->value, 'label' => 'وحدة', 'known' => false],
        };
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    /**
     * @param  array<string, mixed>  $parsed
     */
    private function composedAddress(array $parsed): string
    {
        $parts = array_values(array_unique(array_filter([
            $parsed['property']['area'] ?? null,
            $parsed['property']['suburb'] ?? null,
            $parsed['property']['city'] ?? null,
        ])));

        return implode('، ', $parts);
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function paymentCount(array $parsed): int
    {
        return max(1, min(12, (int) ($parsed['payment_count'] ?: 12)));
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function installment(array $parsed): string
    {
        $annual = $parsed['annual_rent'] ?? $parsed['total_rent'] ?? $parsed['monthly_rent'];

        return bcdiv((string) $annual, (string) $this->paymentCount($parsed), 2);
    }

    private function payment(string $method): string
    {
        return match (strtolower($method)) {
            'cash' => 'نقد',
            'cheque', 'check' => 'شيك',
            'bank transfer' => 'تحويل بنكي',
            default => $method,
        };
    }

    private function residence(string $value): string
    {
        return match (strtolower($value)) {
            'residential' => 'سكني',
            'family' => 'سكن عائلي',
            'single' => 'سكن أفراد',
            'staff' => 'سكن موظفين',
            default => $value,
        };
    }

    private function money(string $amount): string
    {
        return number_format((float) $amount, 0, '.', ',').' درهم';
    }

    private function digits(?string $value): string
    {
        return preg_replace('/\D/', '', (string) $value) ?? '';
    }

    private function clip(string $value, int $limit = 1000): string
    {
        return mb_substr($value, 0, $limit);
    }
}
