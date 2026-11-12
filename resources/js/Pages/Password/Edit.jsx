import { router, useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import AppLayout from '../../Layouts/AppLayout';
import { btn, btnDanger, btnOutline, input, panel } from '../../lib/ui';

export default function Edit({ can_change_password = false, two_factor_enabled = false, setup = null, recovery_codes = null }) {
    const password = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });
    const enable = useForm({ code: '' });
    const disable = useForm({
        current_password: '',
        code: '',
    });

    return (
        <AppLayout title="الحساب">
            <section className={`${panel} mb-6`}>
                <h2 className="text-lg font-semibold">رمز التطبيق</h2>
                <p className="help">هذا ليس رسالة SMS. تثبّت Google Authenticator أو Authy، تمسح الرمز، وبعد التأكيد يطلب الرقم عند كل دخول.</p>

                {recovery_codes?.length ? (
                    <div className="mt-4 rounded-xl bg-mist px-4 py-3">
                        <p className="font-semibold text-pine">رموز الاسترداد — تظهر مرة واحدة</p>
                        <p className="help mt-1">احفظها عندك. كل رمز يُستخدم مرة واحدة إذا ضاع الهاتف.</p>
                        <ul className="mt-3 grid gap-2 font-mono text-sm sm:grid-cols-2" dir="ltr">
                            {recovery_codes.map((code) => (
                                <li key={code} className="rounded-lg bg-paper px-3 py-2">{code}</li>
                            ))}
                        </ul>
                    </div>
                ) : null}

                {two_factor_enabled ? (
                    <form
                        className="mt-4 space-y-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            disable.delete('/password/two-factor');
                        }}
                    >
                        <p className="text-sm font-medium text-pine">رمز التطبيق مفعّل. من الآن الدخول: كلمة المرور ثم الرمز.</p>
                        <Field label="كلمة المرور الحالية" required error={disable.errors.current_password}>
                            <input type="password" className={input} value={disable.data.current_password} onChange={(event) => disable.setData('current_password', event.target.value)} />
                        </Field>
                        <Field label="رمز التطبيق أو رمز الاسترداد" required error={disable.errors.code}>
                            <input className={input} dir="ltr" autoComplete="one-time-code" value={disable.data.code} onChange={(event) => disable.setData('code', event.target.value)} />
                        </Field>
                        <button className={btnDanger} disabled={disable.processing} type="submit">
                            إيقاف رمز التطبيق
                        </button>
                    </form>
                ) : setup ? (
                    <form
                        className="mt-4 space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            enable.post('/password/two-factor/confirm');
                        }}
                    >
                        <div className="flex flex-col items-start gap-4 sm:flex-row">
                            <div className="rounded-2xl border border-sand-deep bg-white p-3" dangerouslySetInnerHTML={{ __html: setup.qr }} />
                            <div className="min-w-0">
                                <p className="text-sm font-medium">امسح الرمز من التطبيق. إذا ما اشتغل المسح انسخ المفتاح:</p>
                                <p className="mt-2 break-all font-mono text-sm" dir="ltr">{setup.secret}</p>
                            </div>
                        </div>
                        <Field label="الرمز الظاهر في التطبيق" required error={enable.errors.code}>
                            <input className={input} dir="ltr" autoComplete="one-time-code" inputMode="numeric" value={enable.data.code} onChange={(event) => enable.setData('code', event.target.value)} />
                        </Field>
                        <div className="flex flex-wrap gap-2">
                            <button className={btn} type="submit" disabled={enable.processing}>تأكيد التفعيل</button>
                            <button className={btnOutline} type="button" onClick={() => router.post('/password/two-factor/cancel')}>إلغاء</button>
                        </div>
                    </form>
                ) : (
                    <button
                        type="button"
                        className={`${btn} mt-4`}
                        onClick={() => router.post('/password/two-factor')}
                    >
                        تفعيل رمز التطبيق
                    </button>
                )}
            </section>

            {can_change_password ? (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        password.put('/password');
                    }}
                    className={panel}
                >
                    <h2 className="text-lg font-semibold">كلمة المرور</h2>
                    <p className="help">تغيير كلمة المرور من هنا للمدير فقط. كلمة مرور المستخدم العادي يغيّرها المدير من المستخدمون.</p>
                    <div className="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <Field label="كلمة المرور الحالية" required error={password.errors.current_password}>
                            <input type="password" className={input} value={password.data.current_password} onChange={(event) => password.setData('current_password', event.target.value)} />
                        </Field>
                        <Field label="كلمة المرور الجديدة" required error={password.errors.password}>
                            <input type="password" className={input} value={password.data.password} onChange={(event) => password.setData('password', event.target.value)} />
                        </Field>
                        <Field label="تأكيد كلمة المرور" required error={password.errors.password_confirmation}>
                            <input type="password" className={input} value={password.data.password_confirmation} onChange={(event) => password.setData('password_confirmation', event.target.value)} />
                        </Field>
                    </div>
                    <button className={`${btn} mt-4`} disabled={password.processing}>
                        {password.processing ? 'جارٍ الحفظ…' : 'حفظ كلمة المرور'}
                    </button>
                </form>
            ) : null}
        </AppLayout>
    );
}
