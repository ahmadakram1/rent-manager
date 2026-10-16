import { useEffect, useRef, useState } from 'react';
import { input } from '../lib/ui';

function normalize(value) {
    return String(value || '')
        .toLowerCase()
        .replace(/[أإآ]/g, 'ا')
        .replace(/ى/g, 'ي')
        .replace(/ة/g, 'ه')
        .replace(/\s+/g, ' ')
        .trim();
}

const nameOf = (item) => item.name;

export default function PropertySelect({
    properties = [],
    value = '',
    onChange,
    name,
    placeholder = 'اختر العقار',
    searchPlaceholder = 'ابحث عن عقار',
    emptyLabel = null,
    disabled = false,
    optionLabel = nameOf,
}) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const rootRef = useRef(null);
    const searchRef = useRef(null);

    const selected = properties.find((item) => String(item.id) === String(value));
    const shown = selected ? optionLabel(selected) : value === '' && emptyLabel ? emptyLabel : '';
    const needle = normalize(query);
    const matches = properties.filter((item) => {
        if (!needle) {
            return true;
        }

        return normalize(optionLabel(item)).includes(needle) || normalize(item.name).includes(needle) || normalize(item.label).includes(needle) || normalize(item.kind_label).includes(needle);
    });
    const options = [
        ...(emptyLabel && !needle ? [{ id: '', label: emptyLabel, empty: true }] : []),
        ...matches.map((item) => ({ id: item.id, label: optionLabel(item) })),
    ];
    const current = Math.min(active, Math.max(options.length - 1, 0));

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const close = (event) => {
            if (!rootRef.current?.contains(event.target)) {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', close);
        const timer = window.setTimeout(() => searchRef.current?.focus(), 0);

        return () => {
            document.removeEventListener('mousedown', close);
            window.clearTimeout(timer);
        };
    }, [open]);

    const choose = (id) => {
        onChange(String(id));
        setOpen(false);
        setQuery('');
        setActive(0);
    };

    const onSearchKey = (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((index) => Math.min(index + 1, options.length - 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((index) => Math.max(index - 1, 0));
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (options[current]) {
                choose(options[current].id);
            }
        } else if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false);
        }
    };

    return (
        <div ref={rootRef} className="relative">
            {name ? <input type="hidden" name={name} value={value ?? ''} /> : null}
            <button
                type="button"
                disabled={disabled}
                aria-haspopup="listbox"
                aria-expanded={open}
                onClick={() => {
                    setOpen((next) => !next);
                    setQuery('');
                    setActive(0);
                }}
                className={`${input} flex items-center justify-between gap-2 text-start ${shown ? '' : 'text-muted'}`}
            >
                <span className="truncate">{shown || placeholder}</span>
                <svg viewBox="0 0 20 20" className="size-4 shrink-0 text-muted" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                    <path d="M5 7.5 10 12.5 15 7.5" strokeLinecap="round" strokeLinejoin="round" />
                </svg>
            </button>
            {open ? (
                <div className="absolute z-40 mt-1 w-full overflow-hidden rounded-xl border border-sand-deep bg-paper shadow-lg">
                    <div className="border-b border-sand-deep p-2">
                        <input
                            ref={searchRef}
                            value={query}
                            onChange={(event) => {
                                setQuery(event.target.value);
                                setActive(0);
                            }}
                            onKeyDown={onSearchKey}
                            placeholder={searchPlaceholder}
                            className="w-full rounded-lg border border-sand-deep bg-white px-3 py-2 text-sm outline-none focus:border-pine"
                        />
                    </div>
                    <ul role="listbox" className="max-h-60 overflow-y-auto py-1">
                        {options.length === 0 ? (
                            <li className="px-3 py-2 text-sm text-muted">لا نتائج</li>
                        ) : (
                            options.map((option, index) => {
                                const picked = String(option.id) === String(value);

                                return (
                                    <li key={option.empty ? 'empty' : option.id}>
                                        <button
                                            type="button"
                                            role="option"
                                            aria-selected={picked}
                                            onMouseEnter={() => setActive(index)}
                                            onClick={() => choose(option.id)}
                                            className={`block w-full truncate px-3 py-2 text-start text-sm ${index === current ? 'bg-mist' : 'hover:bg-mist/70'} ${picked ? 'font-semibold text-pine' : ''}`}
                                        >
                                            {option.label}
                                        </button>
                                    </li>
                                );
                            })
                        )}
                    </ul>
                </div>
            ) : null}
        </div>
    );
}
