import { Link } from '@inertiajs/react';
import { btnLight } from '../lib/ui';

export default function Pager({ page }) {
    if (!page || page.last <= 1) {
        return null;
    }

    return (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
            {page.prev ? (
                <Link href={page.prev} className={btnLight}>
                    السابق
                </Link>
            ) : (
                <span />
            )}
            <span className="text-muted">
                صفحة {page.current} من {page.last}
            </span>
            {page.next ? (
                <Link href={page.next} className={btnLight}>
                    التالي
                </Link>
            ) : (
                <span />
            )}
        </div>
    );
}
