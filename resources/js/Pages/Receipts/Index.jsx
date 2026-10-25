import { Link } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Money from '../../Components/Money';
import Pager from '../../Components/Pager';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { useListFilters } from '../../lib/listFilter';
import { btn, input } from '../../lib/ui';

const tone = {
    signed: 'bg-mist text-pine',
    pending: 'bg-white font-semibold text-warn ring-1 ring-warn/40',
    missing: 'bg-clay/15 font-semibold text-clay ring-1 ring-clay/40',
};

function SelectField({ label, value, options, onChange }) {
    return (
        <label className="block min-w-0">
            <span className="mb-1.5 block text-sm font-medium">{label}</span>
            <span className="relative block">
                <select className={`${input} appearance-none pe-9`} value={value || ''} onChange={(event) => onChange(event.target.value)} aria-label={label}>
                    {options.map((item) => (
                        <option key={`${label}-${item.value}`} value={item.value}>
                            {item.label}
                        </option>
                    ))}
                </select>
                <svg viewBox="0 0 20 20" className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                    <path d="M5 7.5 10 12.5 15 7.5" strokeLinecap="round" strokeLinejoin="round" />
                </svg>
            </span>
        </label>
    );
}

export default function Index({ receipts, filters, properties = [], tenants = [], counts = { unsigned: 0, signed: 0 } }) {
    const [values, update] = useListFilters('/receipts', {
        q: filters.q || '',
        property: filters.property || '',
        tenant: filters.tenant || '',
        sign: filters.sign || '',
    });
    const signOptions = [
        { value: '', label: 'الكل' },
        { value: 'unsigned', label: `غير موقّع (${counts.unsigned})` },
        { value: 'pending', label: 'بانتظار التوقيع' },
        { value: 'signed', label: `موقّع (${counts.signed})` },
    ];

    return (
        <AppLayout title="السندات">
            <p className="help mb-3 lg:-mt-4">افتح السند لإرسال رابط التوقيع للمستأجر.</p>
            <div className="mb-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4 [&>*]:min-w-0">
                <div className="block min-w-0">
                    <span className="mb-1.5 block text-sm font-medium">العقار</span>
                    <PropertySelect
                        properties={properties}
                        value={values.property}
                        onChange={(id) => update({ property: id })}
                        emptyLabel="كل العقارات"
                        placeholder="كل العقارات"
                        searchPlaceholder="ابحث عن عقار"
                    />
                </div>
                <div className="block min-w-0">
                    <span className="mb-1.5 block text-sm font-medium">المستأجر</span>
                    <PropertySelect
                        properties={tenants}
                        value={values.tenant}
                        onChange={(id) => update({ tenant: id })}
                        emptyLabel="كل المستأجرين"
                        placeholder="كل المستأجرين"
                        searchPlaceholder="ابحث عن مستأجر"
                    />
                </div>
                <SelectField label="التوقيع" value={values.sign} options={signOptions} onChange={(sign) => update({ sign })} />
                <label className="block min-w-0">
                    <span className="mb-1.5 block text-sm font-medium">بحث</span>
                    <input
                        className={input}
                        value={values.q}
                        onChange={(event) => update({ q: event.target.value }, true)}
                        placeholder="رقم السند أو الاسم"
                        aria-label="بحث في السندات"
                    />
                </label>
            </div>
            {receipts.data.length === 0 ? (
                <Empty
                    title={values.sign === 'unsigned' ? 'لا سندات بلا توقيع' : 'لا سندات مطابقة'}
                    body={values.sign === 'unsigned' ? 'كل السندات في هذا البحث موقّعة من المستأجر.' : 'السند يُنشأ عند تسجيل قبض أو تأمين.'}
                />
            ) : (
                <ListTable
                    wideAt={768}
                    columns={['السند', 'النوع', 'الدافع', 'العقار', 'التاريخ', 'المبلغ', 'التوقيع', '']}
                    rows={receipts.data.map((receipt) => {
                        const status = (
                            <span className={`inline-flex rounded-full px-2.5 py-1 text-xs ${tone[receipt.sign_status] || tone.missing}`}>
                                {receipt.sign_label}
                            </span>
                        );
                        const open = (
                            <Link href={`/receipts/${receipt.id}`} className={btn}>
                                فتح
                            </Link>
                        );

                        return {
                            id: receipt.id,
                            primary: `سند ${receipt.number}`,
                            secondary: receipt.payer_name,
                            details: [
                                { label: 'النوع', value: receipt.kind_label },
                                { label: 'العقار', value: `${receipt.property_name} — ${receipt.unit_label}` },
                                { label: 'التاريخ', value: formatDate(receipt.issued_on) },
                                { label: 'المبلغ', value: <Money value={receipt.amount} /> },
                                { label: 'التوقيع', value: status },
                            ],
                            actions: open,
                            cells: [
                                <Link href={`/receipts/${receipt.id}`} className="font-semibold underline">{receipt.number}</Link>,
                                receipt.kind_label,
                                receipt.payer_name,
                                <span className="block max-w-56">{receipt.property_name}<span className="mt-0.5 block text-xs text-muted">{receipt.unit_label}</span></span>,
                                formatDate(receipt.issued_on),
                                <span className="font-semibold"><Money value={receipt.amount} /></span>,
                                status,
                                open,
                            ],
                        };
                    })}
                />
            )}
            <Pager page={receipts} />
        </AppLayout>
    );
}
