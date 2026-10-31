import { useLayoutEffect, useRef } from 'react';
import { toLatinDigits } from '../lib/latinDigits';
import { boundAmountInput, caretAfterFormat, formatAmountInput } from '../lib/moneyInput';
import { input } from '../lib/ui';

export default function AmountInput({ value, onChange, onBlur, disabled = false, className, placeholder, min, max, step, maxLength, maximum }) {
    const ref = useRef(null);
    const caret = useRef(null);

    useLayoutEffect(() => {
        const field = ref.current;
        if (!field || caret.current == null || document.activeElement !== field) {
            return;
        }

        const position = caret.current;
        field.setSelectionRange(position, position);
        caret.current = null;
    });

    return (
        <input
            ref={ref}
            dir="ltr"
            inputMode="decimal"
            disabled={disabled}
            placeholder={placeholder}
            min={min}
            max={max}
            step={step}
            maxLength={maxLength}
            className={className || `${input} text-end`}
            value={value}
            onBlur={onBlur}
            onChange={(event) => {
                const raw = toLatinDigits(event.target.value);
                const formatted = maximum == null ? formatAmountInput(raw) : boundAmountInput(raw, maximum);
                const hitCap = maximum != null && formatted === formatAmountInput(maximum) && formatAmountInput(raw) !== formatted;
                event.target.value = formatted;
                caret.current = hitCap
                    ? formatted.length
                    : caretAfterFormat(raw, event.target.selectionStart ?? raw.length, formatted);
                onChange(formatted);
            }}
        />
    );
}
