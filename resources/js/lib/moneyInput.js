const latinDigits = {
    '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9',
    '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4', '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9',
};

export function formatAmountInput(value) {
    const text = String(value ?? '').replace(/[٠-٩۰-۹]/g, (digit) => latinDigits[digit] ?? '');
    let cleaned = '';
    let dotted = false;
    let decimals = 0;

    for (const char of text) {
        if (char >= '0' && char <= '9') {
            if (dotted) {
                if (decimals >= 2) {
                    continue;
                }
                decimals += 1;
            }
            cleaned += char;
        } else if (char === '.' && !dotted) {
            dotted = true;
            cleaned += char;
        }
    }

    if (cleaned === '' || cleaned === '.') {
        return cleaned === '.' ? '0.' : '';
    }

    const dot = cleaned.indexOf('.');
    let integer = dot === -1 ? cleaned : cleaned.slice(0, dot);
    const fraction = dot === -1 ? null : cleaned.slice(dot + 1);
    integer = integer.replace(/^0+(?=\d)/, '');
    if (integer === '') {
        integer = '0';
    }

    const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    return fraction === null ? grouped : `${grouped}.${fraction}`;
}

export function plainAmount(value) {
    return formatAmountInput(value).replace(/,/g, '');
}

export function amountBefore(value) {
    const cents = amountCents(value) - 1n;
    if (cents < 1n) {
        return '0.00';
    }

    const whole = cents / 100n;
    const fraction = (cents % 100n).toString().padStart(2, '0');

    return `${whole}.${fraction}`;
}

export function amountCents(value) {
    const plain = plainAmount(value);
    if (plain === '' || plain === '.') {
        return 0n;
    }

    const [whole, fraction = ''] = plain.split('.');
    const frac = (fraction + '00').slice(0, 2);

    return BigInt(whole || '0') * 100n + BigInt(frac);
}

function integerDigits(plain) {
    const whole = String(plain).split('.')[0] || '0';

    return Math.max(whole.length, 1);
}

export function boundAmountInput(value, maximum) {
    const formatted = formatAmountInput(value);
    if (formatted === '' || formatted === '0.') {
        return formatted;
    }

    const cap = formatAmountInput(maximum);
    const plain = formatted.replace(/,/g, '');
    const capPlain = cap.replace(/,/g, '');
    const overScale = integerDigits(plain) > integerDigits(capPlain);
    const overAmount = amountCents(plain) > amountCents(capPlain);

    return overScale || overAmount ? cap : formatted;
}

export function amountWithinRemaining(value, remaining) {
    const plain = plainAmount(value);
    if (plain === '' || plain === '.' || amountCents(plain) < 1n) {
        return formatAmountInput(remaining);
    }

    return boundAmountInput(value, remaining);
}

export function caretAfterFormat(raw, cursor, formatted) {
    const kept = String(raw).slice(0, cursor).replace(/[^\d.]/g, '').length;
    if (kept === 0) {
        return 0;
    }

    let seen = 0;
    for (let index = 0; index < formatted.length; index += 1) {
        if (/[\d.]/.test(formatted[index])) {
            seen += 1;
            if (seen === kept) {
                return index + 1;
            }
        }
    }

    return formatted.length;
}
