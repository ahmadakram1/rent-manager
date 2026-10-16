import AmountInput from './AmountInput';
import Field from './Field';
import { input } from '../lib/ui';

export default function ContractChecks({ checks, banks, errors, onChange }) {
    return (
        <div className="space-y-3">
            <p className="help">
                عدد الشيكات يساوي عدد الدفعات. المبلغ وتاريخ الاستحقاق يبدآن من جدول الأقساط ويمكن تعديلهما، ومجموعهما يساوي الإيجار السنوي. الشيك لا يدخل في الربح إلا بعد إيداعه أو إصدار سند قبض نقد بدل الشيك.
            </p>
            {errors.checks ? <p className="text-sm font-bold text-clay">{errors.checks}</p> : null}
            {checks.map((check, index) => (
                <div key={index} className="space-y-3 rounded-xl border border-sand-deep p-3">
                    <p className="font-extrabold">شيك {index + 1}</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="رقم الشيك" required error={errors[`checks.${index}.number`]}>
                            <input dir="ltr" className={`${input} text-end`} value={check.number} onChange={(event) => onChange(index, 'number', event.target.value)} />
                        </Field>
                        <Field label="البنك" required error={errors[`checks.${index}.bank`]}>
                            <select className={input} value={check.bank} onChange={(event) => onChange(index, 'bank', event.target.value)}>
                                <option value="">اختر البنك</option>
                                {banks.map((bank) => (
                                    <option key={bank} value={bank}>{bank}</option>
                                ))}
                            </select>
                        </Field>
                        <Field label="مبلغ الشيك" required error={errors[`checks.${index}.amount`]}>
                            <AmountInput value={check.amount} onChange={(value) => onChange(index, 'amount', value)} />
                        </Field>
                        <Field label="تاريخ الاستحقاق" required error={errors[`checks.${index}.due_on`]}>
                            <input type="date" className={input} value={check.due_on} onChange={(event) => onChange(index, 'due_on', event.target.value)} />
                        </Field>
                    </div>
                </div>
            ))}
        </div>
    );
}
