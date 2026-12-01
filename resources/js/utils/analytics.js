export function trackPageView(urlPath, title) {
    if (typeof window === 'undefined' || typeof window.gtag !== 'function') {
        return;
    }

    try {
        window.gtag('event', 'page_view', {
            page_path: urlPath,
            page_location: window.location.href,
            page_title: title || document.title,
        });
    } catch {
        // Ignore analytics failures
    }
}

export function trackEvent(eventName, params = {}) {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        if (typeof window.pfTrackEvent === 'function') {
            window.pfTrackEvent(eventName, params);
        } else if (typeof window.gtag === 'function') {
            window.gtag('event', eventName, params);
        }
    } catch {
        // Ignore analytics failures
    }
}
