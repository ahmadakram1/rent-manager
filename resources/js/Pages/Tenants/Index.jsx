import { Link, router, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Pager from '../../Components/Pager';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { displayEmiratesId } from '../../lib/emiratesId';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnDanger, btnOutline, input } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Index({ tenants, filters, properties = [] }) {
    const confirm = useConfirm();
    const canEdit = usePage().props.auth.user?.can_edit;
    const canDelete = usePage().props.auth.user?.can_delete;
    const [values, update] = useListFilters('/tenants', {
        q: filters.q || '',
        property: filters.property || '',
    });

    return (
        <AppLayout title="المستأجرون">
            <div className="mb-3 flex flex-col gap-2">
                <div className="grid gap-2 sm:grid-cols-2">
                    <input
                        value={values.q}
                        onChange={(event) => update({ q: event.target.value }, true)}
                        placeholder="ابحث بالاسم أو الهاتف أو البريد أو الهوية"
                        className={input}
                    />
                    <PropertySelect
                        properties={properties}
                        value={values.property}
                        onChange={(id) => update({ property: id })}
                        emptyLabel="كل العقارات"
                        placeholder="كل العقارات"
                        searchPlaceholder="ابحث عن عقار"
                    />
                </div>
                {canEdit ? (
                <div>
                    <Link href="/tenants/create" className={`${btn} w-full sm:w-auto`}>
                        مستأجر جديد
                    </Link>
                </div>
                ) : null}
            </div>
            {tenants.data.length === 0 ? (
                <Empty title="لا مستأجرين" body="أضف مستأجرًا قبل إنشاء عقد." />
            ) : (
                <ListTable
                    minWidth="920px"
                    columns={['الاسم', 'الهاتف', 'البريد', 'النوع', 'رقم الهوية', 'العقود', '']}
                    rows={tenants.data.map((tenant) => {
                        const identity = displayEmiratesId(tenant.national_id);
                        const actions = (
                            <>
                                {canEdit ? (
                                    <Link href={`/tenants/${tenant.id}/edit`} className={btn}>
                                        تعديل
                                    </Link>
                                ) : null}
                                <Link href={`/tenants/${tenant.id}`} className={btnOutline}>
                                    التفاصيل
                                </Link>
                                {canDelete ? (
                                <button
                                    type="button"
                                    className={btnDanger}
                                    onClick={() =>
                                        confirm.ask({
                                            title: 'حذف المستأجر',
                                            message: 'هل تريد حذف المستأجر؟',
                                            confirmLabel: 'حذف',
                                            onConfirm: () => router.delete(`/tenants/${tenant.id}`),
                                        })
                                    }
                                >
                                    حذف
                                </button>
                                ) : null}
                            </>
                        );

                        return {
                            id: tenant.id,
                            primary: tenant.name,
                            secondary: tenant.phone || tenant.kind_label,
                            details: [
                                { label: 'الهاتف', value: <span dir="ltr">{tenant.phone || '—'}</span> },
                                { label: 'البريد', value: <span dir="ltr">{tenant.email || '—'}</span> },
                                { label: 'النوع', value: tenant.kind_label },
                                { label: 'رقم الهوية', value: <span dir="ltr">{identity || '—'}</span> },
                                { label: 'العقود', value: `${tenant.leases_count} عقد` },
                            ],
                            actions,
                            cells: [
                                <span className="font-semibold">{tenant.name}</span>,
                                <span dir="ltr">{tenant.phone || '—'}</span>,
                                <span dir="ltr">{tenant.email || '—'}</span>,
                                tenant.kind_label,
                                <span dir="ltr">{identity || '—'}</span>,
                                `${tenant.leases_count} عقد`,
                                <div className="inline-flex flex-nowrap items-center gap-2">{actions}</div>,
                            ],
                        };
                    })}
                />
            )}
            <Pager page={tenants} />
            {confirm.dialog}
        </AppLayout>
    );
}
