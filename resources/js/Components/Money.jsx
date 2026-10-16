import { usePage } from '@inertiajs/react';
import { formatMoney } from '../lib/format';

export default function Money({ value, className = '' }) {
    const { currency } = usePage().props;

    return <span className={`tabular-nums ${className}`}>{formatMoney(value, currency)}</span>;
}
