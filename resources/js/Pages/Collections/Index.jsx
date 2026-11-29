import { Link, router, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Money from '../../Components/Money';
import Pager from '../../Components/Pager';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnLight, input } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

function ChargeTable({ items, empty, showDue = false, canEdit = false }) {
    if (items.length === 0) {
        return <Empty title={empty} />;
    }

    return (
        <ListTable
            minWidth="860px"
            columns={showDue ? ['المستأجر', 'الوحدة', 'الفترة', 'الاستحقاق', 'المبلغ', ''] : ['المستأجر', 'الوحدة', 'الفترة', 'المبلغ', '']}
            rows={items.map((item) => {
                const collect = canEdit ? (
                    <Link href={`/collections/create?lease=${item.lease_id}&charge=${item.id}`} className={btn}>
                        تحصيل
                    </Link>
                ) : null;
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

function checkActions(check, confirm, canEdit) {
    if (!canEdit) {
        return null;
    }
    if (check.status === 'pending' && check.ready) {
        return (
            <div className="inline-flex flex-wrap items-center gap-2">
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
            <div className="inline-flex flex-wrap items-center gap-2">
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
            <select className={input} value={value || ''} onChange={(event) => onChange(event.target.value)}>
                {options.map((item) => (
                    <option key={`${label}-${item.value}`} value={item.value}>
                        {item.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

export default function Index({ due_month, overdue, overdue_page = null, checks, filters = {}, properties = [], tenants = [], years = [], months = [], due_title = 'استحقاق هذا الشهر' }) {
    const confirm = useConfirm();
    const canEdit = usePage().props.auth.user?.can_edit;
    const [values, update] = useListFilters('/collections', {
        property: filters.property || '',
        tenant: filters.tenant || '',
        year: filters.year || '',
        from: filters.from || '',
        to: filters.to || '',
    });

    return (
        <AppLayout title="التحصيل">
            <div className="mb-3 flex flex-col gap-3 xl:flex-row xl:items-end">
                <div className="grid min-w-0 flex-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-5">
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
                    <SelectField label="من شهر" value={values.from} options={months} onChange={(from) => update({ from })} />
                    <SelectField label="إلى شهر" value={values.to} options={months} onChange={(to) => update({ to })} />
                </div>
                {canEdit ? (
                <Link href="/collections/create" className={`${btn} w-full shrink-0 xl:w-auto`}>
                    قبض جديد
                </Link>
                ) : null}
            </div>
            <p className="help mb-5">الافتراضي من يناير حتى هذا الشهر. المتأخر يبقى ظاهرًا حتى لو نُسي شهر سابق، سواء كان داخل الفترة أو قبلها.</p>
            <h2 className="mb-2 font-extrabold text-lg md:text-2xl">المتأخرون</h2>
            <ChargeTable items={overdue} empty="لا متأخرات" showDue canEdit={canEdit} />
            <Pager page={overdue_page} />
            <h2 className="mb-3 mt-5 font-extrabold md:mb-3 md:mt-8 text-lg md:text-2xl">{due_title}</h2>
            <ChargeTable items={due_month} empty="لا مبالغ مستحقة في هذه الفترة" showDue canEdit={canEdit} />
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
                        const actions = checkActions(check, confirm, canEdit);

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
            {confirm.dialog}
        </AppLayout>
    );
}
