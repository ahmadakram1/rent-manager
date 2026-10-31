import { useLayoutEffect, useRef } from 'react';
import { toLatinDigits } from '../lib/latinDigits';
import { caretAfterEmiratesId, maskEmiratesId } from '../lib/emiratesId';
import { input } from '../lib/ui';

export default function EmiratesIdInput({ value, onChange, disabled = false, className }) {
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
            inputMode="numeric"
            autoComplete="off"
            disabled={disabled}
            className={className || `${input} text-end`}
            value={value}
            onChange={(event) => {
                const raw = toLatinDigits(event.target.value);
                const formatted = maskEmiratesId(raw);
                caret.current = caretAfterEmiratesId(raw, event.target.selectionStart ?? raw.length, formatted);
                onChange(formatted);
            }}
        />
    );
}
