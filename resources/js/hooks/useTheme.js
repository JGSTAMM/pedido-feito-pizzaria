import { useState, useEffect, useCallback } from 'react';

const STORAGE_KEY = 'pf_theme';
const THEME_CHANGE_EVENT = 'pf-theme-change';

function resolveSystemTheme() {
    if (typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    return 'light';
}

function getStoredPreference() {
    if (typeof window === 'undefined') return 'system';
    const saved = window.localStorage.getItem(STORAGE_KEY);
    if (saved === 'light' || saved === 'dark' || saved === 'system') {
        return saved;
    }
    return 'system';
}

function resolveEffectiveTheme(preference) {
    if (preference === 'light' || preference === 'dark') {
        return preference;
    }
    return resolveSystemTheme();
}

function applyThemeToDom(resolvedTheme) {
    if (typeof document === 'undefined') return;
    const root = document.documentElement;
    root.classList.toggle('dark', resolvedTheme === 'dark');
    root.classList.toggle('light', resolvedTheme === 'light');
    root.setAttribute('data-theme', resolvedTheme);

    const csMeta = document.querySelector('meta[name="color-scheme"]');
    if (csMeta) {
        csMeta.setAttribute('content', resolvedTheme);
    }

    const tcMeta = document.querySelector('meta[name="theme-color"]');
    if (tcMeta) {
        tcMeta.setAttribute('content', resolvedTheme === 'light' ? '#F4F5F7' : '#0D0D12');
    }
}

export default function useTheme() {
    const [preference, setPreferenceState] = useState(getStoredPreference);
    const [theme, setThemeState] = useState(() => resolveEffectiveTheme(getStoredPreference()));

    useEffect(() => {
        const resolved = resolveEffectiveTheme(preference);
        setThemeState(resolved);
        applyThemeToDom(resolved);
    }, [preference]);

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;

        const handleThemeEvent = (event) => {
            const nextPref = event?.detail?.preference || getStoredPreference();
            const resolved = resolveEffectiveTheme(nextPref);
            setPreferenceState(nextPref);
            setThemeState(resolved);
            applyThemeToDom(resolved);
        };

        const handleStorage = (event) => {
            if (event.key === STORAGE_KEY) {
                const nextPref = getStoredPreference();
                const resolved = resolveEffectiveTheme(nextPref);
                setPreferenceState(nextPref);
                setThemeState(resolved);
                applyThemeToDom(resolved);
            }
        };

        const mediaQuery = typeof window.matchMedia === 'function'
            ? window.matchMedia('(prefers-color-scheme: dark)')
            : null;

        const handleSystemChange = () => {
            if (getStoredPreference() === 'system') {
                const resolved = resolveSystemTheme();
                setThemeState(resolved);
                applyThemeToDom(resolved);
            }
        };

        window.addEventListener(THEME_CHANGE_EVENT, handleThemeEvent);
        window.addEventListener('storage', handleStorage);
        mediaQuery?.addEventListener?.('change', handleSystemChange);

        return () => {
            window.removeEventListener(THEME_CHANGE_EVENT, handleThemeEvent);
            window.removeEventListener('storage', handleStorage);
            mediaQuery?.removeEventListener?.('change', handleSystemChange);
        };
    }, []);

    const setTheme = useCallback((nextPreference) => {
        const normalized = (nextPreference === 'dark' || nextPreference === 'light' || nextPreference === 'system')
            ? nextPreference
            : 'system';
        const resolved = resolveEffectiveTheme(normalized);

        setPreferenceState(normalized);
        setThemeState(resolved);

        if (typeof window !== 'undefined') {
            window.localStorage.setItem(STORAGE_KEY, normalized);
            applyThemeToDom(resolved);
            window.dispatchEvent(new CustomEvent(THEME_CHANGE_EVENT, {
                detail: { preference: normalized, theme: resolved },
            }));
        }
    }, []);

    const toggleTheme = useCallback(() => {
        setTheme(theme === 'dark' ? 'light' : 'dark');
    }, [theme, setTheme]);

    return {
        theme,
        preference,
        isLight: theme === 'light',
        isDark: theme === 'dark',
        isSystem: preference === 'system',
        setTheme,
        toggleTheme,
    };
}
