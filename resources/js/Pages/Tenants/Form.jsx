import { router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Attachment from '../../Components/Attachment';
import EmiratesIdInput from '../../Components/EmiratesIdInput';
import Field from '../../Components/Field';
import Money from '../../Components/Money';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { displayEmiratesId } from '../../lib/emiratesId';
import { btn, btnDanger, btnLight, input, panel } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Form({ tenant, kinds, nationalities = [], units = [] }) {
    const editing = Boolean(tenant?.id);
    const canDelete = usePage().props.auth.user?.can_delete;
    const [unitId, setUnitId] = useState(tenant?.unit_id ? String(tenant.unit_id) : '');
    const selectedUnit = units.find((unit) => String(unit.id) === String(unitId));
    const confirm = useConfirm();
    const [idError, setIdError] = useState('');
    const [idNote, setIdNote] = useState('');
    const [idReading, setIdReading] = useState(false);
    const form = useForm({
        name: tenant?.name || '',
        kind: tenant?.kind || 'person',
        phone: tenant?.phone || '',
        email: tenant?.email || '',
        trade_name: tenant?.trade_name || '',
        license_number: tenant?.license_number || '',
        national_id: displayEmiratesId(tenant?.national_id || ''),
        nationality: tenant?.nationality || '',
        unified_number: tenant?.unified_number || '',
        notes: tenant?.notes || '',
        documents: [],
    });
    const dataRef = useRef(form.data);
    dataRef.current = form.data;

    const readIdentity = async (event) => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) {
            return;
        }

        setIdError('');
        setIdNote('');
        setIdReading(true);
        try {
            const body = new FormData();
            body.append('file', file);
            const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');
            const response = await fetch('/tenants/emirates-id', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': token,
                },
                body,
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                setIdError(payload.errors?.file?.[0] || payload.message || 'تعذّر قراءة ملف الهوية. تأكد أن الملف هو الهوية الإماراتية.');
                return;
            }

            const current = dataRef.current;
            const documents = current.documents.filter((document) => document.title !== 'الهوية الشخصية');
            documents.push({ title: 'الهوية الشخصية', file });
            form.setData({
                ...current,
                name: payload.name || '',
                national_id: payload.national_id || '',
                nationality: payload.nationality || '',
                documents,
            });
            setIdNote('تمت قراءة الهوية. يمكنك تعديل الحقول قبل الحفظ، والمرفق مضاف باسم «الهوية الشخصية».');
        } catch {
            setIdError('تعذّر قراءة ملف الهوية. تأكد أن الملف هو الهوية الإماراتية.');
        } finally {
            setIdReading(false);
        }
    };

    const submit = (event) => {
        event.preventDefault();
        const options = { forceFormData: true };
        if (editing) {
            // PHP does not parse a multipart PUT body, so the update is posted with _method.
            form.transform((data) => ({ ...data, _method: 'put' }));
            form.post(`/tenants/${tenant.id}`, options);
        } else {
            form.post('/tenants', options);
        }
    };

    return (
        <AppLayout title={editing ? 'تعديل المستأجر' : 'مستأجر جديد'}>
            <form onSubmit={submit} className={panel}>
                <Field label="النوع" required error={form.errors.kind}>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {kinds.map((kind) => (
                            <label key={kind.value} className="rounded-xl border border-sand-deep p-2.5 text-sm md:rounded-2xl md:p-4 md:text-base font-extrabold">
                                <input
                                    type="radio"
                                    className="ms-2"
                                    checked={form.data.kind === kind.value}
                                    onChange={() => form.setData('kind', kind.value)}
                                />
                                {kind.label}
                            </label>
                        ))}
                    </div>
                </Field>
                {form.data.kind === 'person' ? (
                    <Field label="رفع الهوية الإماراتية" error={idError}>
                        <input
                            id="emirates-id"
                            type="file"
                            accept=".pdf,image/jpeg,image/png,image/webp,application/pdf"
                            className={input}
                            disabled={idReading}
                            onChange={readIdentity}
                        />
                        <p className="mt-1.5 text-sm text-muted">
                            {idReading
                                ? 'جارٍ قراءة الهوية…'
                                : 'تُقرأ الهوية الصالحة فقط، وتُعبأ الاسم ورقم الهوية والجنسية. لا يُحفظ المستأجر قبل الضغط على حفظ.'}
                        </p>
                        {idNote ? <p className="mt-1.5 text-sm font-medium text-pine">{idNote}</p> : null}
                    </Field>
                ) : null}
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <Field label="الاسم" required error={form.errors.name}>
                    <input className={input} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                </Field>
                {form.data.kind === 'company' ? (
                    <>
                        <Field label="الاسم التجاري" required error={form.errors.trade_name}>
                            <input className={input} value={form.data.trade_name} onChange={(event) => form.setData('trade_name', event.target.value)} />
                        </Field>
                        <Field label="رقم الرخصة" required error={form.errors.license_number}>
                            <input dir="ltr" className={`${input} text-end`} value={form.data.license_number} onChange={(event) => form.setData('license_number', event.target.value)} />
                        </Field>
                    </>
                ) : (
                    <Field label="رقم الهوية" required error={form.errors.national_id}>
                        <EmiratesIdInput value={form.data.national_id} onChange={(value) => form.setData('national_id', value)} />
                    </Field>
                )}
                <Field label="الجنسية" required error={form.errors.nationality}>
                    <PropertySelect
                        properties={nationalities}
                        value={form.data.nationality}
                        onChange={(id) => form.setData('nationality', id)}
                        placeholder="اختر الجنسية"
                        searchPlaceholder="ابحث عن الجنسية"
                        emptyLabel="اختر الجنسية"
                    />
                </Field>
                <Field label="الرقم الموحد" error={form.errors.unified_number}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.unified_number} onChange={(event) => form.setData('unified_number', event.target.value)} />
                </Field>
                <Field label="الهاتف" required error={form.errors.phone}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} />
                </Field>
                <Field label="البريد الإلكتروني" error={form.errors.email}>
                    <input dir="ltr" className={`${input} text-end`} value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} />
                </Field>
                </div>
                <div className="space-y-3">
                    <p className="font-semibold">المرفقات</p>
                    {(tenant?.documents || []).map((document) => (
                        <Attachment key={document.id} title={document.title} name={document.name} href={`/tenant-documents/${document.id}/file`} />
                    ))}
                    {form.data.documents.map((document, index) => (
                        <div key={index} className="grid gap-2 sm:grid-cols-2">
                            <Field label="عنوان المرفق" required={Boolean(document.file)} error={form.errors[`documents.${index}.title`]}>
                                <input className={input} placeholder="مثل جواز أو هوية" value={document.title} onChange={(event) => {
                                    const next = [...form.data.documents];
                                    next[index] = { ...document, title: event.target.value };
                                    form.setData('documents', next);
                                }} />
                            </Field>
                            <input type="file" accept=".pdf,image/*" className={input} onChange={(event) => {
                                const next = [...form.data.documents];
                                next[index] = { ...document, file: event.target.files?.[0] || null };
                                form.setData('documents', next);
                            }} />
                            {document.file?.name ? <p className="text-sm text-muted sm:col-span-2">{document.title} — {document.file.name}</p> : null}
                        </div>
                    ))}
                    <button type="button" className={btnLight} onClick={() => form.setData('documents', [...form.data.documents, { title: '', file: null }])}>مرفق آخر</button>
                </div>
                <Field label="الوحدة">
                    <PropertySelect
                        properties={units}
                        value={unitId}
                        onChange={setUnitId}
                        optionLabel={(item) => item.label}
                        searchPlaceholder="ابحث عن وحدة"
                        emptyLabel="بدون تحديد"
                        placeholder="اختر الوحدة"
                    />
                </Field>
                {selectedUnit ? (
                    selectedUnit.annual_rent ? (
                        <p className="font-semibold">
                            الإيجار السنوي على هذه الوحدة{' '}
                            <span dir="ltr">
                                <Money value={selectedUnit.annual_rent} />
                            </span>
                        </p>
                    ) : (
                        <p className="font-semibold">لا يوجد عقد سارٍ على هذه الوحدة</p>
                    )
                ) : null}
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="3" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <div className="flex flex-wrap gap-3">
                    <button className={btn} disabled={form.processing}>
                        {form.processing ? 'جارٍ الحفظ…' : 'حفظ'}
                    </button>
                    {editing && canDelete ? (
                        <button
                            type="button"
                            className={btnDanger}
                            onClick={() =>
                                confirm.ask({
                                    title: 'حذف المستأجر',
                                    message: 'هل تريد حذف المستأجر؟',
                                    confirmLabel: 'حذف',
                                    onConfirm: () => router.delete(`/tenants/${tenant.id}`),
                                })
                            }
                        >
                            حذف
                        </button>
                    ) : null}
                </div>
            </form>
            {confirm.dialog}
        </AppLayout>
    );
}
