import { Head, useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import { btn, input } from '../../lib/ui';

export default function Login({ remembered_username = '' }) {
    const form = useForm({
        username: remembered_username,
        password: '',
        remember: remembered_username !== '',
    });

    const submit = (event) => {
        event.preventDefault();
        form.post('/login');
    };

    return (
        <div className="flex min-h-screen items-center justify-center bg-sand px-4 py-10">
            <Head title="دخول" />
            <div className="w-full max-w-md overflow-hidden rounded-2xl border border-sand-deep/80 bg-paper shadow-[0_24px_50px_-32px_rgba(60,48,36,0.55)]">
                <div className="bg-pine px-6 py-7 text-paper">
                    <p className="text-sm text-paper/70">إدارة العقارات والإيجارات</p>
                    <h1 className="mt-1 text-2xl font-semibold">دخول</h1>
                    <p className="mt-2 text-sm text-paper/80">العقود، التحصيل، والسندات في مكان واحد.</p>
                </div>
                <form onSubmit={submit} className="space-y-4 px-6 py-6">
                    <Field label="اسم المستخدم" required error={form.errors.username}>
                        <input
                            className={input}
                            value={form.data.username}
                            autoComplete="username"
                            onChange={(event) => form.setData('username', event.target.value)}
                        />
                    </Field>
                    <Field label="كلمة المرور" required error={form.errors.password}>
                        <input
                            type="password"
                            className={input}
                            value={form.data.password}
                            autoComplete="off"
                            onChange={(event) => form.setData('password', event.target.value)}
                        />
                    </Field>
                    <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-sand-deep bg-white px-3 py-2.5 text-sm text-ink">
                        <input
                            type="checkbox"
                            className="peer sr-only"
                            checked={form.data.remember}
                            onChange={(event) => form.setData('remember', event.target.checked)}
                        />
                        <span className="flex size-5 shrink-0 items-center justify-center rounded border border-sand-deep bg-white peer-checked:border-pine peer-checked:bg-pine peer-checked:[&>svg]:opacity-100 peer-focus-visible:ring-2 peer-focus-visible:ring-pine/30">
                            <svg viewBox="0 0 20 20" className="size-3.5 text-paper opacity-0" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="2.4">
                                <path d="M4.5 10.5 8 14l7.5-8" />
                            </svg>
                        </span>
                        <span>تذكرني</span>
                    </label>
                    <button className={`${btn} w-full`} disabled={form.processing}>
                        {form.processing ? 'جارٍ الدخول…' : 'دخول'}
                    </button>
                </form>
            </div>
        </div>
    );
}
