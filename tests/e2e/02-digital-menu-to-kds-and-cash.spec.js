import { test, expect } from '@playwright/test';
import path from 'path';
import { getRestaurantAdminContext as getAdminContext, ARTIFACT_DIR } from './helpers/auth.js';

test.describe('Jornada E2E 02 — Cardápio Digital Cliente -> Gestor Kanban -> KDS Cozinha -> Caixa', () => {
    test('cliente realiza pedido real no /menu e admin acompanha no /orders, /kds e /cash-register', async ({ page, browser }) => {
        const customerName = `Cliente E2E ${Date.now().toString().slice(-4)}`;

        // 0. Garante que o caixa da loja demo esteja aberto antes do pedido online
        const adminContext = await getAdminContext(browser);
        const adminPage = await adminContext.newPage();
        await adminPage.goto('/cash-register');
        const openBoxBtn = adminPage.getByRole('button', { name: /Abrir Caixa/i }).first();
        if (await openBoxBtn.isVisible({ timeout: 2500 }).catch(() => false)) {
            const input = adminPage.locator('input[type="number"], input[inputmode="decimal"]').first();
            if (await input.isVisible().catch(() => false)) {
                await input.fill('100');
            }
            await openBoxBtn.click();
            await expect(adminPage.locator('body')).toContainText(/Caixa Aberto|Gerenciamento Atual/i, { timeout: 10_000 });
        }
        await adminPage.evaluate(async () => {
            const days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
            const opening_hours = Object.fromEntries(days.map((d) => [d, { open: '00:00', close: '23:59', closed: false }]));
            const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
            await fetch('/settings/hours', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': xsrf },
                body: JSON.stringify({ opening_hours }),
            });
        });

        // 1. Cliente abre Cardápio Digital /menu, escolhe idioma Português e adiciona bebida 2L
        await page.goto('/menu');
        const ptLink = page.locator('a[href*="/menu?lang=pt-BR"]');
        if (await ptLink.isVisible({ timeout: 5000 }).catch(() => false)) {
            await ptLink.click();
        }
        await expect(page.getByText(/coca cola 2l|refrigerante 2l/i).first()).toBeVisible({ timeout: 15_000 });
        await page.getByText(/coca cola 2l|refrigerante 2l/i).first().click();

        // 2. Navega ao Carrinho (/menu/cart) e depois ao Checkout (/menu/checkout)
        await page.locator('a[href="/menu/cart"]').first().click();
        await expect(page).toHaveURL(/\/menu\/cart/);
        await expect(page.getByText(/coca cola 2l|refrigerante 2l/i).first()).toBeVisible();

        const checkoutLink = page.locator('a[href="/menu/checkout"], button').filter({ hasText: /Finalizar|Checkout|Continuar|Avançar/i }).first();
        if (await checkoutLink.isVisible().catch(() => false)) {
            await checkoutLink.click();
        } else {
            await page.goto('/menu/checkout');
        }

        await expect(page).toHaveURL(/\/menu\/checkout/);

        // 3. Preenche dados de Retirada + Pagamento em Dinheiro e envia pedido
        await page.locator('#customerName').fill(customerName);
        await page.locator('#customerPhone').fill('51996665544');

        // Seleciona Retirada no Balcão (pickup)
        const pickupRadio = page.locator('button[role="radio"]').nth(1);
        await pickupRadio.click();

        // Seleciona pagamento Dinheiro (cash)
        const cashBtn = page.locator('button[role="radio"]').filter({ hasText: /Dinheiro|Cash/i }).first();
        await cashBtn.click();

        // Envia pedido
        const submitBtn = page.locator('button').filter({ hasText: /Finalizar|Enviar Pedido|Confirmar Pedido/i }).last();
        await submitBtn.click();

        await page.waitForURL(/\/menu\/order\/.*\/status|\/menu\/orders/, { timeout: 20_000 });

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_02_customer_order_tracking.png'),
            fullPage: false,
        });

        // 4. Admin verifica o pedido recém-criado no Gestor Unificado (/orders), testa Impressão e abre Detalhes Completos
        await adminPage.goto('/orders');
        await expect(adminPage.getByText(customerName).first()).toBeVisible({ timeout: 15_000 });
        await expect(adminPage.getByText(/Agente: (ONLINE|OFFLINE)/i)).toBeVisible();

        // Testar botão de impressão (não deve abrir modal de erro JSON do Inertia)
        const printBtn = adminPage.locator('button[title="Imprimir Cupom / Comanda"]').first();
        await printBtn.click();
        await adminPage.waitForTimeout(500);
        await expect(adminPage.locator('body')).not.toContainText(/plain JSON response was received/i);

        // Abrir Modal Completo de Detalhes ao clicar no pedido
        await adminPage.getByText(customerName).first().click();
        await expect(adminPage.getByRole('button', { name: /Imprimir Cupom/i })).toBeVisible();
        await expect(adminPage.getByText(/Resumo Financeiro/i)).toBeVisible();
        await adminPage.getByRole('button', { name: /Fechar Detalhes/i }).click();

        // Aceitar pedido para ir ao preparo
        const acceptBtn = adminPage.locator('button', { hasText: /^Aceitar$/i }).first();
        if (await acceptBtn.isVisible().catch(() => false)) {
            await acceptBtn.click();
            await adminPage.waitForTimeout(800);
        }

        await adminPage.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_02_orders_kanban.png'),
            fullPage: false,
        });

        // Acessar /kds (agora unificado no Gestor de Pedidos já no modo Cozinha KDS 3 colunas)
        await adminPage.goto('/kds');
        await expect(adminPage.getByText(/Pendentes \(Cozinha\)/i)).toBeVisible();

        await adminPage.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_02_kds_board.png'),
            fullPage: false,
        });

        await adminContext.close();
    });
});
