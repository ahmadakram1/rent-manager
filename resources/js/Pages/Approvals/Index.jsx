import { Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import Empty from '../../Components/Empty';
import Field from '../../Components/Field';
import ListTable from '../../Components/ListTable';
import Money from '../../Components/Money';
import Pager from '../../Components/Pager';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnOutline, input } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

const statuses = [
    { id: 'waiting', label: 'قيد الإنتظار' },
    { id: 'approved', label: 'معتمد' },
    { id: 'all', label: 'الكل' },
];

function Status({ row }) {
    const waiting = row.status === 'waiting';

    return (
        <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-bold ${waiting ? 'bg-sand-deep text-ink' : 'bg-pine text-paper'}`}>
            {row.status_label}
        </span>
    );
}

export default function Index({ approvals, filters, properties = [], units = [], summary }) {
    const confirm = useConfirm();
    const [values, update] = useListFilters('/approvals', {
        q: filters.q || '',
        property: filters.property || '',
        unit: filters.unit || '',
        status: filters.status || 'waiting',
        from: filters.from || '',
        to: filters.to || '',
        withdrawn: filters.withdrawn || '',
        focus: filters.focus || '',
    });
    useEffect(() => {
        if (!filters.focus) {
            return undefined;
        }

        document.getElementById(`approval-${filters.focus}`)?.scrollIntoView({ block: 'center' });

        return undefined;
    }, [filters.focus, approvals.data]);
    const unitOptions = units.filter((unit) => values.property === '' || String(unit.property_id) === String(values.property));

    const withdraw = (row) => {
        confirm.ask({
            title: 'التراجع عن الاعتماد',
            message: 'المبلغ راح يطلع من الحساب، ودفعة المستأجر ترجع غير مدفوعة. التحصيل ما ينحذف ويبقى عند المحاسب، وما يرجع للحساب إلا لما تعتمده مرة ثانية.',
            confirmLabel: 'تراجع عن الاعتماد',
            tone: 'danger',
            onConfirm: () => router.post(`/approvals/${row.id}/withdraw`, {}, { preserveScroll: true }),
        });
    };

    return (
        <AppLayout title="الاعتمادات">
            <p className="help mb-3">كاش المحاسب يبقى هنا إلى أن تستلمه. الاعتماد يدخّله في الحساب، والتراجع يخرجه منه. المعتمد يظهر حسب الفترة، والشهر الحالي هو الافتراضي.</p>
            <div className="mb-3 grid gap-2 sm:grid-cols-2">
                <article className="rounded-2xl bg-paper px-4 py-3">
                    <p className="text-sm text-muted">قيد الإنتظار</p>
                    <p className="mt-1 font-extrabold text-xl">{summary.waiting_count}</p>
                    <p className="text-sm font-semibold"><Money value={summary.waiting_amount} /></p>
                </article>
                <article className="rounded-2xl bg-paper px-4 py-3">
                    <p className="text-sm text-muted">معتمد</p>
                    <p className="mt-1 font-extrabold text-xl">{summary.approved_count}</p>
                    <p className="text-sm font-semibold"><Money value={summary.approved_amount} /></p>
                    <p className="mt-1 text-xs text-muted">من {formatDate(values.from)} إلى {formatDate(values.to)}</p>
                </article>
            </div>
            <div className="mb-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                <input
                    value={values.q}
                    onChange={(event) => update({ q: event.target.value }, true)}
                    placeholder="ابحث بالمستأجر"
                    aria-label="ابحث بالمستأجر"
                    className={input}
                />
                <PropertySelect
                    properties={properties}
                    value={values.property}
                    onChange={(id) => update({ property: id, unit: '' })}
                    emptyLabel="كل العقارات"
                    placeholder="كل العقارات"
                    searchPlaceholder="ابحث عن عقار"
                />
                <PropertySelect
                    properties={unitOptions}
                    value={values.unit}
                    onChange={(id) => update({ unit: id })}
                    optionLabel={(item) => item.label}
                    emptyLabel="كل الوحدات"
                    placeholder="كل الوحدات"
                    searchPlaceholder="ابحث عن وحدة"
                />
                <select
                    className={input}
                    aria-label="الحالة"
                    value={values.status}
                    onChange={(event) => update({ status: event.target.value, withdrawn: '', focus: '' })}
                >
                    {statuses.map((item) => (
                        <option key={item.id} value={item.id}>{item.label}</option>
                    ))}
                </select>
            </div>
            <div className="mb-3 grid gap-2 sm:grid-cols-2">
                <Field label="من">
                    <input type="date" className={input} value={values.from} onChange={(event) => update({ from: event.target.value })} />
                </Field>
                <Field label="إلى">
                    <input type="date" className={input} value={values.to} onChange={(event) => update({ to: event.target.value })} />
                </Field>
            </div>
            {approvals.data.length === 0 ? (
                <Empty title="لا تحصيلات" body="يظهر هنا كاش التحصيل. قيد الإنتظار لم يدخل الحساب بعد." />
            ) : (
                <ListTable
                    wideAt={768}
                    minWidth="980px"
                    columns={['المستأجر', 'العقار', 'الوحدة', 'التاريخ', 'المبلغ', 'الحالة', '']}
                    rows={approvals.data.map((row) => {
                        const actions = (
                            <>
                                {row.receipt_id ? (
                                    <Link href={`/receipts/${row.receipt_id}`} className={btnOutline}>سند {row.receipt_number}</Link>
                                ) : null}
                                {row.status === 'waiting' ? (
                                    <button type="button" className={btn} onClick={() => router.post(`/approvals/${row.id}/approve`, {}, { preserveScroll: true })}>
                                        اعتماد
                                    </button>
                                ) : (
                                    <button type="button" className={btnOutline} onClick={() => withdraw(row)}>
                                        تراجع عن الاعتماد
                                    </button>
                                )}
                            </>
                        );

                        const marked = row.withdrawn && (values.withdrawn === '1' || String(values.focus) === String(row.id));

                        return {
                            id: row.id,
                            anchor: `approval-${row.id}`,
                            rowClass: marked ? 'bg-[#fff1ee]' : '',
                            primary: row.tenant,
                            secondary: `${row.property} — ${row.unit}`,
                            details: [
                                { label: 'التاريخ', value: formatDate(row.paid_on) },
                                { label: 'المبلغ', value: <Money value={row.amount} /> },
                                { label: 'الحالة', value: <Status row={row} /> },
                                { label: 'سجّله', value: row.collector || '—' },
                            ],
                            actions: <div className="flex flex-wrap gap-2">{actions}</div>,
                            cells: [
                                <span className="font-semibold">{row.tenant}</span>,
                                row.property,
                                row.unit,
                                formatDate(row.paid_on),
                                <span className="font-semibold"><Money value={row.amount} /></span>,
                                <Status row={row} />,
                                <div className="inline-flex flex-wrap items-center justify-end gap-2">{actions}</div>,
                            ],
                        };
                    })}
                />
            )}
            <Pager page={approvals} />
            {confirm.dialog}
        </AppLayout>
    );
}
