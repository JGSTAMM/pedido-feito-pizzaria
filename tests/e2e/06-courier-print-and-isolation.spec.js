import { test, expect } from '@playwright/test';
import { getRestaurantAdminContext as getAdminContext } from './helpers/auth.js';

test.describe('Jornada E2E 06 — Motoboys, Impressão ESC/POS, Public Key Multi-Tenant, Despesas & BI', () => {
    test('valida cadastro/visualização de motoboys, campo Public Key MP em Configurações, Print Agent poll, Despesas e Relatórios', async ({ browser }) => {
        const adminContext = await getAdminContext(browser);
        const page = await adminContext.newPage();
        const pageErrors = [];
        page.on('pageerror', (err) => pageErrors.push(err.message));

        // 1. /couriers — página de motoboys carrega limpa
        await page.goto('/couriers');
        await expect(page.getByText(/Motoboy|Entregador/i).first()).toBeVisible({ timeout: 15_000 });

        // 2. /settings -> aba Integrações -> campo mercadopago_public_key visível e salvável
        await page.goto('/settings');
        const integracoesTab = page.getByRole('button', { name: /Integrações/i }).first();
        await expect(integracoesTab).toBeVisible({ timeout: 15_000 });
        await integracoesTab.click();

        const pubKeyInput = page.getByPlaceholder(/APP_USR-xxxxxxxx-xxxx-xxxx/i);
        await expect(pubKeyInput).toBeVisible({ timeout: 10_000 });
        await pubKeyInput.fill('APP_USR-e2e-public-key-tenant-check');
        await page.getByRole('button', { name: /Salvar Integrações/i }).first().click();
        await page.waitForTimeout(800);

        // Reload and verify persistence
        await page.reload();
        await page.getByRole('button', { name: /Integrações/i }).first().click();
        await expect(page.getByPlaceholder(/APP_USR-xxxxxxxx-xxxx-xxxx/i)).toHaveValue('APP_USR-e2e-public-key-tenant-check');

        // 3. /expenses & /reports
        await page.goto('/expenses');
        await expect(page.getByText(/Despesa|Financeiro|Custos/i).first()).toBeVisible({ timeout: 15_000 });

        await page.goto('/reports');
        await expect(page.getByText(/Relatório|CMV|Faturamento|Lucro/i).first()).toBeVisible({ timeout: 15_000 });

        // 4. Print Agent poll endpoint sem token deve rejeitar (401/403), confirmando segurança ativa
        const pollRes = await page.request.get('/api/print-agent/poll');
        expect([401, 403]).toContain(pollRes.status());

        expect(pageErrors).toEqual([]);
        await adminContext.close();
    });
});
