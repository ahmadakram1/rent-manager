<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceContractRequest;
use App\Models\Property;
use App\Models\ServiceContract;
use App\Services\ActivityLogger;
use App\Support\PrintDocument;
use App\Support\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ServiceContractController extends Controller
{
    public function index(): Response
    {
        $contracts = PropertyScope::properties(ServiceContract::query(), 'property_id')->with('property')->orderBy('end_date')->paginate(15);

        return Inertia::render('ServiceContracts/Index', [
            'contracts' => [
                'data' => $contracts->getCollection()->map(fn (ServiceContract $contract) => $this->row($contract))->values(),
                'prev' => $contracts->previousPageUrl(),
                'next' => $contracts->nextPageUrl(),
                'current' => $contracts->currentPage(),
                'last' => $contracts->lastPage(),
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('ServiceContracts/Form', [
            'contract' => null,
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(ServiceContractRequest $request): RedirectResponse
    {
        PropertyScope::authorizeProperty($request->integer('property_id'));
        $contract = ServiceContract::query()->create($this->payload($request));
        ActivityLogger::record('created', 'service', 'أُضيف عقد الخدمة '.$contract->title.' — '.$contract->provider_name);

        return redirect()->route('service-contracts.index')->with('success', 'تم حفظ عقد الخدمة.');
    }

    public function show(ServiceContract $serviceContract): RedirectResponse
    {
        PropertyScope::authorizeService($serviceContract);

        if (! request()->user()?->canEdit()) {
            return redirect()->route('service-contracts.index');
        }

        return redirect()->route('service-contracts.edit', $serviceContract);
    }

    public function edit(ServiceContract $serviceContract): Response
    {
        PropertyScope::authorizeService($serviceContract);

        return Inertia::render('ServiceContracts/Form', [
            'contract' => [
                'id' => $serviceContract->id,
                'property_id' => $serviceContract->property_id,
                'title' => $serviceContract->title,
                'provider_name' => $serviceContract->provider_name,
                'start_date' => $serviceContract->start_date->toDateString(),
                'end_date' => $serviceContract->end_date->toDateString(),
                'annual_fee' => $serviceContract->annual_fee === null ? '' : (string) $serviceContract->annual_fee,
                'payment_due_on' => $serviceContract->payment_due_on?->toDateString() ?? '',
                'payment_settled' => $serviceContract->payment_settled,
                'notes' => $serviceContract->notes,
                'has_file' => filled($serviceContract->file_path),
                'file_name' => $serviceContract->file_name,
            ],
            'properties' => PropertyScope::properties(Property::query())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(ServiceContractRequest $request, ServiceContract $serviceContract): RedirectResponse
    {
        PropertyScope::authorizeService($serviceContract);
        PropertyScope::authorizeProperty($request->integer('property_id'));
        $payload = $this->payload($request);
        $dueChanged = optional($serviceContract->payment_due_on)->toDateString() !== $payload['payment_due_on'];

        $serviceContract->update([
            ...$payload,
            'payment_settled' => $dueChanged ? false : $serviceContract->payment_settled,
        ]);
        ActivityLogger::record('updated', 'service', 'عُدّل عقد الخدمة '.$serviceContract->title.' — '.$serviceContract->provider_name);

        return redirect()->route('service-contracts.index')->with('success', 'تم تحديث عقد الخدمة.');
    }

    public function settle(ServiceContract $serviceContract): RedirectResponse
    {
        PropertyScope::authorizeService($serviceContract);
        if ($serviceContract->payment_due_on === null) {
            return back()->with('error', 'حدّد تاريخ استحقاق الدفع أولًا.');
        }

        $serviceContract->update(['payment_settled' => true]);
        ActivityLogger::record('paid', 'service', 'سُجّل تسديد عقد الخدمة '.$serviceContract->title.' — '.$serviceContract->provider_name);

        return back()->with('success', 'تم تسجيل الدفع لـ '.$serviceContract->provider_name.'.');
    }

    public function destroy(ServiceContract $serviceContract): RedirectResponse
    {
        PropertyScope::authorizeService($serviceContract);
        $summary = 'حُذف عقد الخدمة '.$serviceContract->title.' — '.$serviceContract->provider_name;
        $serviceContract->delete();
        ActivityLogger::record('deleted', 'service', $summary);

        return redirect()->route('service-contracts.index')->with('success', 'تم حذف عقد الخدمة.');
    }

    private function payload(ServiceContractRequest $request): array
    {
        $data = $request->safe()->except(['file']);
        $data['annual_fee'] = bcadd((string) $data['annual_fee'], '0', 2);
        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')->store('service-contracts', 'local');
            $data['file_name'] = $request->file('file')->getClientOriginalName();
        }

        return $data;
    }

    private function row(ServiceContract $contract): array
    {
        $days = (int) config('rent.alert_days', 30);
        $endingSoon = $contract->end_date->between(today(), today()->addDays($days));
        $paymentDue = $contract->payment_due_on
            && $contract->payment_due_on->lte(today())
            && ! $contract->payment_settled;

        return [
            'id' => $contract->id,
            'title' => $contract->title,
            'provider_name' => $contract->provider_name,
            'property' => $contract->property->name,
            'start_date' => $contract->start_date->toDateString(),
            'end_date' => $contract->end_date->toDateString(),
            'annual_fee' => $contract->annual_fee === null ? null : (string) $contract->annual_fee,
            'payment_due_on' => $contract->payment_due_on?->toDateString(),
            'payment_settled' => $contract->payment_settled,
            'ending_soon' => $endingSoon,
            'payment_due' => $paymentDue,
            'has_file' => filled($contract->file_path),
        ];
    }

    public function print(ServiceContract $serviceContract)
    {
        PropertyScope::authorizeService($serviceContract);
        $serviceContract->load('property');

        $fields = [
            PrintDocument::field('Description', 'البيان', $serviceContract->title),
            PrintDocument::field('Provider', 'الجهة', $serviceContract->provider_name),
            PrintDocument::field('From', 'من', PrintDocument::date($serviceContract->start_date)),
            PrintDocument::field('To', 'إلى', PrintDocument::date($serviceContract->end_date)),
            PrintDocument::field('Contract value', 'قيمة العقد', PrintDocument::money((string) ($serviceContract->annual_fee ?? '0.00'))),
            PrintDocument::field('Attachment', 'المرفق', $serviceContract->file_name),
        ];
        if (filled($serviceContract->notes)) {
            $fields[] = PrintDocument::field('Notes', 'ملاحظات', $serviceContract->notes);
        }

        return view('prints.sheet', [
            'title_ar' => 'عقد خدمة',
            'title_en' => 'Service contract',
            'property' => $serviceContract->property->name,
            'fields' => $fields,
        ]);
    }
}
