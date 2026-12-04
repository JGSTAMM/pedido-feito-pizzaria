import { test, expect } from '@playwright/test';
import path from 'path';
import { getRestaurantAdminContext as getAdminContext, ARTIFACT_DIR } from './helpers/auth.js';

test.describe('Jornada E2E 03 — Webhook Coexy WhatsApp -> Maya Fecha Pedido -> 11 IAs (Modo Claro & Escuro)', () => {
    test('processa payload oficial Coexy/Meta criando pedido real e valida chat com as 11 IAs em Modo Claro e Escuro', async ({ request, browser }) => {
        const suffix = Date.now().toString().slice(-5);
        const testPhone = `55519888${suffix}`;
        const contactName = `Cliente Coexy ${suffix}`;

        // 1. Mensagem 1 no formato nativo Meta Cloud API entregue pelo Coexy
        const msg1Res = await request.post('/api/webhooks/coexy', {
            headers: {
                'X-Skip-External-Dispatch': '1',
                'webhook-id': `wh-e2e-1-${suffix}`,
            },
            data: {
                object: 'whatsapp_business_account',
                entry: [
                    {
                        id: '1701534268230556',
                        changes: [
                            {
                                field: 'messages',
                                value: {
                                    messaging_product: 'whatsapp',
                                    metadata: {
                                        display_phone_number: '15558751113',
                                        phone_number_id: '1458003814067046',
                                    },
                                    contacts: [{ profile: { name: contactName }, wa_id: testPhone }],
                                    messages: [
                                        {
                                            from: testPhone,
                                            id: `wamid.E2E_MSG1_${suffix}`,
                                            timestamp: String(Math.floor(Date.now() / 1000)),
                                            type: 'text',
                                            text: {
                                                body: 'Oi! Quero 1 calabresa e 1 coca cola 2l na Rua XV de Novembro, 450 Centro pago no PIX',
                                            },
                                        },
                                    ],
                                },
                            },
                        ],
                    },
                ],
            },
        });
        expect(msg1Res.ok()).toBeTruthy();
        const msg1Body = await msg1Res.json();
        expect(msg1Body.success).toBe(true);
        expect(msg1Body.processed_count).toBe(1);

        // 2. Mensagem 2: Cliente confirma o pedido no WhatsApp -> Maya gera Order real!
        const msg2Res = await request.post('/api/webhooks/coexy', {
            headers: {
                'X-Skip-External-Dispatch': '1',
                'webhook-id': `wh-e2e-2-${suffix}`,
            },
            data: {
                object: 'whatsapp_business_account',
                entry: [
                    {
                        id: '1701534268230556',
                        changes: [
                            {
                                field: 'messages',
                                value: {
                                    messaging_product: 'whatsapp',
                                    metadata: {
                                        display_phone_number: '15558751113',
                                        phone_number_id: '1458003814067046',
                                    },
                                    contacts: [{ profile: { name: contactName }, wa_id: testPhone }],
                                    messages: [
                                        {
                                            from: testPhone,
                                            id: `wamid.E2E_MSG2_${suffix}`,
                                            timestamp: String(Math.floor(Date.now() / 1000)),
                                            type: 'text',
                                            text: { body: 'CONFIRMAR PEDIDO' },
                                        },
                                    ],
                                },
                            },
                        ],
                    },
                ],
            },
        });
        expect(msg2Res.ok()).toBeTruthy();
        const msg2Body = await msg2Res.json();
        expect(msg2Body.processed?.[0]?.order_created_id).toBeTruthy();

        // 3. Admin abre /ai-agents?tab=whatsapp e /orders confirmando a conversa e o pedido real
        const adminContext = await getAdminContext(browser);
        const page = await adminContext.newPage();

        await page.goto('/ai-agents?tab=whatsapp');
        await expect(page.getByText(contactName).first()).toBeVisible({ timeout: 15_000 });

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_03_omnichannel_whatsapp_hub.png'),
            fullPage: false,
        });

        await page.goto('/orders');
        await expect(page.getByText(contactName).first()).toBeVisible({ timeout: 15_000 });

        // 4. Testar Central das 11 IAs (/ai-agents/team) — Maya + Samuel (Coexy) + Contraste Claro & Escuro
        await page.goto('/ai-agents/team?agent=samuel');
        await expect(page.getByText(/Samuel/i).first()).toBeVisible();

        const chatInput = page.getByPlaceholder(/Pergunte/i);
        await chatInput.fill('Qual o status das integrações e do WhatsApp hoje?');
        await chatInput.press('Enter');

        await expect(page.getByText(/analisando os dados/i)).toBeHidden({ timeout: 15_000 });
        await expect(page.getByText(/Coexy Cloud API/i).last()).toBeVisible({ timeout: 15_000 });

        // Validar em Modo Escuro real
        await page.evaluate(() => {
            document.documentElement.classList.remove('light');
            document.documentElement.classList.add('dark');
            localStorage.setItem('pf-theme', 'dark');
        });
        await page.waitForTimeout(250);

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_03_team_11_ais_dark.png'),
            fullPage: false,
        });

        // Alternar para Modo Claro e medir contraste computado real no navegador!
        await page.evaluate(() => {
            document.documentElement.classList.remove('dark');
            document.documentElement.classList.add('light');
            localStorage.setItem('pf-theme', 'light');
        });
        await page.waitForTimeout(300);

        const bubbleColors = await page.evaluate(() => {
            const msgEl = Array.from(document.querySelectorAll('p.whitespace-pre-line')).pop();
            if (!msgEl || !msgEl.parentElement) return null;
            const bubbleStyle = window.getComputedStyle(msgEl.parentElement);
            const textStyle = window.getComputedStyle(msgEl);
            return {
                textColor: textStyle.color,
                bgColor: bubbleStyle.backgroundColor,
            };
        });

        expect(bubbleColors).not.toBeNull();
        // Em Modo Claro, o texto NUNCA pode ser branco rgb(255, 255, 255) ou zinc-100 rgb(244, 244, 245) sobre fundo branco
        expect(bubbleColors.textColor).not.toBe('rgb(255, 255, 255)');
        expect(bubbleColors.textColor).not.toBe('rgb(244, 244, 245)');

        await page.screenshot({
            path: path.join(ARTIFACT_DIR, 'e2e_03_team_11_ais_light.png'),
            fullPage: false,
        });

        // Restaurar tema escuro padrão para próximas jornadas
        await page.evaluate(() => {
            document.documentElement.classList.remove('light');
            document.documentElement.classList.add('dark');
            localStorage.setItem('pf-theme', 'dark');
        });

        await adminContext.close();
    });
});
