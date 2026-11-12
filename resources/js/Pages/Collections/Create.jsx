import { useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AmountInput from '../../Components/AmountInput';
import BankSelect from '../../Components/BankSelect';
import Field from '../../Components/Field';
import PayMethodToggle from '../../Components/PayMethodToggle';
import PropertySelect from '../../Components/PropertySelect';
import Money from '../../Components/Money';
import CollectionSignatures from '../../Components/CollectionSignatures';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { amountCents, formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, btnDanger, btnLight, input, panel } from '../../lib/ui';

const emptyCheck = { number: '', bank: '', amount: '', due_on: '' };

function addAmounts(current, extra, cap) {
    let cents = amountCents(current) + amountCents(extra);
    const max = amountCents(cap);
    if (max > 0n && cents > max) {
        cents = max;
    }
    const whole = cents / 100n;
    const fraction = (cents % 100n).toString().padStart(2, '0');

    return formatAmountInput(`${whole}.${fraction}`);
}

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
    const [addedNext, setAddedNext] = useState(false);
    const cap = current?.outstanding || suggested || '';
    const canAddNext = !addedNext
        && Boolean(next_month)
        && amountCents(next_month) > 0n
        && amountCents(form.data.amount) + amountCents(next_month) <= amountCents(cap || next_month);
    const addNext = () => {
        const amount = addAmounts(form.data.amount, next_month, cap);
        setAddedNext(true);
        form.setData({
            ...form.data,
            amount,
            checks: form.data.checks.map((check, index) => (index === 0 ? { ...check, amount } : check)),
        });
    };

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
                        المتأخر يُحصَّل كما هو ويثبت في الحساب، ولا يُرحَّل إلى الشهر القادم. إذا أبلغك المستأجر بالإخلاء لا تزد الشهر التالي. إذا لم يُبلغك اضغط «أضف قسط الشهر القادم».
                        {next_month ? <> القسط القادم <Money value={next_month} />.</> : null} بعد اكتمال المتأخر يفتح تأكيد الإغلاق.
                    </p>
                ) : (
                    <p className="help">إذا دفع المستأجر نصف المبلغ، مثل 30,000 من 60,000، يبقى النصف الآخر مطلوبًا ويُخصم من أقدم دفعة ثم التي تليها. ونفس الشيء داخل الشهر: يبقى المتبقي من تلك الدفعة مطلوبًا. الشيكات تُسجَّل في سند واحد ومجموعها يساوي المبلغ. إذا دفع أكثر من قسط استخدم «أضف القسط التالي»، والمبلغ لا يتجاوز المتبقي على العقد.</p>
                )}
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="العقد" required error={form.errors.lease_id}>
                        <PropertySelect
                            properties={leases.map((lease) => ({ ...lease, name: lease.label }))}
                            value={form.data.lease_id}
                            placeholder="اختر العقد"
                            searchPlaceholder="ابحث عن مستأجر أو وحدة"
                            optionLabel={(lease) => lease.label}
                            onChange={(id) => {
                                const lease = leases.find((item) => String(item.id) === String(id));
                                setAddedNext(false);
                                form.setData({
                                    ...form.data,
                                    lease_id: id,
                                    amount: lease ? formatAmountInput(lease.outstanding) : '',
                                    checks: form.data.checks.map((check, index) => (index === 0 ? { ...check, amount: lease ? formatAmountInput(lease.outstanding) : '' } : check)),
                                });
                            }}
                        />
                    </Field>
                    <Field label="المبلغ بالدرهم" required error={form.errors.amount}>
                        <AmountInput value={form.data.amount} maximum={cap || undefined} onChange={(value) => form.setData('amount', value)} />
                        {canAddNext ? (
                            <button type="button" className={`${btnLight} mt-2`} onClick={addNext}>
                                {closing ? 'أضف قسط الشهر القادم' : 'أضف القسط التالي'}
                                {' '}
                                (<Money value={next_month} />)
                            </button>
                        ) : null}
                    </Field>
                </div>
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
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="طريقة التحصيل" required error={form.errors.method}>
                        <PayMethodToggle methods={methods} value={form.data.method} onChange={(method) => form.setData('method', method)} />
                    </Field>
                    <Field label="تاريخ القبض" required error={form.errors.paid_on}>
                        <input type="date" className={input} value={form.data.paid_on} onChange={(event) => form.setData('paid_on', event.target.value)} />
                    </Field>
                </div>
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
                                        <BankSelect banks={banks} value={check.bank} onChange={(bank) => updateCheck(index, 'bank', bank)} />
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
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="2" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <CollectionSignatures form={form} optional={signatures_optional} />
                <div className="flex gap-3">
                    <button className={btn} disabled={form.processing}>
                        {form.processing
                            ? 'جارٍ إصدار السند…'
                            : form.data.payer_sign_mode === 'link'
                              ? 'إصدار السند وإظهار رابط التوقيع'
                              : 'إصدار سند القبض'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
