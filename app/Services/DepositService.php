<?php

namespace App\Services;

use App\Enums\DepositCheckStatus;
use App\Enums\DepositStatus;
use App\Enums\PaymentMethod;
use App\Enums\TenantKind;
use App\Models\Deposit;
use App\Models\DepositCheck;
use App\Models\Lease;
use App\Models\Receipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DepositService
{
    /**
     * A deposit is not a rent payment. Nothing here allocates charges or writes income.
     *
     * @param  array<string, mixed>  $data
     */
    public function receive(Lease $lease, array $data): Deposit
    {
        return DB::transaction(function () use ($lease, $data) {
            $locked = Lease::query()->whereKey($lease->id)->lockForUpdate()->firstOrFail();
            $locked->load('tenant', 'unit.property');

            $open = Deposit::query()
                ->where('tenant_id', $locked->tenant_id)
                ->where('unit_id', $locked->unit_id)
                ->whereColumn('returned_amount', '<', 'amount')
                ->lockForUpdate()
                ->exists();

            if ($open) {
                throw ValidationException::withMessages([
                    'amount' => 'يوجد تأمين محجوز على هذه الوحدة لهذا المستأجر.',
                ]);
            }

            $method = PaymentMethod::from($data['method']);
            $amount = bcadd((string) $data['amount'], '0', 2);
            $checks = $method === PaymentMethod::Check ? $data['checks'] : [];

            $deposit = Deposit::query()->create([
                'tenant_id' => $locked->tenant_id,
                'unit_id' => $locked->unit_id,
                'lease_id' => $locked->id,
                'amount' => $amount,
                'returned_amount' => '0.00',
                'method' => $method,
                'paid_on' => $data['paid_on'],
                'status' => DepositStatus::Held,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($checks as $check) {
                DepositCheck::query()->create([
                    'deposit_id' => $deposit->id,
                    'number' => $check['number'],
                    'bank' => $check['bank'],
                    'amount' => bcadd((string) $check['amount'], '0', 2),
                    'due_on' => $check['due_on'],
                    'status' => DepositCheckStatus::Pending,
                ]);
            }

            $payerName = $locked->tenant->kind === TenantKind::Company && $locked->tenant->trade_name
                ? $locked->tenant->trade_name
                : $locked->tenant->name;

            $sequence = DB::table('sequences')->where('name', 'receipt')->lockForUpdate()->first();
            $number = ((int) $sequence->value) + 1;
            DB::table('sequences')->where('name', 'receipt')->update(['value' => $number]);

            Receipt::query()->create([
                'number' => $number,
                'payment_id' => null,
                'deposit_id' => $deposit->id,
                'amount' => $amount,
                'issued_on' => $data['paid_on'],
                'signature_path' => $this->storeSignature($data['receiver_signature'], 'deposit-'.$deposit->id.'-receiver'),
                'payer_signature_path' => $this->storeSignature($data['payer_signature'] ?? null, 'deposit-'.$deposit->id.'-payer'),
                'accountant_signature_path' => $this->storeSignature($data['accountant_signature'] ?? null, 'deposit-'.$deposit->id.'-accountant'),
                'payer_name' => $payerName,
                'property_name' => $locked->unit->property->name,
                'unit_label' => $locked->unit->kindNumber(),
                'method_label' => count($checks) > 1 ? count($checks).' شيكات' : $method->label(),
                'check_number' => count($checks) === 1 ? $checks[0]['number'] : null,
                'check_due_on' => count($checks) === 1 ? $checks[0]['due_on'] : null,
                'kind' => 'deposit',
                'coverage' => 'تأمين',
                'notes' => $data['notes'] ?? null,
            ]);

            ActivityLogger::record(
                'deposit',
                'lease',
                'قُبض تأمين '.ActivityLogger::money($amount).' — '.ActivityLogger::leaseLine($locked),
            );

            return $deposit->load('receipt');
        });
    }

    public function giveBack(Deposit $deposit, array $data): Receipt
    {
        return DB::transaction(function () use ($deposit, $data) {
            $locked = Deposit::query()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            $locked->load('checks', 'tenant', 'unit.property', 'lease.tenant', 'lease.unit');
            $returning = bcadd((string) $data['amount'], '0', 2);
            $held = $locked->heldAmount();

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages([
                    'amount' => 'لا يوجد تأمين محجوز لإرجاعه.',
                ]);
            }

            if (bccomp($returning, '0.01', 2) < 0 || bccomp($returning, $held, 2) === 1) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ يجب أن يكون ضمن التأمين المحجوز.',
                ]);
            }

            $pending = $locked->checks->contains(fn (DepositCheck $check) => $check->status === DepositCheckStatus::Pending);
            if ($pending && bccomp($returning, $held, 2) !== 0) {
                throw ValidationException::withMessages([
                    'amount' => 'الشيك ما زال عندك. أرجعه كاملًا، أو علّمه مصروفًا ثم أرجع المبلغ.',
                ]);
            }

            if ($pending) {
                DepositCheck::query()
                    ->where('deposit_id', $locked->id)
                    ->where('status', DepositCheckStatus::Pending)
                    ->update([
                        'status' => DepositCheckStatus::GivenBack->value,
                        'settled_on' => null,
                    ]);
            }

            $returned = bcadd((string) $locked->returned_amount, $returning, 2);
            $closed = bccomp($returned, (string) $locked->amount, 2) === 0;

            $locked->update([
                'returned_amount' => $returned,
                'returned_on' => $data['paid_on'],
                'status' => $closed ? DepositStatus::Returned : DepositStatus::Withheld,
            ]);

            $payerName = $locked->tenant->kind === TenantKind::Company && $locked->tenant->trade_name
                ? $locked->tenant->trade_name
                : $locked->tenant->name;
            $sequence = DB::table('sequences')->where('name', 'receipt')->lockForUpdate()->first();
            $number = ((int) $sequence->value) + 1;
            DB::table('sequences')->where('name', 'receipt')->update(['value' => $number]);

            $receipt = Receipt::query()->create([
                'number' => $number,
                'kind' => 'refund',
                'payment_id' => null,
                'deposit_id' => $locked->id,
                'amount' => $returning,
                'issued_on' => $data['paid_on'],
                'signature_path' => $this->storeSignature($data['receiver_signature'], 'deposit-return-'.$locked->id.'-'.$number.'-receiver'),
                'payer_signature_path' => $this->storeSignature($data['payer_signature'] ?? null, 'deposit-return-'.$locked->id.'-'.$number.'-payer'),
                'accountant_signature_path' => $this->storeSignature($data['accountant_signature'] ?? null, 'deposit-return-'.$locked->id.'-'.$number.'-accountant'),
                'payer_name' => $payerName,
                'property_name' => $locked->unit->property->name,
                'unit_label' => $locked->unit->kindNumber(),
                'method_label' => $pending ? 'إعادة الشيك' : 'نقد',
                'coverage' => 'إرجاع تأمين. استلم المستأجر المبلغ ولا يطالب به مرة أخرى.',
                'notes' => $data['notes'] ?? null,
            ]);

            $line = $locked->lease
                ? ActivityLogger::leaseLine($locked->lease)
                : 'تأمين '.$locked->id;

            ActivityLogger::record(
                'refund',
                'lease',
                'أُرجع تأمين '.ActivityLogger::money($returning).' بسند '.$receipt->formattedNumber().' — '.$line,
            );

            return $receipt;
        });
    }

    public function settleCheck(DepositCheck $check, DepositCheckStatus $status): void
    {
        DB::transaction(function () use ($check, $status) {
            $locked = DepositCheck::query()->whereKey($check->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== DepositCheckStatus::Pending || ! in_array($status, [DepositCheckStatus::Deposited, DepositCheckStatus::CashedInstead], true)) {
                throw ValidationException::withMessages([
                    'check' => 'لا يمكن تنفيذ هذا الإجراء على الشيك الآن.',
                ]);
            }

            if ($locked->due_on->gt(today())) {
                throw ValidationException::withMessages([
                    'check' => 'لا يُصرف الشيك قبل تاريخ استحقاقه.',
                ]);
            }

            $locked->update([
                'status' => $status,
                'settled_on' => now()->timezone('Asia/Dubai')->toDateString(),
            ]);

            $locked->load('deposit.lease');
            $verb = $status === DepositCheckStatus::Deposited ? 'أُودع شيك التأمين' : 'استُبدل شيك التأمين بنقد';
            $line = $locked->deposit->lease
                ? ActivityLogger::leaseLine($locked->deposit->lease)
                : 'شيك '.$locked->number;

            ActivityLogger::record('updated', 'lease', $verb.' '.$locked->number.' — '.$line);
        });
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
