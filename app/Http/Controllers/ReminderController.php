<?php

namespace App\Http\Controllers;

use App\Enums\Emirate;
use App\Enums\UnitKind;
use App\Http\Requests\ReminderContactRequest;
use App\Http\Requests\ReminderUpdateRequest;
use App\Models\LeaseReminder;
use App\Models\ReminderContact;
use App\Services\ActivityLogger;
use App\Services\ReminderService;
use App\Support\PhoneNumber;
use App\Support\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReminderController extends Controller
{
    public function index(Request $request, ReminderService $reminders): Response
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'contract' => trim($request->string('contract')->toString()),
            'emirate' => $request->string('emirate')->toString(),
            'type' => $request->string('type')->toString(),
            'status' => $request->string('status')->toString(),
            'lease_status' => $request->string('lease_status')->toString(),
            'expiry_from' => $request->string('expiry_from')->toString(),
            'expiry_to' => $request->string('expiry_to')->toString(),
            'reminder_from' => $request->string('reminder_from')->toString(),
            'reminder_to' => $request->string('reminder_to')->toString(),
            'priority' => $request->string('priority')->toString(),
            'sort' => $request->string('sort')->toString() ?: 'expiry',
            'dir' => $request->string('dir')->toString() === 'desc' ? 'desc' : 'asc',
        ];

        $rows = $reminders->rows()->filter(fn (array $row) => $this->matches($row, $filters, false))->values();
        $cards = [
            'total' => $rows->count(),
            'due_today' => $rows->where('status', 'due_today')->count(),
            'overdue' => $rows->where('status', 'overdue')->count(),
            'upcoming' => $rows->where('status', 'upcoming')->count(),
            'completed' => $rows->where('status', 'completed')->count(),
            'missing' => $rows->where('status', 'missing')->count(),
        ];
        $visible = $rows->filter(fn (array $row) => $this->matches($row, $filters, true))->values();
        $visible = $this->sort($visible, $filters['sort'], $filters['dir']);
        $page = max(1, $request->integer('page'));
        $perPage = 12;
        $slice = $visible->slice(($page - 1) * $perPage, $perPage)->values();
        $paginator = new LengthAwarePaginator($slice, $visible->count(), $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        return Inertia::render('Reminders/Index', [
            'filters' => $filters,
            'cards' => $cards,
            'emirates' => Emirate::options(),
            'types' => UnitKind::options(),
            'reminders' => [
                'data' => $slice,
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
                'current' => $paginator->currentPage(),
                'last' => $paginator->lastPage(),
            ],
        ]);
    }

    public function update(ReminderUpdateRequest $request, LeaseReminder $reminder, ReminderService $reminders): RedirectResponse
    {
        $this->authorizeReminder($reminder);
        $reminder->update([
            'reminder_on' => $request->date('reminder_on')->toDateString(),
            'priority' => $request->string('priority')->toString(),
            'notes' => $request->validated('notes'),
        ]);
        $reminder->load('lease');
        ActivityLogger::record('updated', 'reminder', 'عُدّل تذكير '.ActivityLogger::leaseLine($reminder->lease));

        return back()->with('success', 'تم حفظ التذكير.');
    }

    public function complete(LeaseReminder $reminder): RedirectResponse
    {
        $this->authorizeReminder($reminder);
        if ($reminder->status === 'completed') {
            return back()->with('error', 'التذكير مكتمل بالفعل.');
        }

        $reminder->update([
            'status' => 'completed',
            'completed_at' => now(),
            'completed_by' => auth()->id(),
        ]);
        $reminder->load('lease');
        ActivityLogger::record('completed', 'reminder', 'أُكمل تذكير '.ActivityLogger::leaseLine($reminder->lease));

        return back()->with('success', 'تم تعليم التذكير مكتملًا.');
    }

    public function reopen(LeaseReminder $reminder): RedirectResponse
    {
        $this->authorizeReminder($reminder);
        if ($reminder->status !== 'completed') {
            return back()->with('error', 'التذكير ليس مكتملًا.');
        }

        $reminder->update([
            'status' => 'open',
            'completed_at' => null,
            'completed_by' => null,
        ]);
        $reminder->load('lease');
        ActivityLogger::record('reopened', 'reminder', 'أُعيد فتح تذكير '.ActivityLogger::leaseLine($reminder->lease));

        return back()->with('success', 'تمت إعادة فتح التذكير.');
    }

    public function contact(ReminderContactRequest $request, LeaseReminder $reminder): RedirectResponse
    {
        $this->authorizeReminder($reminder);
        $reminder->loadMissing('lease.tenant');
        $channel = $request->string('channel')->toString();

        if (! PhoneNumber::valid($reminder->lease->tenant->phone)) {
            throw ValidationException::withMessages([
                'phone' => 'رقم الجوال ناقص أو غير صالح، ولا يمكن فتح الاتصال.',
            ]);
        }

        $recent = $reminder->contacts()
            ->where('user_id', auth()->id())
            ->where('channel', $channel)
            ->where('created_at', '>=', now()->subSeconds(10))
            ->exists();

        if (! $recent) {
            ReminderContact::query()->create([
                'lease_reminder_id' => $reminder->id,
                'user_id' => auth()->id(),
                'channel' => $channel,
            ]);
            $reminder->update(['last_contact_at' => now()]);
            $verb = match ($channel) {
                'call' => 'اتصال',
                'sms' => 'رسالة نصية',
                default => 'واتساب',
            };
            ActivityLogger::record('contact', 'reminder', 'فُتح '.$verb.' لتذكير '.ActivityLogger::leaseLine($reminder->lease));
        }

        return back();
    }

    private function authorizeReminder(LeaseReminder $reminder): void
    {
        $reminder->loadMissing('lease.unit');
        $propertyId = $reminder->lease->unit?->property_id;

        if (! PropertyScope::allowsProperty($propertyId === null ? null : (int) $propertyId)) {
            ActivityLogger::record('denied', 'reminder', 'محاولة فتح تذكير خارج العقارات المسموحة');
            abort(403);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $filters
     */
    private function matches(array $row, array $filters, bool $withStatus): bool
    {
        if ($filters['q'] !== '') {
            $needle = mb_strtolower($filters['q']);
            $haystack = mb_strtolower($row['tenant'].' '.$row['phone']);
            if (! str_contains($haystack, $needle)) {
                return false;
            }
        }

        if ($filters['contract'] !== '' && ! str_contains(mb_strtolower($row['contract_number']), mb_strtolower($filters['contract']))) {
            return false;
        }

        if ($filters['emirate'] !== '' && $row['emirate_value'] !== $filters['emirate']) {
            return false;
        }

        if ($filters['type'] !== '' && $row['contract_type_value'] !== $filters['type']) {
            return false;
        }

        if ($withStatus && $filters['status'] !== '' && $row['status'] !== $filters['status']) {
            return false;
        }

        if ($filters['lease_status'] !== '' && $row['lease_status'] !== $filters['lease_status']) {
            return false;
        }

        if ($filters['expiry_from'] !== '' && $row['end_date'] < $filters['expiry_from']) {
            return false;
        }

        if ($filters['expiry_to'] !== '' && $row['end_date'] > $filters['expiry_to']) {
            return false;
        }

        if ($filters['reminder_from'] !== '' && $row['reminder_on'] < $filters['reminder_from']) {
            return false;
        }

        if ($filters['reminder_to'] !== '' && $row['reminder_on'] > $filters['reminder_to']) {
            return false;
        }

        if ($filters['priority'] !== '' && $row['priority'] !== $filters['priority']) {
            return false;
        }

        return true;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function sort($rows, string $sort, string $dir)
    {
        $rank = ['high' => 0, 'normal' => 1, 'low' => 2];
        $sorted = $rows->sortBy(function (array $row) use ($sort, $rank) {
            return match ($sort) {
                'reminder' => $row['reminder_on'],
                'priority' => $rank[$row['priority']] ?? 9,
                default => $row['end_date'],
            };
        }, SORT_REGULAR, $dir === 'desc');

        return $sorted->values();
    }
}
