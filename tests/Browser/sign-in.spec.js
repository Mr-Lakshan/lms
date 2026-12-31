import { test, expect } from '@playwright/test';
import { USERS, signIn, watch } from './support.js';

test.describe('Sign in', () => {
    test('wrong password shows an error and keeps you signed out', async ({ page }) => {
        const problems = await watch(page);
        await signIn(page, USERS.student.email, 'not-the-password');
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByText(/do not match|credentials/i)).toBeVisible();
        expect(problems).toEqual([]);
    });

    for (const [role, user] of Object.entries(USERS)) {
        test(`${role} lands on their dashboard and can sign out`, async ({ page }) => {
            const problems = await watch(page);
            await signIn(page, user.email);
            await expect(page).toHaveURL(new RegExp(`${user.home}$`));

            // Other roles' areas send you back home.
            const elsewhere = role === 'student' ? '/admin/dashboard' : '/student/dashboard';
            await page.goto(elsewhere);
            await expect(page).toHaveURL(new RegExp(`${user.home}$`));

            await Promise.all([
                page.waitForURL((url) => url.pathname !== user.home),
                page.evaluate(() => document.querySelector('form[action$="/logout"]').submit()),
            ]);
            await page.goto(user.home);
            await expect(page).toHaveURL(/\/login$/);
            expect(problems).toEqual([]);
        });
    }

    test('signed-out visitors are sent to sign in', async ({ page }) => {
        for (const path of ['/admin/dashboard', '/student/courses', '/superadmin/settings', '/messages']) {
            await page.goto(path);
            await expect(page).toHaveURL(/\/login$/);
        }
    });
});
