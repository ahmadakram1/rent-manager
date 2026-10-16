<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Lease;
use App\Models\ServiceContract;
use App\Models\TenantDocument;
use App\Support\PropertyScope;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileController extends Controller
{
    public function expense(Expense $expense): StreamedResponse
    {
        PropertyScope::authorizeExpense($expense);

        return $this->show($expense->file_path, $expense->file_name);
    }

    public function serviceContract(ServiceContract $serviceContract): StreamedResponse
    {
        PropertyScope::authorizeService($serviceContract);

        return $this->show($serviceContract->file_path, $serviceContract->file_name);
    }

    public function tenantDocument(TenantDocument $document): StreamedResponse
    {
        $document->loadMissing('tenant');
        PropertyScope::authorizeTenant($document->tenant);

        return $this->show($document->path, $document->original_name);
    }

    public function clearance(Lease $lease): StreamedResponse
    {
        PropertyScope::authorizeLease($lease);

        return $this->send($lease->clearance_path, 'براءة-ذمة');
    }

    private function show(?string $path, ?string $name): StreamedResponse
    {
        if ($path === null || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path, $name ?: basename($path));
    }

    private function send(?string $path, ?string $name): StreamedResponse
    {
        if ($path === null || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->download($path, $name ?: basename($path));
    }
}
