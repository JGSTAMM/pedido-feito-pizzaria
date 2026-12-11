import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render } from '@testing-library/react';
import CreditCardForm from '../CreditCardForm';

vi.mock('@/hooks/useI18n', () => ({
    default: () => ({ t: (k) => k }),
}));

describe('CreditCardForm Mercado Pago iOS/Mobile Contrast Guard', () => {
    let capturedConfig = null;

    beforeEach(() => {
        capturedConfig = null;
        window.MercadoPago = vi.fn().mockImplementation(function () {
            return {
                cardForm: (cfg) => {
                    capturedConfig = cfg;
                    cfg.callbacks?.onFormMounted?.(null);
                    return { unmount: vi.fn(), getCardFormData: vi.fn() };
                },
            };
        });
    });

    afterEach(() => {
        delete window.MercadoPago;
    });

    it('passes dark high-contrast text color (#111827) on explicit white containers so iOS Safari never renders invisible white-on-white digits', () => {
        const { container } = render(
            <CreditCardForm
                amount={79.9}
                payerEmail="cliente@teste.com"
                mercadoPagoPublicKey="APP_USR-test-pub-key"
                onTokenReceived={vi.fn()}
                onTokenError={vi.fn()}
            />
        );

        expect(capturedConfig).not.toBeNull();
        expect(capturedConfig.form.cardNumber.style.color).toBe('#111827');
        expect(capturedConfig.form.expirationDate.style.color).toBe('#111827');
        expect(capturedConfig.form.securityCode.style.color).toBe('#111827');

        const cardNumberEl = container.querySelector('#form-checkout__cardNumber');
        const expEl = container.querySelector('#form-checkout__expirationDate');
        const cvvEl = container.querySelector('#form-checkout__securityCode');

        expect(cardNumberEl.className).toContain('bg-white');
        expect(expEl.className).toContain('bg-white');
        expect(cvvEl.className).toContain('bg-white');
    });
});
