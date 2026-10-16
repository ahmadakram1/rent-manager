import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function payload(params) {
    const data = {};
    Object.entries(params).forEach(([key, value]) => {
        if (value !== undefined && value !== null && String(value).trim() !== '') {
            data[key] = value;
        }
    });

    return data;
}

export function visitFilter(url, params) {
    router.get(url, payload(params), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

export function useListFilters(url, initial) {
    const [values, setValues] = useState(() => ({ ...initial }));
    const valuesRef = useRef(values);
    const timer = useRef(null);
    const last = useRef(JSON.stringify(payload(initial)));

    useEffect(() => () => window.clearTimeout(timer.current), []);

    const update = (patch, debounce = false) => {
        const next = { ...valuesRef.current, ...patch };
        valuesRef.current = next;
        setValues(next);
        window.clearTimeout(timer.current);

        const run = () => {
            const data = payload(valuesRef.current);
            const key = JSON.stringify(data);
            if (key === last.current) {
                return;
            }

            last.current = key;
            visitFilter(url, data);
        };

        if (debounce) {
            timer.current = window.setTimeout(run, 300);
        } else {
            run();
        }
    };

    return [values, update];
}
