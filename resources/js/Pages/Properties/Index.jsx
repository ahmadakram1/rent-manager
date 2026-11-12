import { Link, router, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Pager from '../../Components/Pager';
import AppLayout from '../../Layouts/AppLayout';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnDanger, btnOutline, input } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Index({ properties, filters }) {
    const confirm = useConfirm();
    const canCreate = usePage().props.auth.user?.can_create_property;
    const canEdit = usePage().props.auth.user?.can_edit;
    const canDelete = usePage().props.auth.user?.can_delete_property;
    const [values, update] = useListFilters('/properties', { q: filters.q || '' });

    return (
        <AppLayout title="العقارات">
            <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center">
                <div className="min-w-0 flex-1">
                    <input
                        value={values.q}
                        onChange={(event) => update({ q: event.target.value }, true)}
                        placeholder="ابحث باسم العقار"
                        className={input}
                    />
                </div>
                {canCreate ? (
                    <Link href="/properties/create" className={`${btn} w-full shrink-0 sm:w-auto`}>
                        عقار جديد
                    </Link>
                ) : null}
            </div>
            {properties.data.length === 0 ? (
                <Empty title="لا عقارات بعد" body="أضف عمارة أو بناية محلات أو محلًا مستقلًا." />
            ) : (
                <ListTable
                    minWidth="860px"
                    columns={['الاسم', 'النوع', 'العنوان', 'الإشغال', '']}
                    rows={properties.data.map((property) => {
                        const occupancy = `${property.occupied_count} مشغولة من ${property.units_count} وحدة`;
                        const actions = (
                            <>
                                {canEdit ? (
                                    <Link href={`/properties/${property.id}/edit`} className={btn}>
                                        تعديل
                                    </Link>
                                ) : null}
                                <Link href={`/properties/${property.id}`} className={btnOutline}>
                                    التفاصيل
                                </Link>
                                {canDelete ? (
                                    <button
                                        type="button"
                                        className={btnDanger}
                                        onClick={() =>
                                            confirm.ask({
                                                title: 'حذف العقار',
                                                message: 'هل تريد حذف هذا العقار؟',
                                                confirmLabel: 'حذف',
                                                onConfirm: () => router.delete(`/properties/${property.id}`),
                                            })
                                        }
                                    >
                                        حذف
                                    </button>
                                ) : null}
                            </>
                        );

                        return {
                            id: property.id,
                            primary: property.name,
                            secondary: property.kind_label,
                            details: [
                                { label: 'العنوان', value: property.address || '—' },
                                { label: 'الإشغال', value: occupancy },
                            ],
                            actions,
                            cells: [<span className="font-semibold">{property.name}</span>, property.kind_label, property.address || '—', occupancy, <div className="inline-flex flex-nowrap items-center gap-2">{actions}</div>],
                        };
                    })}
                />
            )}
            <Pager page={properties} />
            {confirm.dialog}
        </AppLayout>
    );
}
