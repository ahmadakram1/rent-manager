<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\ArabicDate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $section = $request->string('section')->toString();
        $subjects = $this->sections()[$section] ?? null;
        if ($subjects === null) {
            $section = '';
        }

        $logs = ActivityLog::query()
            ->with('user:id,name')
            ->when($subjects, fn ($query) => $query->whereIn('subject', $subjects))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('ActivityLogs/Index', [
            'filters' => ['section' => $section],
            'sections' => $this->sectionOptions(),
            'logs' => [
                'data' => $logs->getCollection()->map(fn (ActivityLog $log) => [
                    'id' => $log->id,
                    'at' => $this->stamp($log),
                    'user' => $log->user?->name ?: 'النظام',
                    'action' => $this->actionLabel($log->action),
                    'summary' => $log->summary,
                ])->values(),
                'prev' => $logs->previousPageUrl(),
                'next' => $logs->nextPageUrl(),
                'current' => $logs->currentPage(),
                'last' => $logs->lastPage(),
            ],
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function sections(): array
    {
        return [
            'tenants' => ['tenant', 'document'],
            'leases' => ['lease'],
            'collections' => ['collection', 'check'],
            'properties' => ['property', 'property_type'],
            'units' => ['unit'],
            'expenses' => ['expense'],
            'services' => ['service'],
            'users' => ['user', 'password'],
            'logins' => ['login'],
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function sectionOptions(): array
    {
        return [
            ['value' => '', 'label' => 'كل الإجراءات'],
            ['value' => 'tenants', 'label' => 'المستأجرون'],
            ['value' => 'leases', 'label' => 'العقود'],
            ['value' => 'collections', 'label' => 'التحصيل'],
            ['value' => 'properties', 'label' => 'العقارات'],
            ['value' => 'units', 'label' => 'الوحدات'],
            ['value' => 'expenses', 'label' => 'المصروفات'],
            ['value' => 'services', 'label' => 'عقود الخدمات'],
            ['value' => 'users', 'label' => 'المستخدمون'],
            ['value' => 'logins', 'label' => 'الدخول'],
        ];
    }

    private function actionLabel(string $action): string
    {
        return match ($action) {
            'created' => 'إضافة',
            'updated' => 'تعديل',
            'deleted' => 'حذف',
            'collected' => 'تحصيل',
            'deposited' => 'إيداع شيك',
            'cashed' => 'استبدال شيك',
            'returned' => 'إرجاع شيك',
            'deferred' => 'تأجيل',
            'deposit' => 'تأمين',
            'refund' => 'إرجاع تأمين',
            'closed' => 'إغلاق',
            'reopened' => 'تراجع',
            'paid' => 'تسديد',
            'password' => 'كلمة المرور',
            'two_factor' => 'رمز التطبيق',
            'login' => 'دخول',
            default => $action,
        };
    }

    private function stamp(ActivityLog $log): string
    {
        $at = $log->created_at->timezone('Asia/Dubai');

        return $at->format('j').' '.ArabicDate::month((int) $at->format('n')).' '.$at->format('Y').'، '.$at->format('H:i');
    }
}
