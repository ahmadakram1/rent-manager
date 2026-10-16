import { useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import AppLayout from '../../Layouts/AppLayout';
import { btn, input, panel } from '../../lib/ui';

export default function Form({ type, behaviors }) {
    const editing = Boolean(type?.id);
    const form = useForm({
        name: type?.name || '',
        behavior: type?.behavior || behaviors[0]?.value || 'building',
    });

    const submit = (event) => {
        event.preventDefault();
        if (editing) {
            form.put(`/property-types/${type.id}`);
        } else {
            form.post('/property-types');
        }
    };

    return (
        <AppLayout title={editing ? 'تعديل النوع' : 'نوع عقار جديد'}>
            <form onSubmit={submit} className={panel}>
                <Field label="الاسم" required error={form.errors.name}>
                    <input className={input} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                </Field>
                <Field label="سلوك الوحدة" required error={form.errors.behavior}>
                    <select className={input} disabled={type?.is_system} value={form.data.behavior} onChange={(event) => form.setData('behavior', event.target.value)}>
                        {behaviors.map((item) => (
                            <option key={item.value} value={item.value}>{item.label}</option>
                        ))}
                    </select>
                </Field>
                <p className="help">السلوك يحدد هل العقار عمارة بعدة وحدات، أو محل واحد، أو بيت واحد. الأنواع الأساسية لا يتغير سلوكها.</p>
                <div className="flex gap-3">
                    <button className={btn} disabled={form.processing}>{form.processing ? 'جارٍ الحفظ…' : 'حفظ'}</button>
                </div>
            </form>
        </AppLayout>
    );
}
