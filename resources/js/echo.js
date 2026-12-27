import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

if (typeof window !== 'undefined') {
    window.Pusher = Pusher;
}

let echoInstance = null;
let echoDisabled = false;

/**
 * Lazy Laravel Echo initializer (Reverb broadcaster).
 * Connects on demand only when a real-time screen (KDS / Floor) mounts,
 * uses plain 'ws' on HTTP to avoid invalid TLS handshakes on local port 8080,
 * and disconnects cleanly if the local Reverb daemon is offline so DevTools stays error-free.
 */
export function getEcho() {
    if (typeof window === 'undefined' || echoDisabled) {
        return null;
    }

    if (echoInstance) {
        return echoInstance;
    }

    const enabledFlag = import.meta.env.VITE_REVERB_ENABLED;
    if (enabledFlag === 'false' || enabledFlag === '0') {
        echoDisabled = true;
        return null;
    }

    const appKey = import.meta.env.VITE_REVERB_APP_KEY;
    if (!appKey || appKey.trim() === '' || appKey === 'undefined') {
        echoDisabled = true;
        return null;
    }

    const configuredHost = import.meta.env.VITE_REVERB_HOST;
    const isLoopback = !configuredHost || configuredHost === 'localhost' || configuredHost === '127.0.0.1';
    const currentHost = window.location.hostname;
    const bareConfigured = configuredHost ? configuredHost.replace(/^www\./i, '').toLowerCase() : '';
    const isSameBaseDomain = Boolean(
        bareConfigured &&
        (currentHost.toLowerCase() === bareConfigured || currentHost.toLowerCase().endsWith(`.${bareConfigured}`))
    );
    const wsHost = (isLoopback || isSameBaseDomain) ? currentHost : configuredHost;
    const scheme = (import.meta.env.VITE_REVERB_SCHEME ?? 'http').toLowerCase();
    const forceTLS = scheme === 'https' && window.location.protocol === 'https:';
    const port = Number(import.meta.env.VITE_REVERB_PORT ?? (forceTLS ? 443 : 8080));

    try {
        echoInstance = new Echo({
            broadcaster: 'reverb',
            key: appKey,
            wsHost,
            wsPort: port,
            wssPort: port,
            forceTLS,
            enabledTransports: forceTLS ? ['ws', 'wss'] : ['ws'],
        });

        const connection = echoInstance?.connector?.pusher?.connection;
        if (connection) {
            connection.bind('error', () => {
                // If local Reverb daemon is not running, stop endless reconnect loops
                if (isLoopback && connection.state !== 'connected') {
                    echoDisabled = true;
                    try {
                        echoInstance.disconnect();
                    } catch {
                        // ignore disconnect errors
                    }
                    echoInstance = null;
                    window.Echo = null;
                }
            });
        }

        window.Echo = echoInstance;
        return echoInstance;
    } catch {
        echoDisabled = true;
        echoInstance = null;
        window.Echo = null;
        return null;
    }
}

if (typeof window !== 'undefined') {
    window.Echo = null;
    window.getEcho = getEcho;
}
