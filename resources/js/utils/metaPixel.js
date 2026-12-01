/**
 * Lightweight Meta Pixel (fbevents.js) wrapper for Digital Menu & Checkout.
 * Only initializes when the store has configured a valid numeric meta_pixel_id.
 */
export function initMetaPixel(pixelId) {
    if (typeof window === 'undefined') return;
    const cleanId = String(pixelId || '').trim();
    if (!cleanId) return;

    if (!window.fbq) {
        (function (f, b, e, v, n, t, s) {
            if (f.fbq) return;
            n = f.fbq = function () {
                if (n.callMethod) {
                    n.callMethod.apply(n, arguments);
                } else {
                    n.queue.push(arguments);
                }
            };
            if (!f._fbq) f._fbq = n;
            n.push = n;
            n.loaded = true;
            n.version = '2.0';
            n.queue = [];
            t = b.createElement(e);
            t.async = true;
            t.src = v;
            s = b.getElementsByTagName(e)[0];
            if (s && s.parentNode) {
                s.parentNode.insertBefore(t, s);
            }
        })(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
    }

    if (window.__pfInitializedPixelId !== cleanId) {
        window.fbq('init', cleanId);
        window.fbq('track', 'PageView');
        window.__pfInitializedPixelId = cleanId;
    }
}

export function trackPixelEvent(eventName, params = {}, eventId = null) {
    if (typeof window === 'undefined' || typeof window.fbq !== 'function') return;
    if (eventId) {
        window.fbq('track', eventName, params, { eventID: String(eventId) });
    } else {
        window.fbq('track', eventName, params);
    }
}
