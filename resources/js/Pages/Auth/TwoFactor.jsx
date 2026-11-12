import { Head, useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import { btn, input } from '../../lib/ui';

export default function TwoFactor() {
    const form = useForm({ code: '' });

    const submit = (event) => {
        event.preventDefault();
        form.post('/login/two-factor');
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-sand px-4 py-10">
            <Head title="رمز التطبيق" />
            <div className="w-full max-w-md overflow-hidden rounded-2xl border border-sand-deep/80 bg-paper shadow-[0_24px_50px_-32px_rgba(60,48,36,0.55)]">
                <div className="bg-pine px-6 py-7 text-paper">
                    <p className="text-sm text-paper/70">إدارة العقارات والإيجارات</p>
                    <h1 className="mt-1 text-2xl font-semibold">رمز التطبيق</h1>
                    <p className="mt-2 text-sm text-paper/80">افتح تطبيق المصادقة على هاتفك واكتب الرمز. إذا فقدت الهاتف استخدم رمز الاسترداد.</p>
                </div>
                <form onSubmit={submit} className="space-y-4 px-6 py-6">
                    <Field label="الرمز" required error={form.errors.code}>
                        <input
                            className={input}
                            value={form.data.code}
                            autoComplete="one-time-code"
                            inputMode="numeric"
                            dir="ltr"
                            autoFocus
                            onChange={(event) => form.setData('code', event.target.value)}
                        />
                    </Field>
                    <button className={`${btn} w-full`} disabled={form.processing}>
                        {form.processing ? 'جارٍ التحقق…' : 'دخول'}
                    </button>
                </form>
            </div>
        </div>
    );
}
