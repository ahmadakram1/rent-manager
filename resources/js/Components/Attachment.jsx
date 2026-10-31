import FileShare from './FileShare';
import { btnOutline } from '../lib/ui';

function fileKind(name) {
    const ext = (name.split('.').pop() || '').toLowerCase();

    if (ext === 'pdf') {
        return 'PDF';
    }

    if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(ext)) {
        return 'صورة';
    }

    return 'ملف';
}

export default function Attachment({ title, name, href }) {
    return (
        <div className="flex flex-col gap-3 rounded-xl border border-sand-deep/80 bg-sand/40 px-3 py-3 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="rounded-md bg-mist px-2 py-0.5 text-xs font-bold text-pine">{fileKind(name)}</span>
                    <p className="font-bold">{title}</p>
                </div>
                <p className="mt-1 break-all text-sm text-muted" dir="auto">
                    {name}
                </p>
            </div>
            <FileShare href={href} name={name} className={`${btnOutline} shrink-0 self-start`}>
                حفظ الملف
            </FileShare>
        </div>
    );
}
