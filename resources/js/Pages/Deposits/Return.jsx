import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import AmountInput from '../../Components/AmountInput';
import Field from '../../Components/Field';
import Money from '../../Components/Money';
import SignaturePad from '../../Components/SignaturePad';
import AppLayout from '../../Layouts/AppLayout';
import { formatAmountInput, plainAmount } from '../../lib/moneyInput';
import { btn, input, panel } from '../../lib/ui';

export default function Return({ deposit, today, signatures_optional }) {
    const [amount, setAmount] = useState(() => formatAmountInput(deposit.held));
    const form = useForm({
        amount: formatAmountInput(deposit.held),
        paid_on: today,
        notes: '',
        payer_signature: '',
        receiver_signature: '',
        accountant_signature: '',
    });

    const submit = (event) => {
        event.preventDefault();
        if (!form.data.payer_signature || !form.data.receiver_signature || (!signatures_optional && !form.data.accountant_signature)) {
            if (!form.data.payer_signature) form.setError('payer_signature', 'توقيع المستأجر مطلوب، فهو يقرّ باستلام المبلغ.');
            if (!form.data.receiver_signature) form.setError('receiver_signature', 'توقيع المسلّم مطلوب.');
            if (!signatures_optional && !form.data.accountant_signature) form.setError('accountant_signature', 'توقيع المحاسب مطلوب.');
            return;
        }
        form.transform((data) => ({
            ...data,
            amount: plainAmount(amount),
        }));
        form.post(`/deposits/${deposit.id}/return`);
    };

    return (
        <AppLayout title="إرجاع التأمين">
            <form onSubmit={submit} className={panel}>
                <p className="help">يصدر سند يثبت أن المستأجر استلم المبلغ، حتى لا يطالب به مرة أخرى. الإرجاع لا يدخل في الربح ولا يُسجَّل مصروفًا ولا يُخصم من الدفعات.</p>
                <p className="font-semibold">{deposit.tenant}</p>
                <p>{deposit.unit}</p>
                <p>المبلغ المحجوز <Money value={deposit.held} className="font-extrabold" /></p>
                {deposit.pending_check ? <p className="help">الشيك ما زال عندك، والإرجاع يكون لكامل المبلغ مع إعادة الشيك.</p> : null}
                <Field label="المبلغ المُرجَع الآن" required error={form.errors.amount}>
                    <AmountInput value={amount} onChange={setAmount} />
                </Field>
                <Field label="تاريخ التسليم" required error={form.errors.paid_on}>
                    <input type="date" className={input} value={form.data.paid_on} onChange={(event) => form.setData('paid_on', event.target.value)} />
                </Field>
                <Field label="ملاحظات" error={form.errors.notes}>
                    <textarea className={input} rows="2" value={form.data.notes} onChange={(event) => form.setData('notes', event.target.value)} />
                </Field>
                <div className="grid gap-4 lg:grid-cols-3">
                    <SignaturePad label="توقيع المستأجر" error={form.errors.payer_signature} onChange={(value) => form.setData('payer_signature', value)} />
                    <SignaturePad label="توقيع المسلّم" error={form.errors.receiver_signature} onChange={(value) => form.setData('receiver_signature', value)} />
                    <SignaturePad optional={signatures_optional} label="توقيع المحاسب" error={form.errors.accountant_signature} onChange={(value) => form.setData('accountant_signature', value)} />
                </div>
                <button className={btn} disabled={form.processing}>إصدار سند الإرجاع</button>
            </form>
        </AppLayout>
    );
}
