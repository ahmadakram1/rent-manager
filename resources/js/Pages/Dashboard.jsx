import { Link, router, usePage } from '@inertiajs/react';
import Money from '../Components/Money';
import Empty from '../Components/Empty';
import AppLayout from '../Layouts/AppLayout';
import PropertySelect from '../Components/PropertySelect';
import { formatDate } from '../lib/format';
import { input } from '../lib/ui';

const groups = [
    {
        key: 'rent',
        title: 'تحصيل',
        match: (alert) => alert.title === 'متأخر' || alert.title === 'يوم الاستحقاق',
    },
    {
        key: 'checks',
        title: 'شيكات',
        match: (alert) => alert.title.startsWith('شيك'),
    },
    {
        key: 'expenses',
        title: 'مصروفات',
        match: (alert) => alert.title === 'مصروف اليوم' || alert.title === 'موعد مصروف',
    },
    {
        key: 'contracts',
        title: 'عقود',
        match: (alert) => alert.title.includes('عقد') || alert.title === 'دفعة خارجة',
    },
];

function groupAlerts(alerts) {
    const used = new Set();
    const sections = groups.map((group) => {
        const items = alerts.filter((alert, index) => {
            if (used.has(index) || !group.match(alert)) {
                return false;
            }
            used.add(index);
            return true;
        });

        return { ...group, items };
    }).filter((group) => group.items.length > 0);

    const rest = alerts.filter((_, index) => !used.has(index));
    if (rest.length > 0) {
        sections.push({ key: 'other', title: 'أخرى', items: rest });
    }

    return sections;
}

function Line({ label, hint, value, deduct = false }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-sand-deep px-4 py-3">
            <div className="min-w-0">
                <p className="font-semibold">{label}</p>
                <p className="help">{hint}</p>
            </div>
            <p className={`text-lg font-semibold ${deduct ? 'text-clay' : ''}`} dir="ltr">
                {deduct ? '− ' : ''}
                <Money value={value} />
            </p>
        </div>
    );
}

export default function Dashboard({ month_income, year_income, month_expenses = '0.00', year_expenses = '0.00', month_services = '0.00', year_services = '0.00', month_net = '0.00', year_net = '0.00', pending_checks, pending_check_rows = [], pending_check_count = 0, alerts, properties = [], units = [], property, unit, years = [], months = [], year, from, to, period_title = 'صافي الربح الشهري', period_label = '', year_label = '' }) {
    const { auth } = usePage().props;
    const selectedProperty = properties.find((item) => String(item.id) === String(property));
    const selectedUnit = units.find((item) => String(item.id) === String(unit));
    const scope = selectedUnit ? `${selectedProperty?.name} — ${selectedUnit.label}` : selectedProperty ? selectedProperty.name : 'كل العقارات';
    const periods = [
        {
            title: period_title,
            label: period_label,
            income: month_income,
            expenses: month_expenses,
            services: month_services,
            net: month_net,
        },
        {
            title: 'صافي الربح السنوي',
            label: year_label,
            income: year_income,
            expenses: year_expenses,
            services: year_services,
            net: year_net,
        },
    ];
    const sections = groupAlerts(alerts);
    const filters = { property: property || '', unit: unit || '', year, from, to };

    const visit = (next) => {
        const picked = { ...filters, ...next };
        const params = {};
        if (picked.property) params.property = picked.property;
        if (picked.property && picked.unit) params.unit = picked.unit;
        if (picked.year) params.year = picked.year;
        if (picked.from) params.from = picked.from;
        if (picked.to) params.to = picked.to;
        router.get('/', params, { preserveScroll: true, replace: true });
    };

    return (
        <AppLayout title="اللوحة">
            <p className="mb-3 text-sm text-muted lg:-mt-4 lg:text-lg">أهلًا، {auth.user?.name}</p>
            <div className="mb-4 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div className="block min-w-0">
                    <span className="mb-1.5 block text-sm font-medium">العقار</span>
                    <PropertySelect
                        properties={properties}
                        value={property || ''}
                        onChange={(id) => visit({ property: id })}
                        emptyLabel="كل العقارات"
                        placeholder="كل العقارات"
                    />
                </div>
                <div className="block min-w-0">
                    <span className="mb-1.5 block text-sm font-medium">الوحدة</span>
                    <PropertySelect
                        properties={units}
                        value={unit || ''}
                        disabled={!property}
                        onChange={(id) => visit({ property, unit: id })}
                        optionLabel={(item) => item.label}
                        searchPlaceholder="ابحث عن وحدة"
                        emptyLabel={property ? 'كل الوحدات' : 'اختر العقار أولاً'}
                        placeholder={property ? 'كل الوحدات' : 'اختر العقار أولاً'}
                    />
                </div>
                <label className="block min-w-0">
                    <span className="mb-1.5 block text-sm font-medium">السنة</span>
                    <span className="relative block">
                        <select className={`${input} appearance-none pe-9`} value={year || ''} onChange={(event) => visit({ year: event.target.value })}>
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
                <label className="block min-w-0">
                    <span className="mb-1.5 block text-sm font-medium">من شهر</span>
                    <span className="relative block">
                        <select className={`${input} appearance-none pe-9`} value={from || ''} onChange={(event) => visit({ from: event.target.value })}>
                            {months.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </select>
                        <svg viewBox="0 0 20 20" className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                            <path d="M5 7.5 10 12.5 15 7.5" strokeLinecap="round" strokeLinejoin="round" />
                        </svg>
                    </span>
                </label>
                <label className="block min-w-0 sm:col-span-2 lg:col-span-1">
                    <span className="mb-1.5 block text-sm font-medium">إلى شهر</span>
                    <span className="relative block">
                        <select className={`${input} appearance-none pe-9`} value={to || ''} onChange={(event) => visit({ to: event.target.value })}>
                            {months.map((item) => (
                                <option key={`to-${item.value}`} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </select>
                        <svg viewBox="0 0 20 20" className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                            <path d="M5 7.5 10 12.5 15 7.5" strokeLinecap="round" strokeLinejoin="round" />
                        </svg>
                    </span>
                </label>
            </div>
            <p className="help mb-3">الأشهر داخل السنة المختارة. بطاقة الشهر تعرض هذه الفترة، وبطاقة السنة تعرض السنة كاملة.</p>

            <p className="mb-3 text-sm text-muted">{scope}</p>
            <div className="grid gap-4 lg:grid-cols-2">
                {periods.map((period) => (
                    <article key={period.title} className="min-w-0 overflow-hidden rounded-2xl border border-sand-deep/80 bg-paper">
                        <header className="bg-pine px-4 py-4 text-paper">
                            <p className="text-lg font-semibold">{period.title}</p>
                            {period.label ? <p className="mt-0.5 text-sm text-paper/80">{period.label}</p> : null}
                            <p className="mt-1 max-w-full text-2xl font-semibold sm:text-3xl" dir="ltr">
                                <Money value={period.net} />
                            </p>
                            <p className="mt-1 text-xs text-paper/70">الدخل − المصروفات − عقود الخدمات</p>
                        </header>
                        <Line label="الدخل" hint="النقد بتاريخ القبض، والشيك بعد صرفه" value={period.income} />
                        <Line label="المصروفات" hint="ما صُرف على العقار" value={period.expenses} deduct />
                        <Line label="عقود الخدمات" hint="المدفوع منها فقط" value={period.services} deduct />
                    </article>
                ))}
            </div>

            <div className="mt-4 rounded-2xl border border-warn/30 bg-paper px-4 py-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p className="font-semibold">شيكات لم تُصرف بعد</p>
                        <p className="help">خارج صافي الربح أعلاه. ليست ربح هذا الشهر ولا ربح الشهر القادم. تُحسب في يوم إيداع الشيك أو يوم سند القبض، وبقدر المبلغ المسدد.</p>
                    </div>
                    <p className="whitespace-nowrap text-lg font-semibold text-warn" dir="ltr">
                        <Money value={pending_checks} />
                    </p>
                </div>
                {pending_check_rows.length > 0 ? (
                    <ul className="mt-3 space-y-2 border-t border-sand-deep/80 pt-3">
                        {pending_check_rows.map((check) => (
                            <li key={check.id} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                <span>
                                    {check.tenant} — شيك {check.number} — استحقاق {formatDate(check.due_on)}
                                    {check.partial ? <> — مسدد جزئي، سُدد <Money value={check.paid} /></> : null}
                                    {check.ready ? '' : ' — لم يحن صرفه'}
                                </span>
                                <Money value={check.amount} />
                            </li>
                        ))}
                        {pending_check_count > pending_check_rows.length ? (
                            <li className="text-sm text-muted">ويوجد غيرها في صفحة التحصيل.</li>
                        ) : null}
                    </ul>
                ) : null}
            </div>

            <section className="mt-8">
                <h2 className="mb-3 text-lg font-semibold">التنبيهات</h2>
                {sections.length === 0 ? (
                    <Empty title="لا تنبيهات اليوم" body="لا متأخرين، ولا استحقاق، ولا مواعيد مصروفات، ولا عقود تقترب من الانتهاء." />
                ) : (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {sections.map((section) => (
                            <div key={section.key} className="rounded-2xl border border-sand-deep/80 bg-paper p-3">
                                <div className="mb-2 flex items-center justify-between px-1">
                                    <h3 className="font-semibold">{section.title}</h3>
                                    <span className="rounded-full bg-mist px-2.5 py-0.5 text-sm font-semibold text-pine">{section.items.length}</span>
                                </div>
                                <div className="space-y-2">
                                    {section.items.map((alert, index) => (
                                        <Link
                                            key={`${section.key}-${index}`}
                                            href={alert.href}
                                            className="block rounded-xl bg-sand/60 px-3 py-2.5 hover:bg-mist"
                                        >
                                            <p className="text-xs font-semibold text-leaf">{alert.title}</p>
                                            <p className="mt-0.5 text-sm">{alert.body}</p>
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </section>
        </AppLayout>
    );
}
