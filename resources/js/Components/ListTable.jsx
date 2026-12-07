import { useEffect, useState } from 'react';

function useWideScreen(minWidth) {
    const query = `(min-width: ${minWidth}px)`;
    const [wide, setWide] = useState(() => (typeof window === 'undefined' ? false : window.matchMedia(query).matches));

    useEffect(() => {
        const media = window.matchMedia(query);
        const onChange = () => setWide(media.matches);
        onChange();
        media.addEventListener('change', onChange);

        return () => media.removeEventListener('change', onChange);
    }, [query]);

    return wide;
}

function Arrow({ expanded }) {
    return (
        <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-mist text-pine" aria-hidden="true">
            <svg viewBox="0 0 20 20" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2.2">
                {expanded ? (
                    <path d="M4.5 7.5 10 13l5.5-5.5" strokeLinecap="round" strokeLinejoin="round" />
                ) : (
                    <path d="M12.5 4.5 7 10l5.5 5.5" strokeLinecap="round" strokeLinejoin="round" />
                )}
            </svg>
        </span>
    );
}

function node(value) {
    return typeof value === 'function' ? value() : value;
}

export default function ListTable({ columns, rows, headClass = 'bg-pine text-paper', wideAt = 1280, pinLast = false, minWidth }) {
    const wide = useWideScreen(wideAt);
    const [openId, setOpenId] = useState(null);

    if (wide) {
        return (
            <div className="overflow-x-auto rounded-2xl border border-sand-deep/80 bg-paper">
                <table className="w-full border-collapse text-sm text-ink" style={minWidth ? { minWidth } : undefined}>
                    <thead className={headClass}>
                        <tr>
                            {columns.map((column, index) => {
                                const last = pinLast && index === columns.length - 1;

                                return (
                                    <th
                                        key={`col-${index}`}
                                        className={`px-4 py-3 text-start font-semibold ${last ? 'sticky end-0 z-20 bg-pine' : ''}`}
                                    >
                                        {column === '' || column == null ? <span className="sr-only">إجراءات</span> : column}
                                    </th>
                                );
                            })}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr id={row.anchor || undefined} key={row.id} className={`border-t border-sand-deep/70 ${row.rowClass || 'bg-paper'}`}>
                                {node(row.cells).map((cell, index) => {
                                    const last = index === node(row.cells).length - 1;

                                    return (
                                        <td
                                            key={`${row.id}-${index}`}
                                            className={
                                                last
                                                    ? `px-3 py-3 align-middle ${pinLast ? `sticky end-0 z-10 whitespace-nowrap border-s border-sand-deep/70 ${row.rowClass || 'bg-paper'}` : ''}`
                                                    : 'break-words px-4 py-3 align-top'
                                            }
                                        >
                                            {cell}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        );
    }

    return (
        <div className="divide-y divide-sand-deep/70 overflow-hidden rounded-2xl border border-sand-deep/80 bg-paper">
            {rows.map((row) => {
                const expanded = openId === row.id;
                const actions = node(row.actions);

                return (
                    <div id={row.anchor || undefined} key={row.id} className={row.rowClass || 'bg-paper'}>
                        <button
                            type="button"
                            className="flex w-full items-center gap-3 px-3 py-3 text-start"
                            aria-expanded={expanded}
                            aria-label={expanded ? `طي ${row.primary}` : `عرض المزيد: ${row.primary}`}
                            onClick={() => setOpenId(expanded ? null : row.id)}
                        >
                            <Arrow expanded={expanded} />
                            <span className="min-w-0 flex-1">
                                <span className="block break-words font-semibold text-ink">
                                    {row.number != null ? <span className="me-2 tabular-nums text-muted">{row.number}</span> : null}
                                    {row.primary}
                                </span>
                                {row.secondary ? <span className="mt-0.5 block break-words text-sm text-ink/75">{row.secondary}</span> : null}
                            </span>
                        </button>
                        {expanded ? (
                            <div className="space-y-3 px-3 pb-4">
                                <dl className="space-y-2 text-sm">
                                    {(row.details || []).map((item) => (
                                        <div key={item.label} className="min-w-0">
                                            <dt className="text-xs text-muted">{item.label}</dt>
                                            <dd className="break-words text-ink">{item.value ?? '—'}</dd>
                                        </div>
                                    ))}
                                </dl>
                                {actions ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
                            </div>
                        ) : null}
                    </div>
                );
            })}
        </div>
    );
}
