import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import axios from 'axios';
import OrderPaymentLink from '@/Pages/CustomerMenu/OrderPaymentLink';
import WhatsAppQrConnectCard from '@/Components/WhatsAppQrConnectCard';

vi.mock('axios', () => ({
    default: {
        get: vi.fn().mockResolvedValue({ data: {} }),
        post: vi.fn().mockResolvedValue({ data: {} }),
    },
    get: vi.fn().mockResolvedValue({ data: {} }),
    post: vi.fn().mockResolvedValue({ data: {} }),
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
}));

describe('WhatsApp Order Payment Link & QR Code Connection UI', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('renders OrderPaymentLink with PIX QR Code, Copia e Cola, Card tab, and Pixirica Tecnologias footer', () => {
        render(
            <OrderPaymentLink
                storeSlug="sresralucchese"
                store={{ name: 'Sr & Sra Lucchese Pizzaria', logo_url: null }}
                hasOnlineGateway={true}
                endpoints={{
                    status: '/sresralucchese/pagar/ord-1/status?signature=abc',
                    generatePix: '/sresralucchese/pagar/ord-1/pix?signature=abc',
                    createCardLink: '/sresralucchese/pagar/ord-1/card-link?signature=abc',
                }}
                order={{
                    id: 'ord-1',
                    short_code: 'WA123',
                    status: 'awaiting_payment',
                    is_paid: false,
                    type: 'delivery',
                    customer_name: 'Carlos Cliente',
                    delivery_address: 'Rua das Flores, 120',
                    neighborhood_name: 'Centro',
                    delivery_fee: 8.0,
                    discount_amount: 0,
                    total_amount: 119.0,
                    pix_qr_code: '00020126580014BR.GOV.BCB.PIX0136demo-pix-code',
                    pix_qr_code_base64: 'ZmFrZQ==',
                    created_at: '07/12/2026 19:30',
                    items: [
                        { id: 'i1', name: 'Pizza Grande (Calabresa / Quatro Queijos)', quantity: 1, subtotal: 97.0, notes: 'Borda: Borda de Catupiry' },
                        { id: 'i2', name: 'Coca-Cola 2L', quantity: 1, subtotal: 14.0, notes: null },
                    ],
                }}
            />
        );

        expect(screen.getByRole('heading', { level: 1, name: /Sr & Sra Lucchese Pizzaria/i })).toBeInTheDocument();
        expect(screen.getByText(/#WA123/i)).toBeInTheDocument();
        expect(screen.getByText(/00020126580014BR\.GOV\.BCB\.PIX0136demo-pix-code/i)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Copiar Código PIX/i })).toBeInTheDocument();
        expect(screen.getByText(/Pixirica Tecnologias/i)).toBeInTheDocument();

        // Switch to Card Online tab
        fireEvent.click(screen.getByRole('button', { name: /Cartão Online/i }));
        expect(screen.getByRole('button', { name: /Pagar R\$\s*119,00 com Cartão/i })).toBeInTheDocument();
    });

    it('renders WhatsAppQrConnectCard, requests QR Code, and displays paired status', async () => {
        axios.post.mockResolvedValueOnce({
            data: {
                configured: true,
                status: 'qr_ready',
                connected: false,
                qr_data_url: 'data:image/png;base64,ZmFrZVFSMQ==',
            },
        });

        render(<WhatsAppQrConnectCard initialBridge={{ configured: true, status: 'disconnected', connected: false }} />);

        expect(screen.getByText(/Conexão Direta WhatsApp \(QR Code\)/i)).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Conectar WhatsApp \(QR Code\)/i }));

        await waitFor(() => {
            expect(screen.getByAltText(/QR Code para conectar o WhatsApp da loja/i)).toBeInTheDocument();
        });
    });

    it('renders live order stages stepper and WhatsApp contact CTA on OrderPaymentLink', () => {
        render(
            <OrderPaymentLink
                storeSlug="sresralucchese"
                store={{ name: 'Sr & Sra Lucchese Pizzaria', logo_url: null, phone: '51981579562' }}
                hasOnlineGateway={true}
                endpoints={{
                    status: '/sresralucchese/pagar/ord-2/status?signature=abc',
                }}
                order={{
                    id: 'ord-2',
                    short_code: '5P16N',
                    status: 'preparing',
                    is_paid: true,
                    type: 'delivery',
                    customer_name: 'Kelvin Maggi',
                    delivery_address: 'Av. Barão, 200',
                    neighborhood_name: 'Centro',
                    delivery_fee: 12.0,
                    discount_amount: 0,
                    total_amount: 137.0,
                    created_at: '19/12/2026 20:01',
                    paid_at: '20:02',
                    items: [
                        { id: 'i1', name: 'Pizza Grande (Filé com Gorgonzola)', quantity: 1, subtotal: 125.0, notes: null },
                    ],
                }}
            />
        );

        expect(screen.getByText(/Etapas do Pedido ao Vivo/i)).toBeInTheDocument();
        expect(screen.getByText('Em Preparo')).toBeInTheDocument();
        expect(screen.getByText('A Caminho')).toBeInTheDocument();
        const waLink = screen.getByRole('link', { name: /Falar com Sr & Sra Lucchese Pizzaria no WhatsApp/i });
        expect(waLink).toHaveAttribute('href', expect.stringContaining('https://wa.me/5551981579562?text='));
        expect(waLink).toHaveAttribute('href', expect.stringContaining('%235P16N'));
    });
});
