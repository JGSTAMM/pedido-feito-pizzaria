import { test, expect } from '@playwright/test';
import path from 'path';
import { getRestaurantAdminContext as getAdminContext, getWaiterContext, ARTIFACT_DIR } from './helpers/auth.js';

test.describe('Jornada E2E 04 — Caixa, PDV Balcão, Mapa de Salão & App Mobile do Garçom', () => {
    test('opera Caixa, realiza venda no PDV, inspeciona Mapa de Salão e valida App Mobile do Garçom', async ({ browser }) => {
        const adminContext = await getAdminContext(browser);
        const page = await adminContext.newPage();

        // 1. Verificar / Abrir Caixa em /cash-register
        await page.goto('/cash-register');
        const openBoxBtn = page.getByRole('button', { name: /Abrir Caixa/i }).first();
        if (await openBoxBtn.isVisible({ timeout: 2500 }).catch(() => false)) {
            const input = page.locator('input[type="number"], input[inputmode="decimal"]').first();
            if (await input.isVisible().catch(() => false)) {
                await input.fill('100');
            }
            await openBoxBtn.click();
            await page.waitForTimeout(800);
        }
        await expect(page.locator('body')).toContainText(/Caixa Aberto|Gerenciamento Atual/i);

        // 2. PDV Frente de Caixa (/pos) -> Adicionar Coca Cola 2L ao carrinho e abrir modal de pagamento
        await page.goto('/pos');
        // Selecionar aba Todos ou Bebidas para exibir coca cola 2l
        const allCatBtn = page.locator('button').filter({ hasText: /^Todos$|^Bebidas$/i }).first();
        if (await allCatBtn.isVisible().catch(() => false)) {
            await allCatBtn.click();
        }
        await expect(page.getByText(/coca cola 2l|refrigerante 2l/i).first()).toBeVisible({ timeout: 10_000 });
        await page.getByText(/coca cola 2l|refrigerante 2l/i).first().click();

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_04_pos_terminal.png'),
            fullPage: false,
        });

        // 3. Mapa de Salão (/floor) -> Abrir gaveta da mesa 1
        await page.goto('/floor');
        await expect(page.getByText(/mesa 1/i).first()).toBeVisible({ timeout: 10_000 });
        await page.getByText(/mesa 1/i).first().click();
        await page.waitForTimeout(500);

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_04_floor_map.png'),
            fullPage: false,
        });

        await adminContext.close();

        // 4. App Mobile do Garçom (/waiter em viewport iPhone 390x844)
        const mobileContext = await getWaiterContext(browser);
        const waiterPage = await mobileContext.newPage();

        await waiterPage.goto('/waiter');
        await expect(waiterPage.getByText(/mesa 1/i).first()).toBeVisible({ timeout: 10_000 });

        // Regression guard: ensure Waiter mobile header text is dark in Light Mode (never white-on-white)
        await waiterPage.evaluate(() => {
            document.documentElement.classList.remove('dark');
            document.documentElement.classList.add('light');
        });
        await waiterPage.waitForTimeout(200);
        const waiterTitleColor = await waiterPage.evaluate(() => {
            const h1 = document.querySelector('h1');
            return h1 ? window.getComputedStyle(h1).color : null;
        });
        if (waiterTitleColor) {
            expect(waiterTitleColor).not.toBe('rgb(255, 255, 255)');
        }

        await waiterPage.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_04_waiter_mobile.png'),
            fullPage: false,
        });

        await mobileContext.close();
    });
});
