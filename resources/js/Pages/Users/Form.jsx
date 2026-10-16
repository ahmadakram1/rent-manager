import { useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import PropertyMultiSelect from '../../Components/PropertyMultiSelect';
import AppLayout from '../../Layouts/AppLayout';
import { btn, card, input } from '../../lib/ui';

export default function Form({ user, sections, properties = [] }) {
    const form = useForm({
        name: user?.name ?? '',
        username: user?.username ?? '',
        password: '',
        password_confirmation: '',
        is_admin: user?.is_admin ?? false,
        permissions: user?.permissions ?? [],
        property_ids: (user?.property_ids ?? []).map((id) => Number(id)),
    });

    const toggle = (key) => {
        const current = form.data.permissions;
        form.setData(
            'permissions',
            current.includes(key) ? current.filter((item) => item !== key) : [...current, key],
        );
    };

    const toggleProperty = (id) => {
        const current = form.data.property_ids.map((item) => Number(item));
        form.setData(
            'property_ids',
            current.includes(id) ? current.filter((item) => item !== id) : [...current, id],
        );
    };

    const submit = (event) => {
        event.preventDefault();
        if (user) {
            form.put(`/users/${user.id}`);
            return;
        }
        form.post('/users');
    };

    return (
        <AppLayout title={user ? 'تعديل مستخدم' : 'مستخدم جديد'}>
            <form onSubmit={submit} className={`${card} space-y-5`}>
                <p className="help">
                    المدير يرى كل الأقسام وكل العقارات. غير المدير يدخل الأقسام التي تحددها، ولا يرى إلا العقارات التي تختارها له.
                </p>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="الاسم" required error={form.errors.name}>
                    <input className={input} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                </Field>
                <Field label="اسم الدخول" required error={form.errors.username}>
                    <input
                        className={input}
                        dir="ltr"
                        value={form.data.username}
                        onChange={(event) => form.setData('username', event.target.value)}
                    />
                </Field>
                <Field label={user ? 'كلمة مرور جديدة (اختياري)' : 'كلمة المرور'} required={!user} error={form.errors.password}>
                    <input
                        type="password"
                        className={input}
                        dir="ltr"
                        value={form.data.password}
                        onChange={(event) => form.setData('password', event.target.value)}
                    />
                </Field>
                <Field label="تأكيد كلمة المرور" required={!user || form.data.password !== ''} error={form.errors.password_confirmation}>
                    <input
                        type="password"
                        className={input}
                        dir="ltr"
                        value={form.data.password_confirmation}
                        onChange={(event) => form.setData('password_confirmation', event.target.value)}
                    />
                </Field>
                </div>
                <label className="flex items-center gap-3 font-bold">
                    <input
                        type="checkbox"
                        checked={form.data.is_admin}
                        disabled={user?.self}
                        onChange={(event) => form.setData('is_admin', event.target.checked)}
                    />
                    مدير
                </label>
                {form.data.is_admin ? (
                    <p className="font-bold text-pine">يرى كل الأقسام ويدير المستخدمين.</p>
                ) : (
                    <div>
                        <p className="mb-3 font-bold">الأقسام المسموحة <span className="text-clay" aria-hidden="true">*</span></p>
                        {form.errors.permissions ? <p className="mb-2 font-bold text-clay">{form.errors.permissions}</p> : null}
                        <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            {sections.map((section) => (
                                <label key={section.key} className="flex items-center gap-3 rounded-2xl bg-sand px-4 py-3 font-bold">
                                    <input
                                        type="checkbox"
                                        checked={form.data.permissions.includes(section.key)}
                                        onChange={() => toggle(section.key)}
                                    />
                                    {section.label}
                                </label>
                            ))}
                        </div>
                        <div className="mt-5">
                            <p className="mb-1 font-bold">العقارات</p>
                            <p className="help mb-3">
                                فارغ يعني لا يصل إلى أي عقار. على العقارات المحددة يستطيع تعديل العقار وإضافة الوحدات وتعديلها، دون حذف ودون إضافة عقار جديد. التحصيل وكشف الحساب يقتصران على هذه العقارات.
                            </p>
                            {form.errors.property_ids ? <p className="mb-2 font-bold text-clay">{form.errors.property_ids}</p> : null}
                            <PropertyMultiSelect properties={properties} selected={form.data.property_ids} onToggle={toggleProperty} />
                        </div>
                    </div>
                )}
                <div className="flex flex-wrap gap-3">
                    <button className={btn} disabled={form.processing}>
                        حفظ
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
