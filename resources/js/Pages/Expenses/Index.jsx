import { Link, router, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import FileShare from '../../Components/FileShare';
import ListTable from '../../Components/ListTable';
import Money from '../../Components/Money';
import Pager from '../../Components/Pager';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnDanger, btnOutline, input } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

function MonthSelect({ label, value, months, onChange }) {
    return (
        <label className="block min-w-0">
            <span className="mb-1.5 block text-sm font-medium">{label}</span>
            <select className={input} value={value || ''} onChange={(event) => onChange(event.target.value)}>
                {months.map((item) => (
                    <option key={`${label}-${item.value}`} value={item.value}>
                        {item.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

export default function Index({ expenses, filters, properties, years = [], months = [] }) {
    const confirm = useConfirm();
    const canEdit = usePage().props.auth.user?.can_edit;
    const canDelete = usePage().props.auth.user?.can_delete;
    const [values, update] = useListFilters('/expenses', {
        property: filters.property || '',
        year: filters.year || '',
        from: filters.from || '',
        to: filters.to || '',
    });

    return (
        <AppLayout title="المصروفات">
            <p className="help mb-2 lg:-mt-4">مصروفات المالك مربوطة بالعقار. فواتير ماء وكهرباء الوحدة ليست من هنا. إذا كان تاريخ الصرف اليوم أو خلال 30 يومًا يظهر تنبيه في اللوحة.</p>
            <div className="mb-3 flex flex-col gap-3 xl:flex-row xl:items-end">
                <div className="grid min-w-0 flex-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div className="block min-w-0">
                        <span className="mb-1.5 block text-sm font-medium">العقار</span>
                        <PropertySelect
                            properties={properties}
                            value={values.property}
                            onChange={(id) => update({ property: id })}
                            emptyLabel="كل العقارات"
                            placeholder="كل العقارات"
                        />
                    </div>
                    <label className="block min-w-0">
                        <span className="mb-1.5 block text-sm font-medium">السنة</span>
                        <select className={input} value={values.year || ''} onChange={(event) => update({ year: event.target.value })}>
                            {years.map((item) => (
                                <option key={item} value={item}>
                                    {item}
                                </option>
                            ))}
                        </select>
                    </label>
                    <MonthSelect label="من شهر" value={values.from} months={months} onChange={(from) => update({ from })} />
                    <MonthSelect label="إلى شهر" value={values.to} months={months} onChange={(to) => update({ to })} />
                </div>
                {canEdit ? (
                <Link href="/expenses/create" className={`${btn} w-full shrink-0 xl:w-auto`}>
                    مصروف جديد
                </Link>
                ) : null}
            </div>
            <p className="help mb-3">الأشهر داخل السنة المختارة. القائمة تعرض مصروفات هذه الفترة فقط.</p>
            {expenses.data.length === 0 ? (
                <Empty title="لا مصروفات في هذه الفترة" body="وسّع الأشهر أو غيّر السنة. مثل كهرباء البناية، أو الصيانة، أو راتب الحارس." />
            ) : (
                <ListTable
                    minWidth="980px"
                    columns={['البيان', 'التصنيف', 'العقار', 'الوحدة', 'المستفيد', 'التاريخ', 'المبلغ', '']}
                    rows={expenses.data.map((expense) => {
                        const actions = (
                            <>
                                {canEdit ? (
                                    <Link href={`/expenses/${expense.id}/edit`} className={btn}>
                                        تعديل
                                    </Link>
                                ) : null}
                                <a href={`/expenses/${expense.id}/print`} target="_blank" rel="noreferrer" className={btnOutline}>
                                    طباعة
                                </a>
                                {expense.has_file ? (
                                    <FileShare href={`/expenses/${expense.id}/file`} className={btnOutline}>
                                        حفظ الملف
                                    </FileShare>
                                ) : null}
                                {canDelete ? (
                                <button
                                    type="button"
                                    className={btnDanger}
                                    onClick={() =>
                                        confirm.ask({
                                            title: 'حذف المصروف',
                                            message: 'هل تريد حذف المصروف؟',
                                            confirmLabel: 'حذف',
                                            onConfirm: () => router.delete(`/expenses/${expense.id}`),
                                        })
                                    }
                                >
                                    حذف
                                </button>
                                ) : null}
                            </>
                        );

                        return {
                            id: expense.id,
                            primary: expense.title,
                            secondary: expense.category_label,
                            details: [
                                { label: 'العقار', value: expense.property },
                                { label: 'الوحدة', value: expense.unit },
                                { label: 'المستفيد', value: expense.payee || '—' },
                                { label: 'التاريخ', value: formatDate(expense.spent_on) },
                                { label: 'المبلغ', value: <Money value={expense.amount} /> },
                            ],
                            actions,
                            cells: [
                                <span className="font-semibold">{expense.title}</span>,
                                expense.category_label,
                                expense.property,
                                expense.unit,
                                expense.payee || '—',
                                formatDate(expense.spent_on),
                                <span className="font-semibold"><Money value={expense.amount} /></span>,
                                <div className="inline-flex flex-nowrap items-center gap-2">{actions}</div>,
                            ],
                        };
                    })}
                />
            )}
            <Pager page={expenses} />
            {confirm.dialog}
        </AppLayout>
    );
}
