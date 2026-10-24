import { useForm } from '@inertiajs/react';
import Field from '../../Components/Field';
import AppLayout from '../../Layouts/AppLayout';
import { btn, card, input } from '../../lib/ui';

export default function Import({ readers = [], emirates = [] }) {
    const form = useForm({ contract: null });
    const readable = new Set(['sharjah', 'abu_dhabi', 'ajman']);

    const submit = (event) => {
        event.preventDefault();
        form.post('/leases/import', { forceFormData: true });
    };

    return (
        <AppLayout title="رفع عقد">
            <form onSubmit={submit} className="grid gap-4 lg:grid-cols-[1.2fr_0.8fr]">
                <section className={`${card} space-y-4`}>
                    <p className="font-semibold">قبل الرفع</p>
                    <ul className="list-disc space-y-2 pe-5 text-sm">
                        <li>الملف PDF فقط، والحد 10 ميغابايت. يُرفض الملف إذا لم يبدأ بمحتوى PDF حقيقي.</li>
                        <li>الحقول اللازمة قبل اعتبار العقد مكتملًا: اسم المستأجر، رقم الجوال، رقم العقد، الإمارة، تاريخ البداية، وتاريخ النهاية بعد البداية.</li>
                        <li>نجاح الرفع لا يعني أن العقد مكتمل. تُعرض النتيجة للمراجعة، ولا يُحفظ شيء قبل التأكيد.</li>
                        <li>إذا نقص اسم أو جوال يمكن إكماله في المراجعة. إذا تعذرت قراءة الملف يبقى غير محفوظ.</li>
                    </ul>
                    <Field label="ملف العقد" required error={form.errors.contract}>
                        <input
                            type="file"
                            accept="application/pdf,.pdf"
                            className={input}
                            onChange={(event) => form.setData('contract', event.target.files?.[0] ?? null)}
                        />
                    </Field>
                    <button className={btn} disabled={form.processing || !form.data.contract}>
                        {form.processing ? 'جارٍ القراءة…' : 'قراءة العقد'}
                    </button>
                </section>
                <section className={`${card} space-y-3 text-sm`}>
                    <p className="font-semibold">القراءة الآلية</p>
                    <ul className="space-y-1">
                        {readers.map((reader) => (
                            <li key={reader.format}>{reader.emirate}: {reader.format}</li>
                        ))}
                    </ul>
                    <p className="font-semibold">الإمارات المحفوظة</p>
                    <ul className="space-y-1">
                        {emirates.map((emirate) => (
                            <li key={emirate.value}>
                                {emirate.label}
                                {readable.has(emirate.value) ? ' — لها قارئ' : ' — تُختار يدويًا، بلا قارئ مخصص'}
                            </li>
                        ))}
                    </ul>
                </section>
            </form>
        </AppLayout>
    );
}
