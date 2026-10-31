const latinDigits = {
    '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9',
    '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4', '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9',
    '٫': '.',
    '٬': ',',
};

export function toLatinDigits(value) {
    return String(value ?? '').replace(/[٠-٩۰-۹٫٬]/g, (character) => latinDigits[character] ?? character);
}

const skippedTypes = new Set(['file', 'checkbox', 'radio', 'button', 'submit', 'reset', 'image', 'range', 'color']);
const nativePickers = new Set(['date', 'time', 'datetime-local', 'month', 'week']);

function isField(node) {
    return node instanceof HTMLInputElement || node instanceof HTMLTextAreaElement;
}

function acceptsTypedDigits(field) {
    if (!isField(field) || field.disabled || field.readOnly) {
        return false;
    }

    if (field instanceof HTMLTextAreaElement) {
        return true;
    }

    return !skippedTypes.has(field.type) && !nativePickers.has(field.type);
}

function notifyReact(field) {
    const tracker = field._valueTracker;
    if (tracker) {
        tracker.setValue('');
    }

    field.dispatchEvent(new Event('input', { bubbles: true }));
}

function insertText(field, text) {
    const start = field.selectionStart;
    const end = field.selectionEnd;

    if (start == null || end == null) {
        const next = toLatinDigits(`${field.value}${text}`);
        if (next === field.value) {
            return;
        }
        field.value = next;
        notifyReact(field);
        return;
    }

    const next = `${field.value.slice(0, start)}${text}${field.value.slice(end)}`;
    field.value = next;
    const caret = start + text.length;
    try {
        field.setSelectionRange(caret, caret);
    } catch {
        // Some inputs do not expose a caret.
    }
    notifyReact(field);
}

function rewriteField(field) {
    if (!acceptsTypedDigits(field)) {
        return;
    }

    const next = toLatinDigits(field.value);
    if (next === field.value) {
        return;
    }

    const start = field.selectionStart;
    const end = field.selectionEnd;
    field.value = next;

    if (start == null || end == null) {
        notifyReact(field);
        return;
    }

    try {
        field.setSelectionRange(start, end);
    } catch {
        // Date and number fields do not expose a caret.
    }
    notifyReact(field);
}

const englishTypes = new Set(['date', 'time', 'datetime-local', 'month', 'week', 'number', 'tel']);

function preferEnglishDigits(field) {
    if (field instanceof HTMLInputElement && englishTypes.has(field.type)) {
        field.lang = 'en';
    }
}

function markTree(root) {
    if (!(root instanceof Element)) {
        return;
    }

    if (root instanceof HTMLInputElement) {
        preferEnglishDigits(root);
    }

    root.querySelectorAll('input').forEach(preferEnglishDigits);
}

document.addEventListener('keydown', (event) => {
    if (event.defaultPrevented || event.isComposing || event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }

    if (event.key.length !== 1 || latinDigits[event.key] == null) {
        return;
    }

    const field = event.target;
    if (!acceptsTypedDigits(field)) {
        return;
    }

    event.preventDefault();
    insertText(field, latinDigits[event.key]);
}, true);

document.addEventListener('beforeinput', (event) => {
    if (event.defaultPrevented || event.isComposing || typeof event.data !== 'string' || event.data === '') {
        return;
    }

    const latin = toLatinDigits(event.data);
    if (latin === event.data) {
        return;
    }

    const field = event.target;
    if (!acceptsTypedDigits(field)) {
        return;
    }

    event.preventDefault();
    insertText(field, latin);
}, true);

document.addEventListener('paste', (event) => {
    const field = event.target;
    if (!acceptsTypedDigits(field) || event.defaultPrevented) {
        return;
    }

    const text = event.clipboardData?.getData('text/plain');
    if (typeof text !== 'string' || text === '') {
        return;
    }

    const latin = toLatinDigits(text);
    if (latin === text) {
        return;
    }

    event.preventDefault();
    insertText(field, latin);
}, true);

document.addEventListener('compositionend', (event) => {
    rewriteField(event.target);
}, true);

document.addEventListener('input', (event) => {
    if (event.isComposing) {
        return;
    }

    const field = event.target;
    if (!acceptsTypedDigits(field)) {
        return;
    }

    const next = toLatinDigits(field.value);
    if (next === field.value) {
        return;
    }

    const start = field.selectionStart;
    const end = field.selectionEnd;
    field.value = next;
    if (start != null && end != null) {
        try {
            field.setSelectionRange(start, end);
        } catch {
            // Some inputs do not expose a caret.
        }
    }
}, true);

document.addEventListener('focusin', (event) => {
    preferEnglishDigits(event.target);
}, true);

new MutationObserver((records) => {
    records.forEach((record) => {
        record.addedNodes.forEach((node) => markTree(node));
    });
}).observe(document.documentElement, { childList: true, subtree: true });

markTree(document.documentElement);
