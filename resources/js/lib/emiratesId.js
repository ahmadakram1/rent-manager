const latinDigits = {
    '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9',
    '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4', '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9',
};

function digitsOnly(value) {
    return String(value ?? '')
        .replace(/[٠-٩۰-۹]/g, (digit) => latinDigits[digit] ?? '')
        .replace(/\D/g, '');
}

function groupDigits(digits) {
    const parts = [];
    let index = 0;

    for (const size of [3, 4, 7, 1]) {
        if (index >= digits.length) {
            break;
        }
        parts.push(digits.slice(index, index + size));
        index += size;
    }

    return parts.join('-');
}

export function maskEmiratesId(value) {
    return groupDigits(digitsOnly(value).slice(0, 15));
}

export function displayEmiratesId(value) {
    if (value == null || value === '') {
        return '';
    }

    const digits = digitsOnly(value);
    if (digits.length !== 15) {
        return String(value);
    }

    return groupDigits(digits);
}

export function caretAfterEmiratesId(raw, cursor, formatted) {
    const kept = digitsOnly(String(raw).slice(0, cursor)).length;
    if (kept === 0) {
        return 0;
    }

    let seen = 0;
    for (let index = 0; index < formatted.length; index += 1) {
        if (formatted[index] >= '0' && formatted[index] <= '9') {
            seen += 1;
            if (seen === kept) {
                return index + 1;
            }
        }
    }

    return formatted.length;
}
