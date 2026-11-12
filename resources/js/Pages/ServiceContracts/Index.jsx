import { Link, router, usePage } from '@inertiajs/react';
import Empty from '../../Components/Empty';
import FileShare from '../../Components/FileShare';
import ListTable from '../../Components/ListTable';
import Money from '../../Components/Money';
import Pager from '../../Components/Pager';
import AppLayout from '../../Layouts/AppLayout';
import { formatDate } from '../../lib/format';
import { btn, btnDanger, btnOutline } from '../../lib/ui';
import useConfirm from '../../lib/useConfirm';

export default function Index({ contracts }) {
    const confirm = useConfirm();
    const canEdit = usePage().props.auth.user?.can_edit;
    const canDelete = usePage().props.auth.user?.can_delete;

    return (
        <AppLayout title="عقود الخدمات">
            <p className="help mb-2 lg:-mt-4">مثل المصعد أو الدفاع المدني. حدد البداية والنهاية، ويظهر تنبيه قبل 30 يومًا.</p>
            {canEdit ? (
            <Link href="/service-contracts/create" className={`${btn} mb-4`}>
                عقد خدمة جديد
            </Link>
            ) : null}
            {contracts.data.length === 0 ? (
                <Empty title="لا عقود خدمات" body="أضف عقد مصعد أو عقدًا باسم الجهة مثل حصنتك." />
            ) : (
                <ListTable
                    minWidth="1100px"
                    columns={['العقد', 'الجهة', 'العقار', 'من', 'إلى', 'قيمة العقد', 'الحالة', '']}
                    rows={contracts.data.map((contract) => {
                        const status = (
                            <div className="flex flex-col gap-1 text-xs font-bold">
                                {contract.ending_soon ? <span className="w-fit rounded-full bg-mist px-3 py-1 text-pine">ينتهي قريبًا</span> : null}
                                {contract.payment_due ? (
                                    <span className="w-fit rounded-full bg-white px-3 py-1 text-clay ring-1 ring-clay/20">
                                        مستحق الدفع لـ {contract.provider_name}
                                    </span>
                                ) : null}
                                {!contract.ending_soon && !contract.payment_due ? '—' : null}
                            </div>
                        );
                        const actions = (
                            <>
                                {canEdit ? (
                                    <Link href={`/service-contracts/${contract.id}/edit`} className={btn}>
                                        تعديل
                                    </Link>
                                ) : null}
                                <a href={`/service-contracts/${contract.id}/print`} target="_blank" rel="noreferrer" className={btnOutline}>
                                    طباعة
                                </a>
                                {contract.has_file ? (
                                    <FileShare href={`/service-contracts/${contract.id}/file`} className={btnOutline}>
                                        حفظ الملف
                                    </FileShare>
                                ) : null}
                                {canEdit && contract.payment_due ? (
                                    <button type="button" className={btn} onClick={() => router.post(`/service-contracts/${contract.id}/settle`)}>
                                        تم الدفع
                                    </button>
                                ) : null}
                                {canDelete ? (
                                <button
                                    type="button"
                                    className={btnDanger}
                                    onClick={() =>
                                        confirm.ask({
                                            title: 'حذف عقد الخدمة',
                                            message: 'هل تريد حذف عقد الخدمة؟',
                                            confirmLabel: 'حذف',
                                            onConfirm: () => router.delete(`/service-contracts/${contract.id}`),
                                        })
                                    }
                                >
                                    حذف
                                </button>
                                ) : null}
                            </>
                        );

                        return {
                            id: contract.id,
                            primary: contract.title,
                            secondary: contract.provider_name,
                            details: [
                                { label: 'العقار', value: contract.property },
                                { label: 'من', value: formatDate(contract.start_date) },
                                { label: 'إلى', value: formatDate(contract.end_date) },
                                { label: 'قيمة العقد', value: contract.annual_fee ? <Money value={contract.annual_fee} /> : '—' },
                                { label: 'الحالة', value: status },
                            ],
                            actions,
                            cells: [
                                <span className="font-semibold">{contract.title}</span>,
                                contract.provider_name,
                                contract.property,
                                formatDate(contract.start_date),
                                formatDate(contract.end_date),
                                contract.annual_fee ? <Money value={contract.annual_fee} /> : '—',
                                status,
                                <div className="inline-flex flex-nowrap items-center gap-2">{actions}</div>,
                            ],
                        };
                    })}
                />
            )}
            <Pager page={contracts} />
            {confirm.dialog}
        </AppLayout>
    );
}
