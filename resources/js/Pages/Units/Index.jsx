import { Link, router, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Pager from '../../Components/Pager';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnDanger, btnOutline, input } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Index({ units, filters, properties }) {
    const confirm = useConfirm();
    const auth = usePage().props.auth.user;
    const canEdit = auth?.can_edit;
    const canDelete = auth?.can_delete_unit;
    const canStatements = (auth?.permissions ?? []).includes('statements');
    const [values, update] = useListFilters('/units', {
        q: filters.q || '',
        property: filters.property || '',
        dir: filters.dir === 'desc' ? 'desc' : 'asc',
    });
    const toggleRowNumber = () => update({ dir: values.dir === 'desc' ? 'asc' : 'desc' });
    const rowNumberHeading = (
        <button type="button" className="inline-flex items-center gap-1 text-paper" onClick={toggleRowNumber}>
            م
            <span aria-hidden="true">{values.dir === 'desc' ? '↓' : '↑'}</span>
        </button>
    );

    return (
        <AppLayout title="الوحدات">
            <div className="mb-3 flex flex-col gap-2">
                <div className="grid gap-2 sm:grid-cols-2">
                    <input
                        value={values.q}
                        onChange={(event) => update({ q: event.target.value }, true)}
                        placeholder="ابحث بالوحدة أو العقار"
                        className={input}
                    />
                    <PropertySelect
                        properties={properties}
                        value={values.property}
                        onChange={(id) => update({ property: id })}
                        emptyLabel="كل العقارات"
                        placeholder="كل العقارات"
                    />
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {canEdit ? (
                        <Link href="/units/create" className={`${btn} w-full sm:w-auto`}>
                            وحدة جديدة
                        </Link>
                    ) : null}
                </div>
            </div>
            {units.data.length === 0 ? (
                <Empty title="لا وحدات" body="أضف وحدة داخل عمارة أو بناية محلات." />
            ) : (
                <ListTable
                    minWidth="1080px"
                    columns={[rowNumberHeading, 'الوحدة', 'العقار', 'النوع', 'الطابق', 'الحالة', 'المستأجر', '']}
                    rows={units.data.map((unit, index) => {
                        const rowNumber = values.dir === 'desc'
                            ? (units.total || units.data.length) - ((units.from || 1) - 1) - index
                            : (units.from || 1) + index;
                        const status = unit.status_label || (unit.occupied ? 'مشغولة' : 'شاغرة');
                        const tenant = unit.tenant || '—';
                        const actions = (
                            <>
                                {canEdit ? (
                                    <Link href={`/units/${unit.id}/edit`} className={btn}>
                                        تعديل
                                    </Link>
                                ) : null}
                                {canStatements ? (
                                    <Link href={`/units/${unit.id}/statement`} className={btnOutline}>
                                        كشف الحساب
                                    </Link>
                                ) : null}
                                {canDelete ? (
                                    <button
                                        type="button"
                                        className={btnDanger}
                                        onClick={() =>
                                            confirm.ask({
                                                title: 'حذف الوحدة',
                                                message: 'هل تريد حذف هذه الوحدة؟',
                                                confirmLabel: 'حذف',
                                                onConfirm: () => router.delete(`/units/${unit.id}`),
                                            })
                                        }
                                    >
                                        حذف
                                    </button>
                                ) : null}
                            </>
                        );

                        return {
                            id: unit.id,
                            number: rowNumber,
                            primary: unit.label,
                            secondary: unit.property,
                            details: [
                                { label: 'النوع', value: unit.kind_label },
                                { label: 'الطابق', value: unit.floor || '—' },
                                { label: 'الحالة', value: status },
                                { label: 'المستأجر', value: tenant },
                            ],
                            actions,
                            cells: [
                                <span className="tabular-nums text-muted">{rowNumber}</span>,
                                <span className="font-semibold">{unit.label}</span>,
                                unit.property,
                                unit.kind_label,
                                unit.floor || '—',
                                <span className="font-semibold">{status}</span>,
                                tenant,
                                <div className="inline-flex flex-nowrap items-center gap-2">{actions}</div>,
                            ],
                        };
                    })}
                />
            )}
            <Pager page={units} />
            {confirm.dialog}
        </AppLayout>
    );
}
