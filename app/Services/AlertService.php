<?php

namespace App\Services;

use App\Enums\CheckStatus;
use App\Enums\LeaseStatus;
use App\Models\Check;
use App\Models\Expense;
use App\Models\Lease;
use App\Models\RentCharge;
use App\Models\ServiceContract;
use App\Models\Unit;
use App\Support\ArabicDate;
use Carbon\CarbonInterface;

class AlertService
{
    /** @var array<int, int>|null */
    private ?array $onlyIds = null;

    /**
     * @param  array<int, int>|null  $propertyIds
     */
    public function limitTo(?array $propertyIds): self
    {
        $this->onlyIds = $propertyIds;

        return $this;
    }

    /**
     * @return array<int, array{tone: string, title: string, body: string, href: string}>
     */
    public function collect(?int $propertyId = null, ?int $unitId = null): array
    {
        $alerts = [];
        if ($unitId && ! $propertyId) {
            $propertyId = Unit::query()->whereKey($unitId)->value('property_id');
        }

        $today = today()->toDateString();
        $dueToday = RentCharge::query()
            ->with(['lease.tenant', 'lease.unit'])
            ->tap(fn ($query) => $this->limitCharges($query, $propertyId, $unitId))
            ->where('waived', false)
            ->where('due_date', $today)
            ->whereColumn('paid_amount', '<', 'amount')
            ->get();
        $openToday = $dueToday->countBy('lease_id');

        $overdue = RentCharge::query()
            ->with(['lease.tenant', 'lease.unit'])
            ->tap(fn ($query) => $this->limitCharges($query, $propertyId, $unitId))
            ->where('waived', false)
            ->where('due_date', '<', $today)
            ->whereColumn('paid_amount', '<', 'amount')
            ->orderBy('due_date')
            ->get()
            ->groupBy('lease_id');

        foreach ($overdue as $leaseId => $charges) {
            $lease = $charges->first()->lease;
            $openNow = $charges->count() + (int) ($openToday[(int) $leaseId] ?? $openToday[(string) $leaseId] ?? 0);
            $deferred = $charges->contains(fn (RentCharge $charge) => $charge->deferred);
            $extra = ($deferred && $openNow >= 2) ? ' المطلوب أكثر من شهر.' : '';

            $alerts[] = [
                'tone' => 'danger',
                'title' => 'متأخر',
                'body' => $lease->tenant->name.' — '.$lease->unit->label.$extra,
                'href' => '/units/'.$lease->unit_id.'/statement',
            ];
        }

        foreach ($dueToday as $charge) {
            $alerts[] = [
                'tone' => 'warning',
                'title' => 'يوم الاستحقاق',
                'body' => 'استحقاق اليوم: '.$charge->lease->tenant->name.' — '.ArabicDate::period($charge->year, $charge->month),
                'href' => '/collections/create?lease='.$charge->lease_id.'&charge='.$charge->id,
            ];
        }

        $checks = Check::query()
            ->with(['payment.tenant'])
            ->tap(fn ($query) => $this->limitChecks($query, $propertyId, $unitId))
            ->whereIn('status', [CheckStatus::Pending, CheckStatus::Partial])
            ->where('due_on', '<=', $today)
            ->orderBy('due_on')
            ->get();

        foreach ($checks as $check) {
            $todayDue = $check->due_on->isToday();
            $partial = $check->status === CheckStatus::Partial;
            $alerts[] = [
                'tone' => $todayDue ? 'warning' : 'danger',
                'title' => $partial ? 'شيك مسدد جزئي' : ($todayDue ? 'شيك مستحق اليوم' : 'شيك تأخر صرفه'),
                'body' => 'شيك رقم '.$check->number.' — '.$check->payment->tenant->name,
                'href' => '/collections',
            ];
        }

        $returned = Check::query()
            ->with(['payment.tenant'])
            ->tap(fn ($query) => $this->limitChecks($query, $propertyId, $unitId))
            ->where('status', CheckStatus::Returned)
            ->orderBy('due_on')
            ->get();

        foreach ($returned as $check) {
            $alerts[] = [
                'tone' => 'danger',
                'title' => 'شيك مرتجع',
                'body' => 'شيك رقم '.$check->number.' رجع من البنك — '.$check->payment->tenant->name,
                'href' => '/collections',
            ];
        }

        $payables = ServiceContract::query()
            ->when($propertyId, fn ($query) => $query->where('property_id', $propertyId))
            ->when($this->onlyList(), fn ($query, $ids) => $query->whereIn('property_id', $ids))
            ->where('payment_due_on', '<=', $today)
            ->where('payment_settled', false)
            ->orderBy('payment_due_on')
            ->get();

        foreach ($payables as $contract) {
            $alerts[] = [
                'tone' => 'warning',
                'title' => 'دفعة خارجة',
                'body' => 'مستحق الدفع لـ '.$contract->provider_name,
                'href' => '/service-contracts/'.$contract->id.'/edit',
            ];
        }

        $days = (int) config('rent.alert_days', 30);
        $until = today()->addDays($days)->toDateString();

        $expenses = Expense::query()
            ->with('property')
            ->when($propertyId, fn ($query) => $query->where('property_id', $propertyId))
            ->when($this->onlyList(), fn ($query, $ids) => $query->whereIn('property_id', $ids))
            ->where('spent_on', '>=', $today)
            ->where('spent_on', '<=', $until)
            ->orderBy('spent_on')
            ->get();

        foreach ($expenses as $expense) {
            $todayDue = $expense->spent_on->isToday();
            $alerts[] = [
                'tone' => $todayDue ? 'warning' : 'info',
                'title' => $todayDue ? 'مصروف اليوم' : 'موعد مصروف',
                'body' => $expense->title.' — '.$expense->property->name.' — '.ActivityLogger::money($expense->amount).' درهم — '.self::arrivesIn($expense->spent_on),
                'href' => '/expenses/'.$expense->id.'/edit',
            ];
        }

        $endingLeases = Lease::query()
            ->with(['tenant', 'unit'])
            ->tap(fn ($query) => $this->limitLeases($query, $propertyId, $unitId))
            ->where('status', LeaseStatus::Active)
            ->where('end_date', '>=', $today)
            ->where('end_date', '<=', $until)
            ->orderBy('end_date')
            ->get();

        foreach ($endingLeases as $lease) {
            $alerts[] = [
                'tone' => 'info',
                'title' => 'قرب انتهاء عقد الإيجار',
                'body' => 'عقد '.$lease->tenant->name.' في '.$lease->unit->label.' '.self::endsIn($lease->end_date),
                'href' => '/leases/'.$lease->id,
            ];
        }

        $endingServices = ServiceContract::query()
            ->when($propertyId, fn ($query) => $query->where('property_id', $propertyId))
            ->when($this->onlyList(), fn ($query, $ids) => $query->whereIn('property_id', $ids))
            ->where('end_date', '>=', $today)
            ->where('end_date', '<=', $until)
            ->orderBy('end_date')
            ->get();

        foreach ($endingServices as $contract) {
            $alerts[] = [
                'tone' => 'info',
                'title' => 'قرب انتهاء عقد الخدمة',
                'body' => $contract->title.' '.self::endsIn($contract->end_date),
                'href' => '/service-contracts/'.$contract->id.'/edit',
            ];
        }

        return $alerts;
    }

    private function limitCharges($query, ?int $propertyId, ?int $unitId): void
    {
        if ($unitId) {
            $query->whereHas('lease', fn ($lease) => $lease->where('unit_id', $unitId));
        } elseif ($propertyId) {
            $query->whereHas('lease.unit', fn ($unit) => $unit->where('property_id', $propertyId));
        }

        $ids = $this->onlyList();
        if ($ids !== null) {
            $query->whereHas('lease.unit', fn ($unit) => $unit->whereIn('property_id', $ids));
        }
    }

    private function limitChecks($query, ?int $propertyId, ?int $unitId): void
    {
        if ($unitId) {
            $query->whereHas('payment', fn ($payment) => $payment->where('unit_id', $unitId));
        } elseif ($propertyId) {
            $query->whereHas('payment.unit', fn ($unit) => $unit->where('property_id', $propertyId));
        }

        $ids = $this->onlyList();
        if ($ids !== null) {
            $query->whereHas('payment.unit', fn ($unit) => $unit->whereIn('property_id', $ids));
        }
    }

    private function limitLeases($query, ?int $propertyId, ?int $unitId): void
    {
        if ($unitId) {
            $query->where('unit_id', $unitId);
        } elseif ($propertyId) {
            $query->whereHas('unit', fn ($unit) => $unit->where('property_id', $propertyId));
        }

        $ids = $this->onlyList();
        if ($ids !== null) {
            $query->whereHas('unit', fn ($unit) => $unit->whereIn('property_id', $ids));
        }
    }

    /**
     * @return array<int, int>|null
     */
    private function onlyList(): ?array
    {
        if ($this->onlyIds === null) {
            return null;
        }

        return $this->onlyIds === [] ? [0] : $this->onlyIds;
    }

    private static function endsIn(CarbonInterface $date): string
    {
        $left = (int) today()->startOfDay()->diffInDays($date->copy()->startOfDay(), false);

        if ($left <= 0) {
            return 'ينتهي اليوم';
        }

        return 'ينتهي خلال '.$left.' يومًا';
    }

    private static function arrivesIn(CarbonInterface $date): string
    {
        $left = (int) today()->startOfDay()->diffInDays($date->copy()->startOfDay(), false);

        if ($left <= 0) {
            return 'اليوم';
        }

        return 'خلال '.$left.' يومًا';
    }
}
