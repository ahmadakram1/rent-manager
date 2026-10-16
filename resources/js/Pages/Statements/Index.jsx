import { Link } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Money from '../../Components/Money';
import PropertySelect from '../../Components/PropertySelect';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { useListFilters } from '../../lib/listFilter';
import { btnOutline } from '../../lib/ui';

export default function Index({ units, filters = {}, properties = [] }) {
    const [values, update] = useListFilters('/statements', {
        property: filters.property || '',
    });

    return (
        <AppLayout title="كشف الحساب">
            <div className="mb-4 w-full sm:w-72">
                <PropertySelect
                    properties={properties}
                    value={values.property}
                    onChange={(id) => update({ property: id })}
                    emptyLabel="كل العقارات"
                    placeholder="كل العقارات"
                    searchPlaceholder="ابحث عن عقار"
                />
            </div>
            {units.length === 0 ? (
                <Empty title="لا وحدات لعرض كشفها" />
            ) : (
                <ListTable
                    minWidth="860px"
                    columns={['الوحدة', 'العقار', 'المستأجر', 'المتأخر', 'المتبقي', 'القادم', '']}
                    rows={units.map((unit) => {
                        const tenant = unit.has_lease ? unit.tenant : 'لا عقد';
                        const actions = (
                            <Link href={`/units/${unit.id}/statement`} className={btnOutline}>
                                التفاصيل
                            </Link>
                        );

                        return {
                            id: unit.id,
                            primary: unit.label,
                            secondary: tenant,
                            details: [
                                { label: 'العقار', value: unit.property },
                                { label: 'المتأخر', value: <Money value={unit.overdue} /> },
                                { label: 'المتبقي', value: <Money value={unit.remaining} /> },
                                { label: 'القادم', value: formatDate(unit.next_due) },
                            ],
                            actions,
                            cells: [
                                <span className="font-semibold">{unit.label}</span>,
                                unit.property,
                                tenant,
                                <span className="font-semibold"><Money value={unit.overdue} /></span>,
                                <span className="font-semibold"><Money value={unit.remaining} /></span>,
                                formatDate(unit.next_due),
                                actions,
                            ],
                        };
                    })}
                />
            )}
        </AppLayout>
    );
}
