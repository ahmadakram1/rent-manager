import { Link, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Money from '../../Components/Money';
import Pager from '../../Components/Pager';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnOutline, input } from '../../lib/ui';

export default function Index({ leases, filters, properties = [] }) {
    const canEdit = usePage().props.auth.user?.can_edit;
    const [values, update] = useListFilters('/leases', {
        q: filters.q || '',
        property: filters.property || '',
    });

    return (
        <AppLayout title="العقود">
            <div className="mb-3 flex flex-col gap-2">
                <div className="grid gap-2 sm:grid-cols-2">
                    <input
                        value={values.q}
                        onChange={(event) => update({ q: event.target.value }, true)}
                        placeholder="ابحث بالمستأجر أو الوحدة"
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
                <div className="flex flex-wrap gap-2">
                    <Link href="/leases/import" className={btn}>
                        رفع عقد PDF
                    </Link>
                    <Link href="/leases/create" className={btnOutline}>
                        عقد جديد
                    </Link>
                </div>
                ) : null}
            </div>
            {leases.data.length === 0 ? (
                <Empty title="لا عقود" body="العقد سنوي، والتحصيل حسب عدد الدفعات في يوم الاستحقاق." />
            ) : (
                <ListTable
                    pinLast
                    minWidth="1100px"
                    columns={['المستأجر', 'العقار', 'الوحدة', 'من', 'إلى', 'الاستحقاق', 'القسط', 'الحالة', '']}
                    rows={leases.data.map((lease) => {
                        const expired = !lease.active;
                        const finishHref = Number(lease.remaining) > 0
                            ? `/collections/create?lease=${lease.id}&finish=1&return=${encodeURIComponent(`/leases/${lease.id}`)}`
                            : `/leases/${lease.id}?close=1`;
                        const actions = (
                            <>
                                {canEdit && expired && !lease.closed ? (
                                    <Link href={finishHref} className={btn}>
                                        إنهاء
                                    </Link>
                                ) : null}
                                {canEdit && expired ? (
                                    <Link href={`/leases/${lease.id}/renew`} className={btnOutline}>
                                        تجديد
                                    </Link>
                                ) : null}
                                {canEdit ? (
                                    <Link href={`/leases/${lease.id}/edit`} className={btn}>
                                        تعديل
                                    </Link>
                                ) : null}
                                <Link href={`/leases/${lease.id}`} className={btnOutline}>
                                    التفاصيل
                                </Link>
                            </>
                        );

                        return {
                            id: lease.id,
                            primary: lease.tenant,
                            secondary: `${lease.property} — ${lease.unit}`,
                            details: [
                                { label: 'من', value: formatDate(lease.start_date) },
                                { label: 'إلى', value: formatDate(lease.end_date) },
                                { label: 'الاستحقاق', value: `يوم ${lease.due_day}` },
                                { label: 'القسط', value: <Money value={lease.monthly_rent} /> },
                                { label: 'الحالة', value: <span className={lease.active ? 'font-semibold text-pine' : 'font-semibold text-clay'}>{lease.status_label}</span> },
                            ],
                            actions,
                            cells: [
                                <span className="font-semibold">{lease.tenant}</span>,
                                lease.property,
                                lease.unit,
                                formatDate(lease.start_date),
                                formatDate(lease.end_date),
                                `يوم ${lease.due_day}`,
                                <span className="font-semibold"><Money value={lease.monthly_rent} /></span>,
                                <span className={lease.active ? 'font-semibold text-pine' : 'font-semibold text-clay'}>{lease.status_label}</span>,
                                <div className="flex w-full flex-nowrap items-center justify-end gap-1.5">{actions}</div>,
                            ],
                        };
                    })}
                />
            )}
            <Pager page={leases} />
        </AppLayout>
    );
}
