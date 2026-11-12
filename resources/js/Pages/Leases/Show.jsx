import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import EarlyDueMarker from '../../Components/EarlyDueMarker';
import FileShare from '../../Components/FileShare';
import Money from '../../Components/Money';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { btn, btnDanger, btnLight, btnOutline } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Show({ lease, charges, deposits = [], contract_checks = [] }) {
    const canEdit = usePage().props.auth.user?.can_edit;
    const confirm = useConfirm();
    const [closing, setClosing] = useState(false);
    const [clearanceName, setClearanceName] = useState('');

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get('close') === '1' && lease.can_end && Number(lease.overdue) <= 0) {
            setClosing(true);
        }
    }, [lease.can_end, lease.overdue]);

    useEffect(() => {
        if (!closing) {
            return undefined;
        }

        const onKey = (event) => {
            if (event.key === 'Escape') {
                setClosing(false);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [closing]);

    return (
        <AppLayout title={`عقد ${lease.tenant}`}>
            <article className="mb-2 flex items-center justify-between gap-3 rounded-xl bg-paper px-3 py-2 md:rounded-3xl md:p-5">
                <p className="text-sm text-muted">قيمة العقد</p>
                <p className="font-extrabold text-lg md:text-2xl">
                    <Money value={lease.annual_rent} />
                </p>
            </article>
            <div className="mb-3 grid gap-2 md:grid-cols-3">
                <article className="flex items-center justify-between gap-3 rounded-xl bg-paper px-3 py-2 md:block md:rounded-3xl md:p-5">
                    <p className="text-sm text-muted">المتأخر</p>
                    <p className="font-extrabold text-lg text-clay md:text-2xl">
                        <Money value={lease.overdue} />
                    </p>
                </article>
                <article className="flex items-center justify-between gap-3 rounded-xl bg-paper px-3 py-2 md:block md:rounded-3xl md:p-5">
                    <p className="text-sm text-muted">المتبقي</p>
                    <p className="font-extrabold text-lg md:text-2xl">
                        <Money value={lease.remaining} />
                    </p>
                </article>
                <article className="flex items-center justify-between gap-3 rounded-xl bg-paper px-3 py-2 md:block md:rounded-3xl md:p-5">
                    <p className="text-sm text-muted">الموعد القادم</p>
                    <p className="font-extrabold text-base md:text-2xl">{formatDate(lease.next_due)}</p>
                </article>
            </div>
            <p className="mb-1 text-sm">
                {lease.place || `${lease.property} — ${lease.unit}`}
            </p>
            <p className="help">
                {lease.status_label} — {formatDate(lease.start_date)} إلى {formatDate(lease.end_date)} — الاستحقاق يوم {lease.due_day} —{' '}
                <Money value={lease.monthly_rent} />
            </p>
            {lease.contract_number ? <p className="mt-3 font-bold">رقم العقد {lease.contract_number}</p> : null}
            {lease.notes ? <p className="mt-3">{lease.notes}</p> : null}
            <div className="mt-4 flex flex-wrap gap-3">
                {lease.has_contract ? (
                    <FileShare href={`/leases/${lease.id}/contract`} name={`عقد-${lease.contract_number || lease.id}.pdf`} className={btnLight}>
                        ملف العقد
                    </FileShare>
                ) : null}
                {canEdit ? (
                    <Link href={`/leases/${lease.id}/edit`} className={btnLight}>
                        تعديل
                    </Link>
                ) : null}
                <Link href={`/units/${lease.unit_id}/statement`} className={btnLight}>
                    كشف الحساب
                </Link>
                {canEdit && Number(lease.remaining) > 0 ? (
                    <Link href={`/collections/create?lease=${lease.id}&return=${encodeURIComponent(`/leases/${lease.id}`)}`} className={btn}>
                        تحصيل
                    </Link>
                ) : null}
                {canEdit && lease.can_end && !lease.active ? (
                    Number(lease.remaining) > 0 ? (
                        <Link
                            href={`/collections/create?lease=${lease.id}&finish=1&return=${encodeURIComponent(`/leases/${lease.id}`)}`}
                            className={btn}
                        >
                            إنهاء
                        </Link>
                    ) : (
                        <button type="button" className={btn} onClick={() => { setClearanceName(''); setClosing(true); }}>
                            إنهاء
                        </button>
                    )
                ) : null}
                {canEdit && !lease.active ? (
                    <Link href={`/leases/${lease.id}/renew`} className={btnOutline}>
                        تجديد
                    </Link>
                ) : null}
                {canEdit && lease.can_end && lease.active ? (
                    Number(lease.overdue) > 0 ? (
                        <Link
                            href={`/collections/create?lease=${lease.id}&closing=1&return=${encodeURIComponent(`/leases/${lease.id}`)}`}
                            className={btnLight}
                        >
                            إغلاق العقد
                        </Link>
                    ) : (
                        <button type="button" className={btnLight} onClick={() => { setClearanceName(''); setClosing(true); }}>
                            إغلاق العقد
                        </button>
                    )
                ) : !canEdit || lease.can_end ? null : (
                    <button
                        type="button"
                        className={btnOutline}
                        onClick={() =>
                            confirm.ask({
                                title: 'التراجع عن الإغلاق',
                                message: 'يعود العقد ساريًا، وتُحذف براءة الذمة التي أُرفقت مع الإغلاق.',
                                confirmLabel: 'تراجع عن الإغلاق',
                                onConfirm: () => router.post(`/leases/${lease.id}/reopen`),
                            })
                        }
                    >
                        تراجع عن الإغلاق
                    </button>
                )}
                {lease.has_clearance ? (
                    <FileShare href={`/leases/${lease.id}/clearance`} name="براءة-ذمة" className={btnOutline}>براءة الذمة</FileShare>
                ) : null}
            </div>
            <section className="mt-5 rounded-2xl border border-sand-deep/80 bg-paper p-4">
                <h2 className="font-extrabold">التأمين</h2>
                <p className="help mt-1">يبقى محجوزًا حتى يغادر المستأجر، حتى لو تجدّد العقد. لا يُخصم من الدفعات ولا يدخل في الربح، وإرجاعه لا يُسجَّل مصروفًا.</p>
                {deposits.length > 0 ? (
                    <div className="mt-3 space-y-3">
                        {deposits.map((deposit) => (
                            <div key={deposit.id} className="space-y-2 rounded-xl bg-sand/50 px-3 py-3">
                                <p>
                                    <Money value={deposit.held} className="font-extrabold" /> محجوز من أصل <Money value={deposit.amount} /> — {deposit.status_label} — {deposit.method_label} — {formatDate(deposit.paid_on)}
                                </p>
                                {Number(deposit.returned_amount) > 0 ? (
                                    <p className="help">أُرجع <Money value={deposit.returned_amount} />{deposit.returned_on ? ` في ${formatDate(deposit.returned_on)}.` : '.'}</p>
                                ) : null}
                                {deposit.receipt_id ? (
                                    <Link href={`/receipts/${deposit.receipt_id}`} className="text-sm font-semibold text-pine underline">
                                        سند القبض {deposit.receipt_number}
                                    </Link>
                                ) : null}
                                {deposit.refunds?.map((refund) => (
                                    <Link key={refund.id} href={`/receipts/${refund.id}`} className="block text-sm font-semibold text-pine underline">
                                        سند إرجاع التأمين {refund.number}
                                    </Link>
                                ))}
                                {Number(deposit.returned_amount) > 0 && (deposit.refunds?.length || 0) === 0 ? (
                                    <p className="help">هذا الإرجاع سُجّل قبل إصدار سند الإرجاع، لذلك ما معه سند. أي إرجاع جديد يصدر له سند.</p>
                                ) : null}
                                {deposit.checks?.length > 0 ? (
                                    <ul className="space-y-2">
                                        {deposit.checks.map((check) => (
                                            <li key={check.id} className="flex flex-wrap items-center gap-2 text-sm">
                                                <span>شيك {check.number} — {check.bank} — <Money value={check.amount} /> — {formatDate(check.due_on)} — {check.status_label}</span>
                                                {canEdit && check.pending && check.ready ? (
                                                    <>
                                                        <button
                                                            type="button"
                                                            className={btnOutline}
                                                            onClick={() =>
                                                                confirm.ask({
                                                                    title: 'صرف شيك التأمين',
                                                                    message: 'يُسجَّل أن الشيك صُرف. المبلغ يبقى تأمينًا محجوزًا ولا يدخل في الربح ولا يُخصم من الدفعات.',
                                                                    confirmLabel: 'صرف',
                                                                    onConfirm: () => router.post(`/deposit-checks/${check.id}/settle`, { status: 'deposited' }),
                                                                })
                                                            }
                                                        >
                                                            صُرف
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className={btnOutline}
                                                            onClick={() =>
                                                                confirm.ask({
                                                                    title: 'استبدال شيك التأمين',
                                                                    message: 'يُستبدل الشيك بنقد ويبقى المبلغ تأمينًا محجوزًا. لا يدخل في الربح ولا يُخصم من الدفعات.',
                                                                    confirmLabel: 'استبدال',
                                                                    onConfirm: () => router.post(`/deposit-checks/${check.id}/settle`, { status: 'cashed_instead' }),
                                                                })
                                                            }
                                                        >
                                                            استُبدل بنقد
                                                        </button>
                                                    </>
                                                ) : null}
                                            </li>
                                        ))}
                                    </ul>
                                ) : null}
                                {canEdit && deposit.open ? (
                                    <Link href={`/deposits/${deposit.id}/return`} className={btnLight}>
                                        إرجاع التأمين
                                    </Link>
                                ) : null}
                            </div>
                        ))}
                    </div>
                ) : (
                    <p className="mt-3 text-sm">لا يوجد تأمين على هذه الوحدة لهذا المستأجر.</p>
                )}
                {canEdit && lease.can_take_deposit ? (
                    <Link href={`/leases/${lease.id}/deposit`} className={`${btn} mt-3`}>
                        قبض تأمين
                    </Link>
                ) : null}
            </section>
            {contract_checks.length > 0 ? (
                <section className="mt-6">
                    <h2 className="mb-2 font-extrabold text-lg md:text-2xl">شيكات العقد</h2>
                    <p className="help mb-3">هذه الشيكات تغطي الأقساط ولا تدخل في الربح قبل إيداعها أو استلام نقد بدلها. إذا سُدد جزء من الشيك تصبح الحالة مسدد جزئي، ويدخل المبلغ المسدد في الربح، ويبقى الباقي حتى يُسدد.</p>
                    <div className="space-y-2">
                        {contract_checks.map((check) => (
                            <article key={check.id} className="flex flex-col gap-2 rounded-2xl bg-paper px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p className="font-extrabold">شيك {check.number}</p>
                                    <p className="help">
                                        {check.bank} — {formatDate(check.due_on)} — {check.status_label}
                                        {check.status === 'partial' ? <> — سُدد <Money value={check.paid} /> — المتبقي <Money value={check.remaining} /></> : null}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Money value={check.amount} className="font-extrabold" />
                                    {canEdit && check.status === 'pending' && check.ready ? (
                                        <>
                                            <button
                                                type="button"
                                                className={btn}
                                                onClick={() =>
                                                    confirm.ask({
                                                        title: 'إيداع الشيك',
                                                        message: 'لا يُسجَّل الإيداع إلا بعد تأكيد دخول المبلغ إلى الحساب.',
                                                        confirmLabel: 'إيداع في الحساب',
                                                        checkboxLabel: 'أؤكد أن المبلغ دخل الحساب',
                                                        onConfirm: () => router.post(`/checks/${check.id}/settle`, { mode: 'deposited' }),
                                                    })
                                                }
                                            >
                                                إيداع في الحساب
                                            </button>
                                            <Link href={`/checks/${check.id}/cash`} className={btnLight}>استلام نقد وإعادة الشيك</Link>
                                        </>
                                    ) : null}
                                    {canEdit && check.status === 'partial' ? (
                                        <Link href={`/checks/${check.id}/cash`} className={btnLight}>استلام نقد وإعادة الشيك</Link>
                                    ) : null}
                                    {check.status === 'pending' && !check.ready ? <p className="text-sm text-muted">بانتظار تاريخ الاستحقاق</p> : null}
                                    {canEdit && check.status === 'returned' ? (
                                        <>
                                            <button
                                                type="button"
                                                className={btn}
                                                onClick={() =>
                                                    confirm.ask({
                                                        title: 'إعادة الإيداع',
                                                        message: 'لا يُسجَّل الإيداع إلا بعد تأكيد دخول المبلغ إلى الحساب.',
                                                        confirmLabel: 'إعادة الإيداع',
                                                        checkboxLabel: 'أؤكد أن المبلغ دخل الحساب',
                                                        onConfirm: () => router.post(`/checks/${check.id}/settle`, { mode: 'deposited' }),
                                                    })
                                                }
                                            >
                                                إعادة الإيداع
                                            </button>
                                            <Link href={`/checks/${check.id}/cash`} className={btnLight}>استلمنا نقدًا وأعدنا الشيك</Link>
                                        </>
                                    ) : null}
                                    {canEdit && check.status === 'deposited' ? (
                                        <button
                                            type="button"
                                            className={btnDanger}
                                            onClick={() =>
                                                confirm.ask({
                                                    title: 'رجوع الشيك',
                                                    message: 'هل تريد تسجيل رجوع الشيك من البنك؟ يعود مبلغه على الأقساط حتى يُسدد.',
                                                    confirmLabel: 'رجوع الشيك',
                                                    tone: 'danger',
                                                    onConfirm: () => router.post(`/checks/${check.id}/settle`, { mode: 'returned' }),
                                                })
                                            }
                                        >
                                            رجع الشيك من البنك
                                        </button>
                                    ) : null}
                                </div>
                            </article>
                        ))}
                    </div>
                </section>
            ) : null}
            <h2 className="mb-2 mt-5 font-extrabold md:mb-3 md:mt-8 text-lg md:text-2xl">الأقساط</h2>
            <div className="grid gap-2 xl:grid-cols-2">
                {charges.map((charge) => (
                    <article key={charge.id} className="flex flex-col gap-2 rounded-2xl bg-paper px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p className="flex flex-wrap items-center gap-2 font-extrabold">
                                {charge.period}
                                <EarlyDueMarker charge={charge} />
                            </p>
                            <p className="help">
                                {formatDate(charge.due_date)} — {charge.label}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Money value={charge.remaining} className="font-extrabold" />
                            {canEdit && charge.can_defer ? (
                                <button
                                    type="button"
                                    className={btnOutline}
                                    onClick={() =>
                                        confirm.ask({
                                            title: 'تأجيل الدفعة',
                                            message: 'التأجيل يبقى على نفس القسط ومطلوبًا. لا ينتقل لشهر آخر ولا يدخل في الربح. مع الشهر التالي يُطالب المستأجر بالدفعتين.',
                                            confirmLabel: 'تأجيل',
                                            defer: true,
                                            remaining: charge.remaining,
                                            onConfirm: (payload) => router.post(`/charges/${charge.id}/defer`, payload || { mode: 'full' }),
                                        })
                                    }
                                >
                                    تأجيل
                                </button>
                            ) : null}
                            {canEdit && Number(charge.remaining) > 0 ? (
                                <Link href={`/collections/create?lease=${lease.id}&charge=${charge.id}&return=${encodeURIComponent(`/leases/${lease.id}`)}`} className={btn}>
                                    تحصيل
                                </Link>
                            ) : null}
                        </div>
                    </article>
                ))}
            </div>
            {lease.closed ? (
                <p className="help mt-4">العقد مغلق. الأقساط غير المحصّلة أُسقطت ولا تدخل في الربح. التراجع عن الإغلاق يعيدها.</p>
            ) : lease.active ? (
                <p className="help mt-4">
                    تأجيل الدفعة يبقيها على نفس القسط ومطلوبة. لا تنتقل لشهر آخر ولا تدخل في الربح. عند الإغلاق يُحصَّل المتأخر كما هو ويثبت في الحساب، ولا يُرحَّل للشهر القادم. الأقساط التي لم تُحصَّل تُسقط ولا تدخل في الربح.
                </p>
            ) : (
                <p className="help mt-4">انتهى تاريخ العقد. الأقساط غير المحصّلة تبقى مطلوبة حتى يُغلق العقد.</p>
            )}
            {closing ? (
                <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-4 sm:items-center" onClick={() => setClosing(false)}>
                    <form
                        className="w-full max-w-md rounded-2xl border border-sand-deep bg-paper p-5 shadow-xl"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="close-lease-title"
                        onClick={(event) => event.stopPropagation()}
                        onSubmit={(event) => {
                            event.preventDefault();
                            const data = new FormData(event.currentTarget);
                            const file = data.get('clearance');
                            if (!(file instanceof File) || file.size === 0) {
                                data.delete('clearance');
                            }
                            router.post(`/leases/${lease.id}/end`, data, { onSuccess: () => setClosing(false) });
                        }}
                    >
                        <h2 id="close-lease-title" className="text-lg font-semibold">إغلاق العقد</h2>
                        <p className="help mt-2">المتأخر مُحصَّل ومثبت في الحساب، ولم يُرحَّل لشهر آخر. براءة الذمة اختيارية. الأقساط القادمة التي لم تُحصَّل تُسقط ولا تدخل في الربح. المبالغ المحصّلة تبقى.</p>
                        <label className="mt-4 block text-sm">
                            <span className="mb-1 block text-muted">براءة الذمة (اختياري)</span>
                            <input
                                type="file"
                                name="clearance"
                                accept=".pdf,image/jpeg,image/png,image/webp"
                                className="text-sm"
                                onChange={(event) => setClearanceName(event.target.files?.[0]?.name || '')}
                            />
                        </label>
                        <div className="mt-6 flex flex-wrap gap-3">
                            <button className={btn}>تأكيد الإغلاق</button>
                            <button type="button" className={btnLight} onClick={() => setClosing(false)}>تراجع</button>
                        </div>
                    </form>
                </div>
            ) : null}
            {confirm.dialog}
        </AppLayout>
    );
}
