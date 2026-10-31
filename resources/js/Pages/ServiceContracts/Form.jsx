import { useForm } from '@inertiajs/react';
import AmountInput from '../../Components/AmountInput';
import FileShare from '../../Components/FileShare';
import Field from '../../Components/Field';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, input, panel } from '../../lib/ui';

export default function Form({ contract, properties }) {
    const editing = Boolean(contract?.id);
    const form = useForm({
        property_id: contract?.property_id || '',
        title: contract?.title || '',
        provider_name: contract?.provider_name || '',
        start_date: contract?.start_date || '',
        end_date: contract?.end_date || '',
        annual_fee: formatAmountInput(contract?.annual_fee || ''),
        payment_due_on: contract?.payment_due_on || '',
        notes: contract?.notes || '',
        file: null,
    });

    const submit = (event) => {
        event.preventDefault();
        const options = { forceFormData: true };
        form.transform((data) => ({
            ...data,
            annual_fee: plainAmount(data.annual_fee),
            ...(editing ? { _method: 'put' } : {}),
        }));
        form.post(editing ? `/service-contracts/${contract.id}` : '/service-contracts', options);
    };

    return (
        <AppLayout title={editing ? 'تعديل عقد الخدمة' : 'عقد خدمة جديد'}>
            <form onSubmit={submit} className={panel}>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="العقار" required error={form.errors.property_id}>
                    <PropertySelect
                        properties={properties}
                        value={form.data.property_id}
                        onChange={(id) => form.setData('property_id', id)}
                        placeholder="اختر العقار"
                        emptyLabel="اختر العقار"
                    />
                </Field>
                <Field label="اسم العقد" required error={form.errors.title}>
                    <input className={input} value={form.data.title} placeholder="مثل: صيانة المصعد أو حصنتك" onChange={(event) => form.setData('title', event.target.value)} />
                </Field>
                <Field label="الجهة أو الشخص" required error={form.errors.provider_name}>
                    <input className={input} value={form.data.provider_name} onChange={(event) => form.setData('provider_name', event.target.value)} />
                </Field>
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="تاريخ البداية" required error={form.errors.start_date}>
                        <input type="date" className={input} value={form.data.start_date} onChange={(event) => form.setData('start_date', event.target.value)} />
                    </Field>
                    <Field label="تاريخ النهاية" required error={form.errors.end_date}>
                        <input type="date" className={input} value={form.data.end_date} onChange={(event) => form.setData('end_date', event.target.value)} />
                    </Field>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="قيمة العقد" required error={form.errors.annual_fee}>
                    <AmountInput value={form.data.annual_fee} onChange={(value) => form.setData('annual_fee', value)} />
                </Field>
                <Field label="تاريخ استحقاق الدفع" error={form.errors.payment_due_on}>
                    <input type="date" className={input} value={form.data.payment_due_on} onChange={(event) => form.setData('payment_due_on', event.target.value)} />
                </Field>
                </div>
                {editing && contract.payment_settled ? <p className="font-bold text-pine">دُفع هذا الاستحقاق. تغيير التاريخ يعيد فتحه.</p> : null}
                <Field label="مرفق العقد" error={form.errors.file}>
                    <input type="file" accept=".pdf,image/*" className={input} onChange={(event) => form.setData('file', event.target.files?.[0] || null)} />
                    {contract?.has_file ? <FileShare className="mt-2 inline-block text-sm font-semibold text-pine" href={`/service-contracts/${contract.id}/file`}>حفظ الملف</FileShare> : null}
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
