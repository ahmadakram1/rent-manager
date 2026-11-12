import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { fallbackFor, goBack, rememberPlace } from '../lib/back';
import { btn, btnOutline, btnPaper } from '../lib/ui';

const links = [
    { key: 'dashboard', href: '/', label: 'اللوحة' },
    { key: 'profit', href: '/profit-report', label: 'تقرير الربح' },
    { key: 'properties', href: '/properties', label: 'العقارات' },
    { key: 'properties', href: '/property-types', label: 'أنواع العقارات' },
    { key: 'units', href: '/units', label: 'الوحدات' },
    { key: 'tenants', href: '/tenants', label: 'المستأجرون' },
    { key: 'leases', href: '/leases', label: 'العقود' },
    { key: 'reminders', href: '/reminders', label: 'التذكيرات' },
    { key: 'collections', href: '/collections', label: 'التحصيل' },
    { key: 'approvals', href: '/approvals', label: 'الاعتمادات', admin: true },
    { key: 'receipts', href: '/receipts', label: 'السندات' },
    { key: 'statements', href: '/statements', label: 'كشف الحساب' },
    { key: 'expenses', href: '/expenses', label: 'المصروفات' },
    { key: 'services', href: '/service-contracts', label: 'عقود الخدمات' },
    { key: 'account', href: '/password', label: 'الحساب' },
];

function isActive(path, href) {
    if (href === '/') {
        return path === '/';
    }

    if (path === '/statements' || path.endsWith('/statement')) {
        return href === '/statements';
    }

    if (href === '/properties' && path.startsWith('/property-types')) {
        return false;
    }

    return path === href || path.startsWith(`${href}/`);
}

const topLevel = new Set([
    '/',
    '/properties',
    '/property-types',
    '/units',
    '/tenants',
    '/leases',
    '/reminders',
    '/collections',
    '/approvals',
    '/receipts',
    '/statements',
    '/expenses',
    '/service-contracts',
    '/profit-report',
    '/users',
    '/activity-logs',
    '/password',
]);

export default function AppLayout({ title, children }) {
    const { auth, flash } = usePage().props;
    const { url } = usePage();
    const path = url.split('?')[0];
    const [open, setOpen] = useState(false);

    useEffect(() => {
        rememberPlace(url);
    }, [url]);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const previous = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.body.style.overflow = previous;
        };
    }, [open]);

    const allowed = auth.user?.permissions ?? [];
    const visible = links.filter((link) => {
        if (link.admin) {
            return Boolean(auth.user?.is_admin);
        }

        if (auth.user?.is_admin) {
            return true;
        }

        if (link.href === '/property-types') {
            return Boolean(auth.user?.is_admin);
        }

        if (link.href === '/password') {
            return true;
        }

        if (link.href === '/properties' || link.href === '/units') {
            return Boolean(auth.user?.property_access) || allowed.includes(link.key);
        }

        return allowed.includes(link.key);
    });

    const nav = (
        <nav className="space-y-1">
            {visible.map((link) => (
                <Link
                    key={link.href}
                    href={link.href}
                    onClick={() => setOpen(false)}
                    className={`block rounded-lg px-3 py-2.5 text-sm font-medium transition ${
                        isActive(path, link.href) ? 'bg-white/15 text-paper' : 'text-paper/80 hover:bg-white/10 hover:text-paper'
                    }`}
                >
                    {link.label}
                </Link>
            ))}
        </nav>
    );

    return (
        <div className="min-h-screen bg-sand text-ink lg:grid lg:grid-cols-[16rem_minmax(0,1fr)]">
            <Head title={title} />
            <aside className="sticky top-0 z-30 hidden h-screen flex-col self-start overflow-y-auto bg-pine p-4 text-paper lg:flex">
                <div>
                    <p className="text-xs font-medium text-paper/60">المشغّل</p>
                    <p className="mt-1 text-base font-semibold leading-snug">إدارة العقارات والإيجارات</p>
                </div>
                <div className="mt-6 flex-1">{nav}</div>
                <div className="space-y-2 border-t border-white/10 pt-4">
                    <p className="text-sm font-medium">{auth.user?.name}</p>
                    {auth.user?.is_admin ? (
                        <>
                            <Link href="/activity-logs" className={`block text-sm font-medium ${isActive(path, '/activity-logs') ? 'text-paper' : 'text-paper/75'}`}>
                                سجل الإجراءات
                            </Link>
                            <Link href="/users" className={`block text-sm font-medium ${isActive(path, '/users') ? 'text-paper' : 'text-paper/75'}`}>
                                المستخدمون
                            </Link>
                        </>
                    ) : null}
                    <button type="button" onClick={() => router.post('/logout')} className={btnPaper}>
                        خروج
                    </button>
                </div>
            </aside>

            {open ? (
                <div className="fixed inset-0 z-40 overflow-y-auto overscroll-contain bg-pine text-paper lg:hidden">
                    <div className="sticky top-0 z-10 flex items-center justify-between bg-pine p-4">
                        <p className="text-base font-semibold">القائمة</p>
                        <button type="button" onClick={() => setOpen(false)} className={btnPaper}>
                            إغلاق
                        </button>
                    </div>
                    <div className="space-y-4 px-4 pb-[max(1.5rem,env(safe-area-inset-bottom))]">
                        {nav}
                        <div className="space-y-2 border-t border-white/10 pt-4">
                            {auth.user?.is_admin ? (
                                <>
                                    <Link href="/activity-logs" onClick={() => setOpen(false)} className="block text-sm font-medium">
                                        سجل الإجراءات
                                    </Link>
                                    <Link href="/users" onClick={() => setOpen(false)} className="block text-sm font-medium">
                                        المستخدمون
                                    </Link>
                                </>
                            ) : null}
                            <button type="button" onClick={() => router.post('/logout')} className={btnPaper}>
                                خروج
                            </button>
                        </div>
                    </div>
                </div>
            ) : null}

            <div className="min-w-0">
                <header className="sticky top-0 z-20 flex items-center justify-between gap-2 border-b border-sand-deep/80 bg-sand/95 px-3 py-2 backdrop-blur lg:hidden">
                    <p className="truncate text-base font-semibold">{title}</p>
                    <button type="button" onClick={() => setOpen(true)} className={`${btn} shrink-0`}>
                        القائمة
                    </button>
                </header>
                <main className="w-full min-w-0 px-3 py-4 md:px-8 md:py-8">
                    {flash?.success ? (
                        <div className="mb-4 flex flex-wrap items-center gap-3 rounded-lg bg-mist px-3 py-2 text-sm font-medium text-pine">
                            <span>{flash.success}</span>
                            {flash.receipt_url ? (
                                <Link href={flash.receipt_url} className="underline">
                                    فتح السند
                                </Link>
                            ) : null}
                        </div>
                    ) : null}
                    {flash?.error ? (
                        <div className="mb-4 rounded-lg bg-white px-3 py-2 text-sm font-medium text-clay ring-1 ring-clay/20">{flash.error}</div>
                    ) : null}
                    {auth.user && !auth.user.two_factor_enabled && path !== '/password' ? (
                        <Link href="/password" className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-pine/20 bg-paper px-4 py-3">
                            <span className="min-w-0">
                                <span className="block font-semibold">فعّل رمز التطبيق</span>
                                <span className="mt-1 block text-sm text-ink">الدخول ما زال بكلمة المرور فقط إلى أن تمسحه من الحساب وتأكد الرمز.</span>
                            </span>
                            <span className={`${btn} shrink-0`}>الحساب</span>
                        </Link>
                    ) : null}
                    <h1 className="mb-5 hidden text-2xl font-semibold lg:block">{title}</h1>
                    {children}
                    {topLevel.has(path) ? null : (
                        <div className="mt-8">
                            <button type="button" onClick={() => goBack(fallbackFor(path))} className={btnOutline}>
                                رجوع
                            </button>
                        </div>
                    )}
                </main>
            </div>
        </div>
    );
}
