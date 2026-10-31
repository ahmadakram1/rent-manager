import { useState } from 'react';
import { shareOrDownload } from '../lib/shareFile';

export default function FileShare({ href, name, className, children }) {
    const [busy, setBusy] = useState(false);

    const save = async (event) => {
        event.preventDefault();

        if (busy) {
            return;
        }

        setBusy(true);

        try {
            await shareOrDownload(href, name || 'file');
        } catch {
            window.alert('تعذر تجهيز الملف.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <button type="button" className={className} disabled={busy} onClick={save}>
            {busy ? 'جارٍ التجهيز…' : children}
        </button>
    );
}
