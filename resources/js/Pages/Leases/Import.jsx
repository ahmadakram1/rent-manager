import { useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import AppLayout from '../../Layouts/AppLayout';
import { btn, btnOutline, card } from '../../lib/ui';

const notes = [
    'الملف PDF فقط، والحد 10 ميغابايت. يُرفض الملف إذا لم يبدأ بمحتوى PDF حقيقي.',
    'قبل اعتبار العقد مكتملًا يلزم: اسم المستأجر، الهاتف، رقم العقد، الإمارة، وتاريخا البداية والنهاية.',
    'نجاح القراءة لا يحفظ العقد. تظهر النتيجة للمراجعة، ولا يُحفظ شيء قبل التأكيد.',
    'إذا نقص الاسم أو الهاتف يمكن إكماله في المراجعة. إذا تعذرت قراءة الملف يبقى غير محفوظ.',
];

export default function Import({ readers = [], emirates = [] }) {
    const form = useForm({ contract: null });
    const readable = new Set(['sharjah', 'abu_dhabi', 'ajman']);
    const fileName = form.data.contract?.name;

    const submit = (event) => {
        event.preventDefault();
        form.post('/leases/import', { forceFormData: true });
    };

    return (
        <AppLayout title="رفع عقد">
            <form onSubmit={submit} className="grid min-w-0 grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(17rem,0.8fr)]">
                <section className={`${card} min-w-0 space-y-4`}>
                    <h2 className="text-lg font-semibold">قبل الرفع</h2>
                    <ul className="space-y-2.5 text-sm leading-relaxed">
                        {notes.map((note) => (
                            <li key={note} className="flex gap-2.5">
                                <span className="mt-2 size-1.5 shrink-0 rounded-full bg-pine" aria-hidden="true" />
                                <span className="min-w-0">{note}</span>
                            </li>
                        ))}
                    </ul>
                    <Field label="ملف العقد" required error={form.errors.contract}>
                        <label className="flex min-w-0 cursor-pointer flex-col gap-3 rounded-xl border border-dashed border-sand-deep bg-white p-3 sm:flex-row sm:items-center sm:justify-between">
                            <span className={`min-w-0 truncate text-sm ${fileName ? 'font-medium text-ink' : 'text-muted'}`}>
                                {fileName || 'لم يُختر ملف بعد'}
                            </span>
                            <span className={`${btnOutline} w-full sm:w-auto`}>اختيار PDF</span>
                            <input
                                type="file"
                                accept="application/pdf,.pdf"
                                className="sr-only"
                                onChange={(event) => form.setData('contract', event.target.files?.[0] ?? null)}
                            />
                        </label>
                    </Field>
                    <button className={`${btn} w-full sm:w-auto`} disabled={form.processing || !form.data.contract}>
                        {form.processing ? 'جارٍ القراءة…' : 'قراءة العقد'}
                    </button>
                </section>

                <section className={`${card} min-w-0 space-y-4 text-sm`}>
                    <div>
                        <h2 className="text-lg font-semibold">القراءة الآلية</h2>
                        <ul className="mt-3 space-y-2">
                            {readers.map((reader) => (
                                <li key={reader.format} className="min-w-0 rounded-xl bg-sand px-3 py-2.5">
                                    <p className="font-semibold">{reader.emirate}</p>
                                    <p className="mt-0.5 break-words text-muted" dir="auto">{reader.format}</p>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <div>
                        <h2 className="text-lg font-semibold">الإمارات المحفوظة</h2>
                        <ul className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-1">
                            {emirates.map((emirate) => {
                                const automatic = readable.has(emirate.value);

                                return (
                                    <li key={emirate.value} className="flex min-w-0 items-center justify-between gap-3 rounded-xl bg-sand px-3 py-2.5">
                                        <span className="min-w-0 font-semibold">{emirate.label}</span>
                                        <span className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-medium ${automatic ? 'bg-mist text-pine' : 'bg-white text-muted ring-1 ring-sand-deep'}`}>
                                            {automatic ? 'قارئ آلي' : 'إدخال يدوي'}
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                </section>
            </form>
        </AppLayout>
    );
}
