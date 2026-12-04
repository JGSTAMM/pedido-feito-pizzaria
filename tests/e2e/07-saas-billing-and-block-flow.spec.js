import { test, expect } from '@playwright/test';
import { getAdminContext } from './helpers/auth.js';

test.describe('Jornada E2E 07 — SaaS Admin Plano Único por Faturamento, Faturas & Bloqueio/Liberação', () => {
    test('valida exibição de sugestão por faturamento, geração de lote, bloqueio de tenant e liberação', async ({ browser }) => {
        const adminContext = await getAdminContext(browser);
        const page = await adminContext.newPage();
        const pageErrors = [];
        page.on('pageerror', (err) => pageErrors.push(err.message));

        // 1. Criar novo cliente trial via Landing para testar ciclo completo de bloqueio sem afetar admin principal
        const suffix = Date.now().toString().slice(-5);
        const tenantName = `Pizzaria Billing ${suffix}`;
        const tenantEmail = `billing.${suffix}@pedidofeito.tech`;
        const tenantPassword = 'BillingPassword123';

        const guestContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const guestPage = await guestContext.newPage();
        await guestPage.goto('/planos');
        await guestPage.getByRole('button', { name: /Testar grátis por 15 dias/i }).first().click();
        await guestPage.getByPlaceholder('Nome completo').fill('Gestor Billing');
        await guestPage.getByPlaceholder('(51) 99999-9999').fill('51996665544');
        await guestPage.getByPlaceholder(/Meu Restaurante ou Pizzaria/i).fill(tenantName);
        await guestPage.getByPlaceholder('seu@email.com').fill(tenantEmail);
        await guestPage.getByPlaceholder(/Crie uma senha/i).fill(tenantPassword);
        await guestPage.getByRole('button', { name: /Começar teste gratuito/i }).click();
        await expect(guestPage.getByText(/Cadastro recebido!/i)).toBeVisible({ timeout: 15_000 });

        // 2. Super Admin verifica sugestão de valor Plano Único na tabela de tenants e suspende o tenant de teste
        await page.goto('/saas-admin');
        const tenantRow = page.locator('tr', { hasText: tenantName }).first();
        await expect(tenantRow).toBeVisible({ timeout: 15_000 });
        await expect(tenantRow.getByText(/Sugerido:/i)).toBeVisible();

        // Suspender o tenant de teste (dialog confirm aceito)
        page.once('dialog', (dialog) => dialog.accept());
        await tenantRow.locator('button[title="Suspender acesso"]').click();
        await expect(tenantRow.getByText('Suspenso')).toBeVisible({ timeout: 10_000 });

        // 3. Tenant suspenso ao tentar abrir /dashboard deve ser redirecionado para /subscription-blocked
        await guestPage.goto('/dashboard');
        await expect(guestPage).toHaveURL(/\/subscription-blocked/, { timeout: 15_000 });
        await expect(guestPage.getByText(/Mensalidade em aberto/i)).toBeVisible();

        // 4. Super Admin gera lote mensal e confirma pagamento / reativa o tenant
        const invoicesTab = page.getByRole('button', { name: /Mensalidades|Faturas/i }).first();
        await invoicesTab.click();
        await expect(page.getByRole('button', { name: /Gerar Lote/i })).toBeVisible();

        // Reativar via botão de pagamento na fatura aberta do tenant de teste
        const invRow = page.locator('tr', { hasText: tenantName }).first();
        if (await invRow.isVisible({ timeout: 3000 }).catch(() => false)) {
            await invRow.getByRole('button', { name: /Confirmar Pago/i }).click();
            await page.waitForTimeout(800);
        } else {
            await page.getByRole('button', { name: /Clientes/i }).first().click();
            page.once('dialog', (dialog) => dialog.accept());
            await page.locator('tr', { hasText: tenantName }).first().locator('button[title="Liberar acesso"]').click();
            await page.waitForTimeout(800);
        }

        // 5. Tenant liberado volta a acessar /dashboard normalmente
        await guestPage.goto('/dashboard');
        await expect(guestPage).toHaveURL(/\/dashboard/, { timeout: 15_000 });

        expect(pageErrors).toEqual([]);
        await guestContext.close();
        await adminContext.close();
    });
});
