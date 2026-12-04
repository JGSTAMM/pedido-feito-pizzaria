import { test, expect } from '@playwright/test';
import path from 'path';
import { getAdminContext, ARTIFACT_DIR } from './helpers/auth.js';

test.describe('Jornada E2E 08 — Pedido Feito HQ (Dashboard SaaS, Prospector, Omnichannel B2B & Modo Demo 1-Clique)', () => {
    test('login Super Admin cai no Dashboard HQ sem itens de pizzaria, testa Prospector/Omnichannel e alterna Demo Restaurante', async ({ browser }) => {
        const adminContext = await getAdminContext(browser);
        const page = await adminContext.newPage();

        const consoleErrors = [];
        const pageErrors = [];
        page.on('console', (msg) => {
            if (msg.type() === 'error') consoleErrors.push(msg.text());
        });
        page.on('pageerror', (err) => pageErrors.push(err.message));

        // 1. Login Super Admin -> /dashboard exibe Central Comercial Pedido Feito HQ & sidebar enxuta SaaS
        await page.goto('/dashboard');
        await expect(page.getByRole('heading', { name: /Pedido Feito HQ — Central Comercial SaaS/i })).toBeVisible({ timeout: 15_000 });
        await expect(page.locator('nav')).toContainText('Pedido Feito HQ');
        await expect(page.locator('nav')).not.toContainText('PDV / Balcão');
        await expect(page.locator('nav')).not.toContainText('Mapa de Salão');

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_08_saas_hq_dashboard.png'),
            fullPage: false,
        });

        // 2. Prospector Google Places + Cadastro Manual de Lead B2B
        await page.goto('/marketing?tab=prospector');
        await expect(page.getByText(/Buscador Ativo de Restaurantes \(Google Places API New\)/i)).toBeVisible({ timeout: 15_000 });
        const suffix = Date.now().toString().slice(-4);
        await page.getByPlaceholder('Nome do restaurante / pizzaria').fill(`Pizzaria Prospect E2E ${suffix}`);
        await page.getByPlaceholder('WhatsApp (ex: 51999887766)').fill('51997776655');
        await page.getByRole('button', { name: /Adicionar ao Funil HQ/i }).click();
        await expect(page.getByText(`Pizzaria Prospect E2E ${suffix}`)).toBeVisible({ timeout: 10_000 });

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_08_hq_prospector.png'),
            fullPage: false,
        });

        // 3. Central Omnichannel HQ em Modo B2B SaaS (qualificação + TikTok + botão Gerar Trial 15d)
        await page.goto('/ai-agents?tab=whatsapp');
        await expect(page.getByText(/Qualificação Lead B2B/i)).toBeVisible({ timeout: 15_000 });
        await expect(page.getByRole('button', { name: 'TikTok' })).toBeVisible();

        // 4. Modo Demo / Suporte 1-Clique -> entra na Sr. & Sra. Lucchese (exibe PDV/Salão + banner Voltar ao HQ)
        await page.goto('/dashboard');
        const demoBtn = page.getByRole('button', { name: /Demo Restaurante/i }).first();
        await expect(demoBtn).toBeVisible();
        await demoBtn.click();

        await expect(page.getByText(/Modo Suporte Ativo/i)).toBeVisible({ timeout: 15_000 });
        await expect(page.locator('nav')).toContainText('PDV / Balcão');

        // 5. Voltar ao Pedido Feito HQ
        await page.getByRole('button', { name: /Voltar ao Pedido Feito HQ/i }).click();
        await expect(page.getByRole('heading', { name: /Pedido Feito HQ — Central Comercial SaaS/i })).toBeVisible({ timeout: 15_000 });
        await expect(page.locator('nav')).not.toContainText('PDV / Balcão');

        expect(pageErrors).toEqual([]);
        expect(consoleErrors).toEqual([]);
    });
});
