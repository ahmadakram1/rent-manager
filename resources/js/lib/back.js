import { router } from '@inertiajs/react';

const STACK = 'nav-stack';
const BACKING = 'nav-backing';

function safePath(value) {
    if (typeof value !== 'string' || !value.startsWith('/') || value.startsWith('//') || value.startsWith('/login')) {
        return null;
    }

    return value.split('#')[0];
}

function readStack() {
    try {
        const parsed = JSON.parse(sessionStorage.getItem(STACK) || '[]');
        if (!Array.isArray(parsed)) {
            return [];
        }

        return parsed.map((item) => safePath(item)).filter(Boolean);
    } catch {
        return [];
    }
}

function writeStack(stack) {
    const next = stack.slice(-40);
    sessionStorage.setItem(STACK, JSON.stringify(next));
    const here = next[next.length - 1] || '';
    const back = next.length >= 2 ? next[next.length - 2] : '';

    if (here) {
        sessionStorage.setItem('here', here);
    } else {
        sessionStorage.removeItem('here');
    }

    if (back) {
        sessionStorage.setItem('back', back);
    } else {
        sessionStorage.removeItem('back');
    }
}

function pathname(url) {
    return url.split('?')[0];
}

export function rememberPlace(url) {
    const current = safePath(url);
    if (!current) {
        return;
    }

    const pending = sessionStorage.getItem(BACKING);
    if (pending) {
        sessionStorage.removeItem(BACKING);
    }

    const stack = readStack();
    if (pending === current) {
        if (stack.length > 0) {
            stack.pop();
        }
        if (stack[stack.length - 1] !== current) {
            stack.push(current);
        }
        writeStack(stack);
        return;
    }

    const top = stack[stack.length - 1];
    if (top === current) {
        return;
    }

    if (top && pathname(top) === pathname(current)) {
        stack[stack.length - 1] = current;
        writeStack(stack);
        return;
    }

    if (stack.length >= 2 && stack[stack.length - 2] === current) {
        stack.pop();
        writeStack(stack);
        return;
    }

    const earlier = stack.lastIndexOf(current);
    if (earlier >= 0) {
        writeStack(stack.slice(0, earlier + 1));
        return;
    }

    stack.push(current);
    writeStack(stack);
}

function previousPlace() {
    const stack = readStack();
    if (stack.length >= 2) {
        return stack[stack.length - 2];
    }

    return safePath(sessionStorage.getItem('back'));
}

function returnQuery() {
    const value = new URLSearchParams(window.location.search).get('return');

    return safePath(value);
}

export function fallbackFor(path) {
    const leaseEdit = path.match(/^\/leases\/(\d+)\/edit$/);
    if (leaseEdit) {
        return `/leases/${leaseEdit[1]}`;
    }

    const propertyEdit = path.match(/^\/properties\/(\d+)\/edit$/);
    if (propertyEdit) {
        return `/properties/${propertyEdit[1]}`;
    }

    const tenantEdit = path.match(/^\/tenants\/(\d+)\/edit$/);
    if (tenantEdit) {
        return `/tenants/${tenantEdit[1]}`;
    }

    if (path.startsWith('/receipts')) {
        return '/collections';
    }

    if (path.includes('/statement')) {
        return '/statements';
    }

    const deposit = path.match(/^\/leases\/(\d+)\/deposit$/);
    if (deposit) {
        return `/leases/${deposit[1]}`;
    }

    if (path.startsWith('/leases')) {
        return '/leases';
    }

    if (path.startsWith('/properties')) {
        return '/properties';
    }

    if (path.startsWith('/property-types')) {
        return '/property-types';
    }

    if (path.startsWith('/units')) {
        return '/units';
    }

    if (path.startsWith('/tenants')) {
        return '/tenants';
    }

    if (path.startsWith('/deposits')) {
        return '/leases';
    }

    if (path.startsWith('/checks')) {
        return '/collections';
    }

    if (path.startsWith('/collections')) {
        return '/collections';
    }

    if (path.startsWith('/expenses')) {
        return '/expenses';
    }

    if (path.startsWith('/service-contracts')) {
        return '/service-contracts';
    }

    if (path.startsWith('/profit-report')) {
        return '/profit-report';
    }

    if (path.startsWith('/users')) {
        return '/users';
    }

    return '/';
}

export function goBack(fallback) {
    const here = `${window.location.pathname}${window.location.search}`;
    const back = previousPlace();
    const hinted = returnQuery();
    const target = (back && back !== here ? back : null) || (hinted && hinted !== here ? hinted : null) || fallback || '/';

    const next = target === here ? (fallback && fallback !== here ? fallback : '/') : target;
    sessionStorage.setItem(BACKING, next);
    router.visit(next);
}
