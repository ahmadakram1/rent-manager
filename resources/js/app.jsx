import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import '../css/app.css';
import './lib/latinDigits';

createInertiaApp({
    title: (title) => (title ? `${title} — إدارة العقارات والإيجارات` : 'إدارة العقارات والإيجارات'),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.jsx', { eager: true });

        return pages[`./Pages/${name}.jsx`];
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#143D2E',
        showSpinner: true,
    },
});
