import useTheme from '@/hooks/useTheme';
import LandingIcon from '@/Components/Brand/LandingIcon';

export default function ThemeToggle({ className = '', compact = false }) {
    const { isLight, toggleTheme } = useTheme();
    const label = isLight ? 'Ativar modo escuro' : 'Ativar modo claro';

    if (compact) {
        const hasCustomSize = /\b(size-|w-|h-)/.test(className);
        const sizeClasses = hasCustomSize ? '' : 'w-8 h-8 rounded-lg';

        return (
            <button
                type="button"
                onClick={toggleTheme}
                aria-label={label}
                aria-pressed={isLight}
                title={label}
                className={`inline-flex items-center justify-center border border-border-subtle bg-surface hover:bg-surface-hover text-slate-700 dark:text-slate-200 transition-colors cursor-pointer shrink-0 ${sizeClasses} ${className}`}
            >
                <LandingIcon
                    name={isLight ? 'light_mode' : 'dark_mode'}
                    className="w-[18px] h-[18px] text-purple-600 dark:text-purple-400"
                />
            </button>
        );
    }

    return (
        <button
            type="button"
            onClick={toggleTheme}
            aria-label={label}
            aria-pressed={isLight}
            title={label}
            className={`inline-flex items-center gap-1.5 h-8 px-2.5 rounded-full text-xs font-semibold border transition-all cursor-pointer ${
                isLight
                    ? 'bg-slate-100 border-slate-300 text-slate-800 hover:bg-slate-200 shadow-xs'
                    : 'bg-white/10 border-white/15 text-white hover:bg-white/15'
            } ${className}`}
        >
            <LandingIcon
                name={isLight ? 'light_mode' : 'dark_mode'}
                className="w-[15px] h-[15px] text-purple-600 dark:text-purple-400"
            />
            <span>{isLight ? 'Modo Claro' : 'Modo Escuro'}</span>
        </button>
    );
}
