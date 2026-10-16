import { useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import AppLayout from '../../Layouts/AppLayout';
import { btn, card, input } from '../../lib/ui';

export default function Import() {
    const form = useForm({ contract: null });

    const submit = (event) => {
        event.preventDefault();
        form.post('/leases/import', { forceFormData: true });
    };

    return (
        <AppLayout title="رفع عقد">
            <form onSubmit={submit} className={`${card} grid gap-5 lg:grid-cols-[1.4fr_1fr] lg:items-end`}>
                <p className="help">
                    ارفع ملف PDF لعقد الإيجار من أي إمارة. تُقرأ البيانات وتُعرض للمراجعة، وتُؤخذ الإمارة من العقد أو تختارها أنت. لا يُحفظ شيء قبل التأكيد.
                </p>
                <div className="space-y-4">
                    <Field label="ملف العقد" required error={form.errors.contract}>
                        <input
                            type="file"
                            accept="application/pdf,.pdf"
                            className={input}
                            onChange={(event) => form.setData('contract', event.target.files?.[0] ?? null)}
                        />
                    </Field>
                    <button className={btn} disabled={form.processing || !form.data.contract}>
                        {form.processing ? 'جارٍ القراءة…' : 'قراءة العقد'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
