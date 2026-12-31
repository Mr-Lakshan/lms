// Opens every page in each role's menu (plus key inner pages) and checks that it loads without
// errors and, on tablets and phones, fits the screen.
import { test, expect } from '@playwright/test';
import { USERS, authFile, watch, expectNoSidewaysScroll } from './support.js';

const INNER_PAGES = {
    super_admin: ['/superadmin/settings', '/profile', '/security/two-factor'],
    org_admin: ['/admin/users/create', '/admin/courses/create', '/admin/live-classes/new', '/admin/announcements/create', '/profile', '/security/privacy'],
    teacher: ['/admin/grading', '/admin/announcements/create', '/messages/new', '/profile'],
    student: ['/student/courses', '/messages/new', '/profile', '/security/two-factor', '/security/privacy', '/notifications/settings'],
};

for (const role of Object.keys(USERS)) {
    test.describe(`${role} pages`, () => {
        test.use({ storageState: authFile(role) });

        test('every menu page loads and fits the screen', async ({ page, baseURL }, testInfo) => {
            const problems = await watch(page);
            await page.goto(USERS[role].home);
            const menu = await page.$$eval('nav a[href]', (links) => [...new Set(links.map((a) => a.href))]);
            const pages = [...new Set([...menu.filter((u) => u.startsWith(baseURL) && !u.includes('logout')).map((u) => new URL(u).pathname), ...INNER_PAGES[role]])];
            expect(pages.length).toBeGreaterThan(3);

            for (const path of pages) {
                const res = await page.goto(path);
                expect(res.status(), `${path} answered ${res.status()}`).toBeLessThan(400);
                await expect(page.locator('body')).not.toContainText(/Server Error|Whoops|Exception/);
                if (testInfo.project.name !== 'desktop') {
                    await expectNoSidewaysScroll(page);
                }
            }
            expect(problems).toEqual([]);
        });
    });
}

test.describe('phone menu', () => {
    test.use({ storageState: authFile('org_admin') });

    test('menu links stay reachable on small screens', async ({ page }, testInfo) => {
        test.skip(testInfo.project.name === 'desktop', 'phones and tablets only');
        await page.goto('/admin/dashboard');
        const row = page.locator('[data-mobile-nav]');
        await expect(row).toBeVisible();
        const last = row.locator('a').last();
        await last.scrollIntoViewIfNeeded();
        await expect(last).toBeInViewport();
        await last.tap();
        await expect(page).not.toHaveURL(/\/admin\/dashboard$/);
    });
});
