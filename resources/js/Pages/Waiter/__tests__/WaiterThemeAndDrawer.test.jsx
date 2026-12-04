import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import WaiterIndex from '../Index';
import WaiterCounter from '../Counter';
import WaiterOrders from '../Orders';
import WaiterProfile from '../Profile';

let currentMockUrl = '/waiter';
const { routerReloadMock, orderChannelMock } = vi.hoisted(() => ({
    routerReloadMock: vi.fn((opts) => opts?.onFinish?.()),
    orderChannelMock: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { post: vi.fn(), reload: routerReloadMock, visit: vi.fn() },
    usePage: () => ({
        url: currentMockUrl,
        props: {
            flash: {},
            errors: {},
            auth: {
                user: { id: 'w-1', name: 'Carlos Garcom', role: 'waiter' },
            },
        },
    }),
}));

vi.mock('@/hooks/useI18n', () => {
    const mockI18n = () => ({
        t: (key) => {
            const map = {
                'nav.tables': 'Mesas',
                'nav.counter': 'Balcão',
                'nav.tabsOrders': 'Comandas',
                'nav.profile': 'Perfil',
                'floor.drawer.statusFree': 'Livre',
                'floor.drawer.statusOccupied': 'Ocupada',
                'floor.drawer.seats': '4 lugares',
                'floor.drawer.tabs.account': 'Pedidos / Conta',
                'floor.drawer.tabs.addItems': 'Novo Pedido',
                'floor.drawer.addItems.title': 'Catálogo de Itens',
                'floor.drawer.addItems.searchPlaceholder': 'Buscar produto...',
                'floor.drawer.addItems.all': 'Todos',
                'digital_menu.catalog.build_pizza': 'Montar Pizza',
                'floor.drawer.addItems.customPizzaSubtitle': 'Personalizar sabores e ingredientes',
            };
            return map[key] || key;
        },
        formatCurrency: (val) => `R$ ${Number(val || 0).toFixed(2).replace('.', ',')}`,
    });
    return {
        default: mockI18n,
        useI18n: mockI18n,
    };
});

vi.mock('@/Components/Brand/MascotAnimator', () => ({
    default: () => <div data-testid="mascot-mock" />,
}));

vi.mock('@/Components/ReceiptPrint', () => ({
    default: () => null,
}));

vi.mock('@/hooks/useOrderChannel', () => ({
    useOrderChannel: (opts) => orderChannelMock(opts),
}));

function setupMatchMedia(prefersDark = false) {
    const listeners = new Set();
    window.matchMedia = vi.fn().mockImplementation((query) => ({
        matches: query.includes('dark') ? prefersDark : false,
        media: query,
        addEventListener: (_evt, cb) => listeners.add(cb),
        removeEventListener: (_evt, cb) => listeners.delete(cb),
    }));
    return listeners;
}

describe('Waiter Theme Switching & Light-Mode Drawer Shell', () => {
    beforeEach(() => {
        window.localStorage.clear();
        document.documentElement.className = '';
        document.documentElement.removeAttribute('data-theme');
        document.head.innerHTML = '<meta name="color-scheme" content="light dark" /><meta name="theme-color" content="#8B5CF6" />';
        currentMockUrl = '/waiter';
        routerReloadMock.mockClear();
        orderChannelMock.mockClear();
        setupMatchMedia(false);
    });

    it('follows device light preference by default and toggles cleanly to dark and back to light', () => {
        render(
            <WaiterIndex
                tables={[{ id: 1, name: 'Mesa 01', seats: 4, status: 'free' }]}
                stats={{ total: 1, free: 1, occupied: 0 }}
                categories={['Pizzas', 'Bebidas']}
                products={[{ id: 10, type: 'product', name: 'Refrigerante Lata', category: 'Bebidas', price: 8 }]}
            />
        );

        expect(document.documentElement).toHaveClass('light');
        expect(document.documentElement.getAttribute('data-theme')).toBe('light');
        expect(document.querySelector('meta[name="color-scheme"]')?.getAttribute('content')).toBe('light');
        expect(document.querySelector('meta[name="theme-color"]')?.getAttribute('content')).toBe('#F4F5F7');

        const toggleBtn = screen.getByRole('button', { name: 'Ativar modo escuro' });
        fireEvent.click(toggleBtn);

        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
        expect(window.localStorage.getItem('pf_theme')).toBe('dark');
        expect(document.querySelector('meta[name="theme-color"]')?.getAttribute('content')).toBe('#0D0D12');

        const backToLightBtn = screen.getByRole('button', { name: 'Ativar modo claro' });
        fireEvent.click(backToLightBtn);

        expect(document.documentElement).toHaveClass('light');
        expect(window.localStorage.getItem('pf_theme')).toBe('light');
    });

    it('follows device dark mode automatically when no manual preference is saved', () => {
        setupMatchMedia(true);

        render(<WaiterOrders orders={[]} />);

        expect(document.documentElement).toHaveClass('dark');
        expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
    });

    it('renders TableOrderDrawer inside .pf-app-shell with synced ThemeToggle and visible active tab', () => {
        render(
            <WaiterIndex
                tables={[{ id: 1, name: 'Mesa 01', seats: 4, status: 'free' }]}
                stats={{ total: 1, free: 1, occupied: 0 }}
                categories={['Pizzas', 'Bebidas']}
                products={[{ id: 10, type: 'product', name: 'Água Mineral', category: 'Bebidas', price: 5 }]}
            />
        );

        fireEvent.click(screen.getByText('Mesa 01'));

        const closeBtn = screen.getByRole('button', { name: 'Fechar mesa' });
        const drawerRoot = closeBtn.closest('.pf-app-shell');
        expect(drawerRoot).not.toBeNull();

        const drawerToggles = within(drawerRoot).getAllByRole('button', { name: 'Ativar modo escuro' });
        expect(drawerToggles.length).toBeGreaterThanOrEqual(1);

        const addItemsTab = within(drawerRoot).getByRole('button', { name: 'Novo Pedido' });
        expect(addItemsTab.className).toContain('text-primary');

        // Toggling from inside the drawer updates document theme & header toggle in sync
        fireEvent.click(drawerToggles[0]);
        expect(document.documentElement).toHaveClass('dark');
        expect(screen.getAllByRole('button', { name: 'Ativar modo claro' }).length).toBeGreaterThanOrEqual(2);
    });

    it('renders ThemeToggle and 3-way appearance selector (Aparelho / Claro / Escuro) on Waiter Profile', () => {
        currentMockUrl = '/waiter/profile';

        render(
            <WaiterProfile
                user={{ name: 'Maria', role: 'waiter', email: 'maria@teste.com', created_at: '01/12/2026' }}
            />
        );

        expect(screen.getByText('Pixirica Tecnologias')).toBeInTheDocument();

        const darkChoice = screen.getByText('Escuro').closest('button');
        fireEvent.click(darkChoice);
        expect(window.localStorage.getItem('pf_theme')).toBe('dark');
        expect(document.documentElement).toHaveClass('dark');

        const systemChoice = screen.getByText('Aparelho').closest('button');
        fireEvent.click(systemChoice);
        expect(window.localStorage.getItem('pf_theme')).toBe('system');
        expect(document.documentElement).toHaveClass('light');
    });

    it('wraps Waiter Counter checkout sheet in .pf-app-shell and renders ThemeToggle in header', () => {
        currentMockUrl = '/waiter/counter';

        render(
            <WaiterCounter
                categories={['Bebidas']}
                products={[{ id: 22, type: 'product', name: 'Suco Natural', category: 'Bebidas', price: 12 }]}
            />
        );

        expect(screen.getByRole('button', { name: 'Ativar modo escuro' })).toBeInTheDocument();

        fireEvent.click(screen.getByText('Suco Natural'));
        fireEvent.click(screen.getByRole('button', { name: 'Adicionar ao Balcão' }));
        fireEvent.click(screen.getByText('Finalizar Balcão'));

        const checkoutHeading = screen.getByText('Finalizar Venda Balcão');
        expect(checkoutHeading.closest('.pf-app-shell')).not.toBeNull();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('keeps mascot greeting wrapper overflow-visible at top and triggers pull-to-refresh and auto-sync on tables', () => {
        vi.useFakeTimers();
        render(
            <WaiterIndex
                tables={[{ id: 1, name: 'Mesa 01', seats: 4, status: 'free' }]}
                stats={{ total: 1, free: 1, occupied: 0 }}
            />
        );

        expect(orderChannelMock).toHaveBeenCalledWith(expect.objectContaining({ only: ['tables', 'stats'] }));

        const greetingWrapper = screen.getByTestId('waiter-greeting-wrapper');
        expect(greetingWrapper.className).toContain('overflow-visible');
        expect(greetingWrapper.className).not.toContain('overflow-hidden');

        const pullContainer = screen.getByTestId('waiter-pull-container');
        Object.defineProperty(pullContainer, 'scrollTop', { value: 0, configurable: true });

        fireEvent.touchStart(pullContainer, { touches: [{ clientY: 100 }] });
        fireEvent.touchMove(pullContainer, { touches: [{ clientY: 160 }] });
        expect(screen.getByText('Puxe para atualizar')).toBeInTheDocument();

        fireEvent.touchMove(pullContainer, { touches: [{ clientY: 260 }] });
        expect(screen.getByText('Solte para atualizar')).toBeInTheDocument();

        fireEvent.touchEnd(pullContainer);
        expect(screen.getByText('Atualizando...')).toBeInTheDocument();
        expect(routerReloadMock).toHaveBeenCalledWith(
            expect.objectContaining({
                only: ['tables', 'stats'],
                preserveState: true,
                preserveScroll: true,
            })
        );

        act(() => {
            vi.advanceTimersByTime(660);
        });
        expect(screen.getByText('Atualizado!')).toBeInTheDocument();

        act(() => {
            vi.advanceTimersByTime(620);
        });
        expect(screen.getByTestId('pull-refresh-indicator').style.height).toBe('0px');
    });

    it('subscribes Waiter Orders to live channel and reloads on app visibility resume', () => {
        currentMockUrl = '/waiter/orders';
        render(<WaiterOrders orders={[]} />);

        expect(orderChannelMock).toHaveBeenCalledWith(expect.objectContaining({ only: ['orders'] }));

        Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
        fireEvent(document, new Event('visibilitychange'));

        expect(routerReloadMock).toHaveBeenCalledWith(
            expect.objectContaining({
                only: ['orders'],
                preserveState: true,
                preserveScroll: true,
            })
        );
    });
});
