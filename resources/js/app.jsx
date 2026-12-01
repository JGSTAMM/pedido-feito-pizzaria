import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import './echo';
import '../css/app.css';

// Global error filter for benign third-party browser extensions (e.g. background.js disconnected port errors)
if (typeof window !== 'undefined') {
    window.addEventListener('unhandledrejection', (event) => {
        const msg = String(event?.reason?.message || event?.reason || '');
        if (
            msg.includes('disconnected port object') ||
            msg.includes('Extension context invalidated') ||
            msg.includes('message channel closed')
        ) {
            event.preventDefault();
            event.stopPropagation();
        }
    });

    window.addEventListener('error', (event) => {
        const filename = String(event?.filename || '');
        const msg = String(event?.message || '');
        if (
            filename.includes('background.js') ||
            msg.includes('disconnected port object') ||
            msg.includes('Extension context invalidated')
        ) {
            event.preventDefault();
            event.stopPropagation();
        }
    });
}

createInertiaApp({
    resolve: name => {
        const pages = import.meta.glob(['./Pages/**/*.jsx', '!./Pages/**/__tests__/**'], { eager: true });
        return pages[`./Pages/${name}.jsx`];
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
