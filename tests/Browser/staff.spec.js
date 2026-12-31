// School staff: an admin adds a person, a teacher posts an announcement and opens grading.
import { test, expect } from '@playwright/test';
import { authFile, watch } from './support.js';

test.describe('admin', () => {
    test.use({ storageState: authFile('org_admin') });

    test('adds a new teacher and finds them in the list', async ({ page }) => {
        const problems = await watch(page);
        const email = `new.teacher.${Date.now()}@test.local`;
        await page.goto('/admin/users/create');
        await page.fill('input[name=name]', 'Neha New');
        await page.fill('input[name=email]', email);
        await page.selectOption('select[name=role]', 'teacher');
        await page.fill('input[name=password]', 'Browser-Test-123');
        await page.fill('input[name=password_confirmation]', 'Browser-Test-123');
        await page.getByRole('button', { name: 'Create User' }).click();
        await page.waitForLoadState();

        await page.goto(`/admin/users?search=${encodeURIComponent(email)}`);
        await expect(page.getByText(email)).toBeVisible();
        expect(problems).toEqual([]);
    });
});

test.describe('teacher', () => {
    test.use({ storageState: authFile('teacher') });

    test('posts an announcement and opens grading', async ({ page }) => {
        const problems = await watch(page);
        const title = `Class moved (${Date.now()})`;
        await page.goto('/admin/announcements/create');
        await page.fill('input[name=title]', title);
        const course = page.locator('select[name=course_id]');
        if (await course.isVisible()) {
            await course.selectOption({ label: 'Web Basics' });
        }
        await page.fill('textarea[name=body]', 'Friday class starts at 5 pm.');
        await page.getByRole('button', { name: 'Post announcement' }).click();
        await page.waitForLoadState();
        await expect(page.getByText(title).first()).toBeVisible();

        const res = await page.goto('/admin/grading');
        expect(res.status()).toBeLessThan(400);
        expect(problems).toEqual([]);
    });
});
