import { test, expect } from '@playwright/test';
import path from 'path';
import { getRestaurantAdminContext as getAdminContext, ARTIFACT_DIR } from './helpers/auth.js';

test.describe('Jornada E2E 05 — Submenus da Sidebar (Marketing, Settings, Atendimento) & Zero Erros no Console', () => {
    test('renderiza todas as sub-abas sem tela branca e sem erros de WebSocket no DevTools Console', async ({ browser }) => {
        const adminContext = await getAdminContext(browser);
        const page = await adminContext.newPage();

        const consoleErrors = [];
        const pageErrors = [];

        page.on('console', (msg) => {
            if (msg.type() === 'error') {
                consoleErrors.push(msg.text());
            }
        });
        page.on('pageerror', (err) => {
            pageErrors.push(err.message);
        });

        // 1. Testar tanto a URL antiga (?tab=disparos) quanto a nova (?tab=broadcasts) em Marketing
        await page.goto('/marketing?tab=disparos');
        await expect(page.getByRole('button', { name: /Disparo Individual \/ Teste/i })).toBeVisible();
        await expect(page.getByRole('button', { name: /Nova Campanha/i })).toBeVisible();

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_05_marketing_disparos_fixed.png'),
            fullPage: false,
        });

        // 2. Navegar pelos subitens da sidebar dentro de Marketing & Cupons sem recarregar a página inteira
        await page.locator('nav a[href="/marketing?tab=coupons"]').click();
        await expect(page.getByRole('button', { name: /Novo Cupom/i })).toBeVisible();

        await page.locator('nav a[href="/marketing?tab=loyalty"]').click();
        await expect(page.locator('body')).toContainText(/Cashback/i);

        await page.locator('nav a[href="/marketing?tab=traffic&sub=resultados"]').click();
        await expect(page.getByText(/Sua Trilha de Conquistas/i)).toBeVisible();
        await page.getByRole('button', { name: /^Anúncios$/i }).click();
        await expect(page.getByText(/Sincronizar Tudo com Meta Ads|Conectar Meta Marketing API/i)).toBeVisible();
        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_06_meta_ads_traffic_tab.png'),
            fullPage: false,
        });

        await page.locator('nav a[href="/marketing?tab=broadcasts"]').click();
        await expect(page.getByRole('button', { name: /Nova Campanha/i })).toBeVisible();

        // 3. Testar Settings (?tab=printers legado e ?tab=impressoras / ?tab=integracoes via sidebar)
        await page.goto('/settings?tab=printers');
        await expect(page.locator('body')).toContainText(/Impressora|Agente|Bobina|Térmica/i);

        await page.locator('nav a[href="/settings?tab=integracoes"]').click();
        await expect(page.locator('body')).toContainText(/Mercado Pago/i);
        await expect(page.locator('body')).toContainText(/Meta Graph API|Ad Account ID/i);
        await expect(page.locator('body')).toContainText(/iFood Merchant API v1\.0/i);
        await expect(page.locator('body')).toContainText(/Google Maps Distance Matrix/i);
        await expect(page.locator('body')).toContainText(/Servidor SMTP Dinâmico/i);
        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_07_settings_meta_integrations.png'),
            fullPage: false,
        });

        // 4. Testar Atendimento sub-abas & salvar Configurações
        await page.goto('/attendance?tab=configuracoes');
        await expect(page.locator('body')).toContainText(/Configurações/i);
        await page.getByRole('button', { name: /Salvar Configurações/i }).click();
        await expect(page.getByText(/salva com sucesso/i)).toBeVisible({ timeout: 10_000 });
        await page.locator('nav a[href="/attendance?tab=recuperador"]').click();
        await expect(page.getByRole('heading', { name: /Recuperador de conversas/i })).toBeVisible();

        // 5. Testar telas com WebSocket ativo (/kds e /floor) garantindo zero erros de WebSocket no Console
        await page.goto('/kds');
        await page.waitForTimeout(1000);
        await page.goto('/floor');
        await page.waitForTimeout(1000);

        expect(pageErrors).toEqual([]);
        expect(consoleErrors).toEqual([]);

        // 6. Testar rota real de Indique & Ganhe (/r/PF-ADMI-15)
        await page.goto('/r/PF-ADMI-15');
        const skipIntroBtn = page.getByRole('button', { name: /Pular abertura/i });
        if (await skipIntroBtn.isVisible({ timeout: 2000 }).catch(() => false)) {
            await skipIntroBtn.click();
            await page.waitForTimeout(600);
        }
        await expect(page.getByText(/Indicação PF-ADMI-15/i)).toBeVisible({ timeout: 10_000 });

        await adminContext.close();
    });
});
