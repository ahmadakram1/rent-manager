import { useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import AppLayout from '../../Layouts/AppLayout';
import { btn, input, panel } from '../../lib/ui';

export default function Form({ property, kinds, emirates }) {
    const editing = Boolean(property?.id);
    const form = useForm({
        name: property?.name || '',
        kind: '',
        emirate: property?.emirate || '',
        city: property?.city || '',
        area: property?.area || '',
        municipality: property?.municipality || '',
        sector: property?.sector || '',
        plot_number: property?.plot_number || '',
        property_number: property?.property_number || '',
        plot_address: property?.plot_address || '',
        deed_number: property?.deed_number || '',
        deed_date: property?.deed_date || '',
        address: property?.address || '',
        notes: property?.notes || '',
    });

    const selectedKind = kinds.find((kind) => kind.value === form.data.kind);

    const submit = (event) => {
        event.preventDefault();
        if (editing) {
            form.put(`/properties/${property.id}`);
        } else {
            form.post('/properties');
        }
    };

    return (
        <AppLayout title={editing ? 'تعديل العقار' : 'عقار جديد'}>
            <form onSubmit={submit} className={panel}>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="الاسم" required error={form.errors.name}>
                    <input className={input} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                </Field>
                {editing ? (
                    <p className="font-bold text-muted">النوع: {property.kind_label}</p>
                ) : (
                    <Field label="النوع" required error={form.errors.kind}>
                        <select className={input} value={form.data.kind} onChange={(event) => form.setData('kind', event.target.value)}>
                            <option value="">اختر النوع</option>
                            {kinds.map((kind) => (
                                <option key={kind.value} value={kind.value}>
                                    {kind.label}
                                </option>
                            ))}
                        </select>
                        {selectedKind?.hint ? <span className="help mt-1 block">{selectedKind.hint}</span> : null}
                    </Field>
                )}
                </div>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <Field label="الإمارة" required error={form.errors.emirate}>
                    <select className={input} value={form.data.emirate} onChange={(event) => form.setData('emirate', event.target.value)}>
                        <option value="">اختر الإمارة</option>
                        {emirates.map((emirate) => (
                            <option key={emirate.value} value={emirate.value}>
                                {emirate.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="المدينة" required error={form.errors.city}>
                    <input className={input} value={form.data.city} onChange={(event) => form.setData('city', event.target.value)} />
                </Field>
                <Field label="المنطقة" required error={form.errors.area}>
                    <input className={input} value={form.data.area} onChange={(event) => form.setData('area', event.target.value)} />
                </Field>
                <Field label="رقم القسيمة" required error={form.errors.plot_number}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.plot_number} onChange={(event) => form.setData('plot_number', event.target.value)} />
                </Field>
                <Field label="عنوان القسيمة" error={form.errors.plot_address}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.plot_address} onChange={(event) => form.setData('plot_address', event.target.value)} />
                </Field>
                <Field label="رقم العقار" error={form.errors.property_number}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.property_number} onChange={(event) => form.setData('property_number', event.target.value)} />
                </Field>
                <Field label="القطاع" error={form.errors.sector}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.sector} onChange={(event) => form.setData('sector', event.target.value)} />
                </Field>
                <Field label="البلدية" error={form.errors.municipality}>
                    <input className={input} value={form.data.municipality} onChange={(event) => form.setData('municipality', event.target.value)} />
                </Field>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="رقم سند الملكية" error={form.errors.deed_number}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.deed_number} onChange={(event) => form.setData('deed_number', event.target.value)} />
                </Field>
                <Field label="تاريخ السند" error={form.errors.deed_date}>
                    <input type="date" className={input} value={form.data.deed_date} onChange={(event) => form.setData('deed_date', event.target.value)} />
                </Field>
                </div>
                <Field label="العنوان" error={form.errors.address}>
                    <input className={input} value={form.data.address} onChange={(event) => form.setData('address', event.target.value)} />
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
