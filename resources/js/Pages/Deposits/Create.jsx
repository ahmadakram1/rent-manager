import { useForm } from '@inertiajs/react';
import AmountInput from '../../Components/AmountInput';
import BankSelect from '../../Components/BankSelect';
import Field from '../../Components/Field';
import PayMethodToggle from '../../Components/PayMethodToggle';
import CollectionSignatures from '../../Components/CollectionSignatures';
import AppLayout from '../../Layouts/AppLayout';
import { plainAmount } from '../../lib/moneyInput';
import { btn, btnDanger, btnLight, input, panel } from '../../lib/ui';

const emptyCheck = { number: '', bank: '', amount: '', due_on: '' };

export default function Create({ lease, methods, banks = [], today, signatures_optional }) {
    const form = useForm({
        amount: '',
        method: 'cash',
        paid_on: today,
        notes: '',
        checks: [{ ...emptyCheck }],
        payer_sign_mode: 'pad',
        sign_duration: '24h',
        sign_until: '',
        payer_signature: '',
        receiver_signature: '',
        accountant_signature: '',
    });

    const updateCheck = (index, key, value) => {
        form.setData('checks', form.data.checks.map((check, item) => (item === index ? { ...check, [key]: value } : check)));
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
        form.post(`/leases/${lease.id}/deposit`);
    };

    return (
        <AppLayout title="قبض تأمين">
            <form onSubmit={submit} className={panel}>
                <p className="help">التأمين يبقى محجوزًا حتى يغادر المستأجر، حتى لو تجدّد العقد. لا يُخصم من دفعات الإيجار ولا يدخل في الربح. السند بيانه «تأمين».</p>
                <p className="font-semibold">{lease.tenant}</p>
                <p>{lease.unit}</p>
                <Field label="مبلغ التأمين بالدرهم" required error={form.errors.amount}>
                    <AmountInput value={form.data.amount} onChange={(value) => form.setData('amount', value)} />
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="طريقة القبض" required error={form.errors.method}>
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
                                        <button type="button" className={btnDanger} onClick={() => form.setData('checks', form.data.checks.filter((_, item) => item !== index))}>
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
                        <button type="button" className={btnLight} onClick={() => form.setData('checks', [...form.data.checks, { ...emptyCheck }])}>
                            شيك آخر
                        </button>
                    </div>
                ) : null}
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="2" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <CollectionSignatures form={form} optional={signatures_optional} />
                <button className={btn} disabled={form.processing}>
                    {form.processing
                        ? 'جارٍ الحفظ…'
                        : form.data.payer_sign_mode === 'link'
                          ? 'حفظ السند وإظهار رابط التوقيع'
                          : 'حفظ سند التأمين'}
                </button>
            </form>
        </AppLayout>
    );
}
