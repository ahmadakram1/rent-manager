import { Link, usePage } from '@inertiajs/react';
import Attachment from '../../Components/Attachment';
import Empty from '../../Components/Empty';
import Money from '../../Components/Money';
import AppLayout from '../../Layouts/AppLayout';
import { displayEmiratesId } from '../../lib/emiratesId';
import { formatDate } from '../../lib/format';
import { btnLight, card, panel } from '../../lib/ui';

function Fact({ label, value, ltr = false }) {
    return (
        <div className="rounded-xl bg-sand/70 px-3 py-2.5">
            <dt className="text-xs font-medium text-muted">{label}</dt>
            <dd className="mt-1 break-words font-semibold" dir={ltr ? 'ltr' : undefined}>
                {value || '—'}
            </dd>
        </div>
    );
}

export default function Show({ tenant, leases }) {
    const canEdit = usePage().props.auth.user?.can_edit;
    const identity = tenant.kind === 'company'
        ? [
            ['الاسم التجاري', tenant.trade_name],
            ['رقم الرخصة', tenant.license_number, true],
        ]
        : [['رقم الهوية', displayEmiratesId(tenant.national_id), true]];

    return (
        <AppLayout title={tenant.name}>
            <section className={`${panel} lg:-mt-2`}>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm font-bold text-leaf">
                        {tenant.kind_label}
                        {tenant.nationality ? ` — ${tenant.nationality}` : ''}
                    </p>
                    {canEdit ? (
                    <Link href={`/tenants/${tenant.id}/edit`} className={btnLight}>
                        تعديل
                    </Link>
                    ) : null}
                </div>
                <dl className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <Fact label="الهاتف" value={tenant.phone} ltr />
                    <Fact label="البريد الإلكتروني" value={tenant.email} ltr />
                    {identity.map(([label, value, ltr]) => (
                        <Fact key={label} label={label} value={value} ltr={ltr} />
                    ))}
                    <Fact label="الرقم الموحد" value={tenant.unified_number} ltr />
                </dl>
                {tenant.notes ? <p className="rounded-xl bg-mist px-3 py-2.5 text-sm">{tenant.notes}</p> : null}
            </section>

            <section className="mt-6">
                <h2 className="mb-3 font-extrabold text-lg md:text-2xl">المرفقات</h2>
                {(tenant.documents || []).length === 0 ? (
                    <Empty title="لا مرفقات لهذا المستأجر" />
                ) : (
                    <div className="space-y-2">
                        {tenant.documents.map((document) => (
                            <Attachment
                                key={document.id}
                                title={document.title}
                                name={document.name}
                                href={`/tenant-documents/${document.id}/file`}
                            />
                        ))}
                    </div>
                )}
            </section>

            <h2 className="mb-3 mt-8 font-extrabold text-lg md:text-2xl">العقود</h2>
            {leases.length === 0 ? (
                <Empty title="لا عقود لهذا المستأجر" />
            ) : (
                <div className="space-y-3">
                    {leases.map((lease) => (
                        <Link key={lease.id} href={`/leases/${lease.id}`} className={`block ${card}`}>
                            <p className="font-extrabold">
                                {lease.place || `${lease.property} — ${lease.unit}`}
                            </p>
                            <p className="help">
                                {lease.status_label} — {formatDate(lease.start_date)} إلى {formatDate(lease.end_date)}
                            </p>
                            <p className="mt-2 font-bold">
                                القسط <Money value={lease.monthly_rent} />
                            </p>
                        </Link>
                    ))}
                </div>
            )}
        </AppLayout>
    );
}
