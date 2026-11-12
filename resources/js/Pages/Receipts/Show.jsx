import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import FileShare from '../../Components/FileShare';
import Money from '../../Components/Money';
import SignaturePad from '../../Components/SignaturePad';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { btn, btnOutline, input } from '../../lib/ui';

function PayerSign({ receiptId }) {
    const form = useForm({ signature: '' });

    const save = (event) => {
        event.preventDefault();
        form.post(`/receipts/${receiptId}/sign`, { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="mt-4">
            <SignaturePad
                label="مربع التوقيع"
                roomy
                error={form.errors.signature}
                onChange={(value) => form.setData('signature', value)}
            />
            <button className={`${btn} mt-3 min-h-11 w-full`} disabled={form.processing || form.data.signature === ''}>
                {form.processing ? 'جارٍ الحفظ…' : 'حفظ التوقيع على السند'}
            </button>
        </form>
    );
}

function SignLink({ receipt, sign }) {
    const form = useForm({ duration: '24h', until: '' });
    const [copied, setCopied] = useState(false);

    const create = (event) => {
        event.preventDefault();
        form.post(`/receipts/${receipt.id}/sign-link`, { preserveScroll: true });
    };

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(sign.url);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    };

    return (
        <div className="mt-4">
            {sign.status === 'signed' ? (
                <p className="rounded-xl bg-white px-3 py-3 text-sm font-bold text-leaf">
                    وقّع المستأجر{sign.signed_at ? ` في ${sign.signed_at}` : ''}. الرابط مغلق.
                </p>
            ) : (
                <>
                    <p className="text-sm leading-6 text-muted">
                        {sign.status === 'pending'
                            ? `الرابط شغال حتى ${sign.expires_at}. رابط جديد يلغي الرابط الحالي.`
                            : sign.status === 'expired'
                              ? 'انتهت مهلة الرابط السابق. أنشئ رابطًا جديدًا وأرسله.'
                              : 'المستأجر يفتح الرابط من هاتفه، يوقّع، وينحفظ التوقيع هنا. بعدها يُقفل الرابط.'}
                    </p>
                    {sign.url ? (
                        <div className="mt-3 space-y-3">
                            {sign.local ? (
                                <p className="rounded-xl bg-white px-3 py-2 text-sm font-medium text-clay ring-1 ring-clay/20">
                                    هذا الرابط على هذا الجهاز فقط. افتح النظام من العنوان العام ثم أنشئ الرابط حتى يصل المستأجر.
                                </p>
                            ) : null}
                            <input readOnly className={input} dir="ltr" value={sign.url} onFocus={(event) => event.target.select()} aria-label="رابط التوقيع" />
                            <div className="grid gap-2 sm:grid-cols-2">
                                <button type="button" className={`${btnOutline} min-h-11`} onClick={copy}>
                                    {copied ? 'تم النسخ' : 'نسخ الرابط'}
                                </button>
                                {sign.whatsapp_url ? (
                                    <button
                                        type="button"
                                        className={`${btn} min-h-11`}
                                        onClick={() => window.open(sign.whatsapp_url, '_blank', 'noopener')}
                                    >
                                        فتح واتساب
                                    </button>
                                ) : (
                                    <p className="text-sm text-clay sm:col-span-2">هاتف المستأجر غير صالح. انسخ الرابط وأرسله بنفسك.</p>
                                )}
                            </div>
                        </div>
                    ) : null}
                    <form onSubmit={create} className="mt-4 flex flex-col gap-3">
                        <label className="block text-sm font-bold">
                            مدة الرابط
                            <select className={`${input} mt-1 min-h-11`} value={form.data.duration} onChange={(event) => form.setData('duration', event.target.value)}>
                                <option value="24h">24 ساعة</option>
                                <option value="3d">3 أيام</option>
                                <option value="7d">7 أيام</option>
                                <option value="until">حتى تاريخ أحدده</option>
                            </select>
                        </label>
                        {form.data.duration === 'until' ? (
                            <label className="block text-sm font-bold">
                                ينتهي في
                                <input type="date" className={`${input} mt-1 min-h-11`} value={form.data.until} onChange={(event) => form.setData('until', event.target.value)} required />
                            </label>
                        ) : null}
                        <button className={`${btn} min-h-11 w-full`} disabled={form.processing}>
                            {sign.status === 'pending' ? 'إنشاء رابط جديد' : 'إنشاء الرابط'}
                        </button>
                        {form.errors.duration || form.errors.until ? (
                            <p className="text-sm font-medium text-clay">{form.errors.duration || form.errors.until}</p>
                        ) : null}
                    </form>
                </>
            )}
        </div>
    );
}

export default function Show({ receipt, sign }) {
    const canEdit = usePage().props.auth.user?.can_edit;
    const refund = receipt.kind === 'refund';
    const signatureLabel = refund
        ? { payer: 'توقيع المستأجر', receiver: 'توقيع المسلّم', accountant: 'توقيع المحاسب' }
        : { payer: 'توقيع المسلم', receiver: 'توقيع المستلم', accountant: 'توقيع المحاسب' };
    const rows = [
        ['التاريخ', formatDate(receipt.issued_on)],
        [receipt.received_label || 'استلمنا من', receipt.payer_name],
        ['طريقة القبض', receipt.method_label],
        ['العقار', receipt.property_name],
        ['الوحدة', receipt.unit_label],
        ['يغطي', receipt.coverage],
    ];

    return (
        <AppLayout title={`سند ${receipt.number}`}>
            <article className="rounded-2xl bg-paper p-3 md:rounded-3xl md:p-6">
                <p className="text-sm font-bold text-leaf">{receipt.title || 'سند قبض'}</p>
                {receipt.awaiting_approval ? (
                    <p className="mt-3 rounded-xl bg-sand px-3 py-2 text-sm font-bold text-warn">قيد الإنتظار. هذا الكاش لم يدخل الحساب بعد، ويدخله اعتماد المشرف.</p>
                ) : null}
                <p className="mt-1 font-extrabold text-2xl text-pine md:mt-2 md:text-4xl">
                    <Money value={receipt.amount} />
                </p>
                <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-3 md:text-base">
                    {rows.filter(([, value]) => value).map(([label, value]) => (
                        <div key={label} className="min-w-0 rounded-xl bg-sand/70 px-3 py-2.5">
                            <dt className="text-xs font-medium text-muted">{label}</dt>
                            <dd className="mt-1 break-words font-bold">{value}</dd>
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
                <section className="mt-8 @container">
                    <h2 className="text-lg font-extrabold text-pine">{signatureLabel.payer}</h2>
                    <p className="mt-1 text-sm leading-6 text-muted">طريقة واحدة تكفي. إذا كان الشخص موجودًا يوقّع في المربع، وإذا كان بعيدًا أرسل له الرابط.</p>
                    <div className="mt-4 grid items-start gap-4 @5xl:grid-cols-2">
                        <article className="rounded-2xl border border-sand-deep bg-sand/40 p-4">
                            <p className="text-base font-extrabold">1. يوقّع الآن</p>
                            <p className="mt-1 text-sm leading-6 text-muted">ارسم التوقيع في المربع، ثم احفظه على السند.</p>
                            {receipt.signatures.includes('payer') ? (
                                <img src={`/receipts/${receipt.id}/signature/payer`} alt={signatureLabel.payer} className="mt-4 h-52 w-full rounded-2xl border border-sand-deep bg-white object-contain sm:h-64" />
                            ) : canEdit ? (
                                <PayerSign receiptId={receipt.id} />
                            ) : (
                                <p className="mt-4 text-sm text-muted">لا صلاحية لتسجيل التوقيع.</p>
                            )}
                        </article>
                        {canEdit && sign ? (
                            <article className="rounded-2xl border border-sand-deep bg-sand/40 p-4">
                                <p className="text-base font-extrabold">2. رابط التوقيع — هنا يننسخ أو يُرسل واتساب</p>
                                <SignLink receipt={receipt} sign={sign} />
                            </article>
                        ) : null}
                    </div>
                </section>
                {receipt.signatures.some((role) => role !== 'payer') ? (
                    <section className="mt-6">
                        <h2 className="text-sm font-extrabold text-muted">تواقيع المكتب</h2>
                        <div className="mt-3 grid gap-4 sm:grid-cols-2">
                            {receipt.signatures.filter((role) => role !== 'payer').map((role) => (
                                <div key={role}>
                                    <p className="mb-2 text-sm font-bold">{signatureLabel[role]}</p>
                                    <img src={`/receipts/${receipt.id}/signature/${role}`} alt={signatureLabel[role]} className="h-36 w-full rounded-2xl border border-sand-deep bg-white object-contain sm:h-44" />
                                </div>
                            ))}
                        </div>
                    </section>
                ) : null}
                <div className="mt-6 flex flex-wrap gap-3">
                    <a href={`/receipts/${receipt.id}/print`} target="_blank" rel="noopener" className={btnOutline}>
                        طباعة
                    </a>
                    <FileShare href={`/receipts/${receipt.id}/download`} name={`سند-قبض-${receipt.number}.pdf`} className={btnOutline}>
                        حفظ السند
                    </FileShare>
                </div>
            </article>
        </AppLayout>
    );
}
