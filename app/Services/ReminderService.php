<?php

namespace App\Services;

use App\Enums\Emirate;
use App\Enums\LeaseStatus;
use App\Enums\UnitKind;
use App\Models\Lease;
use App\Models\LeaseReminder;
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

        return LeaseReminder::query()
            ->whereHas('lease', fn ($lease) => PropertyScope::leases($lease))
            ->with(['lease.tenant', 'lease.unit.property', 'contacts'])
            ->get()
            ->map(fn (LeaseReminder $reminder) => $this->present($reminder));
    }

    public function sync(): void
    {
        $alertDays = (int) config('rent.alert_days', 30);
        $leases = PropertyScope::leases(Lease::query())
            ->where('status', LeaseStatus::Active)
            ->get(['id', 'start_date', 'end_date']);

        foreach ($leases as $lease) {
            LeaseReminder::query()->firstOrCreate(
                ['lease_id' => $lease->id],
                [
                    'reminder_on' => ReminderWindow::defaultOn(
                        $lease->start_date->toDateString(),
                        $lease->end_date->toDateString(),
                        $alertDays,
                    ),
                    'status' => 'open',
                ],
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function present(LeaseReminder $reminder): array
    {
        $reminder->loadMissing('lease.tenant', 'lease.unit.property');
        $lease = $reminder->lease;
        $today = today()->toDateString();
        $end = $lease->end_date->toDateString();
        $phone = (string) $lease->tenant->phone;
        $missing = ! filled($lease->tenant->name) || ! filled($lease->contract_number) || ! PhoneNumber::valid($phone);
        $completed = $reminder->status === 'completed';
        $days = ReminderWindow::daysRemaining($end, $today);
        $status = ReminderWindow::status($end, $today, $completed, $missing);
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
            'status_label' => $this->statusLabel($status),
            'priority' => $priority,
            'priority_label' => $this->priorityLabel($priority),
            'notes' => (string) ($reminder->notes ?? ''),
            'last_contact_at' => $reminder->last_contact_at?->timezone('Asia/Dubai')->format('Y-m-d H:i'),
            'contacts' => $reminder->contacts
                ->sortByDesc('id')
                ->take(8)
                ->map(fn ($contact) => [
                    'channel' => $this->channelLabel((string) $contact->channel),
                    'at' => $contact->created_at?->timezone('Asia/Dubai')->format('Y-m-d H:i'),
                ])
                ->values(),
            'lease_status' => $lease->status->value,
            'lease_status_label' => $lease->status->label(),
            'message' => ReminderWindow::message($lease->tenant->name, $lease->contract_number, $end, $days),
        ];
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

    public function channelLabel(string $channel): string
    {
        return match ($channel) {
            'call' => 'اتصال',
            'sms' => 'رسالة نصية',
            default => 'واتساب',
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
