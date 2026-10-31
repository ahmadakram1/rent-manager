<?php

namespace App\Http\Controllers;

use App\Enums\DepositCheckStatus;
use App\Enums\PaymentMethod;
use App\Http\Requests\DepositRequest;
use App\Http\Requests\DepositReturnRequest;
use App\Models\Deposit;
use App\Models\DepositCheck;
use App\Models\Lease;
use App\Services\DepositService;
use App\Services\ReceiptSignLinkService;
use App\Support\PayerSignMode;
use App\Support\PropertyScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DepositController extends Controller
{
    public function create(Lease $lease): Response|RedirectResponse
    {
        PropertyScope::authorizeLease($lease);
        if (! $lease->inForce()) {
            return redirect()->route('leases.show', $lease)->with('error', 'التأمين يُقبض على عقد ساري.');
        }

        $lease->load('tenant', 'unit.property');
        $open = Deposit::query()
            ->where('tenant_id', $lease->tenant_id)
            ->where('unit_id', $lease->unit_id)
            ->whereColumn('returned_amount', '<', 'amount')
            ->exists();

        if ($open) {
            return redirect()->route('leases.show', $lease)->with('error', 'يوجد تأمين محجوز على هذه الوحدة لهذا المستأجر.');
        }

        return Inertia::render('Deposits/Create', [
            'lease' => [
                'id' => $lease->id,
                'tenant' => $lease->tenant->name,
                'unit' => $lease->unit->placeLine(),
            ],
            'methods' => PaymentMethod::options(),
            'banks' => config('rent.banks'),
            'today' => now()->timezone('Asia/Dubai')->toDateString(),
            'signatures_optional' => (bool) request()->user()?->is_admin,
        ]);
    }

    public function store(DepositRequest $request, Lease $lease, DepositService $deposits, ReceiptSignLinkService $links): RedirectResponse
    {
        PropertyScope::authorizeLease($lease);
        if (! $lease->inForce()) {
            return redirect()->route('leases.show', $lease)->with('error', 'التأمين يُقبض على عقد ساري.');
        }

        $deposit = $deposits->receive($lease, $request->validated());
        $deposit->loadMissing('receipt');
        PayerSignMode::afterIssue($request, $deposit->receipt, $request->user(), $links);

        return redirect()
            ->route('receipts.show', $deposit->receipt)
            ->with('success', PayerSignMode::requested($request)
                ? 'تم قبض التأمين. أرسل رابط التوقيع للمستأجر من صفحة السند. لا يُخصم من الدفعات ولا يدخل في الربح.'
                : 'تم قبض التأمين. لا يُخصم من الدفعات ولا يدخل في الربح.');
    }

    public function returnForm(Deposit $deposit): Response|RedirectResponse
    {
        PropertyScope::authorizeDeposit($deposit);
        if (! $deposit->isOpen()) {
            return redirect()->route('leases.show', $deposit->lease_id)->with('error', 'لا يوجد تأمين محجوز لإرجاعه.');
        }

        $deposit->load('tenant', 'unit.property', 'checks');

        return Inertia::render('Deposits/Return', [
            'deposit' => [
                'id' => $deposit->id,
                'lease_id' => $deposit->lease_id,
                'tenant' => $deposit->tenant->name,
                'unit' => $deposit->unit->placeLine(),
                'held' => $deposit->heldAmount(),
                'pending_check' => $deposit->checks->contains(fn ($check) => $check->status === DepositCheckStatus::Pending),
            ],
            'today' => now()->timezone('Asia/Dubai')->toDateString(),
            'signatures_optional' => (bool) request()->user()?->is_admin,
        ]);
    }

    public function returnDeposit(DepositReturnRequest $request, Deposit $deposit, DepositService $deposits): RedirectResponse
    {
        PropertyScope::authorizeDeposit($deposit);
        $receipt = $deposits->giveBack($deposit, $request->validated());

        return redirect()
            ->route('receipts.show', $receipt)
            ->with('success', 'تم إرجاع التأمين وصدر سند يثبت أن المستأجر استلم المبلغ. لا يدخل في الربح ولا يُسجَّل مصروفًا.');
    }

    public function settle(Request $request, DepositCheck $depositCheck, DepositService $deposits): RedirectResponse
    {
        PropertyScope::authorizeDepositCheck($depositCheck);
        $data = $request->validate([
            'status' => ['required', Rule::in([DepositCheckStatus::Deposited->value, DepositCheckStatus::CashedInstead->value])],
        ]);

        $deposits->settleCheck($depositCheck, DepositCheckStatus::from($data['status']));

        return back()->with('success', 'تم تسجيل حركة شيك التأمين. المبلغ لا يدخل في الربح.');
    }
}
