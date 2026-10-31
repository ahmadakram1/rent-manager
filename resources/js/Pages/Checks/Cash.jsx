import { useForm } from '@inertiajs/react';
import AmountInput from '../../Components/AmountInput';
import Field from '../../Components/Field';
import Money from '../../Components/Money';
import PayerSignField from '../../Components/PayerSignField';
import SignaturePad from '../../Components/SignaturePad';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { amountBefore, amountCents, amountWithinRemaining, formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, input, panel } from '../../lib/ui';

export default function Cash({ check, today, signatures_optional }) {
    const partialCap = amountBefore(check.remaining);
    const partialCapText = formatAmountInput(partialCap);
    const partialPossible = amountCents(check.remaining) > 1n;
    const form = useForm({
        mode: 'full',
        amount: '',
        paid_on: today,
        notes: '',
        payer_sign_mode: 'pad',
        sign_duration: '24h',
        sign_until: '',
        payer_signature: '',
        receiver_signature: '',
        accountant_signature: '',
    });
    const paidBefore = amountCents(check.paid) > 0n;
    const partial = form.data.mode === 'partial';

    const choose = (mode) => {
        form.setData({
            ...form.data,
            mode,
            amount: mode === 'partial' ? '' : form.data.amount,
        });
        form.clearErrors('amount', 'mode');
    };

    const submit = (event) => {
        event.preventDefault();
        const missingPayer = !signatures_optional && form.data.payer_sign_mode !== 'link' && !form.data.payer_signature;
        const missingAccountant = !signatures_optional && !form.data.accountant_signature;
        const amount = partial ? plainAmount(form.data.amount) : plainAmount(check.remaining);
        let blocked = false;
        if (missingPayer) {
            form.setError('payer_signature', 'توقيع المستأجر مطلوب.');
            blocked = true;
        }
        if (!form.data.receiver_signature) {
            form.setError('receiver_signature', 'توقيع المستلم مطلوب.');
            blocked = true;
        }
        if (missingAccountant) {
            form.setError('accountant_signature', 'توقيع المحاسب مطلوب.');
            blocked = true;
        }
        if (partial) {
            const paidCents = amountCents(amount);
            if (paidCents < 1n) {
                form.setError('amount', 'المبلغ المسدد يجب أن يكون أكبر من صفر.');
                blocked = true;
            } else if (paidCents >= amountCents(check.remaining)) {
                form.setError('amount', 'المبلغ المسدد يجب أن يكون أقل من المتبقي.');
                blocked = true;
            }
        }
        if (blocked) {
            return;
        }
        form.transform((data) => ({ ...data, mode: form.data.mode, amount }));
        form.post(`/checks/${check.id}/cash`);
    };

    return (
        <AppLayout title="نقد بدل شيك">
            <form onSubmit={submit} className={panel}>
                <p className="help">
                    يُصدر سند قبض بالمبلغ المسدد من الشيك رقم {check.number}. سدد بالكامل يقبض المتبقي ويعيد الشيك. جزئي يقبض جزءًا، ويدخل هذا المبلغ في الربح، ويبقى الباقي على الشيك وعلى الأقساط حتى يُسدد. يُعاد الشيك للمستأجر عند اكتمال المتبقي.
                </p>
                <div className="grid gap-3 sm:grid-cols-2">
                    <div>
                        <p className="text-sm text-muted">المستأجر</p>
                        <p className="font-extrabold">{check.tenant}</p>
                    </div>
                    <div>
                        <p className="text-sm text-muted">الوحدة</p>
                        <p className="font-extrabold">{check.unit}</p>
                    </div>
                    <div>
                        <p className="text-sm text-muted">الشيك</p>
                        <p className="font-extrabold">{check.number} — {check.bank}</p>
                    </div>
                    <div>
                        <p className="text-sm text-muted">الاستحقاق</p>
                        <p className="font-extrabold">{formatDate(check.due_on)}</p>
                    </div>
                </div>
                <fieldset>
                    <legend className="mb-2 text-sm font-medium text-ink">طريقة التسديد</legend>
                    <div className="flex flex-wrap gap-3">
                        <label className="flex items-center gap-2 rounded-lg border border-sand-deep bg-white px-3 py-2 text-sm font-semibold">
                            <input type="radio" name="settle-mode" checked={form.data.mode === 'full'} onChange={() => choose('full')} />
                            سدد بالكامل
                        </label>
                        {partialPossible ? (
                            <label className="flex items-center gap-2 rounded-lg border border-sand-deep bg-white px-3 py-2 text-sm font-semibold">
                                <input type="radio" name="settle-mode" checked={partial} onChange={() => choose('partial')} />
                                جزئي
                            </label>
                        ) : null}
                    </div>
                    {form.errors.mode ? <span className="mt-1.5 block text-sm font-medium text-clay">{form.errors.mode}</span> : null}
                </fieldset>
                <div className={`grid gap-3 rounded-xl border border-sand-deep/80 bg-sand/50 p-3 ${partial ? 'sm:grid-cols-2 sm:items-end' : ''}`}>
                    <div>
                        <p className="text-sm text-muted">المبلغ النقدي</p>
                        <Money value={check.amount} className="font-extrabold" />
                        <p className="mt-1 text-sm">
                            المتبقي <Money value={check.remaining} className="font-extrabold" />
                            {paidBefore ? <> — سُدد <Money value={check.paid} /></> : null}
                        </p>
                    </div>
                    {partial ? (
                        <Field label="المبلغ المسدد" required error={form.errors.amount}>
                            <AmountInput
                                value={form.data.amount}
                                min="0.01"
                                max={plainAmount(partialCap)}
                                step="0.01"
                                maxLength={partialCapText.length}
                                maximum={partialCap}
                                onChange={(value) => form.setData('amount', value)}
                                onBlur={(event) => form.setData('amount', amountWithinRemaining(event.target.value, partialCap))}
                            />
                            <span className="mt-1.5 block text-sm text-muted">الحد الأعلى أقل من المتبقي.</span>
                        </Field>
                    ) : null}
                </div>
                <Field label="تاريخ القبض" required error={form.errors.paid_on}>
                    <input type="date" className={input} max={today} value={form.data.paid_on} onChange={(event) => form.setData('paid_on', event.target.value)} />
                </Field>
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="2" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <div className="grid gap-4 lg:grid-cols-3">
                    <PayerSignField form={form} optional={signatures_optional} />
                    <SignaturePad label="توقيع المستلم" error={form.errors.receiver_signature} onChange={(value) => form.setData('receiver_signature', value)} />
                    <SignaturePad optional={signatures_optional} label="توقيع المحاسب" error={form.errors.accountant_signature} onChange={(value) => form.setData('accountant_signature', value)} />
                </div>
                <button className={btn} disabled={form.processing}>
                    {form.processing ? 'جارٍ إصدار السند…' : 'إصدار سند القبض'}
                </button>
            </form>
        </AppLayout>
    );
}
