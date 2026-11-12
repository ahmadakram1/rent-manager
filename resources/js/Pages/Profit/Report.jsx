import Field from '../../Components/Field';
import FileShare from '../../Components/FileShare';
import Money from '../../Components/Money';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { useListFilters } from '../../lib/listFilter';
import { btn, btnOutline, input } from '../../lib/ui';

function Line({ label, hint, value, deduct = false }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-sand-deep px-4 py-3">
            <div className="min-w-0">
                <p className="font-semibold">{label}</p>
                <p className="help">{hint}</p>
            </div>
            <p className={`text-lg font-semibold ${deduct ? 'text-clay' : ''}`} dir="ltr">
                {deduct ? '− ' : ''}
                <Money value={value} />
            </p>
        </div>
    );
}

function Pair({ label, value, deduct = false, strong = false }) {
    return (
        <span className="inline-flex max-w-full items-baseline gap-1.5">
            <span className="text-sm font-medium text-ink">{label}</span>
            <span
                className={`whitespace-nowrap font-semibold ${deduct ? 'text-clay' : 'text-ink'} ${strong ? 'text-base' : 'text-sm'}`}
                dir="ltr"
            >
                {deduct ? '− ' : ''}
                <Money value={value} />
            </span>
        </span>
    );
}

function Lines({ rows, empty, dated = false }) {
    if (rows.length === 0) {
        return <p className="text-sm text-ink">{empty}</p>;
    }

    return (
        <ul className="space-y-2">
            {rows.map((line) => (
                <li key={line.id} className="flex max-w-full flex-wrap items-baseline gap-x-2 gap-y-1 text-sm text-ink">
                    <span className="min-w-0 break-words">
                        {dated ? `${formatDate(line.date)} — ` : ''}
                        {line.title}
                    </span>
                    <span className="whitespace-nowrap font-semibold" dir="ltr">
                        <Money value={line.amount} />
                    </span>
                </li>
            ))}
        </ul>
    );
}

function PrintPdf({ href, name, disabled }) {
    const className = `${btn} w-full shrink-0 gap-2 whitespace-nowrap px-5 py-2.5 text-base shadow-md sm:w-auto`;
    const body = (
        <>
            <svg viewBox="0 0 20 20" className="size-5 shrink-0" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                <path d="M10 3.5v8.2" strokeLinecap="round" />
                <path d="M6.8 9.2 10 12.4l3.2-3.2" strokeLinecap="round" strokeLinejoin="round" />
                <path d="M4.5 14.2v1.3c0 .6.4 1 1 1h9c.6 0 1-.4 1-1v-1.3" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
            حفظ PDF
        </>
    );

    if (disabled) {
        return (
            <button type="button" className={className} disabled>
                {body}
            </button>
        );
    }

    return (
        <FileShare href={href} name={name} className={className}>
            {body}
        </FileShare>
    );
}

function PropertyCard({ row }) {
    return (
        <details className="group min-w-0 overflow-hidden rounded-2xl border border-sand-deep/80 bg-paper">
            <summary className="flex w-full min-w-0 cursor-pointer list-none items-start gap-3 bg-mist px-4 py-3 [&::-webkit-details-marker]:hidden">
                <svg viewBox="0 0 20 20" className="mt-1 size-5 shrink-0 text-pine transition group-open:rotate-180" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                    <path d="M5 7.5 10 12.5 15 7.5" strokeLinecap="round" strokeLinejoin="round" />
                </svg>
                <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-5 gap-y-2">
                    <span className="min-w-0 max-w-full break-words text-base font-semibold leading-snug text-ink">{row.name}</span>
                    <Pair label="الدخل" value={row.income} />
                    <Pair label="المصروفات" value={row.expenses} deduct />
                    <Pair label="الصافي" value={row.net} strong />
                </span>
            </summary>
            <div className="space-y-4 border-t border-sand-deep px-4 py-4">
                <section className="min-w-0">
                    <h3 className="mb-2 text-sm font-semibold text-ink">المصروفات</h3>
                    <Lines rows={row.expense_lines} empty="لا مصروفات" dated />
                </section>
                <section className="min-w-0">
                    <h3 className="mb-2 text-sm font-semibold text-ink">عقود الخدمة المسددة</h3>
                    <Lines rows={row.service_lines} empty="لا عقود" />
                </section>
            </div>
        </details>
    );
}

export default function Report({ from, to, rows = [], totals = null, range_error = null, summary }) {
    const [values, update] = useListFilters('/profit-report', {
        from: from || '',
        to: to || '',
        summary_property: summary?.property || '',
        summary_unit: summary?.unit || '',
        summary_year: summary?.year || '',
        summary_from: summary?.from || '',
        summary_to: summary?.to || '',
    });
    const invalidOrder = values.from !== '' && values.to !== '' && values.from > values.to;
    const error = invalidOrder ? 'تاريخ «من» يجب أن يكون قبل تاريخ «إلى» أو في اليوم نفسه.' : range_error;
    const ready = Boolean(totals) && !error;
    const query = `from=${encodeURIComponent(values.from || '')}&to=${encodeURIComponent(values.to || '')}`;
    const printHref = `/profit-report/print?${query}`;
    const pdfHref = `/profit-report/pdf?${query}`;
    const pdfName = `profit-report-${values.from || 'from'}-${values.to || 'to'}.pdf`;

    return (
        <AppLayout title="تقرير الربح">
            {summary ? (
                <section className="mb-8">
                    <h2 className="mb-3 text-lg font-semibold">صافي الربح</h2>
                    <div className="mb-4 grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        <div className="block min-w-0">
                            <span className="mb-1.5 block text-sm font-medium">العقار</span>
                            <PropertySelect
                                properties={summary.properties}
                                value={values.summary_property}
                                onChange={(id) => update({ summary_property: id, summary_unit: '' })}
                                emptyLabel="كل العقارات"
                                placeholder="كل العقارات"
                            />
                        </div>
                        <div className="block min-w-0">
                            <span className="mb-1.5 block text-sm font-medium">الوحدة</span>
                            <PropertySelect
                                properties={summary.units}
                                value={values.summary_unit}
                                disabled={!values.summary_property}
                                onChange={(id) => update({ summary_unit: id })}
                                optionLabel={(item) => item.label}
                                searchPlaceholder="ابحث عن وحدة"
                                emptyLabel={values.summary_property ? 'كل الوحدات' : 'اختر العقار أولاً'}
                                placeholder={values.summary_property ? 'كل الوحدات' : 'اختر العقار أولاً'}
                            />
                        </div>
                        <label className="block min-w-0">
                            <span className="mb-1.5 block text-sm font-medium">السنة</span>
                            <select className={input} value={values.summary_year || ''} onChange={(event) => update({ summary_year: event.target.value })}>
                                {summary.years.map((item) => (
                                    <option key={item} value={item}>{item}</option>
                                ))}
                            </select>
                        </label>
                        <label className="block min-w-0">
                            <span className="mb-1.5 block text-sm font-medium">من شهر</span>
                            <select className={input} value={values.summary_from || ''} onChange={(event) => update({ summary_from: event.target.value })}>
                                {summary.months.map((item) => (
                                    <option key={item.value} value={item.value}>{item.label}</option>
                                ))}
                            </select>
                        </label>
                        <label className="block min-w-0 sm:col-span-2 xl:col-span-1">
                            <span className="mb-1.5 block text-sm font-medium">إلى شهر</span>
                            <select className={input} value={values.summary_to || ''} onChange={(event) => update({ summary_to: event.target.value })}>
                                {summary.months.map((item) => (
                                    <option key={`to-${item.value}`} value={item.value}>{item.label}</option>
                                ))}
                            </select>
                        </label>
                    </div>
                    <p className="help mb-3">الأشهر داخل السنة المختارة. البطاقة الأولى لهذه الفترة، والثانية للسنة كاملة.</p>
                    <div className="grid gap-4 xl:grid-cols-2">
                        {[
                            { title: summary.period_title, label: summary.period_label, income: summary.month_income, expenses: summary.month_expenses, services: summary.month_services, net: summary.month_net },
                            { title: 'صافي الربح السنوي', label: summary.year_label, income: summary.year_income, expenses: summary.year_expenses, services: summary.year_services, net: summary.year_net },
                        ].map((period) => (
                            <article key={period.title} className="min-w-0 overflow-hidden rounded-2xl border border-sand-deep/80 bg-paper">
                                <header className="bg-pine px-4 py-4 text-paper">
                                    <p className="text-lg font-semibold">{period.title}</p>
                                    {period.label ? <p className="mt-0.5 text-sm text-paper/80">{period.label}</p> : null}
                                    <p className="mt-1 max-w-full text-2xl font-semibold sm:text-3xl" dir="ltr">
                                        <Money value={period.net} />
                                    </p>
                                    <p className="mt-1 text-xs text-paper/70">الدخل − المصروفات − عقود الخدمات</p>
                                </header>
                                <Line label="الدخل" hint="النقد بتاريخ القبض، والشيك بعد صرفه" value={period.income} />
                                <Line label="المصروفات" hint="ما صُرف على العقار أو الوحدة" value={period.expenses} deduct />
                                <Line label="عقود الخدمات" hint={values.summary_unit ? 'على مستوى العقار، ولا تُخصم من وحدة واحدة' : 'المدفوع منها فقط'} value={period.services} deduct />
                            </article>
                        ))}
                    </div>
                </section>
            ) : null}
            <h2 className="mb-3 text-lg font-semibold">تفصيل الفترة</h2>
            <p className="help mb-4">الدخل − المصروفات − عقود الخدمة المسددة = الصافي. التواريخ شاملة.</p>
            <div className="mb-5 grid min-w-0 items-end gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                <div className="min-w-0">
                    <Field label="من">
                        <input
                            type="date"
                            className={`${input} min-w-0`}
                            value={values.from}
                            onChange={(event) => update({ from: event.target.value })}
                        />
                    </Field>
                </div>
                <div className="min-w-0">
                    <Field label="إلى">
                        <input
                            type="date"
                            className={`${input} min-w-0`}
                            value={values.to}
                            onChange={(event) => update({ to: event.target.value })}
                        />
                    </Field>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    {ready ? (
                        <a href={printHref} target="_blank" rel="noopener" className={btnOutline}>
                            طباعة
                        </a>
                    ) : (
                        <button type="button" className={btnOutline} disabled>
                            طباعة
                        </button>
                    )}
                    <PrintPdf href={pdfHref} name={pdfName} disabled={!ready} />
                </div>
            </div>
            {error ? <p className="mb-5 rounded-lg bg-white px-3 py-2 text-sm font-medium text-clay ring-1 ring-clay/20">{error}</p> : null}

            {ready ? (
                <div className="min-w-0 space-y-4">
                    {rows.length === 0 ? <p className="help">لا حركة في هذه الفترة.</p> : null}
                    {rows.map((row) => (
                        <PropertyCard key={row.id} row={row} />
                    ))}

                    <section className="min-w-0 overflow-hidden rounded-2xl border-2 border-pine bg-paper">
                        <header className="bg-pine px-4 py-3 text-paper">
                            <h2 className="text-lg font-semibold">المجموع</h2>
                        </header>
                        <div className="flex flex-wrap gap-x-6 gap-y-3 px-4 py-4">
                            <Pair label="الدخل" value={totals.income} />
                            <Pair label="المصروفات" value={totals.expenses} deduct />
                            <Pair label="عقود الخدمة المسددة" value={totals.services} deduct />
                        </div>
                        <div className="border-t border-sand-deep px-4 py-5">
                            <p className="text-base font-semibold text-ink">الصافي</p>
                            <p className="mt-1 text-start">
                                <span className="inline-block text-3xl font-semibold text-ink sm:text-4xl" dir="ltr">
                                    <Money value={totals.net} />
                                </span>
                            </p>
                            <p className="mt-1 text-sm text-ink">الدخل − المصروفات − عقود الخدمة المسددة</p>
                        </div>
                    </section>
                </div>
            ) : null}
        </AppLayout>
    );
}
