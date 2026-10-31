import { useForm } from '@inertiajs/react';
import AmountInput from '../../Components/AmountInput';
import FileShare from '../../Components/FileShare';
import Field from '../../Components/Field';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, input, panel } from '../../lib/ui';

export default function Form({ expense, categories, properties, units = [], selected_property, today }) {
    const editing = Boolean(expense?.id);
    const form = useForm({
        property_id: expense?.property_id || selected_property || '',
        unit_id: expense?.unit_id || '',
        category: expense?.category || 'maintenance',
        category_detail: expense?.category_detail || '',
        title: expense?.title || '',
        payee: expense?.payee || '',
        amount: formatAmountInput(expense?.amount || ''),
        spent_on: expense?.spent_on || today,
        notes: expense?.notes || '',
        file: null,
    });

    const propertyUnits = units.filter((unit) => String(unit.property_id) === String(form.data.property_id));

    const submit = (event) => {
        event.preventDefault();
        const options = { forceFormData: true };
        form.transform((data) => ({
            ...data,
            amount: plainAmount(data.amount),
            ...(editing ? { _method: 'put' } : {}),
        }));
        form.post(editing ? `/expenses/${expense.id}` : '/expenses', options);
    };

    return (
        <AppLayout title={editing ? 'تعديل المصروف' : 'مصروف جديد'}>
            <form onSubmit={submit} className={panel}>
                <p className="help">مصروف المالك. اترك الوحدة فارغة ليُحسب على العقار كامل، أو اختر وحدة من وحدات هذا العقار.</p>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="العقار" required error={form.errors.property_id}>
                    <PropertySelect
                        properties={properties}
                        value={form.data.property_id}
                        onChange={(id) => form.setData({ ...form.data, property_id: id, unit_id: '' })}
                        placeholder="اختر العقار"
                        emptyLabel="اختر العقار"
                    />
                </Field>
                <Field label="الوحدة" error={form.errors.unit_id}>
                    <select
                        className={input}
                        value={form.data.unit_id}
                        disabled={!form.data.property_id}
                        onChange={(event) => form.setData('unit_id', event.target.value)}
                    >
                        <option value="">{form.data.property_id ? 'على العقار كامل' : 'اختر العقار أولًا'}</option>
                        {propertyUnits.map((unit) => (
                            <option key={unit.id} value={unit.id}>
                                {unit.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="التصنيف" required error={form.errors.category}>
                    <select className={input} value={form.data.category} onChange={(event) => form.setData('category', event.target.value)}>
                        {categories.map((category) => (
                            <option key={category.value} value={category.value}>
                                {category.label}
                            </option>
                        ))}
                    </select>
                </Field>
                {form.data.category === 'other' ? (
                    <div className="md:col-span-2">
                        <Field label="اكتب التصنيف" required error={form.errors.category_detail}>
                            <input className={input} value={form.data.category_detail} onChange={(event) => form.setData('category_detail', event.target.value)} />
                        </Field>
                    </div>
                ) : null}
                <Field label="البيان" required error={form.errors.title}>
                    <input className={input} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} />
                </Field>
                <Field label="المستفيد" error={form.errors.payee}>
                    <input className={input} value={form.data.payee} onChange={(event) => form.setData('payee', event.target.value)} />
                </Field>
                <Field label="المبلغ" required error={form.errors.amount}>
                    <AmountInput value={form.data.amount} onChange={(value) => form.setData('amount', value)} />
                </Field>
                <Field label="تاريخ الصرف" required error={form.errors.spent_on}>
                    <input type="date" className={input} value={form.data.spent_on} onChange={(event) => form.setData('spent_on', event.target.value)} />
                </Field>
                </div>
                <Field label="مرفق الفاتورة" error={form.errors.file}>
                    <input type="file" accept=".pdf,image/*" className={input} onChange={(event) => form.setData('file', event.target.files?.[0] || null)} />
                    {expense?.has_file ? <FileShare className="mt-2 inline-block text-sm font-semibold text-pine" href={`/expenses/${expense.id}/file`}>حفظ الملف</FileShare> : null}
                </Field>
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="3" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <div className="flex gap-3">
                    <button className={btn} disabled={form.processing}>
                        {form.processing ? 'جارٍ الحفظ…' : 'حفظ'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
