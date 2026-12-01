import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import axios from 'axios';
import './echo';
import '../css/app.css';
import { trackPageView } from './utils/analytics';

function syncActiveTenantSlug(pageProps) {
    if (typeof window === 'undefined') return;
    const slug = pageProps?.activeTenant?.slug || null;
    window.__PF_STORE_SLUG = slug;
    if (slug) {
        axios.defaults.headers.common['X-Store-Slug'] = slug;
    } else {
        delete axios.defaults.headers.common['X-Store-Slug'];
    }
}

if (typeof window !== 'undefined' && typeof window.fetch === 'function') {
    const nativeFetch = window.fetch.bind(window);
    window.fetch = (input, init = {}) => {
        const slug = window.__PF_STORE_SLUG;
        const urlStr = typeof input === 'string' ? input : (input?.url || '');
        if (slug && (urlStr.startsWith('/api/') || urlStr.includes('/api/digital-menu') || urlStr.includes('/api/customers'))) {
            const headers = new Headers(init?.headers || {});
            if (!headers.has('X-Store-Slug')) {
                headers.set('X-Store-Slug', slug);
            }
            return nativeFetch(input, { ...init, headers });
        }
        return nativeFetch(input, init);
    };
}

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
    resolve: (name) => {
        const pages = import.meta.glob(['./Pages/**/*.jsx', '!./Pages/**/__tests__/**']);
        const importer = pages[`./Pages/${name}.jsx`];
        if (!importer) {
            throw new Error(`Inertia page not found: ./Pages/${name}.jsx`);
        }

        return importer();
    },
    setup({ el, App, props }) {
        syncActiveTenantSlug(props?.initialPage?.props);
        router.on('navigate', (event) => {
            syncActiveTenantSlug(event?.detail?.page?.props);
            const targetUrl = event?.detail?.page?.url || window.location.pathname;
            trackPageView(targetUrl, document.title);
        });
        createRoot(el).render(<App {...props} />);
    },
});
