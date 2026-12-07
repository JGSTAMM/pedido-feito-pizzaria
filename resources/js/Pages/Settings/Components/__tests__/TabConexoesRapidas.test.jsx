import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import TabConexoesRapidas from '../TabConexoesRapidas';

const routerPostMock = vi.fn();

vi.mock('@inertiajs/react', () => ({
    router: {
        post: (...args) => routerPostMock(...args),
    },
}));

describe('TabConexoesRapidas (Onda 0 — Conexões 1-Clique)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('renders checklist, platform AI quota bar, 1-click OAuth links and collapsed advanced mode', () => {
        render(
            <TabConexoesRapidas
                settings={{
                    mercadopago_access_token: '',
                    meta_access_token: '',
                    google_oauth_refresh_token: '',
                }}
                platformConnections={{
                    ai_usage: {
                        used: 42,
                        limit: 1000,
                        percent: 4,
                        byok_active: false,
                        platform_ai_configured: true,
                        provider: 'gemini',
                        model: 'gemini-2.5-flash',
                    },
                    google_maps_active: true,
                    google_maps_via_platform: true,
                    oauth_apps_ready: {
                        mercadopago: true,
                        meta: true,
                        google_business: true,
                    },
                    meta_assets: { pages: [], instagrams: [], ad_accounts: [], pixels: [] },
                    google_locations: { accounts: [], locations: [] },
                }}
            >
                <div data-testid="advanced-manual-tokens">Campos manuais internos</div>
            </TabConexoesRapidas>
        );

        expect(screen.getByText('2 de 5 prontas')).toBeInTheDocument();
        expect(screen.getByText('42 / 1000 mensagens este mês')).toBeInTheDocument();
        expect(screen.getByText(/Ativo pela Pedido Feito — Zero configuração/i)).toBeInTheDocument();
        expect(screen.getByText(/Ativo pela Pedido Feito \(cache 30d\)/i)).toBeInTheDocument();

        const mpLink = screen.getByRole('link', { name: /Conectar com Mercado Pago/i });
        expect(mpLink).toHaveAttribute('href', '/oauth/mercadopago/redirect');

        const metaLink = screen.getByRole('link', { name: /Conectar com Facebook \/ Instagram/i });
        expect(metaLink).toHaveAttribute('href', '/oauth/meta/redirect');

        const googleLink = screen.getByRole('link', { name: /Conectar com Google/i });
        expect(googleLink).toHaveAttribute('href', '/oauth/google_business/redirect');

        // Advanced manual fields collapsed by default
        expect(screen.queryByTestId('advanced-manual-tokens')).not.toBeInTheDocument();

        // Expanding advanced accordion reveals manual integrations children
        fireEvent.click(screen.getByRole('button', { name: /Modo Avançado \(Chaves e Tokens Manuais\)/i }));
        expect(screen.getByTestId('advanced-manual-tokens')).toBeInTheDocument();
    });

    it('renders Meta asset dropdowns when Meta OAuth is connected and saves selection', () => {
        render(
            <TabConexoesRapidas
                settings={{
                    mercadopago_access_token: 'mp_tok',
                    meta_access_token: 'meta_tok',
                    meta_user_name: 'Ana Lucchese',
                    meta_page_id: 'pg_1',
                    meta_ig_user_id: 'ig_1',
                    meta_ad_account_id: 'act_1',
                    meta_pixel_id: 'px_1',
                }}
                platformConnections={{
                    ai_usage: { used: 10, limit: 1000, percent: 1, platform_ai_configured: true, model: 'gemini-2.5-flash' },
                    google_maps_active: true,
                    oauth_apps_ready: { mercadopago: true, meta: true, google_business: true },
                    meta_assets: {
                        pages: [{ id: 'pg_1', name: 'Pizzaria Lucchese' }],
                        instagrams: [{ id: 'ig_1', username: 'pizzarialucchese' }],
                        ad_accounts: [{ id: 'act_1', name: 'Conta Ads Principal' }],
                        pixels: [{ id: 'px_1', name: 'Pixel Cardápio' }],
                    },
                    google_locations: { accounts: [], locations: [] },
                }}
            />
        );

        expect(screen.getByText(/Conectado — recebendo direto na sua conta/i)).toBeInTheDocument();
        expect(screen.getByText(/Conectado \(Ana Lucchese\)/i)).toBeInTheDocument();
        expect(screen.getByText('Pizzaria Lucchese')).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /^Salvar$/i }));
        expect(routerPostMock).toHaveBeenCalledWith(
            '/oauth/meta/select-assets',
            {
                meta_page_id: 'pg_1',
                meta_ig_user_id: 'ig_1',
                meta_ad_account_id: 'act_1',
                meta_pixel_id: 'px_1',
            },
            expect.objectContaining({ preserveScroll: true })
        );
    });
});
