import { useEffect, useRef, useState } from 'react';

const hasIntersectionObserver =
    typeof window !== 'undefined' && 'IntersectionObserver' in window;

function LiveAnimatedCounter({ to, prefix, suffix, duration, className }) {
    const ref = useRef(null);
    const [display, setDisplay] = useState(to);
    const startedRef = useRef(false);

    useEffect(() => {
        const el = ref.current;
        if (!el || startedRef.current) return undefined;

        const observer = new IntersectionObserver(
            (entries) => {
                if (!entries[0]?.isIntersecting || startedRef.current) return;
                startedRef.current = true;
                observer.disconnect();

                const durationMs = Math.max(200, (duration || 1.1) * 1000);
                const start = performance.now();
                const tick = (now) => {
                    const progress = Math.min(1, (now - start) / durationMs);
                    const eased = 1 - Math.pow(1 - progress, 3);
                    setDisplay(Math.round(to * eased));
                    if (progress < 1) {
                        requestAnimationFrame(tick);
                    }
                };
                requestAnimationFrame(tick);
            },
            { threshold: 0.35 }
        );

        observer.observe(el);
        return () => observer.disconnect();
    }, [to, duration]);

    return (
        <span ref={ref} className={className}>
            {prefix}{display}{suffix}
        </span>
    );
}

/**
 * Animated numeric counter triggered smoothly when entering viewport (falls back cleanly in JSDOM).
 */
export function AnimatedCounter({
    to,
    prefix = '',
    suffix = '',
    duration = 1.2,
    className = '',
}) {
    if (!hasIntersectionObserver) {
        return <span className={className}>{prefix}{to}{suffix}</span>;
    }

    return (
        <LiveAnimatedCounter
            to={to}
            prefix={prefix}
            suffix={suffix}
            duration={duration}
            className={className}
        />
    );
}

/**
 * Lightweight grid container & item wrappers (zero JS layout measurement on mount).
 */
export function StaggerGrid({ children, className = '' }) {
    return <div className={className}>{children}</div>;
}

export function StaggerItem({ children, className = '' }) {
    return <div className={className}>{children}</div>;
}

/**
 * Lightweight reveal wrapper (instant paint, zero forced reflow).
 */
export function SmoothReveal({ children, className = '' }) {
    return <div className={className}>{children}</div>;
}

/**
 * Interactive card with a cursor-following radial purple spotlight and smooth CSS hover lift.
 */
export function SpotlightCard({
    children,
    className = '',
    spotlightColor = 'rgba(124, 58, 237, 0.16)',
}) {
    const cardRef = useRef(null);
    const [cursor, setCursor] = useState({ x: 0, y: 0, active: false });

    const handleMouseMove = (e) => {
        if (!cardRef.current) return;
        const rect = cardRef.current.getBoundingClientRect();
        setCursor({
            x: e.clientX - rect.left,
            y: e.clientY - rect.top,
            active: true,
        });
    };

    return (
        <div
            ref={cardRef}
            onMouseMove={handleMouseMove}
            onMouseLeave={() => setCursor((prev) => ({ ...prev, active: false }))}
            className={`relative min-w-0 overflow-visible transition-transform duration-300 hover:-translate-y-1.5 ${className}`}
        >
            {cursor.active && (
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 z-0 rounded-[inherit] overflow-hidden transition-opacity duration-300"
                    style={{
                        background: `radial-gradient(260px circle at ${cursor.x}px ${cursor.y}px, ${spotlightColor}, transparent 80%)`,
                    }}
                />
            )}
            <div className="relative z-10 h-full flex flex-col justify-between min-w-0">
                {children}
            </div>
        </div>
    );
}

/**
 * Continuous GPU-accelerated pure-CSS horizontal marquee ticker for badges and integrations.
 */
export function InfiniteTicker({ items = [], speedSeconds = 26 }) {
    if (!Array.isArray(items) || items.length === 0) return null;
    const doubled = [...items, ...items];

    return (
        <div className="relative w-full overflow-hidden py-2 select-none">
            <div className="pointer-events-none absolute left-0 top-0 bottom-0 w-12 bg-gradient-to-r from-white dark:from-[#0D0D12] to-transparent z-10" />
            <div className="pointer-events-none absolute right-0 top-0 bottom-0 w-12 bg-gradient-to-l from-white dark:from-[#0D0D12] to-transparent z-10" />

            <div
                style={{ '--pf-marquee-dur': `${speedSeconds}s` }}
                className="flex items-center gap-3 w-max pf-anim-marquee"
            >
                {doubled.map((item, idx) => (
                    <div
                        key={`${item.label || item.name}-${idx}`}
                        className="inline-flex items-center gap-2 px-3.5 py-2 rounded-full border border-black/8 dark:border-white/10 bg-[#F4F5F7] dark:bg-[#14141B] text-xs font-mono font-bold text-black/80 dark:text-slate-200 shrink-0 shadow-2xs"
                    >
                        {item.icon && <span className="text-sm">{item.icon}</span>}
                        <span>{item.label || item.name}</span>
                        {item.badge && (
                            <span className="px-1.5 py-0.5 rounded-full bg-[#7C3AED]/15 text-[#5B21B6] dark:text-purple-300 text-[10px]">
                                {item.badge}
                            </span>
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}

/**
 * Pure-CSS ambient radial light orbs (zero JS scroll listeners / zero forced reflow on mount).
 */
export function AmbientParallaxOrbs() {
    return (
        <div
            aria-hidden="true"
            className="pointer-events-none fixed inset-0 z-0 overflow-hidden"
        >
            <div
                style={{
                    background:
                        'radial-gradient(closest-side, rgba(124, 58, 237, 0.11) 0%, rgba(124, 58, 237, 0.03) 55%, rgba(124, 58, 237, 0) 100%)',
                }}
                className="absolute -top-24 -left-32 w-[520px] h-[520px]"
            />
            <div
                style={{
                    background:
                        'radial-gradient(closest-side, rgba(16, 185, 129, 0.08) 0%, rgba(124, 58, 237, 0.03) 55%, rgba(16, 185, 129, 0) 100%)',
                }}
                className="absolute top-1/3 -right-36 w-[500px] h-[500px]"
            />
        </div>
    );
}
