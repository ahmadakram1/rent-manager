import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import AmountInput from '../../Components/AmountInput';
import ContractChecks from '../../Components/ContractChecks';
import Field from '../../Components/Field';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { endDateFromStart, paymentPlan } from '../../lib/leaseDates';
import { formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, input, panel } from '../../lib/ui';

export default function Form({ lease, units, tenants, suggested_start, suggested_end, locked, banks = [] }) {
    const editing = Boolean(lease?.id);
    const form = useForm({
        unit_id: lease?.unit_id || '',
        tenant_id: lease?.tenant_id || '',
        start_date: lease?.start_date || suggested_start,
        end_date: lease?.end_date || suggested_end,
        annual_rent: formatAmountInput(lease?.annual_rent || ''),
        payment_count: lease?.payment_count || 12,
        due_day: lease?.due_day || 1,
        notes: lease?.notes || '',
        instrument: 'later',
        checks: [],
    });

    useEffect(() => {
        if (locked || form.data.instrument !== 'checks') {
            return;
        }

        const plan = paymentPlan(form.data.start_date, form.data.due_day, plainAmount(form.data.annual_rent), form.data.payment_count);
        form.setData('checks', plan.map((row, index) => ({
            number: form.data.checks[index]?.number || '',
            bank: form.data.checks[index]?.bank || '',
            amount: formatAmountInput(row.amount),
            due_on: row.due_on,
        })));
    }, [locked, form.data.instrument, form.data.start_date, form.data.due_day, form.data.annual_rent, form.data.payment_count]);

    const submit = (event) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            annual_rent: plainAmount(data.annual_rent),
            instrument: locked ? 'later' : data.instrument,
            checks: !locked && data.instrument === 'checks'
                ? data.checks.map((check) => ({ ...check, amount: plainAmount(check.amount) }))
                : [],
        }));
        if (editing) {
            form.put(`/leases/${lease.id}`);
        } else {
            form.post('/leases');
        }
    };

    const days = Array.from({ length: 28 }, (_, index) => index + 1);

    return (
        <AppLayout title={editing ? 'تعديل العقد' : 'عقد جديد'}>
            <form onSubmit={submit} className={panel}>
                <p className="help">العقد سنوي. اختر عدد الدفعات من ١ إلى ١٢، وتُقسَّم قيمة السنة عليها. إذا دُفع جزء من دفعة يبقى الباقي مطلوبًا.</p>
                {!editing && units.length === 0 ? (
                    <p className="font-bold text-clay">لا توجد وحدة شاغرة. كل الوحدات عليها عقد ساري، ولا يمكن فتح عقد جديد قبل ما تفضى وحدة.</p>
                ) : null}
                {locked ? <p className="font-bold text-clay">يوجد قبض على هذا العقد، ويمكن تعديل الملاحظات فقط.</p> : null}
                {editing && locked ? (
                    <>
                        <p className="font-bold">{lease.tenant_name}</p>
                        <p>{lease.unit_label}</p>
                    </>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        <Field label="الوحدة" required error={form.errors.unit_id}>
                            <PropertySelect
                                properties={units}
                                value={form.data.unit_id}
                                onChange={(id) => form.setData('unit_id', id)}
                                optionLabel={(item) => item.label}
                                searchPlaceholder="ابحث عن وحدة"
                                emptyLabel="اختر الوحدة الشاغرة"
                                placeholder="اختر الوحدة الشاغرة"
                            />
                        </Field>
                        <Field label="المستأجر" required error={form.errors.tenant_id}>
                            <select className={input} value={form.data.tenant_id} onChange={(event) => form.setData('tenant_id', event.target.value)}>
                                <option value="">اختر المستأجر</option>
                                {tenants.map((tenant) => (
                                    <option key={tenant.id} value={tenant.id}>
                                        {tenant.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="تاريخ البداية" required error={form.errors.start_date}>
                        <input
                            type="date"
                            className={input}
                            disabled={locked}
                            value={form.data.start_date}
                            onChange={(event) => {
                                const start = event.target.value;
                                const end = endDateFromStart(start);
                                form.setData({
                                    ...form.data,
                                    start_date: start,
                                    end_date: end || form.data.end_date,
                                });
                            }}
                        />
                    </Field>
                    <Field label="تاريخ النهاية" required error={form.errors.end_date}>
                        <input type="date" className={input} disabled={locked} value={form.data.end_date} onChange={(event) => form.setData('end_date', event.target.value)} />
                    </Field>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="الإيجار السنوي" required error={form.errors.annual_rent}>
                    <AmountInput disabled={locked} value={form.data.annual_rent} onChange={(value) => form.setData('annual_rent', value)} />
                </Field>
                <Field label="عدد الدفعات" required error={form.errors.payment_count}>
                    <select className={input} disabled={locked} value={form.data.payment_count} onChange={(event) => form.setData('payment_count', event.target.value)}>
                        {Array.from({ length: 12 }, (_, index) => index + 1).map((count) => (
                            <option key={count} value={count}>{count}</option>
                        ))}
                    </select>
                </Field>
                <Field label="يوم الاستحقاق" required error={form.errors.due_day}>
                    <select className={input} disabled={locked} value={form.data.due_day} onChange={(event) => form.setData('due_day', event.target.value)}>
                        {days.map((day) => (
                            <option key={day} value={day}>
                                {day}
                            </option>
                        ))}
                    </select>
                </Field>
                </div>
                {!locked ? (
                    <Field label="طريقة الدفعات" required error={form.errors.instrument}>
                        <div className="grid gap-2 sm:grid-cols-2">
                            <label className="rounded-xl border border-sand-deep p-3 font-extrabold">
                                <input type="radio" className="ms-2" checked={form.data.instrument === 'later'} onChange={() => form.setData('instrument', 'later')} />
                                تحصيل عند الاستحقاق
                            </label>
                            <label className="rounded-xl border border-sand-deep p-3 font-extrabold">
                                <input type="radio" className="ms-2" checked={form.data.instrument === 'checks'} onChange={() => form.setData('instrument', 'checks')} />
                                شيكات مع العقد
                            </label>
                        </div>
                    </Field>
                ) : null}
                {!locked && form.data.instrument === 'checks' ? (
                    <ContractChecks
                        checks={form.data.checks}
                        banks={banks}
                        errors={form.errors}
                        onChange={(index, key, value) => form.setData('checks', form.data.checks.map((check, item) => (item === index ? { ...check, [key]: value } : check)))}
                    />
                ) : null}
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="3" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <div className="flex gap-3">
                    <button className={btn} disabled={form.processing || (!editing && units.length === 0)}>
                        {form.processing ? 'جارٍ الحفظ…' : 'حفظ'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
