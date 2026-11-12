<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\ContractImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\LeaseController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProfitReportController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyTypeController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ServiceContractController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/login/two-factor', [TwoFactorChallengeController::class, 'create'])->name('two-factor.login');
    Route::post('/login/two-factor', [TwoFactorChallengeController::class, 'store'])->name('two-factor.login.store');
});

Route::get('/sign/{token}', [ReceiptController::class, 'signForm'])
    ->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:30,1')
    ->name('receipt-sign.show');
Route::post('/sign/{token}', [ReceiptController::class, 'signStore'])
    ->where('token', '[a-f0-9]{64}')
    ->middleware('throttle:6,1')
    ->name('receipt-sign.store');

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::post('/password/two-factor', [PasswordController::class, 'startTwoFactor'])->name('password.two-factor.start');
    Route::post('/password/two-factor/cancel', [PasswordController::class, 'cancelTwoFactor'])->name('password.two-factor.cancel');
    Route::post('/password/two-factor/confirm', [PasswordController::class, 'confirmTwoFactor'])->name('password.two-factor.confirm');
    Route::delete('/password/two-factor', [PasswordController::class, 'disableTwoFactor'])->name('password.two-factor.destroy');

    Route::middleware('permission:profit')->group(function () {
        Route::get('/profit-report', [ProfitReportController::class, 'index'])->name('profit-report');
        Route::get('/profit-report/print', [ProfitReportController::class, 'print'])->name('profit-report.print');
        Route::get('/profit-report/pdf', [ProfitReportController::class, 'pdf'])->name('profit-report.pdf');
    });

    Route::middleware('admin')->group(function () {
        Route::put('/password', [PasswordController::class, 'update'])->name('password.update');
        Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('/approvals/{payment}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('/approvals/{payment}/withdraw', [ApprovalController::class, 'withdraw'])->name('approvals.withdraw');
        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::resource('users', UserController::class)->except(['show']);
        Route::post('/users/{user}/two-factor/disable', [UserController::class, 'disableTwoFactor'])->name('users.two-factor.disable');
        Route::resource('property-types', PropertyTypeController::class)->except(['show']);
    });

    Route::middleware('permission:properties')->group(function () {
        Route::middleware('permission:edit')->group(function () {
            Route::resource('properties', PropertyController::class)->only(['create', 'store']);
        });
        Route::middleware('permission:delete')->group(function () {
            Route::resource('properties', PropertyController::class)->only(['destroy']);
        });
    });

    Route::middleware('permission:property-area')->group(function () {
        Route::middleware('permission:edit')->group(function () {
            Route::resource('properties', PropertyController::class)->only(['edit', 'update']);
        });
        Route::resource('properties', PropertyController::class)->only(['index', 'show']);
    });

    Route::middleware(['permission:units', 'permission:delete'])->group(function () {
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');
    });

    Route::middleware('permission:unit-area')->group(function () {
        Route::middleware('permission:edit')->group(function () {
            Route::resource('units', UnitController::class)->only(['create', 'store', 'edit', 'update']);
        });
        Route::resource('units', UnitController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:tenants')->group(function () {
        Route::get('/tenant-documents/{document}/file', [FileController::class, 'tenantDocument'])->name('tenant-documents.file');
        Route::middleware('permission:edit')->group(function () {
            Route::post('/tenants/emirates-id', [TenantController::class, 'readEmiratesId'])->name('tenants.emirates-id');
            Route::resource('tenants', TenantController::class)->only(['create', 'store', 'edit', 'update']);
        });
        Route::middleware('permission:delete')->group(function () {
            Route::resource('tenants', TenantController::class)->only(['destroy']);
            Route::delete('/tenants/{tenant}/documents/{document}', [TenantController::class, 'destroyDocument'])->name('tenants.documents.destroy');
        });
        Route::resource('tenants', TenantController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:leases')->group(function () {
        Route::get('/leases/{lease}/contract', [ContractImportController::class, 'download'])->name('leases.contract');
        Route::get('/leases/{lease}/clearance', [FileController::class, 'clearance'])->name('leases.clearance');
        Route::middleware('permission:edit')->group(function () {
            Route::post('/leases/emirates-id', [TenantController::class, 'readEmiratesId'])->name('leases.emirates-id');
            Route::get('/leases/import', [ContractImportController::class, 'create'])->name('leases.import');
            Route::post('/leases/import', [ContractImportController::class, 'store'])->name('leases.import.store');
            Route::get('/leases/import/review', [ContractImportController::class, 'review'])->name('leases.import.review');
            Route::post('/leases/import/confirm', [ContractImportController::class, 'confirm'])->name('leases.import.confirm');
            Route::resource('leases', LeaseController::class)->only(['create', 'store', 'edit', 'update']);
            Route::get('/leases/{lease}/deposit', [DepositController::class, 'create'])->name('deposits.create');
            Route::post('/leases/{lease}/deposit', [DepositController::class, 'store'])->name('deposits.store');
            Route::get('/deposits/{deposit}/return', [DepositController::class, 'returnForm'])->name('deposits.return');
            Route::post('/deposits/{deposit}/return', [DepositController::class, 'returnDeposit'])->name('deposits.return.store');
            Route::post('/deposit-checks/{depositCheck}/settle', [DepositController::class, 'settle'])->name('deposit-checks.settle');
            Route::get('/leases/{lease}/renew', [LeaseController::class, 'renew'])->name('leases.renew');
            Route::post('/leases/{lease}/end', [LeaseController::class, 'end'])->name('leases.end');
            Route::post('/leases/{lease}/reopen', [LeaseController::class, 'reopen'])->name('leases.reopen');
            Route::post('/charges/{charge}/defer', [LeaseController::class, 'defer'])->name('charges.defer');
        });
        Route::resource('leases', LeaseController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:reminders')->group(function () {
        Route::get('/reminders', [ReminderController::class, 'index'])->name('reminders.index');
        Route::post('/reminders/{reminder}/contacts', [ReminderController::class, 'contact'])->name('reminders.contact');
        Route::middleware('permission:edit')->group(function () {
            Route::put('/reminders/{reminder}', [ReminderController::class, 'update'])->name('reminders.update');
            Route::post('/reminders/{reminder}/complete', [ReminderController::class, 'complete'])->name('reminders.complete');
            Route::post('/reminders/{reminder}/reopen', [ReminderController::class, 'reopen'])->name('reminders.reopen');
        });
    });

    Route::middleware('permission:collections')->group(function () {
        Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
        Route::middleware('permission:edit')->group(function () {
            Route::get('/collections/create', [CollectionController::class, 'create'])->name('collections.create');
            Route::post('/collections', [CollectionController::class, 'store'])->name('collections.store');
            Route::post('/checks/{check}/settle', [CollectionController::class, 'settle'])->name('checks.settle');
            Route::get('/checks/{check}/cash', [CollectionController::class, 'cash'])->name('checks.cash');
            Route::post('/checks/{check}/cash', [CollectionController::class, 'cashStore'])->name('checks.cash.store');
        });
    });

    Route::middleware('permission:receipts')->group(function () {
        Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
        Route::get('/receipts/{receipt}/signature/{role?}', [ReceiptController::class, 'signature'])
            ->whereIn('role', ['payer', 'receiver', 'accountant'])
            ->name('receipts.signature');
        Route::get('/receipts/{receipt}/download', [ReceiptController::class, 'download'])->name('receipts.download');
        Route::get('/receipts/{receipt}/print', [ReceiptController::class, 'print'])->name('receipts.print');
        Route::middleware('permission:edit')->group(function () {
            Route::post('/receipts/{receipt}/sign-link', [ReceiptController::class, 'signLink'])->name('receipts.sign-link');
            Route::post('/receipts/{receipt}/sign', [ReceiptController::class, 'signHere'])->name('receipts.sign');
        });
    });

    Route::middleware('permission:statements')->group(function () {
        Route::get('/statements', [StatementController::class, 'index'])->name('statements.index');
        Route::get('/units/{unit}/statement', [StatementController::class, 'show'])->name('units.statement');
        Route::get('/units/{unit}/statement/print', [StatementController::class, 'print'])->name('units.statement.print');
        Route::get('/units/{unit}/statement/charges/{charge}/print', [StatementController::class, 'printCharge'])->name('units.statement.charge.print');
    });

    Route::middleware('permission:expenses')->group(function () {
        Route::get('/expenses/{expense}/print', [ExpenseController::class, 'print'])->name('expenses.print');
        Route::get('/expenses/{expense}/file', [FileController::class, 'expense'])->name('expenses.file');
        Route::middleware('permission:edit')->group(function () {
            Route::resource('expenses', ExpenseController::class)->only(['create', 'store', 'edit', 'update']);
        });
        Route::middleware('permission:delete')->group(function () {
            Route::resource('expenses', ExpenseController::class)->only(['destroy']);
        });
        Route::resource('expenses', ExpenseController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:services')->group(function () {
        Route::get('/service-contracts/{serviceContract}/print', [ServiceContractController::class, 'print'])->name('service-contracts.print');
        Route::get('/service-contracts/{serviceContract}/file', [FileController::class, 'serviceContract'])->name('service-contracts.file');
        Route::middleware('permission:edit')->group(function () {
            Route::resource('service-contracts', ServiceContractController::class)->parameters([
                'service-contracts' => 'serviceContract',
            ])->only(['create', 'store', 'edit', 'update']);
            Route::post('/service-contracts/{serviceContract}/settle', [ServiceContractController::class, 'settle'])->name('service-contracts.settle');
        });
        Route::middleware('permission:delete')->group(function () {
            Route::resource('service-contracts', ServiceContractController::class)->parameters([
                'service-contracts' => 'serviceContract',
            ])->only(['destroy']);
        });
        Route::resource('service-contracts', ServiceContractController::class)->parameters([
            'service-contracts' => 'serviceContract',
        ])->only(['index', 'show']);
    });
});
