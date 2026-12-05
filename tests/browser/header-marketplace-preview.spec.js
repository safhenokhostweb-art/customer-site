import { expect, test } from '@playwright/test';
import { BASE_URL } from './fixtures/env.js';
import { loginAsAdmin } from './helpers/auth.js';

/**
 * ADR-091 — the marketplace header card opens the same canonical renderer in
 * a live iframe, and the toolbar changes the viewport and theme without any
 * write. The browser harness fake platform supplies one glass header.
 */
test.describe('header marketplace live preview', () => {
    test('opens a live preview and switches device and theme', async ({ page }) => {
        test.setTimeout(120_000);
        await loginAsAdmin(page);
        await page.goto(`${BASE_URL}/admin/canvas-marketplace?tab=headers`, { waitUntil: 'domcontentloaded' });

        const card = page.locator('div.bg-white.rounded-2xl').filter({ hasText: 'هدر شیشه‌ای مدرن' }).first();
        await card.getByRole('button', { name: 'پیش‌نمایش زنده' }).click();

        const modal = page.getByTestId('header-preview-modal');
        await expect(modal).toBeVisible();

        const frame = page.frameLocator('#header-preview-frame');
        await expect(frame.locator('.tb-nav-header')).toBeVisible({ timeout: 20_000 });

        await page.getByTestId('header-preview-device-mobile').click();
        await expect.poll(async () => {
            const src = await page.getByTestId('header-preview-frame').getAttribute('src');
            return src || '';
        }).toContain('device=mobile');
        await expect(frame.locator('.tb-nav-header')).toBeVisible({ timeout: 20_000 });

        const width = await page.getByTestId('header-preview-frame').evaluate((el) => el.getBoundingClientRect().width);
        expect(width).toBeLessThanOrEqual(420);

        await page.getByTestId('header-preview-theme-dark').click();
        await expect.poll(async () => {
            const src = await page.getByTestId('header-preview-frame').getAttribute('src');
            return src || '';
        }).toContain('theme=dark');

        await expect.poll(async () => {
            return page.getByTestId('header-preview-frame').evaluate((el) => {
                try {
                    return el.contentDocument?.documentElement?.getAttribute('data-theme') || '';
                } catch (e) {
                    return '';
                }
            });
        }).toBe('dark');

        await page.screenshot({ path: 'tests/browser/.runtime/header-marketplace-preview.png' });
    });
});
