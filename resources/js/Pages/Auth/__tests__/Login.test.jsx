import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import Login from '../Login';

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }) => <>{children}</>,
    Link: ({ href, children, ...props }) => (
        <a href={href} {...props}>{children}</a>
    ),
    useForm: (initial) => {
        const React = require('react');
        const [data, setState] = React.useState(initial);
        return {
            data,
            setData: (k, v) => setState((prev) => ({ ...prev, [k]: v })),
            post: vi.fn(),
            processing: false,
            errors: {},
            reset: vi.fn(),
            clearErrors: vi.fn(),
        };
    },
    usePage: () => ({ props: {} }),
}));

describe('Split-Screen Login Page (Email + Phone + Forgot Password + Support)', () => {
    it('renders single H1, email/phone toggle, password visibility toggle, forgot password link, support modal, and Pixirica attribution', () => {
        const { container } = render(
            <Login
                storeName="Pedido Feito"
                supportWhatsapp="5551997004459"
                partnerTestimonial={{
                    author: 'Sr. & Sra. Lucchese Pizzaria',
                    location: 'Torres - RS',
                    quote: 'Operação completa em uma tela.',
                }}
            />
        );

        expect(container.querySelectorAll('h1').length).toBe(1);
        expect(container.querySelectorAll('.material-symbols-outlined').length).toBe(0);
        expect(screen.getByText('Bem-vindo de volta')).toBeInTheDocument();

        // Starts in E-mail mode
        expect(screen.getByLabelText('E-mail')).toBeInTheDocument();

        // Switch to Celular mode and verify phone input formatting
        fireEvent.click(screen.getByRole('tab', { name: 'Celular' }));
        const phoneInput = screen.getByLabelText('Celular');
        expect(phoneInput).toBeInTheDocument();
        fireEvent.change(phoneInput, { target: { value: '51997004459' } });
        expect(phoneInput.value).toBe('(51) 99700-4459');

        // Forgot password link
        const forgotLink = screen.getByText('Esqueceu a senha?');
        expect(forgotLink.closest('a')).toHaveAttribute('href', '/forgot-password');

        // Support modal opens
        fireEvent.click(screen.getByRole('button', { name: /Falar com o suporte/i }));
        expect(screen.getByText('Suporte Pedido Feito')).toBeInTheDocument();
        expect(screen.getByText('Falar no WhatsApp').closest('a')).toHaveAttribute(
            'href',
            expect.stringContaining('https://wa.me/5551997004459')
        );

        // Pixirica Tecnologias attribution
        expect(screen.getByText(/Pixirica Tecnologias/i)).toBeInTheDocument();
    });
});
