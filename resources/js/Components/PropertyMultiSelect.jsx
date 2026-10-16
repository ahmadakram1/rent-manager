import { useMemo, useState } from 'react';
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

export default function PropertyMultiSelect({ properties = [], selected = [], onToggle }) {
    const [query, setQuery] = useState('');
    const chosen = selected.map((id) => Number(id));
    const needle = normalize(query);
    const matches = useMemo(
        () => properties.filter((property) => !needle || normalize(property.name).includes(needle)),
        [properties, needle],
    );

    return (
        <div>
            <input
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder="ابحث عن عقار"
                className={`${input} mb-3`}
            />
            <p className="mb-2 text-sm font-bold text-pine">
                {chosen.length === 0 ? 'لم يُحدد عقار' : `${chosen.length} عقار محدد`}
            </p>
            {properties.length === 0 ? (
                <p className="help">لا عقارات مسجّلة.</p>
            ) : matches.length === 0 ? (
                <p className="help">لا نتائج</p>
            ) : (
                <div className="grid max-h-72 gap-2 overflow-y-auto sm:grid-cols-2">
                    {matches.map((property) => (
                        <label key={property.id} className="flex items-center gap-3 rounded-2xl bg-sand px-4 py-3 font-bold">
                            <input
                                type="checkbox"
                                checked={chosen.includes(Number(property.id))}
                                onChange={() => onToggle(Number(property.id))}
                            />
                            <span className="min-w-0 break-words">{property.name}</span>
                        </label>
                    ))}
                </div>
            )}
        </div>
    );
}
