import useTheme from '@/hooks/useTheme';

export default function ThemeToggle({ className = '', compact = false }) {
    const { isLight, toggleTheme } = useTheme();
    const label = isLight ? 'Ativar modo escuro' : 'Ativar modo claro';

    if (compact) {
        return (
            <button
                type="button"
                onClick={toggleTheme}
                aria-label={label}
                title={label}
                className={`inline-flex items-center justify-center w-7 h-7 rounded-lg border border-border-subtle bg-surface hover:bg-surface-hover text-text-muted hover:text-white transition-colors cursor-pointer shrink-0 ${className}`}
            >
                <span className="material-symbols-outlined text-[15px] text-purple-500 dark:text-purple-400">
                    {isLight ? 'light_mode' : 'dark_mode'}
                </span>
            </button>
        );
    }

    return (
        <button
            type="button"
            onClick={toggleTheme}
            aria-label={label}
            title={label}
            className={`inline-flex items-center gap-1.5 h-8 px-2.5 rounded-full text-xs font-semibold border transition-all cursor-pointer ${
                isLight
                    ? 'bg-gray-100 border-gray-300 text-gray-800 hover:bg-gray-200 shadow-xs'
                    : 'bg-white/10 border-white/15 text-white hover:bg-white/15'
            } ${className}`}
        >
            <span className="material-symbols-outlined text-[15px] text-purple-500 dark:text-purple-400">
                {isLight ? 'light_mode' : 'dark_mode'}
            </span>
            <span>{isLight ? 'Modo Claro' : 'Modo Escuro'}</span>
        </button>
    );
}
