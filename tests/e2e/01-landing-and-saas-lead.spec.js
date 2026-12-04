import { test, expect } from '@playwright/test';
import path from 'path';
import { getAdminContext, ARTIFACT_DIR } from './helpers/auth.js';

test.describe('Jornada E2E 01 — Landing Multi-Páginas, Simulador 11 IAs, Plano Único & Lead SaaS', () => {
    test('navega pelas páginas públicas, testa slider de faturamento, cadastra Lead 15 dias e valida no Master Admin', async ({ page, browser }) => {
        // 1. Home Pública + SEO + Pixirica Attribution + Navbar Horizontal
        await page.goto('/');
        const skipIntroBtn = page.getByRole('button', { name: /Pular abertura/i });
        if (await skipIntroBtn.isVisible({ timeout: 3000 }).catch(() => false)) {
            await skipIntroBtn.click();
            await page.waitForTimeout(700);
        }

        await expect(page.locator('h1')).toHaveCount(1);
        await expect(page.getByText(/Pixirica Tecnologias/i).first()).toBeVisible();

        // Check horizontal navbar text ("Sobre nós" and "Calcule seu CMV" single-line)
        const sobreNosLink = page.locator('header nav a', { hasText: 'Sobre nós' }).first();
        await expect(sobreNosLink).toBeVisible();
        const box = await sobreNosLink.boundingBox();
        expect(box.height).toBeLessThan(40);

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_01_landing_home.png'),
            fullPage: false,
        });

        // 2. Mega-menu -> /funcionalidades/time-de-agentes + Simulador "Pergunta pro time"
        await page.getByRole('button', { name: /Funcionalidades/i }).first().click();
        await page.locator('a[href="/funcionalidades/time-de-agentes"]').first().click();
        await expect(page).toHaveURL(/\/funcionalidades\/time-de-agentes/);
        await expect(page.locator('h1')).toHaveCount(1);
        await expect(page.getByText(/Pergunta pro time/i)).toBeVisible();

        // 3. Página dedicada /planos -> Slider dinâmico R$ 120 -> R$ 140 -> R$ 300
        await page.goto('/planos');
        await expect(page.locator('h1')).toHaveCount(1);
        const slider = page.locator('input[type="range"]').first();
        await expect(slider).toBeVisible();

        // Slider em R$ 0 => R$ 120
        await slider.fill('0');
        await slider.dispatchEvent('change');
        await expect(page.getByText('120').first()).toBeVisible();

        // Slider em R$ 3.500 => R$ 140 (4%)
        await slider.fill('3500');
        await slider.dispatchEvent('change');
        await expect(page.getByText('140').first()).toBeVisible();

        // Slider em R$ 12.000 => teto R$ 300
        await slider.fill('12000');
        await slider.dispatchEvent('change');
        await expect(page.getByText('300').first()).toBeVisible();

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_01_single_plan_slider.png'),
            fullPage: false,
        });

        // 4. Abrir Modal de Teste Grátis 15 dias, criar tenant + admin e entrar autenticado direto no /dashboard
        const uniqueSuffix = Date.now().toString().slice(-5);
        const leadCompany = `Pizzaria Homologação ${uniqueSuffix}`;
        const leadEmail = `lead.${uniqueSuffix}@pedidofeito.tech`;

        await page.getByRole('button', { name: /Testar grátis por 15 dias/i }).first().click();
        await page.getByPlaceholder('Nome completo').fill('Carlos Homologador');
        await page.getByPlaceholder('(51) 99999-9999').fill('51997776655');
        await page.getByPlaceholder(/Meu Restaurante ou Pizzaria/i).fill(leadCompany);
        await page.getByPlaceholder('seu@email.com').fill(leadEmail);
        await page.getByPlaceholder(/Crie uma senha/i).fill('SenhaTeste123');
        await page.getByRole('button', { name: /Começar teste gratuito/i }).click();

        await expect(page.getByText(/Cadastro recebido!/i)).toBeVisible({ timeout: 15_000 });
        await expect(page.getByText(/Seu cardápio digital próprio já está no ar/i)).toBeVisible();

        // Clicar em "Ir para o Painel" e validar acesso autenticado direto em /dashboard (sem redirecionar para /login)
        await page.getByRole('link', { name: /Ir para o Painel/i }).click();
        await expect(page).toHaveURL(/\/dashboard/, { timeout: 15_000 });

        // 5. Autenticar como Super Admin e verificar Lead convertido + Tenant provisionado em /saas-admin
        const adminContext = await getAdminContext(browser);
        const adminPage = await adminContext.newPage();
        await adminPage.goto('/saas-admin');
        await expect(adminPage.getByText(/Clientes SaaS|Gestão SaaS|MRR/i).first()).toBeVisible();
        await expect(adminPage.getByText(leadCompany).first()).toBeVisible({ timeout: 10_000 });

        // Ir para aba Leads Trial (15d) e confirmar registro
        const leadsTab = adminPage.getByRole('button', { name: /Leads/i }).first();
        if (await leadsTab.isVisible()) {
            await leadsTab.click();
        }
        await expect(adminPage.getByText(leadCompany).first()).toBeVisible({ timeout: 10_000 });

        await adminPage.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_01_saas_admin_lead.png'),
            fullPage: false,
        });

        await adminContext.close();
    });
});
