import { useEffect, useState } from 'react';
import AmountInput from './AmountInput';
import { plainAmount } from '../lib/moneyInput';
import { btn, btnDanger, btnLight } from '../lib/ui';

export default function ConfirmDialog({ open, title = 'تأكيد', message, confirmLabel = 'تأكيد', tone = 'primary', defer = false, remaining, checkboxLabel = '', onConfirm, onClose }) {
    const [mode, setMode] = useState('full');
    const [amount, setAmount] = useState('');
    const [error, setError] = useState('');
    const [acknowledged, setAcknowledged] = useState(false);
    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const onKey = (event) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        window.addEventListener('keydown', onKey);
        setMode('full');
        setAmount('');
        setError('');
        setAcknowledged(false);

        return () => window.removeEventListener('keydown', onKey);
    }, [open, onClose]);

    if (!open) {
        return null;
    }

    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-ink/40 p-4 sm:items-center" onClick={onClose}>
            <div
                className="w-full max-w-md rounded-2xl border border-sand-deep bg-paper p-5 shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="confirm-title"
                onClick={(event) => event.stopPropagation()}
            >
                <h2 id="confirm-title" className="text-lg font-semibold">
                    {title}
                </h2>
                <p className="help mt-2">{message}</p>
                {defer ? (
                    <div className="mt-4 space-y-3 text-sm">
                        <label className="flex items-center gap-2">
                            <input type="radio" checked={mode === 'full'} onChange={() => setMode('full')} />
                            تأجيل كامل للمتبقي ({remaining})
                        </label>
                        <label className="flex items-center gap-2">
                            <input type="radio" checked={mode === 'partial'} onChange={() => setMode('partial')} />
                            تأجيل مبلغ من الدفعة
                        </label>
                        {mode === 'partial' ? (
                            <AmountInput value={amount} onChange={(value) => { setAmount(value); setError(''); }} placeholder="لا يزيد على المتبقي" />
                        ) : null}
                        {error ? <p className="font-bold text-clay">{error}</p> : null}
                    </div>
                ) : null}
                {checkboxLabel ? (
                    <label className="mt-4 flex items-start gap-2 text-sm font-semibold">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-4 accent-pine"
                            checked={acknowledged}
                            onChange={(event) => setAcknowledged(event.target.checked)}
                        />
                        <span>{checkboxLabel}</span>
                    </label>
                ) : null}
                <div className="mt-6 flex flex-wrap gap-3">
                    <button
                        type="button"
                        className={tone === 'danger' || confirmLabel === 'حذف' ? btnDanger : btn}
                        disabled={Boolean(checkboxLabel) && !acknowledged}
                        onClick={() => {
                            if (checkboxLabel && !acknowledged) {
                                return;
                            }
                            const parsed = plainAmount(amount);
                            if (defer && mode === 'partial') {
                                const max = Number(String(remaining).replace(/,/g, ''));
                                if (!/^\d+(\.\d{1,2})?$/.test(parsed) || Number(parsed) < 0.01 || Number(parsed) > max) {
                                    setError('المبلغ يجب أن يكون ضمن المتبقي من الدفعة، ولا يزيد عليه.');
                                    return;
                                }
                            }
                            onConfirm(defer ? { mode, amount: parsed } : undefined);
                        }}
                    >
                        {confirmLabel}
                    </button>
                    <button type="button" className={btnLight} onClick={onClose}>
                        تراجع
                    </button>
                </div>
            </div>
        </div>
    );
}
