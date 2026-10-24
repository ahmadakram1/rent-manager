import { Link, useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import AmountInput from '../../Components/AmountInput';
import ContractChecks from '../../Components/ContractChecks';
import EmiratesIdInput from '../../Components/EmiratesIdInput';
import Field from '../../Components/Field';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { displayEmiratesId } from '../../lib/emiratesId';
import { endDateFromStart, paymentPlan } from '../../lib/leaseDates';
import { formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, btnLight, card, input } from '../../lib/ui';

export default function Review({ token, draft, review, property_kinds, unit_kinds, tenant_kinds, emirates, nationalities = [], banks = [] }) {
    const locked = review.mode !== 'create';
    const form = useForm({
        token,
        tenant_choice: review.mode !== 'create' ? 'link' : review.tenant_match ? '' : 'create',
        tenant: { ...draft.tenant, national_id: displayEmiratesId(draft.tenant?.national_id || '') },
        property: { ...draft.property },
        unit: { ...draft.unit },
        lease: { ...draft.lease, annual_rent: formatAmountInput(draft.lease?.annual_rent ?? '') },
        instrument: 'later',
        checks: [],
    });

    useEffect(() => {
        if (locked || form.data.instrument !== 'checks') {
            return;
        }

        const plan = paymentPlan(form.data.lease.start_date, form.data.lease.due_day, plainAmount(form.data.lease.annual_rent), form.data.lease.payment_count);
        form.setData('checks', plan.map((row, index) => ({
            number: form.data.checks[index]?.number || '',
            bank: form.data.checks[index]?.bank || '',
            amount: formatAmountInput(row.amount),
            due_on: row.due_on,
        })));
    }, [locked, form.data.instrument, form.data.lease.start_date, form.data.lease.due_day, form.data.lease.annual_rent, form.data.lease.payment_count]);

    const days = Array.from({ length: 28 }, (_, index) => index + 1);
    const needsChoice = review.mode === 'create' && review.tenant_match;
    const identityMatch = review.tenant_match?.strength === 'identity';

    const submit = (event) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            instrument: locked ? 'later' : data.instrument,
            checks: !locked && data.instrument === 'checks'
                ? data.checks.map((check) => ({ ...check, amount: plainAmount(check.amount) }))
                : [],
            lease: {
                ...data.lease,
                annual_rent: plainAmount(data.lease.annual_rent),
            },
        }));
        form.post('/leases/import/confirm');
    };

    const installment = (annual, count) => {
        const parts = Math.min(12, Math.max(1, Number(count) || 1));
        const cents = Math.round(Number(String(annual).replace(/,/g, '')) * 100);
        if (!Number.isFinite(cents) || cents <= 0) {
            return '';
        }

        return (Math.floor(cents / parts) / 100).toFixed(2);
    };

    const set = (group, key, value) => {
        if (group !== 'lease') {
            form.setData(group, { ...form.data[group], [key]: value });
            return;
        }

        const lease = { ...form.data.lease, [key]: key === 'annual_rent' ? formatAmountInput(value) : value };
        if (key === 'start_date') {
            const end = endDateFromStart(value);
            if (end) {
                lease.end_date = end;
            }
        }
        if (key === 'annual_rent' || key === 'payment_count') {
            lease.monthly_rent = installment(lease.annual_rent, lease.payment_count);
        }
        form.setData('lease', lease);
    };

    return (
        <AppLayout title="مراجعة العقد">
            <form onSubmit={submit} className="space-y-5">
                <section className={card}>
                    <p className="text-sm text-muted">رقم العقد</p>
                    <p className="font-extrabold text-lg md:text-2xl" dir="ltr">
                        {review.contract_number}
                    </p>
                    <p className="help mt-3">لا يُحفظ شيء حتى تضغط التأكيد. يُعاد فحص المستأجر والوحدة والعقد لحظة الحفظ.</p>
                </section>

                {review.blockers.length > 0 ? (
                    <section className="rounded-3xl bg-white p-5 font-bold text-clay ring-1 ring-clay/20">
                        {review.blockers.map((message) => (
                            <p key={message}>{message}</p>
                        ))}
                    </section>
                ) : null}

                {review.fields?.length > 0 ? (
                    <section className={`${card} space-y-2`}>
                        <p className="font-semibold">نتيجة الفحص</p>
                        {review.fields.map((field) => (
                            <p key={field.key} className={field.state === 'valid' ? 'text-pine' : 'text-clay'}>
                                {field.state === 'valid' ? 'مكتمل' : field.state === 'warning' ? 'تنبيه' : field.state === 'invalid' ? 'غير صالح' : 'ناقص'}
                                {' — '}
                                {field.label}
                                {field.detail ? ` — ${field.detail}` : ''}
                            </p>
                        ))}
                    </section>
                ) : null}

                {review.notices.length > 0 ? (
                    <section className="space-y-2 rounded-3xl bg-mist p-5 font-bold text-pine">
                        {review.notices.map((message) => (
                            <p key={message}>{message}</p>
                        ))}
                    </section>
                ) : null}

                {needsChoice ? (
                    <section className={`${card} space-y-3`}>
                        <p className="font-extrabold text-base md:text-xl">المستأجر موجود <span className="text-clay" aria-hidden="true">*</span></p>
                        <p>
                            «{review.tenant_match.name}»
                            {review.tenant_match.national_id ? (
                                <>
                                    {' — هوية '}
                                    <span dir="ltr">{displayEmiratesId(review.tenant_match.national_id)}</span>
                                </>
                            ) : null}
                            {review.tenant_match.phone ? ` — ${review.tenant_match.phone}` : ''}
                        </p>
                        <p className="help">
                            {review.tenant_match.places.length > 0
                                ? `عقوده: ${review.tenant_match.places.join('، ')}`
                                : 'لا يوجد له عقد ساري الآن.'}
                        </p>
                        {identityMatch ? (
                            <label className="flex items-start gap-3 font-bold">
                                <input
                                    type="checkbox"
                                    className="mt-1"
                                    checked={form.data.tenant_choice === 'link'}
                                    onChange={(event) => form.setData('tenant_choice', event.target.checked ? 'link' : '')}
                                />
                                أضفه على هذه الوحدة. لن يُنشأ مستأجر مكرر، وستبقى بياناته المحفوظة كما هي.
                            </label>
                        ) : (
                            <div className="space-y-2 font-bold">
                                <label className="flex items-center gap-3">
                                    <input
                                        type="radio"
                                        checked={form.data.tenant_choice === 'link'}
                                        onChange={() => form.setData('tenant_choice', 'link')}
                                    />
                                    استخدم المستأجر الموجود وأضفه على هذه الوحدة
                                </label>
                                <label className="flex items-center gap-3">
                                    <input
                                        type="radio"
                                        checked={form.data.tenant_choice === 'create'}
                                        onChange={() => form.setData('tenant_choice', 'create')}
                                    />
                                    هذا شخص آخر، أنشئ مستأجرًا جديدًا
                                </label>
                            </div>
                        )}
                        {form.errors.tenant_choice ? <p className="font-bold text-clay">{form.errors.tenant_choice}</p> : null}
                    </section>
                ) : null}

                <div className="grid gap-5 xl:grid-cols-2">
                <section className={`${card} space-y-4`}>
                    <h2 className="font-extrabold text-lg md:text-2xl">المستأجر</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                    <Field label="الاسم" required error={form.errors['tenant.name']}>
                        <input className={input} disabled={locked} value={form.data.tenant.name} onChange={(event) => set('tenant', 'name', event.target.value)} />
                    </Field>
                    <Field label="النوع" required error={form.errors['tenant.kind']}>
                        <select className={input} disabled={locked} value={form.data.tenant.kind} onChange={(event) => set('tenant', 'kind', event.target.value)}>
                            {tenant_kinds.map((kind) => (
                                <option key={kind.value} value={kind.value}>
                                    {kind.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="الهاتف" required error={form.errors['tenant.phone']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.tenant.phone} onChange={(event) => set('tenant', 'phone', event.target.value)} />
                        </Field>
                        <Field label="البريد" error={form.errors['tenant.email']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.tenant.email} onChange={(event) => set('tenant', 'email', event.target.value)} />
                        </Field>
                    </div>
                    {form.data.tenant.kind === 'company' ? (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="الاسم التجاري" required error={form.errors['tenant.trade_name']}>
                                <input className={input} disabled={locked} value={form.data.tenant.trade_name} onChange={(event) => set('tenant', 'trade_name', event.target.value)} />
                            </Field>
                            <Field label="رقم الرخصة" required error={form.errors['tenant.license_number']}>
                                <input dir="ltr" className={input} disabled={locked} value={form.data.tenant.license_number} onChange={(event) => set('tenant', 'license_number', event.target.value)} />
                            </Field>
                        </div>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="رقم الهوية" required error={form.errors['tenant.national_id']}>
                            <EmiratesIdInput className={input} disabled={locked} value={form.data.tenant.national_id} onChange={(value) => set('tenant', 'national_id', value)} />
                        </Field>
                        </div>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="الجنسية" required error={form.errors['tenant.nationality']}>
                            <PropertySelect
                                properties={nationalities}
                                value={form.data.tenant.nationality || ''}
                                disabled={locked}
                                onChange={(id) => set('tenant', 'nationality', id)}
                                placeholder="اختر الجنسية"
                                searchPlaceholder="ابحث عن الجنسية"
                                emptyLabel="اختر الجنسية"
                            />
                        </Field>
                        <Field label="الرقم الموحد" error={form.errors['tenant.unified_number']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.tenant.unified_number || ''} onChange={(event) => set('tenant', 'unified_number', event.target.value)} />
                        </Field>
                    </div>
                    <Field label="ملاحظات" error={form.errors['tenant.notes']}>
                        <textarea className={input} rows={2} disabled={locked} value={form.data.tenant.notes} onChange={(event) => set('tenant', 'notes', event.target.value)} />
                    </Field>
                </section>

                <section className={`${card} space-y-4`}>
                    <h2 className="font-extrabold text-lg md:text-2xl">العقار</h2>
                    <div className="grid gap-4 md:grid-cols-2">
                    <Field label="الاسم" required error={form.errors['property.name']}>
                        <input className={input} disabled={locked} value={form.data.property.name} onChange={(event) => set('property', 'name', event.target.value)} />
                    </Field>
                    <Field label="النوع" required error={form.errors['property.kind']}>
                        <select className={input} disabled={locked} value={form.data.property.kind} onChange={(event) => set('property', 'kind', event.target.value)}>
                            {property_kinds.map((kind) => (
                                <option key={kind.value} value={kind.value}>
                                    {kind.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <Field label="الإمارة" required error={form.errors['property.emirate']}>
                            <select className={input} disabled={locked} value={form.data.property.emirate} onChange={(event) => set('property', 'emirate', event.target.value)}>
                                <option value="">اختر الإمارة</option>
                                {emirates.map((emirate) => (
                                    <option key={emirate.value} value={emirate.value}>
                                        {emirate.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="المدينة" required error={form.errors['property.city']}>
                            <input className={input} disabled={locked} value={form.data.property.city} onChange={(event) => set('property', 'city', event.target.value)} />
                        </Field>
                        <Field label="المنطقة" required error={form.errors['property.area']}>
                            <input className={input} disabled={locked} value={form.data.property.area} onChange={(event) => set('property', 'area', event.target.value)} />
                        </Field>
                        <Field label="رقم القسيمة" required error={form.errors['property.plot_number']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.property.plot_number} onChange={(event) => set('property', 'plot_number', event.target.value)} />
                        </Field>
                        <Field label="عنوان القسيمة" error={form.errors['property.plot_address']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.property.plot_address || ''} onChange={(event) => set('property', 'plot_address', event.target.value)} />
                        </Field>
                        <Field label="رقم العقار" error={form.errors['property.property_number']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.property.property_number || ''} onChange={(event) => set('property', 'property_number', event.target.value)} />
                        </Field>
                        <Field label="القطاع" error={form.errors['property.sector']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.property.sector || ''} onChange={(event) => set('property', 'sector', event.target.value)} />
                        </Field>
                        <Field label="البلدية" error={form.errors['property.municipality']}>
                            <input className={input} disabled={locked} value={form.data.property.municipality || ''} onChange={(event) => set('property', 'municipality', event.target.value)} />
                        </Field>
                        <Field label="سند الملكية" error={form.errors['property.deed_number']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.property.deed_number || ''} onChange={(event) => set('property', 'deed_number', event.target.value)} />
                        </Field>
                        <Field label="تاريخ السند" error={form.errors['property.deed_date']}>
                            <input type="date" className={input} disabled={locked} value={form.data.property.deed_date || ''} onChange={(event) => set('property', 'deed_date', event.target.value)} />
                        </Field>
                    </div>
                    <Field label="العنوان" error={form.errors['property.address']}>
                        <input className={input} disabled={locked} value={form.data.property.address} onChange={(event) => set('property', 'address', event.target.value)} />
                    </Field>
                    <Field label="ملاحظات" error={form.errors['property.notes']}>
                        <textarea className={input} rows={3} disabled={locked} value={form.data.property.notes} onChange={(event) => set('property', 'notes', event.target.value)} />
                    </Field>
                </section>
                </div>

                <section className={`${card} space-y-4`}>
                    <h2 className="font-extrabold text-lg md:text-2xl">الوحدة والعقد</h2>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="الوحدة" required error={form.errors['unit.label']}>
                            <input className={input} disabled={locked} value={form.data.unit.label} onChange={(event) => set('unit', 'label', event.target.value)} />
                        </Field>
                        <Field label="الطابق" error={form.errors['unit.floor']}>
                            <input className={input} disabled={locked} value={form.data.unit.floor || ''} onChange={(event) => set('unit', 'floor', event.target.value)} />
                        </Field>
                        <Field label="رقم العداد" error={form.errors['unit.premise_number']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.unit.premise_number || ''} onChange={(event) => set('unit', 'premise_number', event.target.value)} />
                        </Field>
                        <Field label="عدد الغرف" error={form.errors['unit.rooms']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.unit.rooms || ''} onChange={(event) => set('unit', 'rooms', event.target.value)} />
                        </Field>
                        <Field label="المساحة م²" error={form.errors['unit.area_sqm']}>
                            <input dir="ltr" className={input} disabled={locked} value={form.data.unit.area_sqm || ''} onChange={(event) => set('unit', 'area_sqm', event.target.value)} />
                        </Field>
                        <Field label="نوع الوحدة" required error={form.errors['unit.kind']}>
                            <select className={input} disabled={locked} value={form.data.unit.kind} onChange={(event) => set('unit', 'kind', event.target.value)}>
                                {unit_kinds.map((kind) => (
                                    <option key={kind.value} value={kind.value}>
                                        {kind.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <Field label="تاريخ البداية" required error={form.errors['lease.start_date']}>
                            <input type="date" className={input} disabled={locked} value={form.data.lease.start_date} onChange={(event) => set('lease', 'start_date', event.target.value)} />
                        </Field>
                        <Field label="تاريخ النهاية" required error={form.errors['lease.end_date']}>
                            <input type="date" className={input} disabled={locked} value={form.data.lease.end_date} onChange={(event) => set('lease', 'end_date', event.target.value)} />
                        </Field>
                        <Field label="يوم الاستحقاق" required error={form.errors['lease.due_day']}>
                            <select className={input} disabled={locked} value={form.data.lease.due_day} onChange={(event) => set('lease', 'due_day', event.target.value)}>
                                {days.map((day) => (
                                    <option key={day} value={day}>
                                        {day}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="الإيجار السنوي" required error={form.errors['lease.annual_rent']}>
                            <AmountInput disabled={locked} value={form.data.lease.annual_rent || ''} onChange={(value) => set('lease', 'annual_rent', value)} />
                        </Field>
                        <Field label="عدد الدفعات" required error={form.errors['lease.payment_count']}>
                            <select className={input} disabled={locked} value={form.data.lease.payment_count || 1} onChange={(event) => set('lease', 'payment_count', event.target.value)}>
                                {Array.from({ length: 12 }, (_, index) => index + 1).map((count) => (
                                    <option key={count} value={count}>
                                        {count}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="قيمة الدفعة" required error={form.errors['lease.monthly_rent']}>
                            <input dir="ltr" className={`${input} text-end`} disabled value={form.data.lease.monthly_rent || ''} readOnly />
                        </Field>
                    </div>
                    <p className="help">الإيجار السنوي يُقسَّم على عدد الدفعات من ١ إلى ١٢. آخر دفعة تأخذ فرق التقريب.</p>
                    {!locked ? (
                        <Field label="طريقة الدفعات" required error={form.errors.instrument}>
                            <div className="grid gap-2 sm:grid-cols-2">
                                <label className="rounded-xl border border-sand-deep p-3 font-extrabold">
                                    <input type="radio" className="ms-2" checked={form.data.instrument === 'later'} onChange={() => form.setData('instrument', 'later')} />
                                    تحصيل عند الاستحقاق
                                </label>
                                <label className="rounded-xl border border-sand-deep p-3 font-extrabold">
                                    <input type="radio" className="ms-2" checked={form.data.instrument === 'checks'} onChange={() => form.setData('instrument', 'checks')} />
                                    شيكات مع العقد
                                </label>
                            </div>
                        </Field>
                    ) : null}
                    {!locked && form.data.instrument === 'checks' ? (
                        <ContractChecks
                            checks={form.data.checks}
                            banks={banks}
                            errors={form.errors}
                            onChange={(index, key, value) => form.setData('checks', form.data.checks.map((check, item) => (item === index ? { ...check, [key]: value } : check)))}
                        />
                    ) : null}
                    <div className="grid gap-4 md:grid-cols-2">
                    <Field label="ملاحظات العقد" error={form.errors['lease.notes']}>
                        <textarea className={input} rows={3} disabled={locked} value={form.data.lease.notes} onChange={(event) => set('lease', 'notes', event.target.value)} />
                    </Field>
                    <Field label="ملاحظات الوحدة" error={form.errors['unit.notes']}>
                        <textarea className={input} rows={2} disabled={locked} value={form.data.unit.notes} onChange={(event) => set('unit', 'notes', event.target.value)} />
                    </Field>
                    </div>
                </section>

                <div className="flex flex-wrap gap-3">
                    {review.mode === 'blocked' ? null : (
                        <button className={btn} disabled={form.processing || (needsChoice && form.data.tenant_choice === '')}>
                            {review.mode === 'attach' ? 'إرفاق الملف بالعقد الموجود' : 'تأكيد وحفظ'}
                        </button>
                    )}
                    <Link href="/leases/import" className={btnLight}>
                        رفع ملف آخر
                    </Link>
                </div>
            </form>
        </AppLayout>
    );
}
