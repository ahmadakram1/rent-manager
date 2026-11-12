import { useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import AppLayout from '../../Layouts/AppLayout';
import { btn, input, panel } from '../../lib/ui';

export default function Edit() {
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (event) => {
        event.preventDefault();
        form.put('/password');
    };

    return (
        <AppLayout title="تغيير كلمة المرور">
            <form onSubmit={submit} className={panel}>
                <p className="help">غيّر كلمة المرور المحلية قبل رفع النظام على الاستضافة.</p>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <Field label="كلمة المرور الحالية" required error={form.errors.current_password}>
                    <input type="password" className={input} value={form.data.current_password} onChange={(event) => form.setData('current_password', event.target.value)} />
                </Field>
                <Field label="كلمة المرور الجديدة" required error={form.errors.password}>
                    <input type="password" className={input} value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} />
                </Field>
                <Field label="تأكيد كلمة المرور" required error={form.errors.password_confirmation}>
                    <input type="password" className={input} value={form.data.password_confirmation} onChange={(event) => form.setData('password_confirmation', event.target.value)} />
                </Field>
                </div>
                <button className={btn} disabled={form.processing}>
                    {form.processing ? 'جارٍ الحفظ…' : 'حفظ'}
                </button>
            </form>
        </AppLayout>
    );
}
