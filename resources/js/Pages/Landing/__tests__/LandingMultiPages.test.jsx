import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import FeatureDetail from '../FeatureDetail';
import Plans from '../Plans';
import CmvCalculator from '../CmvCalculator';
import Integrations from '../Integrations';
import About from '../About';
import Partners from '../Partners';
import { FEATURE_PAGES } from '../landingData';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>{children}</a>
    ),
    usePage: () => ({ props: {} }),
}));

describe('Multi-Page Landing Architecture (Brendi Style)', () => {
    it('renders all 11 dedicated /funcionalidades/{slug} pages cleanly with single H1, video slot, steps, list and table', () => {
        const slugs = Object.keys(FEATURE_PAGES);
        expect(slugs).toHaveLength(11);

        for (const slug of slugs) {
            const { container, unmount } = render(<FeatureDetail slug={slug} />);
            expect(container.querySelectorAll('h1')).toHaveLength(1);
            expect(container.querySelectorAll('ul').length).toBeGreaterThanOrEqual(1);
            expect(container.querySelectorAll('table').length).toBeGreaterThanOrEqual(1);
            expect(container.querySelector(`[data-video-slot="/videos/features/${slug}.mp4"]`)).not.toBeNull();
            unmount();
        }
    });

    it('renders interactive "Pergunta pro time" simulator & all 11 articulated agent sprites on /funcionalidades/time-de-agentes', () => {
        const { container } = render(<FeatureDetail slug="time-de-agentes" />);

        expect(screen.getByText(/Pergunta pro time\./i)).toBeInTheDocument();

        // Click Enzo in simulator list and verify simulated loja answer updates
        const enzoButtons = screen.getAllByRole('button', { name: /Enzo/i });
        fireEvent.click(enzoButtons[0]);
        expect(screen.getByText(/Cheddar com Bacon/i)).toBeInTheDocument();

        const srcs = Array.from(container.querySelectorAll('img')).map((img) => img.getAttribute('src'));
        expect(srcs).toContain('/images/agents/parts/bia-body.webp');
        expect(srcs).toContain('/images/agents/cutout/theo.webp');
        expect(srcs).toContain('/images/agents/parts/enzo-pencil.webp');
        expect(srcs).toContain('/images/agents/parts/davi-key.webp');
        expect(srcs).toContain('/images/agents/parts/samuel-receipt.webp');
    });

    it('renders dedicated /planos page with Single Plan revenue slider (R$ 120 to R$ 300 cap) and comparison table', () => {
        const { container } = render(<Plans />);
        expect(container.querySelectorAll('h1')).toHaveLength(1);
        expect(container.querySelectorAll('table').length).toBeGreaterThanOrEqual(1);

        const slider = screen.getByRole('slider', { name: /Quanto o seu delivery fatura hoje por mês/i });
        expect(screen.getByTestId('plan-monthly-price')).toHaveTextContent('R$120/mês');

        fireEvent.change(slider, { target: { value: '3500' } });
        expect(screen.getByTestId('plan-monthly-price')).toHaveTextContent('R$140/mês');
        expect(screen.getByTestId('plan-daily-price')).toHaveTextContent('R$4,67');

        fireEvent.change(slider, { target: { value: '9500' } });
        expect(screen.getByTestId('plan-monthly-price')).toHaveTextContent('R$300/mês');

        fireEvent.change(slider, { target: { value: '20000' } });
        expect(screen.getByTestId('plan-revenue-pill')).toHaveTextContent('R$ 20.000+');
        expect(screen.getByTestId('plan-monthly-price')).toHaveTextContent('R$300/mês');
    });

    it('renders /calcule-seu-cmv, /integracoes, /sobre-nos (with 3 posters + 6 mascot parts), and /parceiros', () => {
        const cmv = render(<CmvCalculator />);
        expect(cmv.container.querySelectorAll('h1')).toHaveLength(1);
        expect(cmv.getByText('28.4%')).toBeInTheDocument();
        cmv.unmount();

        const intg = render(<Integrations />);
        expect(intg.container.querySelectorAll('h1')).toHaveLength(1);
        expect(intg.getAllByText(/Mercado Pago PIX/i).length).toBeGreaterThanOrEqual(1);
        intg.unmount();

        const about = render(<About />);
        const aboutSrcs = Array.from(about.container.querySelectorAll('img')).map((img) => img.getAttribute('src'));
        expect(aboutSrcs).toContain('/images/brand/pillar-caixa-blindado.webp');
        expect(aboutSrcs).toContain('/images/brand/pillar-salao-delivery.webp');
        expect(aboutSrcs).toContain('/images/brand/pillar-pix-mesa.webp');
        expect(aboutSrcs).toContain('/images/brand/parts/delivery-boxes.webp');
        expect(aboutSrcs).toContain('/images/brand/mascot-05-chef-dough.webp');
        about.unmount();

        const partners = render(<Partners />);
        expect(partners.getByText(/Sr\. & Sra\. Lucchese Pizzaria/i)).toBeInTheDocument();
        partners.unmount();
    });
});
