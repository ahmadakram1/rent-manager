import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Money from '../../Components/Money';
import SignaturePad from '../../Components/SignaturePad';
import { formatDate } from '../../lib/format';
import { btn } from '../../lib/ui';

const copy = {
    closed: {
        title: 'الرابط غير متاح',
        body: 'أُلغي هذا الرابط أو أنه غير صالح. اطلب رابطًا جديدًا من المكتب.',
    },
    expired: {
        title: 'انتهت صلاحية الرابط',
        body: 'انتهى وقت التوقيع. اطلب رابطًا جديدًا من المكتب.',
    },
    used: {
        title: 'تم التوقيع',
        body: 'حُفظ توقيعك على السند، وهذا الرابط مغلق.',
    },
};

export default function Receipt({ state, receipt, expires_at = null }) {
    const form = useForm({ signature: '' });
    const [clientError, setClientError] = useState('');
    const message = copy[state];

    const submit = (event) => {
        event.preventDefault();
        if (!form.data.signature) {
            setClientError('ارسم التوقيع أو ارفع صورته.');
            return;
        }
        setClientError('');
        form.post(window.location.pathname);
    };

    return (
        <main className="min-h-screen bg-sand px-4 py-8 text-ink">
            <Head title={receipt?.title || 'توقيع السند'} />
            <article className="mx-auto w-full max-w-lg rounded-3xl border border-sand-deep/80 bg-paper p-5">
                {state === 'open' && receipt ? (
                    <form onSubmit={submit}>
                        <p className="text-sm font-bold text-leaf">{receipt.title}</p>
                        <h1 className="mt-1 text-2xl font-semibold">سند {receipt.number}</h1>
                        <p className="mt-3 text-3xl font-semibold text-pine" dir="ltr">
                            <Money value={receipt.amount} />
                        </p>
                        <dl className="mt-4 space-y-2 text-sm">
                            {[
                                ['التاريخ', formatDate(receipt.issued_on)],
                                ['الاسم', receipt.payer_name],
                                ['العقار', receipt.property_name],
                                ['الوحدة', receipt.unit_label],
                                ['طريقة القبض', receipt.method_label],
                            ].map(([label, value]) => (
                                <div key={label} className="flex justify-between gap-3 border-b border-sand-deep pb-2">
                                    <dt className="text-muted">{label}</dt>
                                    <dd className="min-w-0 break-words text-end font-semibold">{value}</dd>
                                </div>
                            ))}
                        </dl>
                        {receipt.coverage ? <p className="mt-3 text-sm leading-relaxed">{receipt.coverage}</p> : null}
                        <p className="mt-4 text-sm text-muted">ينتهي الرابط في {expires_at}. بعد الحفظ لا يُفتح مرة أخرى.</p>
                        <div className="mt-4">
                            <SignaturePad
                                label="توقيعك"
                                error={clientError || form.errors.signature}
                                onChange={(value) => {
                                    setClientError('');
                                    form.setData('signature', value);
                                }}
                            />
                        </div>
                        <button className={`${btn} mt-4 w-full`} disabled={form.processing}>
                            {form.processing ? 'جارٍ الحفظ…' : 'حفظ التوقيع'}
                        </button>
                    </form>
                ) : (
                    <>
                        <h1 className="text-2xl font-semibold">{message?.title || 'الرابط غير متاح'}</h1>
                        <p className="mt-3 leading-relaxed">{message?.body}</p>
                        {receipt ? (
                            <p className="mt-4 text-sm text-muted">
                                {receipt.title} رقم {receipt.number}
                            </p>
                        ) : null}
                    </>
                )}
            </article>
        </main>
    );
}
