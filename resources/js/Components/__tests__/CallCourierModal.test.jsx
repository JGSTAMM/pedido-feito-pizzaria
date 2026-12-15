import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import axios from 'axios';
import CallCourierModal from '../CallCourierModal';

vi.mock('axios', () => ({
    default: {
        post: vi.fn(),
    },
}));

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
}));

const sampleCouriers = [
    { id: 'c-1', name: 'João Motoboy', phone: '51999887766', is_active: true },
    { id: 'c-2', name: 'Pedro Entregas', phone: '51991112233', is_active: true },
];

const sampleDeliveries = [
    {
        id: 'ord-1',
        short_code: 'TL901',
        customer_name: 'Desiree',
        delivery_address: 'Av. Cristóvão Colombo, 1420',
    },
];

describe('CallCourierModal', () => {
    beforeEach(() => {
        axios.post.mockReset();
    });

    it('shows empty state with link to /couriers when no active couriers exist', () => {
        render(
            <CallCourierModal
                isOpen={true}
                onClose={vi.fn()}
                couriers={[]}
            />
        );

        expect(screen.getByText(/Nenhum motoboy ativo cadastrado/i)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Cadastrar Motoboy/i })).toHaveAttribute('href', '/couriers');
    });

    it('sends preset message and optional delivery order to /couriers/{id}/call and shows live feedback', async () => {
        axios.post.mockResolvedValueOnce({
            data: {
                success: true,
                sent: true,
                courier: { id: 'c-2', name: 'Pedro Entregas' },
                whatsapp_fallback_url: 'https://wa.me/5551991112233?text=ok',
            },
        });

        const onSent = vi.fn();

        render(
            <CallCourierModal
                isOpen={true}
                onClose={vi.fn()}
                couriers={sampleCouriers}
                preselectedCourier={sampleCouriers[1]}
                activeDeliveryOrders={sampleDeliveries}
                onSent={onSent}
            />
        );

        fireEvent.click(screen.getByRole('button', { name: /Saindo em 5 min/i }));
        fireEvent.change(screen.getByLabelText(/Anexar endereço/i), { target: { value: 'ord-1' } });
        fireEvent.click(screen.getByRole('button', { name: /Enviar no WhatsApp/i }));

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalledWith('/couriers/c-2/call', {
                message: '🍕 Pedido saindo do forno em 5 min, pode vir!',
                order_id: 'ord-1',
            });
        });

        expect(await screen.findByText(/WhatsApp enviado com sucesso para Pedro Entregas/i)).toBeInTheDocument();
        expect(onSent).toHaveBeenCalledTimes(1);
    });

    it('shows wa.me fallback link when store WhatsApp bridge is offline', async () => {
        axios.post.mockResolvedValueOnce({
            data: {
                success: true,
                sent: false,
                courier: { id: 'c-1', name: 'João Motoboy' },
                whatsapp_fallback_url: 'https://wa.me/5551999887766?text=oi',
            },
        });

        render(
            <CallCourierModal
                isOpen={true}
                onClose={vi.fn()}
                couriers={sampleCouriers}
            />
        );

        fireEvent.click(screen.getByRole('button', { name: /Enviar no WhatsApp/i }));

        const link = await screen.findByRole('link', { name: /Abrir no WhatsApp Web/i });
        expect(link).toHaveAttribute('href', 'https://wa.me/5551999887766?text=oi');
    });
});
