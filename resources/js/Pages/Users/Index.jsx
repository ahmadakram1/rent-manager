import { Link, router } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import AppLayout from '../../Layouts/AppLayout';
import useConfirm from '../../lib/useConfirm';
import { btn, btnDanger, btnOutline } from '../../lib/ui';

function chips(items = [], empty = '—') {
    if (!items.length) {
        return <span className="text-sm text-muted">{empty}</span>;
    }

    return (
        <div className="flex flex-wrap gap-1.5">
            {items.map((item) => (
                <span key={item} className="rounded-full bg-sand px-2.5 py-1 text-xs font-semibold">
                    {item}
                </span>
            ))}
        </div>
    );
}

export default function Index({ users }) {
    const { ask, dialog } = useConfirm();

    return (
        <AppLayout title="المستخدمون">
            {dialog}
            <div className="mb-4 flex justify-end">
                <Link href="/users/create" className={btn}>
                    مستخدم جديد
                </Link>
            </div>
            {users.length === 0 ? (
                <Empty title="لا مستخدمين" body="أنشئ حسابًا للمحاسب أو أي شخص يعمل معك." />
            ) : (
                <ListTable
                    minWidth="960px"
                    columns={['الاسم', 'اسم الدخول', 'الدور', 'الصلاحيات', 'العقارات', '']}
                    rows={users.map((user) => {
                        const actions = (
                            <>
                                <Link href={`/users/${user.id}/edit`} className={btn}>
                                    تعديل
                                </Link>
                                {user.self ? null : (
                                    <button
                                        type="button"
                                        className={btnDanger}
                                        onClick={() =>
                                            ask({
                                                title: 'حذف المستخدم',
                                                message: `حذف ${user.name}؟ لن يستطيع الدخول بعد ذلك.`,
                                                confirmLabel: 'حذف',
                                                onConfirm: () => router.delete(`/users/${user.id}`),
                                            })
                                        }
                                    >
                                        حذف
                                    </button>
                                )}
                            </>
                        );

                        return {
                            id: user.id,
                            primary: user.name,
                            secondary: user.role,
                            details: [
                                { label: 'اسم الدخول', value: <span dir="ltr">{user.username}</span> },
                                { label: 'الأقسام', value: chips(user.sections?.length ? user.sections : user.permissions) },
                                { label: 'العمل', value: chips(user.actions, 'لا تعديل ولا حذف') },
                                {
                                    label: 'العقارات',
                                    value: user.is_admin ? 'كل العقارات' : user.properties.length ? user.properties.join('، ') : '—',
                                },
                            ],
                            actions,
                            cells: [
                                <span className="font-semibold">{user.name}</span>,
                                <span dir="ltr">{user.username}</span>,
                                <span className="font-semibold">{user.role}</span>,
                                <div className="space-y-2">
                                    {chips(user.sections?.length ? user.sections : user.permissions)}
                                    {chips(user.actions, 'لا تعديل ولا حذف')}
                                </div>,
                                user.is_admin ? 'كل العقارات' : user.properties.length ? user.properties.join('، ') : '—',
                                <div className="inline-flex flex-nowrap items-center gap-2">{actions}</div>,
                            ],
                        };
                    })}
                />
            )}
        </AppLayout>
    );
}
