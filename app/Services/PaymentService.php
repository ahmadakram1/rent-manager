<?php

namespace App\Services;

use App\Enums\CheckStatus;
use App\Enums\PaymentMethod;
use App\Enums\TenantKind;
use App\Models\Check;
use App\Models\CheckSettlement;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Receipt;
use App\Models\RentCharge;
use App\Support\ArabicDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    /**
     * @param  array{
     *     amount: string,
     *     method: string,
     *     paid_on: string,
     *     notes?: string|null,
     *     payer_signature?: string|null,
     *     receiver_signature: string,
     *     accountant_signature?: string|null,
     *     checks?: array<int, array{number: string, bank: string, amount: string, due_on: string}>
     * }  $data
     */
    public function collect(Lease $lease, array $data): Payment
    {
        return DB::transaction(function () use ($lease, $data) {
            $locked = Lease::query()->whereKey($lease->id)->lockForUpdate()->firstOrFail();
            $locked->load(['tenant', 'unit.property']);

            $amount = bcadd((string) $data['amount'], '0', 2);
            $outstanding = $locked->outstandingAmount();
            $awaiting = Payment::query()
                ->where('lease_id', $locked->id)
                ->awaitingApproval()
                ->sum('amount');
            $available = bcsub($outstanding, bcadd((string) $awaiting, '0', 2), 2);

            if (bccomp($amount, '0.01', 2) < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ يجب أن يكون أكبر من صفر.',
                ]);
            }

            if (bccomp($amount, $available, 2) === 1) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ أكبر من المتبقي على العقد.',
                ]);
            }

            $method = PaymentMethod::from($data['method']);
            $checks = $method === PaymentMethod::Check ? array_values($data['checks'] ?? []) : [];
            $needsApproval = $method === PaymentMethod::Cash && auth()->user()?->is_admin !== true;

            if ($method === PaymentMethod::Check) {
                $sum = '0.00';
                foreach ($checks as $check) {
                    $sum = bcadd($sum, bcadd((string) $check['amount'], '0', 2), 2);
                }

                if (bccomp($sum, $amount, 2) !== 0) {
                    throw ValidationException::withMessages([
                        'checks' => 'مجموع الشيكات يجب أن يساوي مبلغ السند.',
                    ]);
                }
            }

            $payment = Payment::query()->create([
                'lease_id' => $locked->id,
                'tenant_id' => $locked->tenant_id,
                'unit_id' => $locked->unit_id,
                'user_id' => auth()->id(),
                'amount' => $amount,
                'method' => $method,
                'paid_on' => $data['paid_on'],
                'notes' => $data['notes'] ?? null,
                'approved_at' => $needsApproval ? null : now(),
            ]);

            foreach ($checks as $check) {
                Check::query()->create([
                    'payment_id' => $payment->id,
                    'number' => $check['number'],
                    'bank' => $check['bank'],
                    'amount' => bcadd((string) $check['amount'], '0', 2),
                    'due_on' => $check['due_on'],
                    'status' => CheckStatus::Pending,
                ]);
            }

            $coverage = $needsApproval
                ? 'قيد الانتظار، ولم يدخل الحساب بعد'
                : $this->allocate($payment, $locked, $amount);
            $payerName = $locked->tenant->kind === TenantKind::Company && $locked->tenant->trade_name
                ? $locked->tenant->trade_name
                : $locked->tenant->name;

            $sequence = DB::table('sequences')->where('name', 'receipt')->lockForUpdate()->first();
            $number = ((int) $sequence->value) + 1;
            DB::table('sequences')->where('name', 'receipt')->update(['value' => $number]);

            Receipt::query()->create([
                'number' => $number,
                'payment_id' => $payment->id,
                'amount' => $amount,
                'issued_on' => $data['paid_on'],
                'signature_path' => $this->storeSignature($data['receiver_signature'], 'payment-'.$payment->id.'-receiver'),
                'payer_signature_path' => $this->storeSignature($data['payer_signature'] ?? null, 'payment-'.$payment->id.'-payer'),
                'accountant_signature_path' => $this->storeSignature($data['accountant_signature'] ?? null, 'payment-'.$payment->id.'-accountant'),
                'payer_name' => $payerName,
                'property_name' => $locked->unit->property->name,
                'unit_label' => $locked->unit->label,
                'method_label' => count($checks) > 1 ? count($checks).' شيكات' : $method->label(),
                'check_number' => count($checks) === 1 ? $checks[0]['number'] : null,
                'check_due_on' => count($checks) === 1 ? $checks[0]['due_on'] : null,
                'coverage' => $coverage,
                'notes' => $data['notes'] ?? null,
            ]);

            return $payment->load('receipt');
        });
    }

    public function approve(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->method !== PaymentMethod::Cash || $locked->approved_at !== null) {
                throw ValidationException::withMessages([
                    'approval' => 'هذا التحصيل معتمد بالفعل.',
                ]);
            }

            $lease = Lease::query()->whereKey($locked->lease_id)->lockForUpdate()->firstOrFail();
            $coverage = $this->allocate($locked, $lease, (string) $locked->amount);
            $locked->update(['approved_at' => now(), 'withdrawn_at' => null]);
            $this->collectionReceipt($locked)?->update(['coverage' => $coverage]);
        });
    }

    public function withdrawApproval(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->method !== PaymentMethod::Cash || $locked->approved_at === null) {
                throw ValidationException::withMessages([
                    'approval' => 'هذا التحصيل قيد الانتظار.',
                ]);
            }

            $this->releasePayment($locked);
            $locked->update(['approved_at' => null, 'withdrawn_at' => now()]);
            $this->collectionReceipt($locked)?->update([
                'coverage' => 'قيد الانتظار، ولم يدخل الحساب بعد',
            ]);
        });
    }

    public function settleCheck(Check $check, CheckStatus $status, ?string $on = null): void
    {
        DB::transaction(function () use ($check, $status, $on) {
            $locked = Check::query()->whereKey($check->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $allowed = match ($status) {
                CheckStatus::Deposited, CheckStatus::CashedInstead => in_array($from, [CheckStatus::Pending, CheckStatus::Returned], true),
                CheckStatus::Returned => $from === CheckStatus::Deposited,
                default => false,
            };

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'check' => 'لا يمكن تنفيذ هذا الإجراء على الشيك الآن.',
                ]);
            }

            if ($from === CheckStatus::Pending && $locked->due_on->gt(today())) {
                throw ValidationException::withMessages([
                    'check' => 'لا يُصرف الشيك قبل تاريخ استحقاقه.',
                ]);
            }

            $settledOn = $on ?: today()->toDateString();
            if ($status !== CheckStatus::Returned && $settledOn > today()->toDateString()) {
                throw ValidationException::withMessages([
                    'paid_on' => 'تاريخ القبض لا يكون بعد اليوم.',
                ]);
            }

            $locked->update([
                'status' => $status,
                'settled_on' => $status === CheckStatus::Returned ? null : $settledOn,
            ]);

            if ($status === CheckStatus::Returned) {
                $this->releaseCheckAmount($locked);
            }

            if ($from === CheckStatus::Returned && in_array($status, [CheckStatus::Deposited, CheckStatus::CashedInstead], true)) {
                $this->reapplyCheckAmount($locked);
            }
        });
    }

    /**
     * @param  array<int, array{number: string, bank: string, amount: string, due_on: string}>  $checks
     */
    public function recordContractChecks(Lease $lease, array $checks): void
    {
        DB::transaction(function () use ($lease, $checks) {
            $locked = Lease::query()->whereKey($lease->id)->lockForUpdate()->firstOrFail();
            if ($locked->payments()->exists()) {
                throw ValidationException::withMessages([
                    'checks' => 'العقد عليه قبض سابق، ولا تُضاف شيكات العقد بعد القبض.',
                ]);
            }

            $count = max(1, min(12, (int) ($locked->payment_count ?: 12)));
            if (count($checks) !== $count) {
                throw ValidationException::withMessages([
                    'checks' => 'عدد الشيكات يجب أن يساوي عدد الدفعات.',
                ]);
            }

            $annual = bcadd((string) ($locked->annual_rent ?: '0'), '0', 2);
            $sum = '0.00';
            foreach ($checks as $row) {
                $sum = bcadd($sum, bcadd((string) $row['amount'], '0', 2), 2);
            }
            if (bccomp($sum, $annual, 2) !== 0) {
                throw ValidationException::withMessages([
                    'checks' => 'مجموع الشيكات يجب أن يساوي الإيجار السنوي.',
                ]);
            }

            foreach ($checks as $row) {
                $amount = bcadd((string) $row['amount'], '0', 2);
                $payment = Payment::query()->create([
                    'lease_id' => $locked->id,
                    'tenant_id' => $locked->tenant_id,
                    'unit_id' => $locked->unit_id,
                    'user_id' => auth()->id(),
                    'amount' => $amount,
                    'method' => PaymentMethod::Check,
                    'paid_on' => today()->toDateString(),
                    'notes' => 'شيك مرفق مع العقد',
                    'approved_at' => now(),
                ]);

                Check::query()->create([
                    'payment_id' => $payment->id,
                    'number' => trim((string) $row['number']),
                    'bank' => $row['bank'],
                    'amount' => $amount,
                    'due_on' => $row['due_on'],
                    'status' => CheckStatus::Pending,
                ]);

                $this->allocate($payment, $locked, $amount);
            }
        });
    }

    /**
     * @param  array{
     *     mode?: string,
     *     amount?: string,
     *     paid_on: string,
     *     notes?: string|null,
     *     payer_signature?: string|null,
     *     receiver_signature: string,
     *     accountant_signature?: string|null
     * }  $data
     */
    public function exchangeCheckForCash(Check $check, array $data): Receipt
    {
        return DB::transaction(function () use ($check, $data) {
            $locked = Check::query()->whereKey($check->id)->lockForUpdate()->firstOrFail();
            $locked->load(['payment.tenant', 'payment.unit.property', 'settlements']);

            $from = $locked->status;
            if (! $from->awaitsCash()) {
                throw ValidationException::withMessages([
                    'check' => 'لا يمكن تنفيذ هذا الإجراء على الشيك الآن.',
                ]);
            }

            if ($from === CheckStatus::Pending && $locked->due_on->gt(today())) {
                throw ValidationException::withMessages([
                    'check' => 'لا يُصرف الشيك قبل تاريخ استحقاقه.',
                ]);
            }

            $paidOn = (string) $data['paid_on'];
            if ($paidOn > today()->toDateString()) {
                throw ValidationException::withMessages([
                    'paid_on' => 'تاريخ القبض لا يكون بعد اليوم.',
                ]);
            }

            $remaining = $locked->remainingAmount();
            $partial = ($data['mode'] ?? 'full') === 'partial';
            $paid = $partial
                ? bcadd((string) ($data['amount'] ?? '0'), '0', 2)
                : $remaining;

            if (bccomp($paid, '0.01', 2) < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ المسدد يجب أن يكون أكبر من صفر.',
                ]);
            }

            if (bccomp($paid, $remaining, 2) === 1) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ المسدد أكبر من المتبقي على الشيك.',
                ]);
            }

            if ($partial && bccomp($paid, $remaining, 2) === 0) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ المسدد يجب أن يكون أقل من المتبقي.',
                ]);
            }

            $closes = bccomp($paid, $remaining, 2) === 0;
            $hasSlices = bccomp($locked->settledAmount(), '0', 2) === 1;

            if ($closes && ! $hasSlices) {
                $this->settleCheck($locked, CheckStatus::CashedInstead, $paidOn);
            } else {
                $locked->update([
                    'status' => $closes ? CheckStatus::CashedInstead : CheckStatus::Partial,
                    'settled_on' => $closes ? $paidOn : null,
                ]);
                $this->coverPaidPortion($locked, $paid);
            }

            $payment = $locked->payment;
            $tenant = $payment->tenant;
            $payerName = $tenant->kind === TenantKind::Company && $tenant->trade_name
                ? $tenant->trade_name
                : $tenant->name;

            $sequence = DB::table('sequences')->where('name', 'receipt')->lockForUpdate()->first();
            $number = ((int) $sequence->value) + 1;
            DB::table('sequences')->where('name', 'receipt')->update(['value' => $number]);

            $suffix = 'check-'.$locked->id.'-cash-'.$number;

            $receipt = Receipt::query()->create([
                'number' => $number,
                'kind' => 'exchange',
                'payment_id' => $payment->id,
                'check_id' => $locked->id,
                'amount' => $paid,
                'issued_on' => $paidOn,
                'signature_path' => $this->storeSignature($data['receiver_signature'], $suffix.'-receiver'),
                'payer_signature_path' => $this->storeSignature($data['payer_signature'] ?? null, $suffix.'-payer'),
                'accountant_signature_path' => $this->storeSignature($data['accountant_signature'] ?? null, $suffix.'-accountant'),
                'payer_name' => $payerName,
                'property_name' => $payment->unit->property->name,
                'unit_label' => $payment->unit->label,
                'method_label' => 'نقد بدل الشيك '.$locked->number,
                'check_number' => $locked->number,
                'check_due_on' => $locked->due_on->toDateString(),
                'coverage' => $closes
                    ? Receipt::EXCHANGE_COVERAGE
                    : Receipt::partialExchangeCoverage($locked->number, $paid),
                'notes' => $data['notes'] ?? null,
            ]);

            if (! ($closes && ! $hasSlices)) {
                CheckSettlement::query()->create([
                    'check_id' => $locked->id,
                    'receipt_id' => $receipt->id,
                    'amount' => $paid,
                    'settled_on' => $paidOn,
                ]);
            }

            return $receipt;
        });
    }

    private function coverPaidPortion(Check $check, string $paidNow): void
    {
        $payment = Payment::query()->whereKey($check->payment_id)->lockForUpdate()->first();
        if (! $payment) {
            return;
        }

        $lease = Lease::query()->whereKey($payment->lease_id)->lockForUpdate()->first();
        if (! $lease) {
            return;
        }

        $settledAfter = bcadd($check->settledAmount(), $paidNow, 2);
        $covered = $this->coveredAmount($check);
        $delta = bcsub($settledAfter, $covered, 2);

        if (bccomp($delta, '0', 2) === 0) {
            return;
        }

        if (bccomp($delta, '0', 2) === -1) {
            $this->releaseAllocatedAmount($check, bcsub($covered, $settledAfter, 2));

            return;
        }

        $outstanding = $lease->outstandingAmount();
        if (bccomp($delta, $outstanding, 2) === 1) {
            $delta = $outstanding;
        }

        if (bccomp($delta, '0.01', 2) < 0) {
            return;
        }

        $this->allocate($payment, $lease, $delta);
    }

    private function coveredAmount(Check $check): string
    {
        $allocated = bcadd((string) PaymentAllocation::query()->where('payment_id', $check->payment_id)->sum('amount'), '0', 2);
        $others = '0.00';
        $siblings = Check::query()->where('payment_id', $check->payment_id)->whereKeyNot($check->id)->get();
        foreach ($siblings as $sibling) {
            $others = bcadd($others, $this->siblingCovered($sibling), 2);
        }

        $mine = bcsub($allocated, $others, 2);

        return bccomp($mine, '0', 2) < 0 ? '0.00' : $mine;
    }

    private function siblingCovered(Check $sibling): string
    {
        return match ($sibling->status) {
            CheckStatus::Returned => '0.00',
            CheckStatus::Partial => $sibling->settledAmount(),
            default => $sibling->faceAmount(),
        };
    }

    private function allocate(Payment $payment, Lease $lease, string $amount): string
    {
        $left = $amount;
        $periods = [];

        $charges = $lease->charges()
            ->where('waived', false)
            ->whereColumn('paid_amount', '<', 'amount')
            ->orderBy('due_date')
            ->lockForUpdate()
            ->get();

        foreach ($charges as $charge) {
            if (bccomp($left, '0', 2) <= 0) {
                break;
            }

            $due = $charge->remaining();
            if (bccomp($due, '0', 2) <= 0) {
                continue;
            }

            $take = bccomp($left, $due, 2) === 1 ? $due : $left;
            $charge->paid_amount = bcadd((string) $charge->paid_amount, $take, 2);
            $charge->refreshSettlement();
            $charge->save();

            PaymentAllocation::query()->create([
                'payment_id' => $payment->id,
                'rent_charge_id' => $charge->id,
                'amount' => $take,
            ]);

            $periods[] = ArabicDate::period((int) $charge->year, (int) $charge->month);
            $left = bcsub($left, $take, 2);
        }

        if (bccomp($left, '0', 2) !== 0) {
            throw ValidationException::withMessages([
                'amount' => 'تعذر توزيع المبلغ على الأشهر المطلوبة.',
            ]);
        }

        return implode('، ', $periods);
    }

    private function releaseCheckAmount(Check $check): void
    {
        $this->releaseAllocatedAmount($check, bcadd((string) $check->amount, '0', 2));
    }

    private function releasePayment(Payment $payment): void
    {
        $allocations = PaymentAllocation::query()
            ->where('payment_id', $payment->id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($allocations as $allocation) {
            $take = bcadd((string) $allocation->amount, '0', 2);
            $charge = RentCharge::query()->whereKey($allocation->rent_charge_id)->lockForUpdate()->first();
            if ($charge) {
                $paid = bcsub((string) $charge->paid_amount, $take, 2);
                $charge->paid_amount = bccomp($paid, '0', 2) < 0 ? '0.00' : $paid;
                $charge->refreshSettlement();
                $charge->save();
            }
            $allocation->delete();
        }
    }

    private function collectionReceipt(Payment $payment): ?Receipt
    {
        return Receipt::query()
            ->where('payment_id', $payment->id)
            ->where(function ($query) {
                $query->whereNull('kind')->orWhere('kind', 'collection');
            })
            ->first();
    }

    private function releaseAllocatedAmount(Check $check, string $amount): void
    {
        $left = bcadd($amount, '0', 2);
        $allocations = PaymentAllocation::query()
            ->where('payment_id', $check->payment_id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($allocations as $allocation) {
            if (bccomp($left, '0', 2) <= 0) {
                break;
            }

            $have = bcadd((string) $allocation->amount, '0', 2);
            $take = bccomp($left, $have, 2) === 1 ? $have : $left;
            $charge = RentCharge::query()->whereKey($allocation->rent_charge_id)->lockForUpdate()->first();

            if ($charge) {
                $paid = bcsub((string) $charge->paid_amount, $take, 2);
                $charge->paid_amount = bccomp($paid, '0', 2) < 0 ? '0.00' : $paid;
                $charge->refreshSettlement();
                $charge->save();
            }

            $remain = bcsub($have, $take, 2);
            if (bccomp($remain, '0', 2) === 0) {
                $allocation->delete();
            } else {
                $allocation->update(['amount' => $remain]);
            }

            $left = bcsub($left, $take, 2);
        }
    }

    private function reapplyCheckAmount(Check $check): void
    {
        $payment = Payment::query()->whereKey($check->payment_id)->lockForUpdate()->first();
        if (! $payment) {
            return;
        }

        $lease = Lease::query()->whereKey($payment->lease_id)->lockForUpdate()->first();
        if (! $lease) {
            return;
        }

        $amount = bcadd((string) $check->amount, '0', 2);
        $outstanding = $lease->outstandingAmount();
        if (bccomp($amount, $outstanding, 2) === 1) {
            $amount = $outstanding;
        }

        if (bccomp($amount, '0.01', 2) < 0) {
            return;
        }

        $this->allocate($payment, $lease, $amount);
    }

    private function storeSignature(?string $dataUrl, string $name): ?string
    {
        if (! is_string($dataUrl) || ! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            return null;
        }

        $binary = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
        if ($binary === false) {
            return null;
        }

        $path = 'signatures/'.$name.'.png';
        Storage::disk('local')->put($path, $binary);

        return $path;
    }
}
