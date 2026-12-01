import { useEffect, useRef, useState } from 'react';
import { animate, motion, useInView, useScroll, useSpring, useTransform } from 'framer-motion';

const hasIntersectionObserver =
    typeof window !== 'undefined' && 'IntersectionObserver' in window;

function LiveAnimatedCounter({ to, prefix, suffix, duration, className }) {
    const ref = useRef(null);
    const inView = useInView(ref, { once: true, amount: 0.35 });
    const [display, setDisplay] = useState(0);

    useEffect(() => {
        if (!inView) return undefined;
        const controls = animate(0, to, {
            duration,
            ease: [0.22, 1, 0.36, 1],
            onUpdate: (latest) => setDisplay(Math.round(latest)),
        });
        return () => controls.stop();
    }, [inView, to, duration]);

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
 * Staggered grid container + child wrapper for cascading section reveals.
 */
export function StaggerGrid({ children, className = '', delay = 0 }) {
    if (!hasIntersectionObserver) {
        return <div className={className}>{children}</div>;
    }

    return (
        <motion.div
            initial="hidden"
            whileInView="visible"
            viewport={{ once: true, amount: 0.12, margin: '0px 0px -40px 0px' }}
            variants={{
                hidden: {},
                visible: {
                    transition: {
                        staggerChildren: 0.06,
                        delayChildren: delay,
                    },
                },
            }}
            className={className}
        >
            {children}
        </motion.div>
    );
}

export function StaggerItem({ children, className = '' }) {
    if (!hasIntersectionObserver) {
        return <div className={className}>{children}</div>;
    }

    return (
        <motion.div
            variants={{
                hidden: { opacity: 0, y: 20, scale: 0.97 },
                visible: {
                    opacity: 1,
                    y: 0,
                    scale: 1,
                    transition: { duration: 0.48, ease: [0.22, 1, 0.36, 1] },
                },
            }}
            className={className}
        >
            {children}
        </motion.div>
    );
}

/**
 * Smooth scroll-triggered reveal that degrades gracefully in Vitest/JSDOM.
 */
export function SmoothReveal({
    children,
    delay = 0,
    y = 26,
    className = '',
}) {
    if (!hasIntersectionObserver) {
        return <div className={className}>{children}</div>;
    }

    return (
        <motion.div
            initial={{ opacity: 0, y, scale: 0.985 }}
            whileInView={{ opacity: 1, y: 0, scale: 1 }}
            viewport={{ once: true, amount: 0.14, margin: '0px 0px -40px 0px' }}
            transition={{
                duration: 0.58,
                delay,
                ease: [0.22, 1, 0.36, 1],
            }}
            className={className}
        >
            {children}
        </motion.div>
    );
}

/**
 * Interactive card with a cursor-following radial purple spotlight (never clipped by box boundaries)
 * and smooth spring hover lift.
 */
export function SpotlightCard({
    children,
    className = '',
    spotlightColor = 'rgba(124, 58, 237, 0.16)',
    hoverLift = -6,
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
        <motion.div
            ref={cardRef}
            onMouseMove={handleMouseMove}
            onMouseLeave={() => setCursor((prev) => ({ ...prev, active: false }))}
            whileHover={{ y: hoverLift, scale: 1.012 }}
            transition={{ type: 'spring', stiffness: 320, damping: 24 }}
            className={`relative min-w-0 overflow-visible ${className}`}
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
        </motion.div>
    );
}

/**
 * Continuous GPU-accelerated horizontal marquee ticker for badges and integrations.
 */
export function InfiniteTicker({ items = [], speedSeconds = 26 }) {
    if (!Array.isArray(items) || items.length === 0) return null;
    const doubled = [...items, ...items];

    return (
        <div className="relative w-full overflow-hidden py-2 select-none">
            <div className="pointer-events-none absolute left-0 top-0 bottom-0 w-12 bg-gradient-to-r from-white dark:from-[#0D0D12] to-transparent z-10" />
            <div className="pointer-events-none absolute right-0 top-0 bottom-0 w-12 bg-gradient-to-l from-white dark:from-[#0D0D12] to-transparent z-10" />

            <motion.div
                animate={{ x: ['0%', '-50%'] }}
                transition={{
                    repeat: Infinity,
                    duration: speedSeconds,
                    ease: 'linear',
                }}
                className="flex items-center gap-3 w-max"
            >
                {doubled.map((item, idx) => (
                    <div
                        key={`${item.label || item.name}-${idx}`}
                        className="inline-flex items-center gap-2 px-3.5 py-2 rounded-full border border-black/8 dark:border-white/10 bg-[#F4F5F7] dark:bg-[#14141B] text-xs font-mono font-bold text-black/80 dark:text-slate-200 shrink-0 shadow-2xs"
                    >
                        {item.icon && <span className="text-sm">{item.icon}</span>}
                        <span>{item.label || item.name}</span>
                        {item.badge && (
                            <span className="px-1.5 py-0.5 rounded-full bg-[#7C3AED]/15 text-[#7C3AED] dark:text-purple-300 text-[10px]">
                                {item.badge}
                            </span>
                        )}
                    </div>
                ))}
            </motion.div>
        </div>
    );
}

/**
 * Soft parallax ambient radial light orbs that fade to 0% opacity before reaching their own bounding box
 * so they NEVER create a hard line or rectangular edge.
 */
export function AmbientParallaxOrbs() {
    const { scrollYProgress } = useScroll();
    const smoothProgress = useSpring(scrollYProgress, {
        stiffness: 90,
        damping: 26,
    });
    const yLeft = useTransform(smoothProgress, [0, 1], [0, -140]);
    const yRight = useTransform(smoothProgress, [0, 1], [0, 120]);

    return (
        <div
            aria-hidden="true"
            className="pointer-events-none fixed inset-0 z-0 overflow-hidden"
        >
            <motion.div
                style={{
                    y: yLeft,
                    background:
                        'radial-gradient(closest-side, rgba(124, 58, 237, 0.11) 0%, rgba(124, 58, 237, 0.03) 55%, rgba(124, 58, 237, 0) 100%)',
                }}
                className="absolute -top-24 -left-32 w-[520px] h-[520px]"
            />
            <motion.div
                style={{
                    y: yRight,
                    background:
                        'radial-gradient(closest-side, rgba(16, 185, 129, 0.08) 0%, rgba(124, 58, 237, 0.03) 55%, rgba(16, 185, 129, 0) 100%)',
                }}
                className="absolute top-1/3 -right-36 w-[500px] h-[500px]"
            />
        </div>
    );
}
