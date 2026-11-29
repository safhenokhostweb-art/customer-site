import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { VIEWPORTS } from './fixtures/viewports.js';
import { serverEnv } from './fixtures/env.js';
import { loginAsAdmin } from './helpers/auth.js';
import { canvasIframe, openCanvasEditor } from './helpers/canvas.js';

const editor = (page, fn) => page.evaluate(`(() => { const s = window.Alpine.$data(document.querySelector('[x-data="canvasEditor()"]')); return (${fn})(s); })()`);
const tab = (page, label) => page.locator('button', { hasText: new RegExp(`^\\s*${label}\\s*$`) }).first();

async function switchToPage(page, key) {
    const searchButton = page.getByTestId('tb-page-search-dropdown-btn');
    await searchButton.click();
    const menu = page.locator('div[x-show="pageSearchOpen"]');
    const input = menu.locator('input');
    await input.fill(key === '__header__' ? 'هدر سایت' : key);
    const option = menu.getByRole('button').filter({ hasText: key === '__header__' ? 'هدر سایت' : key });
    await expect(option).toHaveCount(1);
    await option.click();
}

function collectConsoleErrors(page) {
    const errors = [];
    page.on('console', (msg) => { if (msg.type() === 'error') errors.push(`${msg.text()} (${msg.location().url})`); });
    page.on('pageerror', (err) => errors.push(String(err)));
    return errors;
}

const realErrorsOnly = (errors) => errors.filter((e) =>
    !/favicon|ERR_INTERNET_DISCONNECTED/i.test(e) && !/(notification-center|system-alerts)\/unread-count|user-tickets\/check-new/i.test(e));

async function expectFocusedField(page, key) {
    await expect.poll(() => page.evaluate((fieldKey) => {
        const field = document.querySelector(`[data-inspector-field="${fieldKey}"]`);
        const scroll = document.querySelector('[data-testid="tb-inspector-scroll"]');
        if (!field || !scroll) return { focused: false, visible: false, highlighted: false };
        const fieldBox = field.getBoundingClientRect();
        const scrollBox = scroll.getBoundingClientRect();
        return {
            focused: document.activeElement === field || field.contains(document.activeElement),
            visible: fieldBox.top >= scrollBox.top - 2 && fieldBox.bottom <= scrollBox.bottom + 2,
            highlighted: field.classList.contains('ring-indigo-500'),
        };
    }, key), { timeout: 15_000 }).toEqual({ focused: true, visible: true, highlighted: true });
}

test.describe('Canvas header operational contract', () => {
    test.use({ viewport: VIEWPORTS.desktop, actionTimeout: 15_000, navigationTimeout: 30_000 });

    test.beforeAll(() => {
        execFileSync('php', ['artisan', 'browser-harness:setup', '--universal', '--json'], {
            cwd: process.cwd(),
            env: serverEnv(),
            stdio: 'pipe',
        });
    });

    test('double-click keeps the active tab and focuses the exact header control', async ({ page }) => {
        test.setTimeout(420_000);
        const errors = collectConsoleErrors(page);
        await loginAsAdmin(page);
        await openCanvasEditor(page);
        await switchToPage(page, '__header__');
        const headerId = await editor(page, '(s) => s.selectedBlock?.id');
        expect(headerId).toBeTruthy();
        const originalProps = await editor(page, '(s) => JSON.parse(JSON.stringify(s.selectedBlock.props || {}))');
        const frame = canvasIframe(page);
        const header = frame.locator(`#tb-${headerId}`);
        await expect(header).toBeVisible({ timeout: 20_000 });

        try {
            await editor(page, `(s) => {
                Object.assign(s.selectedBlock.props, {
                    show_dark_toggle: true,
                    sticky: false,
                    burger_breakpoint: 'never',
                    drawer_style: 'side',
                    header_skin: 'default',
                    menu_source: 'custom_links',
                    nav_links: [
                        { label: 'خانه', url: '/', icon: 'home' },
                        { label: 'تعرفه‌ها', url: '/pricing', icon: 'tag' },
                    ],
                    cta_text: 'شروع کنید',
                    cta_url: '/contact',
                    _preset_slug: '',
                    backdrop_blur: 0
                });
                s.schedulePropUpdate();
            }`);
            await expect(header.locator('.tb-nav-header-actions .tb-theme-toggle')).toHaveCount(1, { timeout: 20_000 });
            await expect(header).toHaveAttribute('data-tb-burger', 'never', { timeout: 20_000 });
            console.log('HEADER_DIAG', await frame.locator('html').evaluate((_html, id) => {
                const host = document.getElementById(`tb-${id}`);
                const root = host?.querySelector('.tb-nav-header-root');
                return {
                    runtime: window.ThemeCanvasRuntime?.version,
                    width: window.innerWidth,
                    mid: window.matchMedia('(min-width: 768px)').matches,
                    burger: host?.getAttribute('data-tb-burger'),
                    initialized: root?.dataset.tbNavInit || null,
                    classes: root?.className || null,
                    script: host?.querySelector('script')?.textContent.includes('ThemeCanvasRuntime.register') || false,
                };
            }, headerId));
            const headerRoot = header.locator('.tb-nav-header-root');
            const narrowIframe = await frame.locator('html').evaluate(() => window.matchMedia('(max-width: 767px)').matches);
            await expect(headerRoot).not.toHaveClass(/tb-nav-header-root--drawer/, { timeout: 20_000 });
            if (narrowIframe) await expect(headerRoot).toHaveClass(/tb-nav-header-root--inline/, { timeout: 20_000 });
            await expect(header.locator('[data-tb-target-content="menu"]')).toBeVisible();
            await expect(header.locator('[data-tb-target-content="cta"]')).toBeVisible();

            await tab(page, 'محتوا').click();
            await header.locator('[data-tb-target-content="logo"]').first().dblclick();
            await expect.poll(() => editor(page, '(s) => s.selectedTab')).toBe('content');
            await expectFocusedField(page, 'logo_image');
            console.log('STEP content focus passed');

            await tab(page, 'استایل').click();
            for (const [target, field] of [
                ['logo', 'logo_height'],
                ['menu', 'menu_typography'],
                ['cta', 'cta_style'],
            ]) {
                await header.locator(`[data-tb-target-content="${target}"]`).first().dblclick();
                await expect.poll(() => editor(page, '(s) => s.selectedTab')).toBe('style');
                await expectFocusedField(page, field);
                console.log('STEP style focus passed', target, field);
            }

            await tab(page, 'پیشرفته').click();
            await switchToPage(page, 'home');
            await expect.poll(() => editor(page, '(s) => s.currentPage')).toBe('home');
            await header.locator('[data-tb-target-content="cta"]').first().dblclick();
            await expect.poll(() => editor(page, '(s) => s.currentPage')).toBe('__header__');
            await expect.poll(() => editor(page, '(s) => s.selectedTab')).toBe('advanced');
            await expectFocusedField(page, 'sticky');
            console.log('STEP advanced cross-page focus passed');

            const toggle = header.locator('.tb-nav-header-actions .tb-theme-toggle');
            await expect(toggle).toHaveCount(1);
            await frame.locator('html').evaluate(() => {
                localStorage.removeItem('tb-theme');
                window.__tbTheme.set('light');
            });
            await expect(frame.locator('html')).toHaveAttribute('data-theme', 'light');
            await expect(toggle.locator('.tb-icon-svg-moon')).toHaveCount(1);
            await expect(toggle.locator('.tb-icon-svg-monitor, .tb-icon-svg-sun')).toHaveCount(0);
            await toggle.click();
            await expect(frame.locator('html')).toHaveAttribute('data-theme', 'dark');
            await expect(toggle.locator('.tb-icon-svg-sun')).toHaveCount(1);
            await expect(toggle.locator('.tb-icon-svg-monitor, .tb-icon-svg-moon')).toHaveCount(0);
            expect(await page.evaluate(() => localStorage.getItem('tb-theme'))).toBe('dark');
            await toggle.click();
            await expect(frame.locator('html')).toHaveAttribute('data-theme', 'light');
            await expect(toggle.locator('.tb-icon-svg-moon')).toHaveCount(1);
            expect(await page.evaluate(() => localStorage.getItem('tb-theme'))).toBe('light');
            console.log('STEP binary toggle passed');

            await tab(page, 'استایل').click();
            await expect(page.getByTestId('tb-field-header_skin').locator('option[value="glass_nimbus"]')).toHaveCount(0);
            for (const key of ['ink_color', 'backdrop_blur', 'glass_bg_opacity', 'glass_floating_top', 'glass_shadow']) {
                await expect(page.getByTestId(`tb-field-${key}`), `${key} requires the exact Glass grant`).toHaveCount(0);
            }
            await editor(page, `(s) => {
                Object.assign(s.selectedBlock.props, {
                    _preset_slug: 'header-glass-nimbus',
                    header_skin: 'glass_nimbus',
                    ink_color: '#211c48',
                    backdrop_blur: 32,
                    glass_bg_opacity: 70,
                    glass_floating_top: 24,
                    glass_shadow: { x: 0, y: 8, blur: 30, spread: 0, color: 'rgba(0,0,0,.4)', inset: false }
                });
                s.schedulePropUpdate();
            }`);
            await expect(header).not.toHaveClass(/tb-header-skin--glass-nimbus/, { timeout: 20_000 });
            expect(await header.getAttribute('data-tb-hdr-set')).not.toContain('blur');
            await expect.poll(async () => (await frame.locator('style[data-tb-hdr]').allTextContents()).join('\n')).not.toContain('--tb-hdr-blur');
            console.log('STEP glass isolation passed');

            for (const viewport of [VIEWPORTS.tablet, VIEWPORTS.mobile]) {
                await editor(page, `(s) => {
                    s.selectedBlock.props.burger_breakpoint = 'mobile';
                    s.selectedBlock.props.drawer_style = 'side';
                    s.schedulePropUpdate();
                }`);
                await page.setViewportSize(viewport);
                const burger = header.locator('.tb-nav-header-toggle');
                await expect(burger).toBeVisible();
                await burger.click();
                await expect(burger).toHaveAttribute('aria-expanded', 'true');
                await expect(header.locator('.tb-nav-header-menu-panel')).toBeVisible();
                await burger.click();
                await expect(burger).toHaveAttribute('aria-expanded', 'false');
                console.log('STEP drawer passed', viewport.width);
            }
        } finally {
            await page.setViewportSize(VIEWPORTS.desktop);
            await switchToPage(page, '__header__');
            await expect.poll(() => editor(page, '(s) => s.selectedBlock?.id')).toBe(headerId);
            await editor(page, `(s) => { s.selectedBlock.props = ${JSON.stringify(originalProps)}; s.schedulePropUpdate(); }`);
            await editor(page, '(s) => s.saveCurrentPage()');
            await expect.poll(() => editor(page, '(s) => !s.saving && !s.quickSaving && !s.isDirty'), { timeout: 20_000 }).toBe(true);
        }

        expect(realErrorsOnly(errors), realErrorsOnly(errors).join('\n')).toHaveLength(0);
    });
});
