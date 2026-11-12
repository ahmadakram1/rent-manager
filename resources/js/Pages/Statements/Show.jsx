import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import EarlyDueMarker from '../../Components/EarlyDueMarker';
import Empty from '../../Components/Empty';
import Money from '../../Components/Money';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { btn, btnOutline, input } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

function deferCharge(confirm, charge) {
    confirm.ask({
        title: 'تأجيل الدفعة',
        message: 'التأجيل يبقى على نفس القسط ومطلوبًا. لا ينتقل لشهر آخر ولا يدخل في الربح. مع الشهر التالي يُطالب المستأجر بالدفعتين.',
        confirmLabel: 'تأجيل',
        defer: true,
        remaining: charge.remaining,
        onConfirm: (payload) => router.post(`/charges/${charge.id}/defer`, payload || { mode: 'full' }),
    });
}

function Charges({ charges, leaseId, returnTo, unitId, canEdit = false }) {
    const [open, setOpen] = useState(null);
    const confirm = useConfirm();

    return (
        <>
            <div className="mt-4 divide-y divide-sand-deep overflow-hidden rounded-2xl bg-paper xl:hidden">
                {charges.map((charge) => {
                    const expanded = open === charge.id;

                    return (
                        <div key={charge.id}>
                            <button
                                type="button"
                                className="flex w-full items-center gap-3 px-3 py-2.5 text-start"
                                aria-expanded={expanded}
                                aria-label={expanded ? `طي ${charge.period}` : `عرض المزيد: ${charge.period}`}
                                onClick={() => setOpen(expanded ? null : charge.id)}
                            >
                                <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-mist text-pine" aria-hidden="true">
                                    <svg viewBox="0 0 20 20" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2.2">
                                        {expanded ? (
                                            <path d="M4.5 7.5 10 13l5.5-5.5" strokeLinecap="round" strokeLinejoin="round" />
                                        ) : (
                                            <path d="M12.5 4.5 7 10l5.5 5.5" strokeLinecap="round" strokeLinejoin="round" />
                                        )}
                                    </svg>
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="flex flex-wrap items-center gap-1.5">
                                        <span className="font-extrabold">{charge.period}</span>
                                        <EarlyDueMarker charge={charge} />
                                    </span>
                                    <span className="block truncate text-xs text-muted">{charge.label}</span>
                                </span>
                            </button>
                            {expanded ? (
                                <div className="space-y-2 px-3 pb-3 text-sm">
                                    <p className="flex items-center justify-between gap-3">
                                        <span className="text-muted">الاستحقاق</span>
                                        <span className="font-bold">{formatDate(charge.due_date)}</span>
                                    </p>
                                    <p className="flex items-center justify-between gap-3">
                                        <span className="text-muted">المتبقي</span>
                                        <Money value={charge.remaining} className="font-bold" />
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {canEdit && charge.can_defer ? (
                                            <button type="button" className={btnOutline} onClick={() => deferCharge(confirm, charge)}>
                                                تأجيل
                                            </button>
                                        ) : null}
                                        {canEdit && Number(charge.remaining) > 0 ? (
                                            <Link href={`/collections/create?lease=${leaseId}&charge=${charge.id}&return=${encodeURIComponent(returnTo)}`} className={btn}>
                                                تحصيل
                                            </Link>
                                        ) : null}
                                        <a className={btnOutline} href={`/units/${unitId}/statement/charges/${charge.id}/print`} target="_blank" rel="noreferrer">طباعة</a>
                                    </div>
                                </div>
                            ) : null}
                        </div>
                    );
                })}
            </div>
            <div className="mt-4 hidden rounded-3xl bg-paper xl:block">
                <table className="w-full text-start text-sm md:text-base">
                    <thead className="text-muted">
                        <tr>
                            <th className="px-3 py-3 font-bold">الشهر</th>
                            <th className="px-3 py-3 font-bold">الاستحقاق</th>
                            <th className="px-3 py-3 font-bold">الحالة</th>
                            <th className="px-3 py-3 font-bold">المتبقي</th>
                            <th className="px-3 py-3 font-bold"></th>
                        </tr>
                    </thead>
                    <tbody>
                        {charges.map((charge) => (
                            <tr key={charge.id} className="border-t border-sand-deep">
                                <td className="px-3 py-3 font-extrabold">
                                    <span className="inline-flex flex-wrap items-center gap-2">
                                        {charge.period}
                                        <EarlyDueMarker charge={charge} />
                                    </span>
                                </td>
                                <td className="px-3 py-3">{formatDate(charge.due_date)}</td>
                                <td className="px-3 py-3">{charge.label}</td>
                                <td className="px-3 py-3">
                                    <Money value={charge.remaining} />
                                </td>
                                <td className="px-3 py-3">
                                    <div className="flex flex-wrap gap-2">
                                        {canEdit && charge.can_defer ? (
                                            <button type="button" className={btnOutline} onClick={() => deferCharge(confirm, charge)}>
                                                تأجيل
                                            </button>
                                        ) : null}
                                        {canEdit && Number(charge.remaining) > 0 ? (
                                            <Link href={`/collections/create?lease=${leaseId}&charge=${charge.id}&return=${encodeURIComponent(returnTo)}`} className={btn}>
                                                تحصيل
                                            </Link>
                                        ) : null}
                                        <a className={btnOutline} href={`/units/${unitId}/statement/charges/${charge.id}/print`} target="_blank" rel="noreferrer">طباعة</a>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {confirm.dialog}
        </>
    );
}

export default function Show({ unit, leases, summary, charges }) {
    const canEdit = usePage().props.auth.user?.can_edit;
    const returnTo = `/units/${unit.id}/statement${summary?.id ? `?lease=${summary.id}` : ''}`;

    return (
        <AppLayout title={`كشف ${unit.label}`}>
            {unit.place && unit.place !== unit.label ? (
                <p className="help mb-1 lg:-mt-4">{unit.place}</p>
            ) : null}
            <p className="help mb-3">فواتير الماء والكهرباء داخل الوحدة على المستأجر، ولا تظهر في مصروفات المالك.</p>
            {leases.length > 1 ? (
                <form className="mb-4 max-w-md">
                    <select
                        className={input}
                        value={summary?.id || ''}
                        onChange={(event) => router.get(`/units/${unit.id}/statement`, { lease: event.target.value })}
                    >
                        {leases.map((lease) => (
                            <option key={lease.id} value={lease.id}>
                                {lease.label}
                            </option>
                        ))}
                    </select>
                </form>
            ) : null}
            {!summary ? (
                <Empty title="لا عقد على هذه الوحدة" body="أنشئ عقدًا ليظهر المتأخر والمتبقي والموعد القادم." />
            ) : (
                <>
                    <p className="mb-2 text-base font-extrabold">{summary.tenant}</p>
                    <article className="mb-2 flex items-center justify-between gap-3 rounded-xl bg-paper px-3 py-2 md:rounded-3xl md:p-5">
                        <p className="text-sm text-muted">قيمة العقد</p>
                        <p className="font-extrabold text-lg md:text-3xl">
                            <Money value={summary.annual_rent} />
                        </p>
                    </article>
                    <div className="grid gap-2 md:grid-cols-3">
                        <article className="flex items-center justify-between gap-3 rounded-xl bg-paper px-3 py-2 md:block md:rounded-3xl md:p-5">
                            <p className="text-sm text-muted">المتأخر</p>
                            <p className="font-extrabold text-lg text-clay md:text-3xl">
                                <Money value={summary.overdue} />
                            </p>
                        </article>
                        <article className="flex items-center justify-between gap-3 rounded-xl bg-paper px-3 py-2 md:block md:rounded-3xl md:p-5">
                            <p className="text-sm text-muted">المتبقي</p>
                            <p className="font-extrabold text-lg md:text-3xl">
                                <Money value={summary.remaining} />
                            </p>
                        </article>
                        <article className="flex items-center justify-between gap-3 rounded-xl bg-paper px-3 py-2 md:block md:rounded-3xl md:p-5">
                            <p className="text-sm text-muted">الموعد القادم</p>
                            <p className="font-extrabold text-base md:text-2xl">{formatDate(summary.next_due)}</p>
                        </article>
                    </div>
                    <div className="mt-4 flex flex-wrap gap-2">
                        {canEdit && Number(summary.remaining) > 0 ? (
                            <Link href={`/collections/create?lease=${summary.id}&return=${encodeURIComponent(returnTo)}`} className={btn}>
                                تحصيل
                            </Link>
                        ) : null}
                        <a className={btnOutline} href={`/units/${unit.id}/statement/print?lease=${summary.id}`} target="_blank" rel="noreferrer">طباعة الكشف</a>
                    </div>
                    <p className="help mt-3">إذا دُفع جزء من المبلغ يبقى الباقي مطلوبًا ويُخصم من أقدم دفعة ثم التي تليها. ونفس الشيء داخل الدفعة الواحدة.</p>
                    <Charges charges={charges} leaseId={summary.id} returnTo={returnTo} unitId={unit.id} canEdit={canEdit} />
                </>
            )}
        </AppLayout>
    );
}
