<?php

namespace App\Http\Controllers;

use App\Enums\Emirate;
use App\Enums\LeaseStatus;
use App\Enums\TenantKind;
use App\Enums\UnitKind;
use App\Exceptions\ContractUnreadableException;
use App\Http\Requests\ContractConfirmRequest;
use App\Http\Requests\ContractUploadRequest;
use App\Models\Lease;
use App\Models\PropertyType;
use App\Services\ContractImportService;
use App\Services\SharjahContractParser;
use App\Support\Nationalities;
use App\Support\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractImportController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Leases/Import', [
            'readers' => [
                ['emirate' => 'الشارقة', 'format' => 'عقد بلدية الشارقة'],
                ['emirate' => 'أبوظبي', 'format' => 'عقد داري dari.ae'],
                ['emirate' => 'عجمان', 'format' => 'عقد تصديق TASDEEQ'],
            ],
            'emirates' => Emirate::options(),
        ]);
    }

    public function store(ContractUploadRequest $request, SharjahContractParser $parser, ContractImportService $imports): RedirectResponse
    {
        $upload = $request->file('contract');
        $header = file_get_contents($upload->getRealPath(), false, null, 0, 5);

        if (! is_string($header) || ! str_starts_with($header, '%PDF')) {
            throw ValidationException::withMessages([
                'contract' => 'الملف ليس PDF.',
            ]);
        }

        try {
            $parsed = $parser->parseFile($upload->getRealPath());
        } catch (ContractUnreadableException $exception) {
            throw ValidationException::withMessages([
                'contract' => $exception->getMessage(),
            ]);
        }

        $this->forgetPrevious();

        $token = (string) Str::uuid();
        $path = $upload->storeAs('contract-imports', $token.'.pdf');
        $draft = $imports->draft($parsed);

        session([
            'contract_import' => [
                'token' => $token,
                'path' => $path,
                'contract_number' => $parsed['contract_number'],
                'draft' => $draft,
            ],
        ]);

        return redirect()->route('leases.import.review');
    }

    public function review(ContractImportService $imports): Response|RedirectResponse
    {
        $session = session('contract_import');

        if (! is_array($session) || ! Storage::disk('local')->exists($session['path'] ?? '')) {
            return redirect()->route('leases.import')->with('error', 'ارفع ملف العقد أولًا.');
        }

        return Inertia::render('Leases/Review', [
            'token' => $session['token'],
            'draft' => $session['draft'],
            'review' => $imports->inspect($session['draft'], $session['contract_number']),
            'property_kinds' => PropertyType::options(),
            'emirates' => Emirate::options(),
            'unit_kinds' => UnitKind::options(),
            'tenant_kinds' => TenantKind::options(),
            'nationalities' => Nationalities::options(),
            'banks' => config('rent.banks'),
        ]);
    }

    public function confirm(ContractConfirmRequest $request, ContractImportService $imports): RedirectResponse
    {
        $session = session('contract_import');

        if (! is_array($session) || $session['token'] !== $request->string('token')->toString()) {
            return redirect()->route('leases.import')->with('error', 'انتهت مراجعة العقد. ارفع الملف مرة أخرى.');
        }

        if (! Storage::disk('local')->exists($session['path'])) {
            session()->forget('contract_import');

            return redirect()->route('leases.import')->with('error', 'ملف العقد لم يعد موجودًا. ارفعه مرة أخرى.');
        }

        $lease = $imports->commit($request->validated(), $session);
        session()->forget('contract_import');

        $message = match (true) {
            $lease->wasRecentlyCreated && $lease->status === LeaseStatus::Ended => 'تم حفظ العقد المنتهي مع ملفه وأقساطه. غير المسدد يبقى مطلوبًا.',
            $lease->wasRecentlyCreated => 'تم حفظ العقد وتوليد الأقساط.',
            default => 'تم إرفاق ملف العقد دون تكرار المستأجر أو الوحدة.',
        };

        return redirect()->route('leases.show', $lease)->with('success', $message);
    }

    public function download(Lease $lease): StreamedResponse
    {
        PropertyScope::authorizeLease($lease);
        $path = (string) $lease->contract_path;

        if (! preg_match('/^contracts\/lease-\d+\.pdf$/', $path) || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path, 'contract-'.$lease->contract_number.'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    private function forgetPrevious(): void
    {
        $previous = session('contract_import');

        if (is_array($previous) && isset($previous['path'])) {
            Storage::disk('local')->delete($previous['path']);
        }

        session()->forget('contract_import');
    }
}
