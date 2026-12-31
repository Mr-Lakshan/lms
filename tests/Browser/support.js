// Shared helpers for the browser tests.
import { expect } from '@playwright/test';

export const PASSWORD = process.env.LMS_PASSWORD || 'Browser-Test-123';

export const USERS = {
    super_admin: { email: 'super@test.local', home: '/superadmin/dashboard' },
    org_admin: { email: 'admin@test.local', home: '/admin/dashboard' },
    teacher: { email: 'teacher@test.local', home: '/teacher/dashboard' },
    student: { email: 'student@test.local', home: '/student/dashboard' },
};

export const authFile = (role) => `tests/Browser/.auth/${role}.json`;

export async function signIn(page, email, password = PASSWORD) {
    await page.goto('/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', password);
    await page.locator('form button[type=submit]').click();
    await page.waitForLoadState();
}

/**
 * Watches a page for problems: JavaScript errors, and server errors (500+) from this site.
 * With PW_OFFLINE=1 every request to another site (fonts, CDNs) is blocked, so the tests
 * also prove the pages work without them.
 */
export const ORIGIN = new URL(process.env.LMS_URL || 'http://127.0.0.1:8010').origin;

export async function offline(context) {
    if (process.env.PW_OFFLINE) {
        await context.route('**/*', (route) => (route.request().url().startsWith(ORIGIN) ? route.continue() : route.abort()));
    }
}

export async function watch(page) {
    const problems = [];
    const origin = ORIGIN;
    await offline(page.context());
    page.on('pageerror', (err) => problems.push(`JavaScript error: ${err.message}`));
    page.on('response', (res) => {
        if (res.url().startsWith(origin) && res.status() >= 500) {
            problems.push(`Server error ${res.status()} on ${res.url()}`);
        }
    });

    return problems;
}

/** The page must not scroll sideways (everything fits the screen width). */
export async function expectNoSidewaysScroll(page) {
    const [scrollWidth, width] = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
    if (scrollWidth > width + 1) {
        const culprits = await page.evaluate(() => {
            const W = window.innerWidth;
            const out = [];
            document.querySelectorAll('body *').forEach((el) => {
                const r = el.getBoundingClientRect();
                if (r.right <= W + 1 || r.width === 0) return;
                for (let p = el.parentElement; p; p = p.parentElement) {
                    if (/(auto|scroll|hidden|clip)/.test(getComputedStyle(p).overflowX)) return;
                }
                out.push(`${el.tagName.toLowerCase()}.${String(el.className).slice(0, 60)}`);
            });
            return out.slice(0, 5);
        });
        expect(scrollWidth, `Page is wider than the screen (${scrollWidth}px > ${width}px). Too wide: ${culprits.join(', ')}`).toBeLessThanOrEqual(width + 1);
    }
}
