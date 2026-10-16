import { Link, router } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import AppLayout from '../../Layouts/AppLayout';
import { btn, btnDanger, btnOutline } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Index({ types }) {
    const confirm = useConfirm();

    return (
        <AppLayout title="أنواع العقارات">
            <p className="help mb-3 lg:-mt-4">الأسماء هنا تظهر في قائمة نوع العقار عند إضافة عقار.</p>
            <Link href="/property-types/create" className={`${btn} mb-4`}>
                نوع جديد
            </Link>
            {types.length === 0 ? (
                <Empty title="لا أنواع" body="أضف نوع عقار ليظهر في القائمة." />
            ) : (
                <ListTable
                    minWidth="640px"
                    columns={['الاسم', 'السلوك', 'العقارات', '']}
                    rows={types.map((type) => {
                        const actions = (
                            <>
                                <Link href={`/property-types/${type.id}/edit`} className={btn}>
                                    تعديل
                                </Link>
                                <button
                                    type="button"
                                    className={btnDanger}
                                    onClick={() =>
                                        type.properties_count > 0
                                            ? confirm.ask({
                                                  title: 'لا يمكن الحذف',
                                                  message: `«${type.name}» مربوط بـ ${type.properties_count === 1 ? 'عقار واحد' : `${type.properties_count} عقارات`}، ولا يمكن حذفه.`,
                                                  confirmLabel: 'حسنًا',
                                                  onConfirm: () => {},
                                              })
                                            : confirm.ask({
                                                  title: 'حذف النوع',
                                                  message: `حذف «${type.name}»؟ لن يظهر بعد ذلك عند إضافة عقار.`,
                                                  confirmLabel: 'حذف',
                                                  onConfirm: () => router.delete(`/property-types/${type.id}`),
                                              })
                                    }
                                >
                                    حذف
                                </button>
                            </>
                        );

                        return {
                            id: type.id,
                            primary: type.name,
                            secondary: type.behavior_label,
                            details: [{ label: 'العقارات', value: `${type.properties_count} عقار` }],
                            actions,
                            cells: [
                                <span className="font-semibold">{type.name}</span>,
                                type.behavior_label,
                                `${type.properties_count} عقار`,
                                <div className="inline-flex flex-nowrap items-center gap-2">{actions}</div>,
                            ],
                        };
                    })}
                />
            )}
            {confirm.dialog}
        </AppLayout>
    );
}
