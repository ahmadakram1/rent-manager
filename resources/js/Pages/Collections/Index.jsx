import { Link, router, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import FileShare from '../../Components/FileShare';
import ListTable from '../../Components/ListTable';
import Money from '../../Components/Money';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnLight, btnOutline, input } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

function ChargeTable({ items, empty, showDue = false }) {
    if (items.length === 0) {
        return <Empty title={empty} />;
    }

    return (
        <ListTable
            minWidth="860px"
            columns={showDue ? ['المستأجر', 'الوحدة', 'الفترة', 'الاستحقاق', 'المبلغ', ''] : ['المستأجر', 'الوحدة', 'الفترة', 'المبلغ', '']}
            rows={items.map((item) => {
                const collect = (
                    <Link href={`/collections/create?lease=${item.lease_id}&charge=${item.id}`} className={btn}>
                        تحصيل
                    </Link>
                );
                const details = [
                    { label: 'الوحدة', value: item.unit },
                    { label: 'الفترة', value: item.period },
                ];
                if (showDue) {
                    details.push({
                        label: 'الاستحقاق',
                        value: (
                            <span className="inline-flex flex-wrap items-center gap-2">
                                <span>{formatDate(item.due_date)}</span>
                                {item.due_today ? <span className="rounded-full bg-clay px-2.5 py-0.5 text-sm font-bold text-paper">اليوم</span> : null}
                            </span>
                        ),
                    });
                }
                if (item.deferred) {
                    details.push({ label: 'ملاحظة', value: 'مؤجّل ومطلوب' });
                }
                details.push({ label: 'المبلغ', value: <Money value={item.remaining} /> });

                const cells = [
                    <span className="font-semibold">{item.tenant}</span>,
                    item.unit,
                    <div>
                        <div>{item.period}</div>
                        {item.deferred ? <p className="text-xs text-muted">مؤجّل ومطلوب</p> : null}
                    </div>,
                ];
                if (showDue) {
                    cells.push(
                        <span className="inline-flex flex-wrap items-center gap-2">
                            <span>{formatDate(item.due_date)}</span>
                            {item.due_today ? <span className="rounded-full bg-clay px-2.5 py-0.5 text-sm font-bold text-paper">اليوم</span> : null}
                        </span>,
                    );
                }
                cells.push(<span className="font-semibold"><Money value={item.remaining} /></span>, collect);

                return {
                    id: item.id,
                    primary: item.tenant,
                    secondary: item.unit,
                    details,
                    actions: collect,
                    cells,
                    rowClass: item.due_today ? 'bg-sand' : 'bg-paper',
                };
            })}
        />
    );
}

function askDeposit(confirm, check, label) {
    confirm.ask({
        title: label === 'إعادة الإيداع' ? 'إعادة الإيداع' : 'إيداع الشيك',
        message: 'لا يُسجَّل الإيداع إلا بعد تأكيد دخول المبلغ إلى الحساب.',
        confirmLabel: label,
        checkboxLabel: 'أؤكد أن المبلغ دخل الحساب',
        onConfirm: () => router.post(`/checks/${check.id}/settle`, { mode: 'deposited' }),
    });
}

function checkActions(check, confirm) {
    if (check.status === 'pending' && check.ready) {
        return (
            <div className="inline-flex flex-nowrap items-center gap-2">
                <button type="button" className={btn} onClick={() => askDeposit(confirm, check, 'إيداع في الحساب')}>
                    إيداع في الحساب
                </button>
                <Link href={`/checks/${check.id}/cash`} className={btnLight}>
                    استلام نقد وإعادة الشيك
                </Link>
            </div>
        );
    }

    if (check.status === 'pending' && !check.ready) {
        return <p className="text-sm text-muted">بانتظار تاريخ الاستحقاق</p>;
    }

    if (check.status === 'partial') {
        return (
            <Link href={`/checks/${check.id}/cash`} className={btnLight}>
                استلام نقد وإعادة الشيك
            </Link>
        );
    }

    if (check.status === 'returned') {
        return (
            <div className="inline-flex flex-nowrap items-center gap-2">
                <button type="button" className={btn} onClick={() => askDeposit(confirm, check, 'إعادة الإيداع')}>
                    إعادة الإيداع
                </button>
                <Link href={`/checks/${check.id}/cash`} className={btnLight}>
                    استلمنا نقدًا وأعدنا الشيك
                </Link>
            </div>
        );
    }

    return null;
}

function SelectField({ label, value, options, onChange }) {
    return (
        <label className="block min-w-0">
            <span className="mb-1.5 block text-sm font-medium">{label}</span>
            <span className="relative block">
                <select className={`${input} appearance-none pe-9`} value={value || ''} onChange={(event) => onChange(event.target.value)}>
                    {options.map((item) => (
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

export default function Index({ due_month, overdue, checks, receipts, filters = {}, properties = [], tenants = [], years = [], months = [], due_title = 'استحقاق هذا الشهر' }) {
    const canReceipts = usePage().props.auth?.user?.permissions?.includes('receipts');
    const confirm = useConfirm();
    const [values, update] = useListFilters('/collections', {
        property: filters.property || '',
        tenant: filters.tenant || '',
        year: filters.year || '',
        month: filters.month || '',
    });

    return (
        <AppLayout title="التحصيل">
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
                            searchPlaceholder="ابحث عن عقار"
                        />
                    </div>
                    <div className="block min-w-0">
                        <span className="mb-1.5 block text-sm font-medium">المستأجر</span>
                        <PropertySelect
                            properties={tenants}
                            value={values.tenant}
                            onChange={(id) => update({ tenant: id })}
                            emptyLabel="كل المستأجرين"
                            placeholder="كل المستأجرين"
                            searchPlaceholder="ابحث عن مستأجر"
                        />
                    </div>
                    <SelectField
                        label="السنة"
                        value={values.year}
                        options={years.map((item) => ({ value: item, label: item }))}
                        onChange={(year) => update({ year })}
                    />
                    <SelectField label="الشهر" value={values.month} options={months} onChange={(month) => update({ month })} />
                </div>
                <Link href="/collections/create" className={btn}>
                    قبض جديد
                </Link>
            </div>
            <p className="help mb-5">الشهر يحدد قائمة الاستحقاق. المتأخرون هم الأقساط التي فات موعدها في باقي السنة.</p>
            <h2 className="mb-3 font-extrabold text-lg md:text-2xl">{due_title}</h2>
            <ChargeTable items={due_month} empty="لا مبالغ مستحقة في هذه الفترة" showDue />
            <h2 className="mb-2 mt-5 font-extrabold md:mb-3 md:mt-8 text-lg md:text-2xl">المتأخرون</h2>
            <ChargeTable items={overdue} empty="لا متأخرات" />
            <h2 id="checks" className="mb-2 mt-5 font-extrabold md:mb-3 md:mt-8 text-lg md:text-2xl">
                الشيكات
            </h2>
            {checks.length === 0 ? (
                <Empty title="لا شيكات" />
            ) : (
                <ListTable
                    minWidth="980px"
                    columns={['رقم الشيك', 'المستأجر', 'الوحدة', 'البنك', 'الاستحقاق', 'المبلغ', 'الحالة', '']}
                    rows={checks.map((check) => {
                        const actions = checkActions(check, confirm);

                        return {
                            id: check.id,
                            primary: `شيك ${check.number}`,
                            secondary: check.tenant,
                            details: [
                                { label: 'الوحدة', value: check.unit },
                                { label: 'البنك', value: check.bank || '—' },
                                { label: 'الاستحقاق', value: formatDate(check.due_on) },
                                { label: 'المبلغ', value: check.status === 'partial' ? <span>المتبقي <Money value={check.remaining} /> من <Money value={check.amount} /></span> : <Money value={check.amount} /> },
                                { label: 'الحالة', value: check.status === 'partial' ? <span>مسدد جزئي — سُدد <Money value={check.paid} /></span> : check.status_label },
                            ],
                            actions,
                            cells: [
                                <span className="font-semibold">{check.number}</span>,
                                check.tenant,
                                check.unit,
                                check.bank || '—',
                                formatDate(check.due_on),
                                <span className="font-semibold">
                                    <Money value={check.amount} />
                                    {check.status === 'partial' ? <span className="mt-1 block text-xs font-medium text-muted">سُدد <Money value={check.paid} /> — المتبقي <Money value={check.remaining} /></span> : null}
                                </span>,
                                <span className="font-semibold">{check.status === 'partial' ? 'مسدد جزئي' : check.status_label}</span>,
                                actions,
                            ],
                        };
                    })}
                />
            )}
            <div className="mb-2 mt-5 flex flex-wrap items-center justify-between gap-2 md:mb-3 md:mt-8">
                <h2 className="font-extrabold text-lg md:text-2xl">آخر السندات</h2>
                {canReceipts ? (
                    <Link href="/receipts" className="text-sm font-semibold text-pine underline">كل السندات</Link>
                ) : null}
            </div>
            {receipts.length === 0 ? (
                <Empty title="لا سندات بعد" />
            ) : (
                <ListTable
                    minWidth="760px"
                    columns={['السند', 'الدافع', 'الطريقة', 'التاريخ', 'المبلغ', '']}
                    rows={receipts.map((receipt) => {
                        const actions = (
                            <>
                                <Link href={`/receipts/${receipt.id}`} className={btnOutline}>
                                    التفاصيل
                                </Link>
                                <a href={`/receipts/${receipt.id}/print`} target="_blank" rel="noopener" className={btnOutline}>
                                    طباعة
                                </a>
                                <FileShare href={`/receipts/${receipt.id}/download`} name={`سند-قبض-${receipt.number}.pdf`} className={btnOutline}>
                                    حفظ السند
                                </FileShare>
                            </>
                        );

                        return {
                            id: receipt.id,
                            primary: `سند ${receipt.number}`,
                            secondary: receipt.payer_name,
                            details: [
                                { label: 'الطريقة', value: receipt.method_label },
                                { label: 'التاريخ', value: formatDate(receipt.issued_on) },
                                { label: 'المبلغ', value: <Money value={receipt.amount} /> },
                            ],
                            actions,
                            cells: [
                                <Link href={`/receipts/${receipt.id}`} className="font-semibold underline">
                                    {receipt.number}
                                </Link>,
                                receipt.payer_name,
                                receipt.method_label,
                                formatDate(receipt.issued_on),
                                <span className="font-semibold"><Money value={receipt.amount} /></span>,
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
