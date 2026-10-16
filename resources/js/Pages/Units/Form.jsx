import { router, useForm, usePage } from '@inertiajs/react';
import Field from '../../Components/Field';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { btn, btnDanger, input, panel } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Form({ unit, kinds, properties, selected_property }) {
    const editing = Boolean(unit?.id);
    const confirm = useConfirm();
    const canDelete = usePage().props.auth.user?.can_delete_unit;
    const form = useForm({
        property_id: unit?.property_id || selected_property || '',
        label: unit?.label || '',
        kind: unit?.kind || 'apartment',
        floor: unit?.floor || '',
        premise_number: unit?.premise_number || '',
        rooms: unit?.rooms || '',
        area_sqm: unit?.area_sqm || '',
        notes: unit?.notes || '',
    });

    const property = properties.find((item) => String(item.id) === String(form.data.property_id));
    const availableKinds = property?.shops || property?.standalone
        ? kinds.filter((kind) => kind.value === 'shop')
        : property?.house
          ? kinds.filter((kind) => kind.value === 'house')
          : kinds.filter((kind) => kind.value !== 'house');

    const submit = (event) => {
        event.preventDefault();
        if (editing) {
            form.put(`/units/${unit.id}`);
        } else {
            form.post('/units');
        }
    };

    const remove = () => {
        confirm.ask({
            title: 'حذف الوحدة',
            message: 'هل تريد حذف هذه الوحدة؟',
            confirmLabel: 'حذف',
            onConfirm: () => router.delete(`/units/${unit.id}`),
        });
    };

    return (
        <AppLayout title={editing ? 'تعديل الوحدة' : 'وحدة جديدة'}>
            <form onSubmit={submit} className={panel}>
                <p className="help">فواتير الماء والكهرباء داخل الوحدة على المستأجر، ولا تُدار كمصروف مالك.</p>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="العقار" required error={form.errors.property_id}>
                    <PropertySelect
                        properties={properties}
                        value={form.data.property_id}
                        disabled={unit?.locked_property}
                        placeholder="اختر العقار"
                        emptyLabel="اختر العقار"
                        optionLabel={(item) => `${item.name} — ${item.kind_label}`}
                        onChange={(id) => {
                            const next = properties.find((item) => String(item.id) === id);
                            form.setData({
                                ...form.data,
                                property_id: id,
                                kind: next?.house ? 'house' : next?.shops || next?.standalone ? 'shop' : form.data.kind === 'house' ? 'apartment' : form.data.kind,
                            });
                        }}
                    />
                </Field>
                <Field label="رقم الشقة أو المحل" required error={form.errors.label}>
                    <input className={input} value={form.data.label} onChange={(event) => form.setData('label', event.target.value)} />
                </Field>
                <Field label="النوع" required error={form.errors.kind}>
                    <select className={input} value={form.data.kind} onChange={(event) => form.setData('kind', event.target.value)}>
                        {availableKinds.map((kind) => (
                            <option key={kind.value} value={kind.value}>
                                {kind.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="الطابق" error={form.errors.floor}>
                    <input className={input} value={form.data.floor} onChange={(event) => form.setData('floor', event.target.value)} />
                </Field>
                <Field label="رقم العداد" error={form.errors.premise_number}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.premise_number} onChange={(event) => form.setData('premise_number', event.target.value)} />
                </Field>
                <Field label="عدد الغرف" error={form.errors.rooms}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.rooms} onChange={(event) => form.setData('rooms', event.target.value)} />
                </Field>
                <Field label="المساحة م²" error={form.errors.area_sqm}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.area_sqm} onChange={(event) => form.setData('area_sqm', event.target.value)} />
                </Field>
                </div>
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="3" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <div className="flex flex-wrap gap-3">
                    <button className={btn} disabled={form.processing}>
                        {form.processing ? 'جارٍ الحفظ…' : 'حفظ'}
                    </button>
                    {editing && canDelete ? (
                        <button type="button" onClick={remove} className={btnDanger}>
                            حذف
                        </button>
                    ) : null}
                </div>
            </form>
            {confirm.dialog}
        </AppLayout>
    );
}
