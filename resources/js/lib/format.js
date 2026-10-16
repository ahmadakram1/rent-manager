export function formatDate(value) {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('ar-u-nu-latn', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${value}T00:00:00`));
}

export function formatMoney(value, currency) {
    const formatted = new Intl.NumberFormat('ar-AE-u-nu-latn', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value || 0));

    return `${formatted} ${currency}`;
}
