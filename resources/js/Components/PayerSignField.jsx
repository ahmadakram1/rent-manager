import SignaturePad from './SignaturePad';
import { input } from '../lib/ui';

export default function PayerSignField({ form, optional = false }) {
    const link = form.data.payer_sign_mode === 'link';

    return (
        <div className="space-y-3">
            <p className="text-sm font-semibold text-ink">
                توقيع المستأجر{optional ? '' : ' *'}
            </p>
            <div className="flex flex-wrap gap-2">
                <button
                    type="button"
                    className={`rounded-lg border px-3 py-1.5 text-sm font-medium ${!link ? 'border-pine bg-pine text-paper' : 'border-sand-deep bg-white text-ink'}`}
                    onClick={() => form.setData('payer_sign_mode', 'pad')}
                >
                    يوقّع هنا
                </button>
                <button
                    type="button"
                    className={`rounded-lg border px-3 py-1.5 text-sm font-medium ${link ? 'border-pine bg-pine text-paper' : 'border-sand-deep bg-white text-ink'}`}
                    onClick={() => {
                        form.setData('payer_sign_mode', 'link');
                        form.setData('payer_signature', '');
                    }}
                >
                    رابط للمستأجر
                </button>
            </div>
            {link ? (
                <div className="rounded-xl border border-sand-deep bg-white p-3">
                    <p className="text-sm leading-6 text-muted">بعد الإصدار يفتح سند القبض وفيه الرابط للنسخ أو واتساب. المستلم والمحاسب يوقّعون على هذا الجهاز.</p>
                    <label className="mt-3 block text-sm font-medium text-ink">مدة الرابط</label>
                    <select className={`${input} mt-1`} value={form.data.sign_duration} onChange={(event) => form.setData('sign_duration', event.target.value)}>
                        <option value="24h">24 ساعة</option>
                        <option value="3d">3 أيام</option>
                        <option value="7d">7 أيام</option>
                        <option value="until">حتى تاريخ أحدده</option>
                    </select>
                    {form.data.sign_duration === 'until' ? (
                        <input type="date" className={`${input} mt-2`} value={form.data.sign_until} onChange={(event) => form.setData('sign_until', event.target.value)} aria-label="ينتهي في" />
                    ) : null}
                    {form.errors.sign_duration || form.errors.sign_until ? (
                        <p className="mt-2 text-sm font-medium text-clay">{form.errors.sign_duration || form.errors.sign_until}</p>
                    ) : null}
                </div>
            ) : (
                <SignaturePad optional={optional} label="مربع التوقيع" error={form.errors.payer_signature} onChange={(value) => form.setData('payer_signature', value)} />
            )}
        </div>
    );
}
