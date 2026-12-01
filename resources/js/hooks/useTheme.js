import { useState, useEffect, useCallback } from 'react';

const STORAGE_KEY = 'pf_theme';

function getInitialTheme() {
    if (typeof window === 'undefined') return 'light';
    const saved = window.localStorage.getItem(STORAGE_KEY);
    if (saved === 'light' || saved === 'dark') return saved;
    return 'light';
}

export default function useTheme() {
    const [theme, setThemeState] = useState(getInitialTheme);

    const applyTheme = useCallback((nextTheme) => {
        if (typeof document === 'undefined') return;
        const root = document.documentElement;
        root.classList.toggle('dark', nextTheme === 'dark');
        root.classList.toggle('light', nextTheme === 'light');
        root.setAttribute('data-theme', nextTheme);
    }, []);

    useEffect(() => {
        applyTheme(theme);
    }, [theme, applyTheme]);

    const setTheme = useCallback((nextTheme) => {
        const resolved = nextTheme === 'dark' ? 'dark' : 'light';
        setThemeState(resolved);
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(STORAGE_KEY, resolved);
        }
        applyTheme(resolved);
    }, [applyTheme]);

    const toggleTheme = useCallback(() => {
        setTheme(theme === 'dark' ? 'light' : 'dark');
    }, [theme, setTheme]);

    return {
        theme,
        isLight: theme === 'light',
        isDark: theme === 'dark',
        setTheme,
        toggleTheme,
    };
}
