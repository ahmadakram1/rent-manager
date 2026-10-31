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
        $safe = $this->storedPath($path);

        return Storage::disk('local')->download($safe, $this->downloadName($name, $safe));
    }

    private function send(?string $path, ?string $name): StreamedResponse
    {
        $safe = $this->storedPath($path);

        return Storage::disk('local')->download($safe, $this->downloadName($name, $safe));
    }

    private function storedPath(?string $path): string
    {
        if (! is_string($path) || $path === '' || str_contains($path, "\0")) {
            abort(404);
        }

        $normalized = str_replace('\\', '/', $path);
        if (str_starts_with($normalized, '/') || preg_match('#(^|/)\.\.(/|$)#', $normalized) === 1 || ! Storage::disk('local')->exists($normalized)) {
            abort(404);
        }

        return $normalized;
    }

    private function downloadName(?string $name, string $path): string
    {
        $base = is_string($name) && $name !== '' ? $name : basename($path);
        $base = str_replace(['\\', '/', "\0", "\r", "\n"], '', $base);

        return $base !== '' ? $base : basename($path);
    }
}
