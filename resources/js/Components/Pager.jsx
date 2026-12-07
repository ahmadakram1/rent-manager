import { Link } from '@inertiajs/react';
import { btn, btnLight } from '../lib/ui';

function pageKey(page) {
    const sample = page.next || page.prev;
    if (!sample || typeof window === 'undefined') {
        return 'page';
    }

    const url = new URL(sample, window.location.origin);
    const key = [...url.searchParams.keys()].find((name) => name === 'page' || name.endsWith('_page'));

    return key || 'page';
}

function hrefFor(key, number) {
    if (typeof window === 'undefined') {
        return '#';
    }

    const url = new URL(window.location.href);
    if (number <= 1) {
        url.searchParams.delete(key);
    } else {
        url.searchParams.set(key, String(number));
    }

    return `${url.pathname}${url.search}`;
}

function visiblePages(current, last) {
    const wanted = new Set([1, last]);
    for (let number = current - 1; number <= current + 1; number += 1) {
        wanted.add(number);
    }

    const pages = [...wanted].filter((number) => number >= 1 && number <= last).sort((a, b) => a - b);
    const items = [];
    let previous = 0;
    pages.forEach((number) => {
        if (previous && number - previous > 1) {
            items.push(`gap-${previous}`);
        }
        items.push(number);
        previous = number;
    });

    return items;
}

export default function Pager({ page }) {
    if (!page || page.last <= 1) {
        return null;
    }

    const key = pageKey(page);
    const current = Number(page.current) || 1;
    const last = Number(page.last) || 1;

    return (
        <nav className="mt-4 flex flex-wrap items-center justify-center gap-2" aria-label="ترقيم الصفحات">
            {page.prev ? (
                <Link href={page.prev} className={btnLight}>
                    السابق
                </Link>
            ) : (
                <span className={`${btnLight} pointer-events-none opacity-40`}>السابق</span>
            )}
            {visiblePages(current, last).map((item) => (
                typeof item === 'string' ? (
                    <span key={item} className="px-1 text-muted">…</span>
                ) : item === current ? (
                    <span key={item} className={btn} aria-current="page">
                        {item}
                    </span>
                ) : (
                    <Link key={item} href={hrefFor(key, item)} className={`${btnLight} min-w-10`}>
                        {item}
                    </Link>
                )
            ))}
            {page.next ? (
                <Link href={page.next} className={btnLight}>
                    التالي
                </Link>
            ) : (
                <span className={`${btnLight} pointer-events-none opacity-40`}>التالي</span>
            )}
        </nav>
    );
}
