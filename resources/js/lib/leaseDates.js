export function endDateFromStart(start) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(start || ''));
    if (!match) {
        return '';
    }

    const date = new Date(Date.UTC(Number(match[1]) + 1, Number(match[2]) - 1, Number(match[3])));
    date.setUTCDate(date.getUTCDate() - 1);
    const month = String(date.getUTCMonth() + 1).padStart(2, '0');
    const day = String(date.getUTCDate()).padStart(2, '0');

    return `${date.getUTCFullYear()}-${month}-${day}`;
}

function isoDate(date) {
    const month = String(date.getUTCMonth() + 1).padStart(2, '0');
    const day = String(date.getUTCDate()).padStart(2, '0');

    return `${date.getUTCFullYear()}-${month}-${day}`;
}

function amountFromCents(cents) {
    const whole = Math.trunc(cents / 100);
    const fraction = String(Math.abs(cents % 100)).padStart(2, '0');

    return `${whole}.${fraction}`;
}

export function paymentPlan(start, dueDay, annual, count) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(start || ''));
    const parts = Math.min(12, Math.max(1, Number(count) || 1));
    const cents = Math.round(Number(String(annual ?? '').replace(/,/g, '')) * 100);
    if (!match || !Number.isFinite(cents) || cents <= 0) {
        return [];
    }

    const startDate = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
    const origin = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, 1));
    const base = Math.floor(cents / parts);
    const wanted = Math.min(28, Math.max(1, Number(dueDay) || 1));
    const used = {};
    let assigned = 0;
    const rows = [];

    for (let index = 0; index < parts; index += 1) {
        const cursor = new Date(origin);
        cursor.setUTCMonth(cursor.getUTCMonth() + Math.floor((index * 12) / parts));
        let key = `${cursor.getUTCFullYear()}-${cursor.getUTCMonth() + 1}`;
        while (used[key]) {
            cursor.setUTCMonth(cursor.getUTCMonth() + 1);
            key = `${cursor.getUTCFullYear()}-${cursor.getUTCMonth() + 1}`;
        }
        used[key] = true;

        const daysInMonth = new Date(Date.UTC(cursor.getUTCFullYear(), cursor.getUTCMonth() + 1, 0)).getUTCDate();
        let due = new Date(Date.UTC(cursor.getUTCFullYear(), cursor.getUTCMonth(), Math.min(wanted, daysInMonth)));
        if (due < startDate) {
            due = startDate;
        }

        const rowCents = index === parts - 1 ? cents - assigned : base;
        assigned += rowCents;
        rows.push({
            due_on: isoDate(due),
            amount: amountFromCents(rowCents),
        });
    }

    return rows;
}
