import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Pager from '../../Components/Pager';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { btn, btnOutline, card, input } from '../../lib/ui';

const statuses = [
    { value: '', label: 'كل الحالات' },
    { value: 'overdue', label: 'متأخر' },
    { value: 'due_today', label: 'مستحق اليوم' },
    { value: 'upcoming', label: 'قادم' },
    { value: 'completed', label: 'مكتمل' },
    { value: 'missing', label: 'بيانات ناقصة' },
];

const tone = {
    overdue: 'bg-white text-clay ring-1 ring-clay/30',
    due_today: 'bg-mist text-pine',
    upcoming: 'bg-sand text-ink',
    completed: 'bg-paper text-muted ring-1 ring-sand-deep',
    missing: 'bg-white text-clay ring-1 ring-clay/30',
};

function smsLink(phone, message) {
    const body = encodeURIComponent(message);
    const ios = /iPhone|iPad|iPod/i.test(navigator.userAgent);

    return ios ? `sms:${phone}&body=${body}` : `sms:${phone}?body=${body}`;
}

function whatsappLink(digits, message) {
    return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
}

function openLink(url, newTab) {
    if (!newTab) {
        window.location.href = url;
        return;
    }

    const opened = window.open(url, '_blank', 'noopener,noreferrer');
    if (!opened) {
        window.location.href = url;
    }
}

const emptyFilters = {
    q: '',
    contract: '',
    emirate: '',
    type: '',
    status: '',
    lease_status: '',
    expiry_from: '',
    expiry_to: '',
    reminder_from: '',
    reminder_to: '',
    priority: '',
    sort: 'expiry',
    dir: 'asc',
};

function activeFilterCount(values) {
    return Object.entries(values).filter(([key, value]) => {
        if (key === 'sort') {
            return value !== '' && value !== 'expiry';
        }
        if (key === 'dir') {
            return value !== '' && value !== 'asc';
        }

        return String(value).trim() !== '';
    }).length;
}

export default function Index({ reminders, filters, cards, emirates, types }) {
    const canEdit = usePage().props.auth.user?.can_edit;
    const [values, setValues] = useState({ ...emptyFilters, ...filters });
    const [open, setOpen] = useState(null);
    const [channel, setChannel] = useState(null);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [editing, setEditing] = useState(null);
    const [filtersOpen, setFiltersOpen] = useState(() => activeFilterCount(filters) > 0);
    const appliedFilters = activeFilterCount(values);

    const apply = (event) => {
        event?.preventDefault();
        router.get('/reminders', Object.fromEntries(Object.entries(values).filter(([, value]) => String(value).trim() !== '')), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const clear = () => {
        setValues(emptyFilters);
        router.get('/reminders', {}, { preserveScroll: true });
    };

    const openRemind = (row) => {
        setOpen(row);
        setChannel(null);
        setMessage(row.message);
        setError('');
    };

    const choose = (next) => {
        if (!open?.phone_valid) {
            setError('الهاتف ناقص أو غير صالح.');
            return;
        }
        setError('');
        setChannel(next);
    };

    const launch = () => {
        if (!open?.phone_valid || !open.tel) {
            setError('الهاتف ناقص أو غير صالح.');
            return;
        }
        if (channel !== 'call' && message.trim() === '') {
            setError('اكتب نص التذكير قبل الفتح.');
            return;
        }
        if (message.trim().length > 500) {
            setError('نص التذكير أطول من 500 حرف.');
            return;
        }

        const text = message.trim();
        const url = channel === 'call'
            ? `tel:${open.tel}`
            : channel === 'sms'
                ? smsLink(open.tel, text)
                : whatsappLink(open.whatsapp, text);

        openLink(url, channel === 'whatsapp');

        router.post(`/reminders/${open.id}/contacts`, { channel }, {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => setError(errors.phone || 'تعذر تسجيل محاولة التواصل.'),
        });
    };

    const saveEdit = (event) => {
        event.preventDefault();
        router.put(`/reminders/${editing.id}`, {
            reminder_on: editing.reminder_on,
            priority: editing.priority,
            notes: editing.notes,
        }, { preserveScroll: true, onSuccess: () => setEditing(null) });
    };

    return (
        <AppLayout title="التذكيرات">
            <section className="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
                {[
                    ['total', 'كل التذكيرات', ''],
                    ['due_today', 'مستحق اليوم', 'due_today'],
                    ['overdue', 'متأخر', 'overdue'],
                    ['upcoming', 'قادم', 'upcoming'],
                    ['completed', 'مكتمل', 'completed'],
                    ['missing', 'بيانات ناقصة', 'missing'],
                ].map(([key, label, status]) => {
                    const selected = values.status === status;

                    return (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={selected}
                            className={`${card} flex h-full min-w-0 flex-col justify-between gap-2 px-2.5 py-3 text-start sm:px-3 ${selected ? 'ring-2 ring-pine' : ''}`}
                            onClick={() => {
                                const next = { ...values, status };
                                setValues(next);
                                router.get('/reminders', Object.fromEntries(Object.entries(next).filter(([, value]) => String(value).trim() !== '')));
                            }}
                        >
                            <p className="text-xs leading-snug text-muted sm:text-sm">{label}</p>
                            <p className="text-xl font-semibold leading-none sm:text-2xl">{cards[key]}</p>
                        </button>
                    );
                })}
            </section>

            <section className={`${card} mb-4 p-0`}>
                <button
                    type="button"
                    className="flex w-full items-center justify-between gap-3 px-4 py-3 text-start"
                    aria-expanded={filtersOpen}
                    onClick={() => setFiltersOpen((current) => !current)}
                >
                    <span className="font-semibold">التصفية</span>
                    <span className="flex items-center gap-2 text-sm text-muted">
                        {appliedFilters > 0 ? <span className="rounded-full bg-mist px-2 py-0.5 text-pine">{appliedFilters}</span> : null}
                        <svg viewBox="0 0 20 20" className={`size-5 text-pine transition ${filtersOpen ? 'rotate-180' : ''}`} fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                            <path d="M5 7.5 10 12.5 15 7.5" strokeLinecap="round" strokeLinejoin="round" />
                        </svg>
                    </span>
                </button>
                {filtersOpen ? (
                    <form onSubmit={apply} className="grid grid-cols-1 gap-3 border-t border-sand-deep/80 p-4 md:grid-cols-2 xl:grid-cols-3 [&>*]:min-w-0">
                        <input className={input} value={values.q} onChange={(event) => setValues({ ...values, q: event.target.value })} placeholder="اسم المستأجر أو الهاتف" aria-label="بحث بالاسم أو الهاتف" />
                        <input className={input} value={values.contract} onChange={(event) => setValues({ ...values, contract: event.target.value })} placeholder="رقم العقد" aria-label="رقم العقد" />
                        <select className={input} value={values.emirate} onChange={(event) => setValues({ ...values, emirate: event.target.value })} aria-label="الإمارة">
                            <option value="">كل الإمارات</option>
                            {emirates.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
                        </select>
                        <select className={input} value={values.type} onChange={(event) => setValues({ ...values, type: event.target.value })} aria-label="نوع العقد">
                            <option value="">كل الأنواع</option>
                            {types.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
                        </select>
                        <select className={input} value={values.status} onChange={(event) => setValues({ ...values, status: event.target.value })} aria-label="حالة التذكير">
                            {statuses.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
                        </select>
                        <select className={input} value={values.lease_status} onChange={(event) => setValues({ ...values, lease_status: event.target.value })} aria-label="حالة العقد">
                            <option value="">كل العقود</option>
                            <option value="active">ساري</option>
                            <option value="ended">منتهي</option>
                        </select>
                        <label className="block min-w-0 text-xs text-muted">نهاية العقد من
                            <input type="date" className={`${input} mt-1 w-full min-w-0 max-w-full`} value={values.expiry_from} onChange={(event) => setValues({ ...values, expiry_from: event.target.value })} />
                        </label>
                        <label className="block min-w-0 text-xs text-muted">نهاية العقد إلى
                            <input type="date" className={`${input} mt-1 w-full min-w-0 max-w-full`} value={values.expiry_to} onChange={(event) => setValues({ ...values, expiry_to: event.target.value })} />
                        </label>
                        <label className="block min-w-0 text-xs text-muted">تاريخ التذكير من
                            <input type="date" className={`${input} mt-1 w-full min-w-0 max-w-full`} value={values.reminder_from} onChange={(event) => setValues({ ...values, reminder_from: event.target.value })} />
                        </label>
                        <label className="block min-w-0 text-xs text-muted">تاريخ التذكير إلى
                            <input type="date" className={`${input} mt-1 w-full min-w-0 max-w-full`} value={values.reminder_to} onChange={(event) => setValues({ ...values, reminder_to: event.target.value })} />
                        </label>
                        <select className={input} value={values.priority} onChange={(event) => setValues({ ...values, priority: event.target.value })} aria-label="الأولوية">
                            <option value="">كل الأولويات</option>
                            <option value="high">عالي</option>
                            <option value="normal">عادي</option>
                            <option value="low">منخفض</option>
                        </select>
                        <select className={input} value={values.sort} onChange={(event) => setValues({ ...values, sort: event.target.value })} aria-label="الترتيب">
                            <option value="expiry">ترتيب حسب نهاية العقد</option>
                            <option value="reminder">ترتيب حسب تاريخ التذكير</option>
                            <option value="priority">ترتيب حسب الأولوية</option>
                        </select>
                        <select className={input} value={values.dir} onChange={(event) => setValues({ ...values, dir: event.target.value })} aria-label="اتجاه الترتيب">
                            <option value="asc">تصاعدي</option>
                            <option value="desc">تنازلي</option>
                        </select>
                        <div className="flex flex-wrap gap-2 md:col-span-2 xl:col-span-3">
                            <button className={btn} type="submit">تطبيق التصفية</button>
                            <button className={btnOutline} type="button" onClick={clear}>مسح التصفية</button>
                        </div>
                    </form>
                ) : null}
            </section>

            {reminders.data.length === 0 ? <Empty title="لا توجد تذكيرات مطابقة." /> : (
                <ListTable
                    minWidth="920px"
                    columns={['المستأجر', 'الهاتف', 'العقد', 'ينتهي', 'المتبقي', 'الحالة', '']}
                    rows={reminders.data.map((row) => {
                        const status = row.status === 'missing'
                            ? <span className="block max-w-48 text-xs font-medium leading-5 text-clay">{row.status_label}</span>
                            : <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-medium ${tone[row.status] || tone.upcoming}`}>{row.status_label}</span>;
                        const actions = (
                            <>
                                <button type="button" className={btn} onClick={() => openRemind(row)}>تذكير</button>
                                {canEdit && row.fix_href ? (
                                    <Link href={row.fix_href} className={btnOutline}>تعديل</Link>
                                ) : canEdit ? (
                                    <button type="button" className={btnOutline} onClick={() => setEditing({ id: row.id, reminder_on: row.reminder_on, priority: row.priority, notes: row.notes })}>تعديل</button>
                                ) : null}
                            </>
                        );

                        return {
                            id: row.id,
                            primary: row.tenant,
                            secondary: row.phone || 'بدون هاتف',
                            details: [
                                { label: 'العقد', value: row.contract_number || 'بدون رقم' },
                                { label: 'ينتهي', value: formatDate(row.end_date) },
                                { label: 'المتبقي', value: `${row.days_remaining} يوم` },
                                { label: 'الحالة', value: status },
                            ],
                            actions,
                            cells: [
                                <span className="font-semibold">{row.tenant}</span>,
                                <span dir="ltr" className="inline-block">{row.phone || '—'}</span>,
                                row.contract_number || '—',
                                formatDate(row.end_date),
                                `${row.days_remaining} يوم`,
                                status,
                                <span className="inline-flex flex-wrap items-center gap-2">{actions}</span>,
                            ],
                        };
                    })}
                />
            )}
            <Pager page={reminders} />

            {open ? (
                <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-3 sm:items-center sm:p-6">
                    <div className="w-full max-w-md overflow-hidden rounded-2xl border border-sand-deep/80 bg-paper shadow-lg" role="dialog" aria-modal="true" aria-labelledby="remind-title">
                        <div className="flex items-start justify-between gap-4 border-b border-sand-deep/80 px-5 py-4">
                            <div className="min-w-0">
                                <p className="text-xs font-medium text-muted">تذكير</p>
                                <h2 id="remind-title" className="mt-1 break-words text-xl font-semibold leading-snug">{open.tenant}</h2>
                                <p dir="ltr" className="mt-2 text-end text-base font-medium text-ink">{open.phone || 'لا يوجد رقم'}</p>
                                <p className="mt-1 text-sm text-muted">
                                    {open.contract_number ? `عقد ${open.contract_number}` : 'بدون رقم عقد'}
                                    {' · '}
                                    {open.status_label}
                                    {' · '}
                                    ينتهي {formatDate(open.end_date)}
                                </p>
                            </div>
                            <button type="button" className="shrink-0 rounded-lg px-2 py-1 text-sm font-medium text-muted hover:bg-mist hover:text-ink" onClick={() => setOpen(null)}>
                                إغلاق
                            </button>
                        </div>
                        {error ? <p className="px-5 pt-4 text-sm font-medium text-clay">{error}</p> : null}
                        {channel === null ? (
                            <div className="grid gap-2 p-4">
                                {[
                                    ['call', 'اتصال', 'يفتح مكالمة على هذا الجهاز'],
                                    ['sms', 'رسالة نصية', 'يفتح الرسائل مع نص يمكن تعديله'],
                                    ['whatsapp', 'واتساب', 'يفتح واتساب مع النص، ولا يُرسل تلقائيًا'],
                                ].map(([key, label, hint]) => (
                                    <button key={key} type="button" className="rounded-xl border border-sand-deep bg-white px-4 py-3 text-start transition hover:bg-mist" onClick={() => choose(key)}>
                                        <span className="block text-base font-semibold text-ink">{label}</span>
                                        <span className="mt-0.5 block text-sm text-muted">{hint}</span>
                                    </button>
                                ))}
                            </div>
                        ) : (
                            <div className="space-y-4 p-4">
                                <p className="text-sm font-semibold text-ink">
                                    {channel === 'call' ? 'اتصال' : channel === 'sms' ? 'رسالة نصية' : 'واتساب'}
                                </p>
                                {channel === 'call' ? (
                                    <p className="text-sm leading-relaxed text-muted">سيفتح الاتصال على هذا الجهاز للرقم الظاهر. فتح التطبيق لا يعني أن المكالمة تمت.</p>
                                ) : (
                                    <label className="block text-sm text-muted" htmlFor="remind-message">
                                        نص التذكير
                                        <textarea id="remind-message" className={`${input} mt-1 min-h-32`} value={message} onChange={(event) => setMessage(event.target.value)} />
                                    </label>
                                )}
                                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                    <button type="button" className={btnOutline} onClick={() => setChannel(null)}>رجوع</button>
                                    <button type="button" className={btn} onClick={launch}>
                                        {channel === 'call' ? 'فتح الاتصال' : channel === 'sms' ? 'فتح الرسائل' : 'فتح واتساب'}
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            ) : null}

            {editing ? (
                <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-3 sm:items-center">
                    <form onSubmit={saveEdit} className={`${card} w-full max-w-lg space-y-3`} role="dialog" aria-modal="true">
                        <h2 className="text-lg font-semibold">تعديل التذكير</h2>
                        <label className="block text-sm">تاريخ التذكير
                            <input type="date" className={input} value={editing.reminder_on} onChange={(event) => setEditing({ ...editing, reminder_on: event.target.value })} required />
                        </label>
                        <label className="block text-sm">الأولوية
                            <select className={input} value={editing.priority} onChange={(event) => setEditing({ ...editing, priority: event.target.value })}>
                                <option value="high">عالي</option>
                                <option value="normal">عادي</option>
                                <option value="low">منخفض</option>
                            </select>
                        </label>
                        <label className="block text-sm">ملاحظة داخلية
                            <textarea className={`${input} min-h-24`} value={editing.notes} onChange={(event) => setEditing({ ...editing, notes: event.target.value })} maxLength={1000} />
                        </label>
                        <div className="flex gap-2">
                            <button className={btn} type="submit">حفظ</button>
                            <button className={btnOutline} type="button" onClick={() => setEditing(null)}>إلغاء</button>
                        </div>
                    </form>
                </div>
            ) : null}
        </AppLayout>
    );
}
