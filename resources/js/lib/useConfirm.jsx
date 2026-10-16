import { useState } from 'react';
import ConfirmDialog from '../Components/ConfirmDialog';

export default function useConfirm() {
    const [state, setState] = useState(null);

    const ask = ({ title, message, confirmLabel, tone, onConfirm, defer, remaining, checkboxLabel }) => {
        setState({ title, message, confirmLabel, tone, onConfirm, defer, remaining, checkboxLabel });
    };

    const dialog = (
        <ConfirmDialog
            open={Boolean(state)}
            title={state?.title}
            message={state?.message}
            confirmLabel={state?.confirmLabel}
            tone={state?.tone}
            defer={Boolean(state?.defer)}
            remaining={state?.remaining}
            checkboxLabel={state?.checkboxLabel || ''}
            onClose={() => setState(null)}
            onConfirm={(payload) => {
                const action = state?.onConfirm;
                setState(null);
                action?.(payload);
            }}
        />
    );

    return { ask, dialog };
}
