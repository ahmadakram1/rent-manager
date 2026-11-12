import { Link, router, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import Money from '../../Components/Money';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { btn, btnDanger, btnLight, btnOutline, card } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Show({ property, units, expenses, contracts, show_expenses = true, show_services = true }) {
    const confirm = useConfirm();
    const auth = usePage().props.auth.user;
    const canEdit = auth?.can_edit;
    const canDelete = auth?.can_delete_property;
    const canStatements = (auth?.permissions ?? []).includes('statements');
    const remove = () => {
        confirm.ask({
            title: 'حذف العقار',
            message: 'هل تريد حذف هذا العقار؟',
            confirmLabel: 'حذف',
            onConfirm: () => router.delete(`/properties/${property.id}`),
        });
    };

    return (
        <AppLayout title={property.name}>
            <p className="mb-2 text-sm font-bold text-leaf lg:-mt-4">{property.kind_label}</p>
            <dl className="mb-6 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                {[
                    ['العنوان', property.street],
                    ['البلدية', property.municipality],
                    ['القطاع', property.sector],
                    ['رقم القسيمة', property.plot_number],
                    ['عنوان القسيمة', property.plot_address],
                    ['رقم العقار', property.property_number],
                    ['سند الملكية', property.deed_number],
                    ['تاريخ السند', property.deed_date],
                ].filter(([, value]) => value).map(([label, value]) => (
                    <div key={label}>
                        <dt className="text-muted">{label}</dt>
                        <dd>{value}</dd>
                    </div>
                ))}
            </dl>
            {property.notes ? <p className="mb-6">{property.notes}</p> : null}
            <div className="mb-6 flex flex-wrap gap-3">
                {canEdit ? (
                    <Link href={`/properties/${property.id}/edit`} className={btnLight}>
                        تعديل
                    </Link>
                ) : null}
                {property.standalone || !canEdit ? null : (
                    <Link href={`/units/create?property=${property.id}`} className={btn}>
                        وحدة جديدة
                    </Link>
                )}
                {canDelete ? (
                    <button type="button" onClick={remove} className={btnDanger}>
                        حذف
                    </button>
                ) : null}
            </div>

            <h2 className="mb-3 font-extrabold text-lg md:text-2xl">الوحدات</h2>
            {units.length === 0 ? (
                <Empty title="لا وحدات بعد" />
            ) : (
                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    {units.map((unit) => (
                        <article key={unit.id} className={card}>
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <h3 className="break-words font-extrabold text-base md:text-xl">{unit.label}</h3>
                                    <p className="help">
                                        {unit.kind_label}
                                        {unit.floor ? ` — ${unit.floor}` : ''}
                                        {unit.premise_number ? ` — عداد ${unit.premise_number}` : ''}
                                        {unit.rooms ? ` — ${unit.rooms} غرف` : ''}
                                        {unit.area_sqm ? ` — ${unit.area_sqm} م²` : ''}
                                    </p>
                                </div>
                                <span className={`rounded-full px-3 py-1 text-sm font-bold ${unit.occupied ? 'bg-mist text-pine' : 'bg-sand text-muted'}`}>
                                    {unit.occupied ? 'مشغولة' : 'شاغرة'}
                                </span>
                            </div>
                            {unit.tenant ? <p className="mt-3 font-bold">{unit.tenant}</p> : null}
                            <div className="mt-4 flex flex-wrap gap-3">
                                {canEdit ? (
                                    <Link href={`/units/${unit.id}/edit`} className={btnOutline}>
                                        تعديل
                                    </Link>
                                ) : null}
                                {canStatements ? (
                                    <Link href={`/units/${unit.id}/statement`} className={btnOutline}>
                                        كشف الحساب
                                    </Link>
                                ) : null}
                            </div>
                        </article>
                    ))}
                </div>
            )}
            <p className="help mt-4">فواتير الماء والكهرباء داخل الوحدة على المستأجر، ولا تُسجَّل ضمن مصروفات المالك.</p>

            {show_expenses ? (
            <>
            <h2 className="mb-2 mt-5 font-extrabold md:mb-3 md:mt-8 text-lg md:text-2xl">آخر المصروفات</h2>
            {expenses.length === 0 ? (
                <Empty title="لا مصروفات لهذا العقار" />
            ) : (
                <div className="space-y-2">
                    {expenses.map((expense) => (
                        <div key={expense.id} className="flex items-center justify-between rounded-2xl bg-paper px-4 py-3">
                            <div>
                                <p className="font-extrabold">{expense.title}</p>
                                <p className="help">
                                    {expense.category_label} — {formatDate(expense.spent_on)}
                                </p>
                            </div>
                            <Money value={expense.amount} className="font-extrabold" />
                        </div>
                    ))}
                </div>
            )}
            {canEdit ? (
            <Link href={`/expenses/create?property=${property.id}`} className={`${btnLight} mt-3`}>
                مصروف جديد
            </Link>
            ) : null}
            </>
            ) : null}

            {show_services ? (
            <>
            <h2 className="mb-2 mt-5 font-extrabold md:mb-3 md:mt-8 text-lg md:text-2xl">عقود الخدمات</h2>
            {contracts.length === 0 ? (
                <Empty title="لا عقود خدمات" />
            ) : (
                <div className="space-y-2">
                    {contracts.map((contract) => (
                        canEdit ? (
                        <Link key={contract.id} href={`/service-contracts/${contract.id}/edit`} className="block rounded-2xl bg-paper px-4 py-3">
                            <p className="font-extrabold">{contract.title}</p>
                            <p className="help">
                                {contract.provider_name} — حتى {formatDate(contract.end_date)}
                            </p>
                        </Link>
                        ) : (
                        <article key={contract.id} className="block rounded-2xl bg-paper px-4 py-3">
                            <p className="font-extrabold">{contract.title}</p>
                            <p className="help">
                                {contract.provider_name} — حتى {formatDate(contract.end_date)}
                            </p>
                        </article>
                        )
                    ))}
                </div>
            )}
            </>
            ) : null}
            {confirm.dialog}
        </AppLayout>
    );
}
