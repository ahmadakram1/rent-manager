<?php

namespace App\Services;

use App\Enums\Emirate;
use App\Enums\LeaseStatus;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\LeaseReminder;
use App\Models\RentCharge;
use App\Support\PhoneNumber;
use App\Support\PropertyScope;
use App\Support\ReminderWindow;
use Illuminate\Support\Collection;

class ReminderService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(): Collection
    {
        $this->sync();

        $reminders = LeaseReminder::query()
            ->whereHas('lease', fn ($lease) => PropertyScope::leases($lease))
            ->with(['lease.tenant', 'lease.unit.property'])
            ->get();

        $rentOverdue = RentCharge::query()
            ->whereIn('lease_id', $reminders->pluck('lease_id'))
            ->where('waived', false)
            ->whereColumn('paid_amount', '<', 'amount')
            ->where('due_date', '<', today()->toDateString())
            ->pluck('lease_id')
            ->unique()
            ->flip();

        return $reminders->map(fn (LeaseReminder $reminder) => $this->present(
            $reminder,
            $rentOverdue->has($reminder->lease_id),
        ));
    }

    public function sync(): void
    {
        $alertDays = (int) config('rent.alert_days', 30);
        $leases = PropertyScope::leases(Lease::query())
            ->where('status', LeaseStatus::Active)
            ->get(['id', 'start_date', 'end_date']);

        if ($leases->isEmpty()) {
            return;
        }

        $existing = LeaseReminder::query()
            ->whereIn('lease_id', $leases->pluck('id'))
            ->pluck('lease_id')
            ->flip();

        foreach ($leases as $lease) {
            if ($existing->has($lease->id)) {
                continue;
            }

            LeaseReminder::query()->create([
                'lease_id' => $lease->id,
                'reminder_on' => ReminderWindow::defaultOn(
                    $lease->start_date->toDateString(),
                    $lease->end_date->toDateString(),
                    $alertDays,
                ),
                'status' => 'open',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function present(LeaseReminder $reminder, bool $rentOverdue = false): array
    {
        $reminder->loadMissing('lease.tenant', 'lease.unit.property');
        $lease = $reminder->lease;
        $today = today()->toDateString();
        $end = $lease->end_date->toDateString();
        $phone = (string) $lease->tenant->phone;
        $gaps = [];
        if (! filled($lease->tenant->name)) {
            $gaps[] = 'اسم المستأجر ناقص';
        }
        if (! filled($lease->contract_number)) {
            $gaps[] = 'رقم العقد ناقص';
        }
        if (! PhoneNumber::valid($phone)) {
            $gaps[] = trim($phone) === '' ? 'الهاتف ناقص' : 'الهاتف غير صالح';
        }
        $missing = $gaps !== [];
        $completed = $reminder->status === 'completed';
        $days = ReminderWindow::daysRemaining($end, $today);
        $status = $completed
            ? 'completed'
            : ($rentOverdue ? 'overdue' : ReminderWindow::status($end, $today, false, $missing));
        $priority = in_array($reminder->priority, ['high', 'normal', 'low'], true)
            ? $reminder->priority
            : ReminderWindow::priority($status, $days);
        $kind = $lease->unit->kind instanceof UnitKind ? $lease->unit->kind : UnitKind::tryFrom((string) $lease->unit->kind);
        $emirate = $lease->unit->property->emirate;

        return [
            'id' => $reminder->id,
            'lease_id' => $lease->id,
            'tenant' => $lease->tenant->name,
            'phone' => $phone,
            'phone_valid' => PhoneNumber::valid($phone),
            'tel' => PhoneNumber::e164($phone),
            'whatsapp' => PhoneNumber::whatsapp($phone),
            'contract_number' => (string) ($lease->contract_number ?? ''),
            'contract_type' => $kind?->label() ?? '',
            'contract_type_value' => $kind?->value ?? '',
            'emirate' => $emirate instanceof Emirate ? $emirate->label() : '',
            'emirate_value' => $emirate instanceof Emirate ? $emirate->value : '',
            'start_date' => $lease->start_date->toDateString(),
            'end_date' => $end,
            'reminder_on' => $reminder->reminder_on->toDateString(),
            'days_remaining' => $days,
            'status' => $status,
            'status_label' => $this->rowStatusLabel($status, $rentOverdue, $days, $gaps),
            'rent_overdue' => $rentOverdue,
            'missing_reasons' => $gaps,
            'tenant_id' => $lease->tenant_id,
            'fix_href' => $this->fixHref($lease, $gaps),
            'priority' => $priority,
            'priority_label' => $this->priorityLabel($priority),
            'notes' => (string) ($reminder->notes ?? ''),
            'last_contact_at' => $reminder->last_contact_at?->timezone('Asia/Dubai')->format('Y-m-d H:i'),
            'lease_status' => $lease->status->value,
            'lease_status_label' => $lease->status->label(),
            'message' => ReminderWindow::message($lease->tenant->name, $lease->contract_number, $end, $days),
        ];
    }

    /**
     * @param  array<int, string>  $gaps
     */
    private function fixHref(Lease $lease, array $gaps): ?string
    {
        if (in_array('اسم المستأجر ناقص', $gaps, true)) {
            return '/tenants/'.$lease->tenant_id.'/edit';
        }

        if (in_array('رقم العقد ناقص', $gaps, true)) {
            return '/leases/'.$lease->id.'/edit';
        }

        if (in_array('الهاتف ناقص', $gaps, true) || in_array('الهاتف غير صالح', $gaps, true)) {
            return '/tenants/'.$lease->tenant_id.'/edit';
        }

        return null;
    }

    /**
     * @param  array<int, string>  $gaps
     */
    private function rowStatusLabel(string $status, bool $rentOverdue, int $days, array $gaps): string
    {
        if ($rentOverdue) {
            return $days < 0 ? 'متأخر قسط وعقد' : 'متأخر قسط';
        }

        if ($status === 'missing' && $gaps !== []) {
            return implode('، ', $gaps);
        }

        return $this->statusLabel($status);
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'overdue' => 'متأخر',
            'due_today' => 'مستحق اليوم',
            'upcoming' => 'قادم',
            'completed' => 'مكتمل',
            'missing' => 'بيانات ناقصة',
            default => $status,
        };
    }

    public function priorityLabel(string $priority): string
    {
        return match ($priority) {
            'high' => 'عالي',
            'low' => 'منخفض',
            default => 'عادي',
        };
    }
}
