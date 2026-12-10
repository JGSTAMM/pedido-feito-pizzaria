import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import axios from 'axios';
import '../css/app.css';
import { trackPageView } from './utils/analytics';

function ensureAppIconFontsLoaded(componentName = '') {
    if (typeof document === 'undefined') return;
    const name = String(componentName || '');
    const isSvgOnlyAuthPage = name === 'Auth/Login' || name === 'Auth/ForgotPassword' || name === 'Auth/ResetPassword';
    if (name.startsWith('Landing/') || isSvgOnlyAuthPage) {
        return;
    }

    if (!document.getElementById('pf-material-symbols-font') && !document.querySelector('link[href*="Material+Symbols+Outlined"]')) {
        const iconLink = document.createElement('link');
        iconLink.id = 'pf-material-symbols-font';
        iconLink.rel = 'stylesheet';
        iconLink.href = 'https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block';
        document.head.appendChild(iconLink);
    }

    if (!document.getElementById('pf-work-sans-font') && !document.querySelector('link[href*="Work+Sans"]')) {
        const fontLink = document.createElement('link');
        fontLink.id = 'pf-work-sans-font';
        fontLink.rel = 'stylesheet';
        fontLink.href = 'https://fonts.googleapis.com/css2?family=Work+Sans:wght@400;500;600;700&display=swap';
        document.head.appendChild(fontLink);
    }
}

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
        ensureAppIconFontsLoaded(props?.initialPage?.component);
        router.on('navigate', (event) => {
            syncActiveTenantSlug(event?.detail?.page?.props);
            ensureAppIconFontsLoaded(event?.detail?.page?.component);
            const targetUrl = event?.detail?.page?.url || window.location.pathname;
            trackPageView(targetUrl, document.title);
        });
        createRoot(el).render(<App {...props} />);
    },
});
