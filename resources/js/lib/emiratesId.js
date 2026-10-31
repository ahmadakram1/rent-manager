import { toLatinDigits } from './latinDigits';

function digitsOnly(value) {
    return toLatinDigits(value).replace(/\D/g, '');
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
