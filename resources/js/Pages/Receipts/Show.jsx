import Money from '../../Components/Money';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { btnOutline } from '../../lib/ui';

export default function Show({ receipt }) {
    const refund = receipt.kind === 'refund';
    const signatureLabel = refund
        ? { payer: 'توقيع المستأجر', receiver: 'توقيع المسلّم', accountant: 'توقيع المحاسب' }
        : { payer: 'توقيع المسلم', receiver: 'توقيع المستلم', accountant: 'توقيع المحاسب' };
    const rows = [
        ['التاريخ', formatDate(receipt.issued_on)],
        [receipt.received_label || 'استلمنا من', receipt.payer_name],
        ['العقار', receipt.property_name],
        ['الوحدة', receipt.unit_label],
        ['طريقة القبض', receipt.method_label],
        ['يغطي', receipt.coverage],
    ];

    return (
        <AppLayout title={`سند ${receipt.number}`}>
            <article className="rounded-2xl bg-paper p-3 md:rounded-3xl md:p-6">
                <p className="text-sm font-bold text-leaf">{receipt.title || 'سند قبض'}</p>
                <p className="mt-1 font-extrabold text-2xl text-pine md:mt-2 md:text-4xl">
                    <Money value={receipt.amount} />
                </p>
                <dl className="mt-3 grid gap-2 text-sm md:mt-6 md:grid-cols-2 md:text-base xl:grid-cols-4">
                    {rows.map(([label, value]) => (
                        <div key={label} className="flex min-w-0 flex-wrap items-start justify-between gap-x-4 gap-y-1 border-b border-sand-deep pb-2">
                            <dt className="text-muted">{label}</dt>
                            <dd className="min-w-0 break-words font-bold">{value}</dd>
                        </div>
                    ))}
                </dl>
                {receipt.checks?.length > 0 ? (
                    <div className="mt-4 space-y-2">
                        {receipt.checks.map((check) => (
                            <p key={check.number} className="rounded-2xl bg-sand px-4 py-3">
                                شيك {check.number}
                                {check.bank ? ` — ${check.bank}` : ''} — {formatDate(check.due_on)} — <Money value={check.amount} />
                            </p>
                        ))}
                    </div>
                ) : null}
                {receipt.notes ? <p className="mt-4">{receipt.notes}</p> : null}
                <div className="mt-6 grid gap-4 sm:grid-cols-3">
                    {receipt.signatures.map((role) => (
                        <div key={role}>
                            <p className="mb-2 font-bold">{signatureLabel[role]}</p>
                            <img src={`/receipts/${receipt.id}/signature/${role}`} alt={signatureLabel[role]} className="h-28 w-full rounded-2xl border border-sand-deep bg-white object-contain" />
                        </div>
                    ))}
                </div>
                <div className="mt-6 flex flex-wrap gap-3">
                    <a href={`/receipts/${receipt.id}/print`} target="_blank" rel="noopener" className={btnOutline}>
                        طباعة
                    </a>
                    <a href={`/receipts/${receipt.id}/download`} className={btnOutline}>
                        تنزيل السند
                    </a>
                </div>
            </article>
        </AppLayout>
    );
}
