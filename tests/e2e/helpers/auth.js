import fs from 'fs';
import path from 'path';

export const ARTIFACT_DIR = 'C:/Users/Admin/.gemini/antigravity/brain/11fa7459-5e74-4dbe-a526-0a5baf72100c';
const AUTH_STATE_PATH = path.join(ARTIFACT_DIR, 'scratch', 'playwright-hq-admin-state.json');
const RESTAURANT_STATE_PATH = path.join(ARTIFACT_DIR, 'scratch', 'playwright-restaurant-admin-state.json');
const WAITER_STATE_PATH = path.join(ARTIFACT_DIR, 'scratch', 'playwright-waiter-state.json');

export async function getAdminContext(browser) {
    fs.mkdirSync(path.dirname(AUTH_STATE_PATH), { recursive: true });

    if (fs.existsSync(AUTH_STATE_PATH)) {
        const stat = fs.statSync(AUTH_STATE_PATH);
        if (Date.now() - stat.mtimeMs < 15 * 60 * 1000) {
            return browser.newContext({
                storageState: AUTH_STATE_PATH,
                viewport: { width: 1440, height: 900 },
            });
        }
    }

    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await context.newPage();
    await page.goto('/login');
    await page.locator('#email').fill('admin@pedidofeito.com');
    await page.locator('#password').fill('admin123');
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/(dashboard|orders|pos)/, { timeout: 20_000 });
    await context.storageState({ path: AUTH_STATE_PATH });
    await page.close();
    return context;
}

export async function getRestaurantAdminContext(browser) {
    fs.mkdirSync(path.dirname(RESTAURANT_STATE_PATH), { recursive: true });

    if (fs.existsSync(RESTAURANT_STATE_PATH)) {
        const stat = fs.statSync(RESTAURANT_STATE_PATH);
        if (Date.now() - stat.mtimeMs < 15 * 60 * 1000) {
            return browser.newContext({
                storageState: RESTAURANT_STATE_PATH,
                viewport: { width: 1440, height: 900 },
            });
        }
    }

    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await context.newPage();
    await page.goto('/login');
    await page.locator('#email').fill('admin@pedidofeito.com');
    await page.locator('#password').fill('admin123');
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/(dashboard|orders|pos)/, { timeout: 20_000 });

    const demoBtn = page.getByRole('button', { name: /Demo Restaurante|Ver Demo Restaurante/i }).first();
    if (await demoBtn.isVisible({ timeout: 3000 }).catch(() => false)) {
        await demoBtn.click();
        await page.waitForSelector('text=Modo Suporte Ativo', { timeout: 15_000 });
    } else {
        await page.goto('/saas-admin');
        const painelBtn = page.getByRole('button', { name: /Painel/i }).first();
        if (await painelBtn.isVisible({ timeout: 3000 }).catch(() => false)) {
            await painelBtn.click();
            await page.waitForURL(/\/dashboard/, { timeout: 15_000 });
        }
    }

    await context.storageState({ path: RESTAURANT_STATE_PATH });
    await page.close();
    return context;
}

export async function getWaiterContext(browser) {
    fs.mkdirSync(path.dirname(WAITER_STATE_PATH), { recursive: true });

    if (fs.existsSync(WAITER_STATE_PATH)) {
        const stat = fs.statSync(WAITER_STATE_PATH);
        if (Date.now() - stat.mtimeMs < 15 * 60 * 1000) {
            return browser.newContext({
                storageState: WAITER_STATE_PATH,
                viewport: { width: 390, height: 844 },
                isMobile: true,
                hasTouch: true,
            });
        }
    }

    const context = await browser.newContext({
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
    });
    const page = await context.newPage();
    await page.goto('/login');
    await page.locator('#email').fill('waiter@pedidofeito.com');
    await page.locator('#password').fill('password');
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/waiter/, { timeout: 20_000 });
    await context.storageState({ path: WAITER_STATE_PATH });
    await page.close();
    return context;
}
