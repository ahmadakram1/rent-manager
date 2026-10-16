import Empty from '../../Components/Empty';
import ListTable from '../../Components/ListTable';
import Pager from '../../Components/Pager';
import AppLayout from '../../Layouts/AppLayout';
import { useListFilters } from '../../lib/listFilter';
import { input } from '../../lib/ui';

export default function Index({ logs, filters, sections }) {
    const [values, update] = useListFilters('/activity-logs', { section: filters.section || '' });

    return (
        <AppLayout title="سجل الإجراءات">
            <p className="help mb-4 lg:-mt-4">الإضافة والتعديل والحذف، والتحصيل، ودخول المستخدمين مع التاريخ والوقت.</p>
            <div className="mb-4">
                <select
                    value={values.section}
                    onChange={(event) => update({ section: event.target.value })}
                    className={`${input} w-full sm:w-auto sm:min-w-40`}
                >
                    {sections.map((section) => (
                        <option key={section.value || 'all'} value={section.value}>
                            {section.label}
                        </option>
                    ))}
                </select>
            </div>
            {logs.data.length === 0 ? (
                <Empty title="لا إجراءات" body="تظهر هنا الإضافة والتعديل والحذف، والتحصيل وإغلاق العقد ودخول المستخدمين، مع التاريخ والوقت." />
            ) : (
                <ListTable
                    minWidth="760px"
                    headClass="bg-mist text-pine"
                    columns={['التاريخ والوقت', 'المستخدم', 'الإجراء', 'البيان']}
                    rows={logs.data.map((log) => ({
                        id: log.id,
                        primary: log.action,
                        secondary: log.at,
                        details: [
                            { label: 'المستخدم', value: log.user },
                            { label: 'الإجراء', value: log.action },
                            { label: 'البيان', value: log.summary },
                        ],
                        cells: [log.at, log.user, <span className="font-semibold text-pine">{log.action}</span>, <span className="whitespace-normal">{log.summary}</span>],
                    }))}
                />
            )}
            <Pager page={logs} />
        </AppLayout>
    );
}
