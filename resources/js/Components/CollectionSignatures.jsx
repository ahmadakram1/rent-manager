import SignaturePad from './SignaturePad';
import { input } from '../lib/ui';

function ModeCard({ selected, title, body, onClick }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`rounded-2xl border p-4 text-start transition ${
                selected ? 'border-pine bg-mist shadow-sm' : 'border-sand-deep bg-white hover:border-pine/40'
            }`}
        >
            <span className="flex items-start gap-3">
                <span className={`mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full border ${selected ? 'border-pine bg-pine' : 'border-sand-deep bg-white'}`}>
                    {selected ? <span className="size-2 rounded-full bg-paper" /> : null}
                </span>
                <span>
                    <span className="block text-base font-semibold text-ink">{title}</span>
                    <span className="mt-1 block text-sm leading-6 text-muted">{body}</span>
                </span>
            </span>
        </button>
    );
}

export default function CollectionSignatures({ form, optional = false }) {
    const link = form.data.payer_sign_mode === 'link';

    return (
        <section className="space-y-4 rounded-2xl border border-sand-deep/80 bg-sand/30 p-4 md:p-5">
            <div>
                <h2 className="text-base font-semibold text-ink">تواقيع السند</h2>
                <p className="mt-1 text-sm leading-6 text-muted">المستأجر إمّا يوقّع الآن على هذا الجهاز، أو يوقّع لاحقًا من رابط. الرابط لا يظهر في هذه الشاشة.</p>
            </div>

            <div className="grid gap-3 xl:grid-cols-2">
                <ModeCard
                    selected={!link}
                    title="يوقّع المستأجر هنا"
                    body="المستأجر موجود معك. يرسم التوقيع في المربع قبل إصدار السند."
                    onClick={() => form.setData('payer_sign_mode', 'pad')}
                />
                <ModeCard
                    selected={link}
                    title="رابط يوقّع منه على الجوال"
                    body="بعد إصدار السند تفتح صفحة السند، وهناك يظهر الرابط للنسخ أو واتساب."
                    onClick={() => {
                        form.setData('payer_sign_mode', 'link');
                        form.setData('payer_signature', '');
                    }}
                />
            </div>

            {link ? (
                <div className="rounded-2xl border border-pine/20 bg-paper p-4">
                    <p className="text-sm font-semibold text-pine">وين يطلع الرابط؟</p>
                    <ol className="mt-3 space-y-2 text-sm leading-6 text-ink">
                        <li>1. المستلم والمحاسب يوقّعون تحت في هذه الصفحة.</li>
                        <li>2. تضغط إصدار السند.</li>
                        <li>3. تفتح صفحة السند وفيها مربع الرابط: نسخ أو فتح واتساب للمستأجر.</li>
                    </ol>
                    <label className="mt-4 block text-sm font-medium text-ink">
                        مدة صلاحية الرابط
                        <select className={`${input} mt-1.5`} value={form.data.sign_duration} onChange={(event) => form.setData('sign_duration', event.target.value)}>
                            <option value="24h">24 ساعة</option>
                            <option value="3d">3 أيام</option>
                            <option value="7d">7 أيام</option>
                            <option value="until">حتى تاريخ أحدده</option>
                        </select>
                    </label>
                    {form.data.sign_duration === 'until' ? (
                        <input type="date" className={`${input} mt-2`} value={form.data.sign_until} onChange={(event) => form.setData('sign_until', event.target.value)} aria-label="ينتهي في" />
                    ) : null}
                    {form.errors.sign_duration || form.errors.sign_until ? (
                        <p className="mt-2 text-sm font-medium text-clay">{form.errors.sign_duration || form.errors.sign_until}</p>
                    ) : null}
                </div>
            ) : null}

            {link ? (
                <div className="grid gap-4 xl:grid-cols-2">
                    <SignaturePad label="توقيع المستلم" error={form.errors.receiver_signature} onChange={(value) => form.setData('receiver_signature', value)} />
                    <SignaturePad optional={optional} label="توقيع المحاسب" error={form.errors.accountant_signature} onChange={(value) => form.setData('accountant_signature', value)} />
                </div>
            ) : (
                <div className="grid gap-4 xl:grid-cols-3">
                    <SignaturePad optional={optional} label="توقيع المستأجر" error={form.errors.payer_signature} onChange={(value) => form.setData('payer_signature', value)} />
                    <SignaturePad label="توقيع المستلم" error={form.errors.receiver_signature} onChange={(value) => form.setData('receiver_signature', value)} />
                    <SignaturePad optional={optional} label="توقيع المحاسب" error={form.errors.accountant_signature} onChange={(value) => form.setData('accountant_signature', value)} />
                </div>
            )}
        </section>
    );
}
