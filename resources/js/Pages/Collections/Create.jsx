import { useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import AmountInput from '../../Components/AmountInput';
import Field from '../../Components/Field';
import Money from '../../Components/Money';
import PayerSignField from '../../Components/PayerSignField';
import SignaturePad from '../../Components/SignaturePad';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, btnDanger, btnLight, input, panel } from '../../lib/ui';

const emptyCheck = { number: '', bank: '', amount: '', due_on: '' };

export default function Create({ leases, selected, suggested, return_to, methods, banks = [], today, signatures_optional, closing = false, finish = false, next_month = null }) {
    const initial = leases.find((lease) => lease.id === selected);
    const startingAmount = formatAmountInput(suggested || initial?.outstanding || '');
    const form = useForm({
        lease_id: selected || '',
        amount: startingAmount,
        method: 'cash',
        paid_on: today,
        notes: '',
        checks: [{ ...emptyCheck, amount: startingAmount }],
        payer_sign_mode: 'pad',
        sign_duration: '24h',
        sign_until: '',
        payer_signature: '',
        receiver_signature: '',
        accountant_signature: '',
        return_to: return_to || '',
        closing: closing ? 1 : 0,
        finish: finish ? 1 : 0,
    });

    const current = useMemo(
        () => leases.find((lease) => String(lease.id) === String(form.data.lease_id)),
        [leases, form.data.lease_id],
    );

    const updateCheck = (index, key, value) => {
        const checks = form.data.checks.map((check, item) => (item === index ? { ...check, [key]: value } : check));
        form.setData('checks', checks);
    };

    const submit = (event) => {
        event.preventDefault();
        const missingPayer = !signatures_optional && form.data.payer_sign_mode !== 'link' && !form.data.payer_signature;
        const missingAccountant = !signatures_optional && !form.data.accountant_signature;
        if (missingPayer || !form.data.receiver_signature || missingAccountant) {
            if (missingPayer) form.setError('payer_signature', 'توقيع المستأجر مطلوب.');
            if (!form.data.receiver_signature) form.setError('receiver_signature', 'توقيع المستلم مطلوب.');
            if (missingAccountant) form.setError('accountant_signature', 'توقيع المحاسب مطلوب.');
            return;
        }
        form.transform((data) => ({
            ...data,
            amount: plainAmount(data.amount),
            checks: Array.isArray(data.checks)
                ? data.checks.map((check) => ({ ...check, amount: plainAmount(check.amount) }))
                : data.checks,
        }));
        form.post('/collections');
    };

    return (
        <AppLayout title="قبض جديد">
            <form onSubmit={submit} className={panel}>
                {finish ? (
                    <p className="help">هذا العقد منتهي. حصّل المبلغ المتبقي كاملًا، وبعدها يفتح تأكيد الإنهاء. العقد ما ينتهي قبل ما تخلص الدفعات الباقية.</p>
                ) : closing ? (
                    <p className="help">
                        المتأخر يُحصَّل كما هو ويثبت في الحساب، ولا يُرحَّل إلى الشهر القادم. إذا أبلغك المستأجر بالإخلاء لا تزد الشهر التالي. إذا لم يُبلغك يمكنك زيادة المبلغ بقسط الشهر القادم.
                        {next_month ? <> القسط القادم <Money value={next_month} />.</> : null} بعد اكتمال المتأخر يفتح تأكيد الإغلاق.
                    </p>
                ) : (
                    <p className="help">إذا دفع المستأجر نصف المبلغ، مثل 30,000 من 60,000، يبقى النصف الآخر مطلوبًا ويُخصم من أقدم دفعة ثم التي تليها. ونفس الشيء داخل الشهر: يبقى المتبقي من تلك الدفعة مطلوبًا. الشيكات تُسجَّل في سند واحد ومجموعها يساوي المبلغ.</p>
                )}
                <Field label="العقد" required error={form.errors.lease_id}>
                    <select
                        className={input}
                        value={form.data.lease_id}
                        onChange={(event) => {
                            const lease = leases.find((item) => String(item.id) === event.target.value);
                            form.setData({
                                ...form.data,
                                lease_id: event.target.value,
                                amount: lease ? formatAmountInput(lease.outstanding) : '',
                                checks: form.data.checks.map((check, index) => (index === 0 ? { ...check, amount: lease ? formatAmountInput(lease.outstanding) : '' } : check)),
                            });
                        }}
                    >
                        <option value="">اختر العقد</option>
                        {leases.map((lease) => (
                            <option key={lease.id} value={lease.id}>
                                {lease.label}
                            </option>
                        ))}
                    </select>
                </Field>
                {current ? (
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div>
                            <p className="text-sm text-muted">المتأخر</p>
                            <Money value={current.overdue} className="font-extrabold" />
                        </div>
                        <div>
                            <p className="text-sm text-muted">المتبقي</p>
                            <Money value={current.outstanding} className="font-extrabold" />
                        </div>
                        <div>
                            <p className="text-sm text-muted">الموعد القادم</p>
                            <p className="font-extrabold">{formatDate(current.next_due)}</p>
                        </div>
                    </div>
                ) : null}
                <Field label="المبلغ بالدرهم" required error={form.errors.amount}>
                    <AmountInput value={form.data.amount} onChange={(value) => form.setData('amount', value)} />
                </Field>
                <Field label="طريقة التحصيل" required error={form.errors.method}>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {methods.map((method) => (
                            <label key={method.value} className="rounded-xl border border-sand-deep p-2.5 text-sm md:rounded-2xl md:p-4 md:text-base font-extrabold">
                                <input
                                    type="radio"
                                    className="ms-2"
                                    checked={form.data.method === method.value}
                                    onChange={() => form.setData('method', method.value)}
                                />
                                {method.label}
                            </label>
                        ))}
                    </div>
                </Field>
                {form.data.method === 'check' ? (
                    <div className="space-y-4">
                        {form.errors.checks ? <p className="text-sm font-bold text-clay">{form.errors.checks}</p> : null}
                        {form.data.checks.map((check, index) => (
                            <div key={index} className="space-y-3 rounded-xl border border-sand-deep p-2.5 text-sm md:rounded-2xl md:p-4 md:text-base">
                                <div className="flex items-center justify-between">
                                    <p className="font-extrabold">شيك {index + 1}</p>
                                    {form.data.checks.length > 1 ? (
                                        <button
                                            type="button"
                                            className={btnDanger}
                                            onClick={() => form.setData('checks', form.data.checks.filter((_, item) => item !== index))}
                                        >
                                            حذف
                                        </button>
                                    ) : null}
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label="رقم الشيك" required error={form.errors[`checks.${index}.number`]}>
                                        <input dir="ltr" className={`${input} text-end`} value={check.number} onChange={(event) => updateCheck(index, 'number', event.target.value)} />
                                    </Field>
                                    <Field label="البنك" required error={form.errors[`checks.${index}.bank`]}>
                                        <select className={input} value={check.bank} onChange={(event) => updateCheck(index, 'bank', event.target.value)}>
                                            <option value="">اختر البنك</option>
                                            {banks.map((bank) => (
                                                <option key={bank} value={bank}>{bank}</option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field label="مبلغ الشيك" required error={form.errors[`checks.${index}.amount`]}>
                                        <AmountInput value={check.amount} onChange={(value) => updateCheck(index, 'amount', value)} />
                                    </Field>
                                    <Field label="تاريخ الاستحقاق" required error={form.errors[`checks.${index}.due_on`]}>
                                        <input type="date" className={input} value={check.due_on} onChange={(event) => updateCheck(index, 'due_on', event.target.value)} />
                                    </Field>
                                </div>
                            </div>
                        ))}
                        <button
                            type="button"
                            className={btnLight}
                            onClick={() => form.setData('checks', [...form.data.checks, { ...emptyCheck }])}
                        >
                            شيك آخر
                        </button>
                    </div>
                ) : null}
                <div className="grid gap-4 lg:grid-cols-3">
                    <Field label="تاريخ القبض" required error={form.errors.paid_on}>
                        <input type="date" className={input} value={form.data.paid_on} onChange={(event) => form.setData('paid_on', event.target.value)} />
                    </Field>
                    <div className="lg:col-span-2">
                        <Field label="ملاحظات" error={form.errors.notes}>
                            <textarea className={input} rows="2" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                        </Field>
                    </div>
                </div>
                <div className="grid gap-4 lg:grid-cols-3">
                    <PayerSignField form={form} optional={signatures_optional} />
                    <SignaturePad label="توقيع المستلم" error={form.errors.receiver_signature} onChange={(value) => form.setData('receiver_signature', value)} />
                    <SignaturePad optional={signatures_optional} label="توقيع المحاسب" error={form.errors.accountant_signature} onChange={(value) => form.setData('accountant_signature', value)} />
                </div>
                <div className="flex gap-3">
                    <button className={btn} disabled={form.processing}>
                        {form.processing ? 'جارٍ إصدار السند…' : 'إصدار سند القبض'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
