import { Link, usePage } from '@inertiajs/react';
import Empty from '../Components/Empty';
import Money from '../Components/Money';
import AppLayout from '../Layouts/AppLayout';
import { formatDate } from '../lib/format';

const groups = [
    {
        key: 'approvals',
        title: 'اعتمادات',
        match: (alert) => alert.title === 'بانتظار الاعتماد',
    },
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

export default function Dashboard({ pending_checks, pending_check_rows = [], pending_check_count = 0, alerts, reversed_collections = { count: 0, href: '/approvals' } }) {
    const { auth } = usePage().props;
    const sections = groupAlerts(alerts);

    return (
        <AppLayout title="اللوحة">
            <p className="mb-5 text-sm text-muted lg:-mt-4 lg:text-lg">أهلًا، {auth.user?.name}</p>

            {reversed_collections?.count > 0 ? (
                <Link
                    href={reversed_collections.href}
                    className="approval-alert mb-5 flex items-center justify-between gap-3 rounded-2xl border border-[#b24a38]/45 bg-[#fff6f4] px-4 py-3"
                >
                    <span className="min-w-0 flex-1">
                        <span className="flex items-center gap-2 font-semibold text-[#8e1b12]">
                            <span className="approval-alert-dot" aria-hidden="true" />
                            تراجع عن الاعتماد
                        </span>
                        <span className="mt-1 block text-sm text-ink">
                            {reversed_collections.count === 1
                                ? 'تحصيل كاش طلع من الحساب. دفعة المستأجر رجعت غير مدفوعة، وهو باقي عند المحاسب.'
                                : 'تحصيلات كاش طلعت من الحساب. دفعات المستأجرين رجعت غير مدفوعة، وهي باقية عند المحاسب.'}
                        </span>
                    </span>
                    <span className="inline-flex min-w-8 items-center justify-center rounded-full bg-[#b24a38] px-2.5 py-0.5 text-sm font-bold text-paper">
                        {reversed_collections.count}
                    </span>
                </Link>
            ) : null}

            <section>
                <h2 className="mb-3 text-lg font-semibold">التنبيهات</h2>
                {sections.length === 0 ? (
                    <Empty title="لا تنبيهات اليوم" body="لا متأخرين، ولا استحقاق، ولا مواعيد مصروفات، ولا عقود تقترب من الانتهاء." />
                ) : (
                    <div className="grid gap-4 xl:grid-cols-2">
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

            <div className="mt-4 rounded-2xl border border-warn/30 bg-paper px-4 py-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p className="font-semibold">شيكات لم تُصرف بعد</p>
                        <p className="help">تُحسب في تقرير الربح يوم إيداع الشيك أو يوم سند القبض، وبقدر المبلغ المسدد.</p>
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
        </AppLayout>
    );
}
