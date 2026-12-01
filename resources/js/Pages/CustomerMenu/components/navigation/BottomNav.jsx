import { useEffect } from 'react';
import { Link, usePage, router } from '@inertiajs/react';
import useI18n from '@/hooks/useI18n';
import { useCart } from '../../hooks/useCart';
import { menuPath } from '../../utils/menuHelpers';

export default function BottomNav({ onOpenProfile }) {
    const { t } = useI18n();
    const { url } = usePage();
    const { cartItemCount } = useCart();

    const cleanUrl = url.split('?')[0];
    const homeHref = menuPath('');
    const ordersHref = menuPath('/orders');
    const cartHref = menuPath('/cart');
    const profileHref = menuPath('/store-profile');

    const isActive = (path) => {
        if (path === homeHref) {
            return cleanUrl === homeHref;
        }
        return cleanUrl.startsWith(path);
    };

    useEffect(() => {
        if (typeof window === 'undefined') return;

        const checkStaleState = () => {
            if (sessionStorage.getItem('checkout_completed') === 'true') {
                sessionStorage.removeItem('checkout_completed');
                router.reload({ only: ['activeOrdersCount'] });
            }
        };

        // Check immediately on mount
        checkStaleState();

        // Also check on popstate for browser back navigations
        const handlePopState = () => {
            setTimeout(checkStaleState, 50); // Small delay to let Inertia restore cache first
        };

        window.addEventListener('popstate', handlePopState);
        return () => window.removeEventListener('popstate', handlePopState);
    }, []);

    return (
        <div className="fixed bottom-0 left-0 right-0 z-40 pb-safe w-full border-t border-white/5 bg-[#131118]/90 backdrop-blur-xl supports-[backdrop-filter]:bg-[#131118]/70">
            <nav className="mx-auto flex h-16 max-w-lg items-center justify-around px-4">
                <Link
                    href={homeHref}
                    className={`flex flex-col items-center justify-center w-full h-full gap-1 transition-colors ${isActive(homeHref) ? 'text-primary' : 'text-text-muted hover:text-white'
                        }`}
                >
                    <span className="material-symbols-outlined text-[22px] font-light leading-none block">home</span>
                    <span className="text-[10px] font-bold">{t('digital_menu.nav.home') || 'Início'}</span>
                </Link>

                <Link
                    href={ordersHref}
                    className={`relative flex flex-col items-center justify-center w-full h-full gap-1 transition-colors ${isActive(ordersHref) ? 'text-primary' : 'text-text-muted hover:text-white'
                        }`}
                >
                    <div className="relative flex flex-col items-center justify-center">
                        <span className="material-symbols-outlined text-[22px] font-light leading-none block">receipt_long</span>
                        {usePage().props.activeOrdersCount > 0 && (
                            <span className="absolute -top-1 -right-2.5 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-black text-black shadow-lg ring-2 ring-[#0D0D12]">
                                {usePage().props.activeOrdersCount}
                            </span>
                        )}
                    </div>
                    <span className="text-[10px] font-bold">{t('digital_menu.nav.orders') || 'Pedidos'}</span>
                </Link>

                <Link
                    href={cartHref}
                    className={`relative flex flex-col items-center justify-center w-full h-full gap-1 transition-colors ${isActive(cartHref) ? 'text-primary' : 'text-text-muted hover:text-white'
                        }`}
                >
                    <div className="relative flex flex-col items-center justify-center">
                        <span className="material-symbols-outlined text-[22px] font-light leading-none block mt-[-1px]">shopping_bag</span>
                        {cartItemCount > 0 && (
                            <span className="absolute -top-1.5 -right-2 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-primary px-1 text-[9px] font-black text-white shadow-lg ring-2 ring-[#131118]">
                                {cartItemCount}
                            </span>
                        )}
                    </div>
                    <span className="text-[10px] font-bold">{t('digital_menu.cart.title') || 'Carrinho'}</span>
                </Link>

                <Link
                    href={profileHref}
                    className={`flex flex-col items-center justify-center w-full h-full gap-1 transition-colors ${isActive(profileHref) ? 'text-primary' : 'text-text-muted hover:text-white'
                        }`}
                >
                    <span className="material-symbols-outlined text-[22px] font-light leading-none block">person</span>
                    <span className="text-[10px] font-bold">{t('digital_menu.nav.profile') || 'Perfil'}</span>
                </Link>
            </nav>
        </div>
    );
}
