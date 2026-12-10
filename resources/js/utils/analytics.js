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

function normalizeE164Br(phone) {
    const digits = String(phone || '').replace(/\D+/g, '');
    if (!digits) return null;
    if (digits.startsWith('55') && digits.length >= 12) return `+${digits}`;
    if (digits.length === 10 || digits.length === 11) return `+55${digits}`;
    return `+${digits}`;
}

export function trackGoogleAdsQuote(url = undefined) {
    if (typeof window === 'undefined') return;
    try {
        if (typeof window.gtagSendEvent === 'function') {
            window.gtagSendEvent(url);
        } else if (typeof window.gtag === 'function') {
            window.gtag('event', 'ads_conversion_Solicitar_cota_o_1', {
                event_timeout: 2000,
            });
        }
    } catch {
        // Ignore analytics failures
    }
}

export function trackGoogleAdsSubscription({ email = '', phone = '', value = 120, currency = 'BRL' } = {}) {
    if (typeof window === 'undefined') return;
    try {
        if (typeof window.gtag === 'function') {
            const userData = {};
            const cleanEmail = String(email || '').trim().toLowerCase();
            const cleanPhone = normalizeE164Br(phone);
            if (cleanEmail) userData.email = cleanEmail;
            if (cleanPhone) userData.phone_number = cleanPhone;
            if (Object.keys(userData).length > 0) {
                window.gtag('set', 'user_data', userData);
            }
            window.gtag('event', 'conversion', {
                send_to: 'AW-18593867153/K6VnCNbalscdEJHLn6JF',
                value,
                currency,
            });
        } else if (typeof window.gtag_report_conversion === 'function') {
            window.gtag_report_conversion();
        }
    } catch {
        // Ignore analytics failures
    }
}
