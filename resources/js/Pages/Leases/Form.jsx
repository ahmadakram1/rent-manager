import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import AmountInput from '../../Components/AmountInput';
import ContractChecks from '../../Components/ContractChecks';
import EmiratesIdInput from '../../Components/EmiratesIdInput';
import Field from '../../Components/Field';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { endDateFromStart, paymentPlan } from '../../lib/leaseDates';
import { formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, input, panel } from '../../lib/ui';

function Choice({ name, checked, onChange, children }) {
    return (
        <label className={`inline-flex cursor-pointer items-center justify-center rounded-lg border px-3 py-1.5 text-sm font-medium transition ${checked ? 'border-pine bg-pine text-paper' : 'border-sand-deep bg-white text-ink hover:bg-mist'}`}>
            <input type="radio" name={name} className="sr-only" checked={checked} onChange={onChange} />
            {children}
        </label>
    );
}

const emptyTenant = {
    name: '',
    kind: 'person',
    phone: '',
    email: '',
    trade_name: '',
    license_number: '',
    national_id: '',
    nationality: '',
    unified_number: '',
    notes: '',
};

export default function Form({ lease, units, tenants, suggested_start, suggested_end, locked, banks = [], kinds = [], nationalities = [], renewal = null }) {
    const editing = Boolean(lease?.id);
    const [idError, setIdError] = useState('');
    const [idNote, setIdNote] = useState('');
    const [idReading, setIdReading] = useState(false);
    const form = useForm({
        unit_id: lease?.unit_id || '',
        tenant_mode: 'existing',
        tenant_id: lease?.tenant_id || '',
        tenant: emptyTenant,
        start_date: lease?.start_date || suggested_start,
        end_date: lease?.end_date || suggested_end,
        annual_rent: formatAmountInput(lease?.annual_rent || ''),
        payment_count: lease?.payment_count || 12,
        due_day: lease?.due_day || 1,
        contract_number: lease?.contract_number || '',
        tenant_phone: lease?.tenant_phone || '',
        notes: lease?.notes || '',
        instrument: 'later',
        checks: [],
    });
    const dataRef = useRef(form.data);
    dataRef.current = form.data;

    const setTenant = (key, value) => {
        form.setData('tenant', { ...dataRef.current.tenant, [key]: value });
    };

    useEffect(() => {
        if (locked || form.data.instrument !== 'checks') {
            return;
        }

        const plan = paymentPlan(form.data.start_date, form.data.due_day, plainAmount(form.data.annual_rent), form.data.payment_count);
        form.setData('checks', plan.map((row, index) => ({
            number: form.data.checks[index]?.number || '',
            bank: form.data.checks[index]?.bank || '',
            amount: formatAmountInput(row.amount),
            due_on: row.due_on,
        })));
    }, [locked, form.data.instrument, form.data.start_date, form.data.due_day, form.data.annual_rent, form.data.payment_count]);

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
            const response = await fetch('/leases/emirates-id', {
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
            form.setData({
                ...current,
                tenant: {
                    ...current.tenant,
                    kind: 'person',
                    name: payload.name || '',
                    national_id: payload.national_id || '',
                    nationality: payload.nationality || '',
                },
            });
            setIdNote('تمت قراءة الهوية. يمكنك تعديل الحقول قبل الحفظ.');
        } catch {
            setIdError('تعذّر قراءة ملف الهوية. تأكد أن الملف هو الهوية الإماراتية.');
        } finally {
            setIdReading(false);
        }
    };

    const submit = (event) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            annual_rent: plainAmount(data.annual_rent),
            instrument: locked ? 'later' : data.instrument,
            checks: !locked && data.instrument === 'checks'
                ? data.checks.map((check) => ({ ...check, amount: plainAmount(check.amount) }))
                : [],
        }));
        if (editing) {
            form.put(`/leases/${lease.id}`);
        } else {
            form.post('/leases');
        }
    };

    const days = Array.from({ length: 28 }, (_, index) => index + 1);
    const tenantLabel = (item) => (item.phone ? `${item.name} — ${item.phone}` : item.name);
    const pickTenant = (id) => {
        const tenant = tenants.find((item) => String(item.id) === String(id));
        const next = { ...dataRef.current, tenant_id: id };
        if (editing) {
            next.tenant_phone = tenant?.phone || '';
        }
        form.setData(next);
    };

    return (
        <AppLayout title={editing ? 'تعديل العقد' : (renewal ? 'تجديد العقد' : 'عقد جديد')}>
            <form onSubmit={submit} className={panel}>
                {renewal ? (
                    <p className="help">تجديد عقد {renewal.tenant} الذي انتهى في {formatDate(renewal.until)}. هذا عقد جديد بنفس المستأجر والوحدة. العقد السابق يبقى قائمًا حتى تضغط إنهاء، وإذا بقي عليه مبلغ يُحصَّل قبل الإنهاء.</p>
                ) : null}
                <p className="help">العقد سنوي. عدد الدفعات من 1 إلى 12، وتُقسَّم قيمة السنة عليها.</p>
                {!editing && units.length === 0 ? (
                    <p className="font-bold text-clay">لا توجد وحدة شاغرة. كل الوحدات عليها عقد ساري، ولا يمكن فتح عقد جديد قبل ما تفضى وحدة.</p>
                ) : null}
                {locked ? <p className="font-bold text-clay">يوجد قبض على هذا العقد. يمكن تعديل رقم العقد والهاتف والملاحظات فقط.</p> : null}
                {editing && locked ? (
                    <>
                        <p className="font-bold">{lease.tenant_name}</p>
                        <p>{lease.unit_label}</p>
                    </>
                ) : (
                    <section className="space-y-4">
                        <h2 className="text-sm font-semibold text-muted">الوحدة والمستأجر</h2>
                        <div className="grid gap-4 md:grid-cols-2">
                            <Field label="الوحدة" required error={form.errors.unit_id}>
                                <PropertySelect
                                    properties={units}
                                    value={form.data.unit_id}
                                    onChange={(id) => form.setData('unit_id', id)}
                                    optionLabel={(item) => item.label}
                                    searchPlaceholder="ابحث عن وحدة"
                                    emptyLabel="اختر الوحدة الشاغرة"
                                    placeholder="اختر الوحدة الشاغرة"
                                />
                            </Field>
                            {editing ? (
                                <Field label="المستأجر" required error={form.errors.tenant_id}>
                                    <PropertySelect
                                        properties={tenants}
                                        value={form.data.tenant_id}
                                        onChange={pickTenant}
                                        optionLabel={tenantLabel}
                                        searchPlaceholder="ابحث باسم المستأجر أو الهاتف"
                                        emptyLabel="اختر المستأجر"
                                        placeholder="اختر المستأجر"
                                    />
                                </Field>
                            ) : (
                                <Field label="المستأجر" required error={form.data.tenant_mode === 'existing' ? form.errors.tenant_id : undefined}>
                                    <div className="flex flex-wrap gap-2">
                                        <Choice name="tenant_mode" checked={form.data.tenant_mode === 'existing'} onChange={() => form.setData('tenant_mode', 'existing')}>
                                            موجود
                                        </Choice>
                                        <Choice name="tenant_mode" checked={form.data.tenant_mode === 'new'} onChange={() => form.setData('tenant_mode', 'new')}>
                                            جديد
                                        </Choice>
                                    </div>
                                    {form.data.tenant_mode === 'existing' ? (
                                        <div className="mt-2">
                                            <PropertySelect
                                                properties={tenants}
                                                value={form.data.tenant_id}
                                                onChange={pickTenant}
                                                optionLabel={tenantLabel}
                                                searchPlaceholder="ابحث باسم المستأجر أو الهاتف"
                                                emptyLabel="اختر المستأجر"
                                                placeholder="اختر المستأجر"
                                            />
                                        </div>
                                    ) : null}
                                </Field>
                            )}
                        </div>
                    </section>
                )}
                {!editing && form.data.tenant_mode === 'new' ? (
                    <div className="space-y-4 rounded-2xl border border-sand-deep p-4">
                        <p className="text-sm font-semibold text-muted">بيانات المستأجر الجديد</p>
                        <Field label="النوع" required error={form.errors['tenant.kind']}>
                            <div className="flex flex-wrap gap-2">
                                {kinds.map((kind) => (
                                    <Choice key={kind.value} name="tenant_kind" checked={form.data.tenant.kind === kind.value} onChange={() => setTenant('kind', kind.value)}>
                                        {kind.label}
                                    </Choice>
                                ))}
                            </div>
                        </Field>
                        {form.data.tenant.kind === 'person' ? (
                            <Field label="رفع الهوية الإماراتية" error={idError}>
                                <input
                                    id="lease-emirates-id"
                                    type="file"
                                    accept=".pdf,image/jpeg,image/png,image/webp,application/pdf"
                                    className={input}
                                    disabled={idReading}
                                    onChange={readIdentity}
                                />
                                <p className="mt-1.5 text-sm text-muted">
                                    {idReading ? 'جارٍ قراءة الهوية…' : 'تُقرأ الهوية الصالحة فقط، وتُعبأ الاسم ورقم الهوية والجنسية.'}
                                </p>
                                {idNote ? <p className="mt-1.5 text-sm font-medium text-pine">{idNote}</p> : null}
                            </Field>
                        ) : null}
                        <div className="grid gap-4 md:grid-cols-2">
                            <Field label="الاسم" required error={form.errors['tenant.name']}>
                                <input className={input} value={form.data.tenant.name} onChange={(event) => setTenant('name', event.target.value)} />
                            </Field>
                            {form.data.tenant.kind === 'company' ? (
                                <>
                                    <Field label="الاسم التجاري" required error={form.errors['tenant.trade_name']}>
                                        <input className={input} value={form.data.tenant.trade_name} onChange={(event) => setTenant('trade_name', event.target.value)} />
                                    </Field>
                                    <Field label="رقم الرخصة" required error={form.errors['tenant.license_number']}>
                                        <input dir="ltr" className={`${input} text-end`} value={form.data.tenant.license_number} onChange={(event) => setTenant('license_number', event.target.value)} />
                                    </Field>
                                </>
                            ) : (
                                <Field label="رقم الهوية" required error={form.errors['tenant.national_id']}>
                                    <EmiratesIdInput value={form.data.tenant.national_id} onChange={(value) => setTenant('national_id', value)} />
                                </Field>
                            )}
                            <Field label="الجنسية" required error={form.errors['tenant.nationality']}>
                                <PropertySelect
                                    properties={nationalities}
                                    value={form.data.tenant.nationality}
                                    onChange={(id) => setTenant('nationality', id)}
                                    placeholder="اختر الجنسية"
                                    searchPlaceholder="ابحث عن الجنسية"
                                    emptyLabel="اختر الجنسية"
                                />
                            </Field>
                            <Field label="الرقم الموحد" error={form.errors['tenant.unified_number']}>
                                <input dir="ltr" className={`${input} text-end`} value={form.data.tenant.unified_number} onChange={(event) => setTenant('unified_number', event.target.value)} />
                            </Field>
                            <Field label="الهاتف" required error={form.errors['tenant.phone']}>
                                <input dir="ltr" className={`${input} text-end`} value={form.data.tenant.phone} onChange={(event) => setTenant('phone', event.target.value)} />
                            </Field>
                            <Field label="البريد الإلكتروني" error={form.errors['tenant.email']}>
                                <input dir="ltr" className={`${input} text-end`} value={form.data.tenant.email} onChange={(event) => setTenant('email', event.target.value)} />
                            </Field>
                        </div>
                        <Field label="ملاحظات المستأجر" error={form.errors['tenant.notes']}>
                            <textarea className={input} rows="2" value={form.data.tenant.notes} onChange={(event) => setTenant('notes', event.target.value)} />
                        </Field>
                    </div>
                ) : null}
                <section className="space-y-3 border-t border-sand-deep/80 pt-3">
                    <h2 className="text-sm font-semibold text-muted">مدة العقد</h2>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="تاريخ البداية" required error={form.errors.start_date}>
                        <input
                            type="date"
                            className={input}
                            disabled={locked}
                            value={form.data.start_date}
                            onChange={(event) => {
                                const start = event.target.value;
                                const end = endDateFromStart(start);
                                form.setData({
                                    ...form.data,
                                    start_date: start,
                                    end_date: end || form.data.end_date,
                                });
                            }}
                        />
                    </Field>
                    <Field label="تاريخ النهاية" required error={form.errors.end_date}>
                        <input type="date" className={input} disabled={locked} value={form.data.end_date} onChange={(event) => form.setData('end_date', event.target.value)} />
                    </Field>
                </div>
                </section>
                <section className="space-y-3 border-t border-sand-deep/80 pt-3">
                    <h2 className="text-sm font-semibold text-muted">الإيجار</h2>
                <div className="grid gap-4 md:grid-cols-3">
                <Field label="الإيجار السنوي" required error={form.errors.annual_rent}>
                    <AmountInput disabled={locked} value={form.data.annual_rent} onChange={(value) => form.setData('annual_rent', value)} />
                </Field>
                <Field label="عدد الدفعات" required error={form.errors.payment_count}>
                    <select className={input} disabled={locked} value={form.data.payment_count} onChange={(event) => form.setData('payment_count', event.target.value)}>
                        {Array.from({ length: 12 }, (_, index) => index + 1).map((count) => (
                            <option key={count} value={count}>{count}</option>
                        ))}
                    </select>
                </Field>
                <Field label="يوم الاستحقاق" required error={form.errors.due_day}>
                    <select className={input} disabled={locked} value={form.data.due_day} onChange={(event) => form.setData('due_day', event.target.value)}>
                        {days.map((day) => (
                            <option key={day} value={day}>يوم {day}</option>
                        ))}
                    </select>
                </Field>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                <Field label="رقم العقد" error={form.errors.contract_number}>
                    <input className={input} value={form.data.contract_number} onChange={(event) => form.setData('contract_number', event.target.value)} />
                </Field>
                {editing ? (
                    <Field label="الهاتف" required error={form.errors.tenant_phone}>
                        <input dir="ltr" className={`${input} text-end`} value={form.data.tenant_phone} onChange={(event) => form.setData('tenant_phone', event.target.value)} />
                    </Field>
                ) : null}
                </div>
                </section>
                {!locked ? (
                    <section className="space-y-3 border-t border-sand-deep/80 pt-3">
                        <h2 className="text-sm font-semibold text-muted">طريقة الدفع</h2>
                        <div className="flex flex-wrap gap-2">
                            <Choice name="instrument" checked={form.data.instrument === 'later'} onChange={() => form.setData('instrument', 'later')}>
                                عند الاستحقاق
                            </Choice>
                            <Choice name="instrument" checked={form.data.instrument === 'checks'} onChange={() => form.setData('instrument', 'checks')}>
                                شيكات مع العقد
                            </Choice>
                        </div>
                        {form.errors.instrument ? <p className="text-sm font-medium text-clay">{form.errors.instrument}</p> : null}
                    </section>
                ) : null}
                {!locked && form.data.instrument === 'checks' ? (
                    <ContractChecks
                        checks={form.data.checks}
                        banks={banks}
                        errors={form.errors}
                        onChange={(index, key, value) => form.setData('checks', form.data.checks.map((check, item) => (item === index ? { ...check, [key]: value } : check)))}
                    />
                ) : null}
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="2" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <div className="flex gap-3">
                    <button className={btn} disabled={form.processing || (!editing && units.length === 0)}>
                        {form.processing ? 'جارٍ الحفظ…' : 'حفظ'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
