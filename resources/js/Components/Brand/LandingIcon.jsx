export default function LandingIcon({ name, className = 'w-4 h-4' }) {
    const common = {
        viewBox: '0 0 24 24',
        fill: 'none',
        stroke: 'currentColor',
        strokeWidth: 2,
        strokeLinecap: 'round',
        strokeLinejoin: 'round',
        'aria-hidden': 'true',
        className: `inline-block shrink-0 ${className}`,
    };

    switch (name) {
        case 'light_mode':
            return (
                <svg {...common}>
                    <circle cx="12" cy="12" r="4" />
                    <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
                </svg>
            );
        case 'dark_mode':
            return (
                <svg {...common}>
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
                </svg>
            );
        case 'expand_more':
            return (
                <svg {...common}>
                    <path d="m6 9 6 6 6-6" />
                </svg>
            );
        case 'expand_less':
            return (
                <svg {...common}>
                    <path d="m18 15-6-6-6 6" />
                </svg>
            );
        case 'menu':
            return (
                <svg {...common}>
                    <path d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            );
        case 'close':
            return (
                <svg {...common}>
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            );
        case 'arrow_back':
            return (
                <svg {...common}>
                    <path d="m12 19-7-7 7-7M19 12H5" />
                </svg>
            );
        case 'arrow_forward':
            return (
                <svg {...common}>
                    <path d="M5 12h14m-7-7 7 7-7 7" />
                </svg>
            );
        case 'open_in_new':
            return (
                <svg {...common}>
                    <path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
                </svg>
            );
        case 'add_business':
        case 'storefront':
            return (
                <svg {...common}>
                    <path d="M3 9l1-5h16l1 5M4 9v11h16V9M9 20v-6h6v6" />
                </svg>
            );
        case 'check_circle':
            return (
                <svg {...common}>
                    <circle cx="12" cy="12" r="9" />
                    <path d="m9 12 2 2 4-4" />
                </svg>
            );
        case 'trending_up':
        case 'show_chart':
            return (
                <svg {...common}>
                    <path d="m22 7-8.5 8.5-5-5L2 17M16 7h6v6" />
                </svg>
            );
        case 'chat':
        case 'chat_bubble_outline':
        case 'support_agent':
            return (
                <svg {...common}>
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                </svg>
            );
        case 'menu_book':
        case 'restaurant_menu':
            return (
                <svg {...common}>
                    <path d="M2 6s1.5-2 5-2 5 2 5 2v14s-1.5-1-5-1-5 1-5 1V6zM22 6s-1.5-2-5-2-5 2-5 2v14s1.5-1 5-1 5 1 5 1V6z" />
                </svg>
            );
        case 'table_restaurant':
            return (
                <svg {...common}>
                    <path d="M3 8h18M5 8v11M19 8v11M8 13h8" />
                </svg>
            );
        case 'send':
            return (
                <svg {...common}>
                    <path d="m22 2-7 20-4-9-9-4Z" />
                    <path d="M22 2 11 13" />
                </svg>
            );
        case 'sync':
        case 'autorenew':
            return (
                <svg {...common}>
                    <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
                    <path d="M3 3v5h5M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16" />
                    <path d="M16 16h5v5" />
                </svg>
            );
        case 'star':
        case 'stars':
            return (
                <svg {...common}>
                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" />
                </svg>
            );
        case 'star_filled':
            return (
                <svg {...common} fill="currentColor" stroke="none">
                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" />
                </svg>
            );
        case 'mail':
            return (
                <svg {...common}>
                    <rect x="2" y="4" width="20" height="16" rx="2" />
                    <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
                </svg>
            );
        case 'smartphone':
            return (
                <svg {...common}>
                    <rect x="5" y="2" width="14" height="20" rx="2" ry="2" />
                    <line x1="12" y1="18" x2="12.01" y2="18" />
                </svg>
            );
        case 'lock':
            return (
                <svg {...common}>
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                    <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                </svg>
            );
        case 'lock_reset':
            return (
                <svg {...common}>
                    <rect x="4" y="11" width="16" height="10" rx="2" />
                    <path d="M8 11V7a4 4 0 0 1 8 0v4" />
                    <circle cx="12" cy="16" r="1" />
                </svg>
            );
        case 'visibility':
            return (
                <svg {...common}>
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
            );
        case 'visibility_off':
            return (
                <svg {...common}>
                    <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" />
                    <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                    <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                    <line x1="2" y1="2" x2="22" y2="22" />
                </svg>
            );
        case 'error':
            return (
                <svg {...common}>
                    <circle cx="12" cy="12" r="10" />
                    <line x1="12" y1="8" x2="12" y2="12" />
                    <line x1="12" y1="16" x2="12.01" y2="16" />
                </svg>
            );
        case 'help':
            return (
                <svg {...common}>
                    <circle cx="12" cy="12" r="10" />
                    <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" />
                    <line x1="12" y1="17" x2="12.01" y2="17" />
                </svg>
            );
        case 'progress_activity':
            return (
                <svg {...common}>
                    <path d="M21 12a9 9 0 1 1-6.219-8.56" />
                </svg>
            );
        case 'confirmation_number':
        case 'percent':
            return (
                <svg {...common}>
                    <line x1="19" y1="5" x2="5" y2="19" />
                    <circle cx="6.5" cy="6.5" r="2.5" />
                    <circle cx="17.5" cy="17.5" r="2.5" />
                </svg>
            );
        case 'bar_chart':
            return (
                <svg {...common}>
                    <path d="M18 20V10M12 20V4M6 20v-6" />
                </svg>
            );
        case 'groups':
            return (
                <svg {...common}>
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                    <circle cx="9" cy="7" r="4" />
                    <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
                </svg>
            );
        case 'favorite':
        case 'favorite_border':
            return (
                <svg {...common}>
                    <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
                </svg>
            );
        case 'schedule':
            return (
                <svg {...common}>
                    <circle cx="12" cy="12" r="9" />
                    <path d="M12 7v5l3 2" />
                </svg>
            );
        case 'receipt_long':
            return (
                <svg {...common}>
                    <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z" />
                    <path d="M8 7h8M8 11h8M8 15h5" />
                </svg>
            );
        case 'hub':
            return (
                <svg {...common}>
                    <circle cx="12" cy="12" r="3" />
                    <circle cx="5" cy="6" r="2" />
                    <circle cx="19" cy="6" r="2" />
                    <circle cx="5" cy="18" r="2" />
                    <circle cx="19" cy="18" r="2" />
                    <path d="m7 7 3 3m4 0 3-3m-7 7-3 3m10 0-3-3" />
                </svg>
            );
        default:
            return (
                <svg {...common}>
                    <circle cx="12" cy="12" r="4" />
                </svg>
            );
    }
}
