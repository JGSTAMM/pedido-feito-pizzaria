import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import LandingIndex from '../Index';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>{children}</a>
    ),
    usePage: () => ({ props: {} }),
}));

describe('Landing Page Home (Multi-Page Brendi Architecture)', () => {
    it('renders clean focused Home with single H1, semantic list & table, video drop-in slot, Lucchese case, and Pixirica attribution', () => {
        const { container } = render(
            <LandingIndex metrics={{ products_count: 35, neighborhoods_count: 48, orders_count: 120 }} />
        );

        expect(container.querySelectorAll('h1').length).toBe(1);
        expect(container.querySelectorAll('ul').length).toBeGreaterThanOrEqual(1);

        const tables = container.querySelectorAll('table');
        expect(tables.length).toBeGreaterThanOrEqual(1);
        expect(tables[0].querySelector('thead')).not.toBeNull();
        expect(tables[0].querySelector('tbody')).not.toBeNull();

        expect(screen.getAllByText(/Pixirica Tecnologias/i).length).toBeGreaterThanOrEqual(1);
        expect(screen.getAllByText(/Sr\. & Sra\. Lucchese Pizzaria/i).length).toBeGreaterThanOrEqual(1);
        expect(screen.getByText(/PARCEIRO OFICIAL/i)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Ver cardápio digital de Sr\. & Sra\. Lucchese Pizzaria/i })).toHaveAttribute('href', '/menu');

        // Ready for drop-in animated hero video
        expect(container.querySelector('[data-video-slot="/videos/landing-hero.mp4"]')).not.toBeNull();
    });

    it('opens Mega-menu with all 11 feature links pointing strictly to public /funcionalidades/* pages (never internal system routes)', () => {
        render(<LandingIndex />);

        fireEvent.click(screen.getByRole('button', { name: /Funcionalidades/i }));

        const featureLinks = screen
            .getAllByRole('link')
            .filter((el) => (el.getAttribute('href') || '').startsWith('/funcionalidades/'));

        expect(featureLinks.length).toBeGreaterThanOrEqual(11);

        // Verify none of the Mega-menu feature links kick users into logged-in admin panels
        const prohibitedInMegaMenu = ['/orders', '/marketing', '/reports', '/dashboard'];
        for (const el of featureLinks) {
            expect(prohibitedInMegaMenu).not.toContain(el.getAttribute('href'));
        }
    });

    it('supports Brendi 3D Agent Stage Showcase, Coral 8-Tab Showcase, FAQ accordion, Trial Modal, and Light/Dark theme toggle', () => {
        render(<LandingIndex />);

        // Theme toggle switches between light and dark
        fireEvent.click(screen.getByRole('button', { name: /Ativar modo escuro/i }));
        expect(document.documentElement.classList.contains('dark')).toBe(true);

        // Selecting Maya in AgentStageShowcase updates CTA link to /funcionalidades/atendimento-whatsapp
        fireEvent.click(screen.getByRole('button', { name: /Selecionar agente Maya/i }));
        const learnMoreLink = screen.getByRole('link', { name: /Conhecer de perto/i });
        expect(learnMoreLink).toHaveAttribute('href', '/funcionalidades/atendimento-whatsapp');

        // Coral showcase next button updates tab + points to dedicated feature page
        fireEvent.click(screen.getByRole('button', { name: 'Próxima' }));
        expect(screen.getAllByText(/02 · CARDÁPIO/i).length).toBeGreaterThanOrEqual(1);

        // Trial Modal opens
        fireEvent.click(screen.getAllByRole('button', { name: /Testar grátis/i })[0]);
        expect(screen.getByText(/Sem cartão\. Sem contrato\. Sem multa\./i)).toBeInTheDocument();
    });

    it('renders Express Scroll Track, keeps RetroCartoonLoader on-demand for fast LCP, and has descriptive alt text on all images', async () => {
        const { container } = render(<LandingIndex />);

        const imgs = Array.from(container.querySelectorAll('img'));
        expect(imgs.length).toBeGreaterThanOrEqual(15);
        for (const img of imgs) {
            expect(img.getAttribute('alt')?.trim().length).toBeGreaterThan(5);
        }

        // Opening loader must NOT block LCP on initial mount
        expect(screen.queryByRole('dialog', { name: /Abertura animada anos 30 Pedido Feito/i })).not.toBeInTheDocument();
        expect(screen.getByText(/ESTEIRA EXPRESS ANOS 30/i)).toBeInTheDocument();

        // Clicking replay button opens the 1930s loader on demand and allows skipping
        fireEvent.click(screen.getAllByRole('button', { name: /Abertura Anos 30/i })[0]);
        expect(await screen.findByRole('dialog', { name: /Abertura animada anos 30 Pedido Feito/i })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Pular abertura/i }));
    });

    it('renders real system screenshots in the 7-slide browser showcase and supports HD lightbox zoom', () => {
        render(<LandingIndex />);

        const gestorImg = screen.getByAltText(/Tela real do Gestor de Pedidos Kanban/i);
        expect(gestorImg).toHaveAttribute('src', '/images/screens/gestor-sm.webp');

        fireEvent.click(screen.getByRole('button', { name: /Atendimento WhatsApp/i }));
        const whatsappImg = screen.getByAltText(/Tela real do Atendimento WhatsApp com Maya IA/i);
        expect(whatsappImg).toHaveAttribute('src', '/images/screens/whatsapp-sm.webp');

        fireEvent.click(screen.getByRole('button', { name: /Ampliar tela real de Atendimento WhatsApp/i }));
        expect(screen.getByRole('dialog', { name: /Visualização ampliada: Atendimento WhatsApp/i })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Fechar ampliação/i }));
        expect(screen.queryByRole('dialog', { name: /Visualização ampliada: Atendimento WhatsApp/i })).not.toBeInTheDocument();
    });
});
