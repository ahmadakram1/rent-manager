import { Link, router } from '@inertiajs/react';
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
            <span className="relative block">
                <select className={`${input} appearance-none pe-9`} value={value || ''} onChange={(event) => onChange(event.target.value)}>
                    {months.map((item) => (
                        <option key={`${label}-${item.value}`} value={item.value}>
                            {item.label}
                        </option>
                    ))}
                </select>
                <svg viewBox="0 0 20 20" className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                    <path d="M5 7.5 10 12.5 15 7.5" strokeLinecap="round" strokeLinejoin="round" />
                </svg>
            </span>
        </label>
    );
}

export default function Index({ expenses, filters, properties, years = [], months = [] }) {
    const confirm = useConfirm();
    const [values, update] = useListFilters('/expenses', {
        property: filters.property || '',
        year: filters.year || '',
        from: filters.from || '',
        to: filters.to || '',
    });

    return (
        <AppLayout title="المصروفات">
            <p className="help mb-2 lg:-mt-4">مصروفات المالك مربوطة بالعقار. فواتير ماء وكهرباء الوحدة ليست من هنا. إذا كان تاريخ الصرف اليوم أو خلال 30 يومًا يظهر تنبيه في اللوحة.</p>
            <div className="mb-3 flex flex-col gap-3 lg:flex-row lg:items-end">
                <div className="grid min-w-0 flex-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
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
                        <span className="relative block">
                            <select className={`${input} appearance-none pe-9`} value={values.year || ''} onChange={(event) => update({ year: event.target.value })}>
                                {years.map((item) => (
                                    <option key={item} value={item}>
                                        {item}
                                    </option>
                                ))}
                            </select>
                            <svg viewBox="0 0 20 20" className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                <path d="M5 7.5 10 12.5 15 7.5" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                        </span>
                    </label>
                    <MonthSelect label="من شهر" value={values.from} months={months} onChange={(from) => update({ from })} />
                    <MonthSelect label="إلى شهر" value={values.to} months={months} onChange={(to) => update({ to })} />
                </div>
                <Link href="/expenses/create" className={btn}>
                    مصروف جديد
                </Link>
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
                                <Link href={`/expenses/${expense.id}/edit`} className={btn}>
                                    تعديل
                                </Link>
                                <a href={`/expenses/${expense.id}/print`} target="_blank" rel="noreferrer" className={btnOutline}>
                                    طباعة
                                </a>
                                {expense.has_file ? (
                                    <FileShare href={`/expenses/${expense.id}/file`} className={btnOutline}>
                                        حفظ الملف
                                    </FileShare>
                                ) : null}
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
