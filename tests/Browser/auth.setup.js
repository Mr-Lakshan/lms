// Signs in once per role and keeps the session for the other tests.
import { test as setup, expect } from '@playwright/test';
import { USERS, authFile, signIn, offline } from './support.js';

for (const [role, user] of Object.entries(USERS)) {
    setup(`sign in as ${role}`, async ({ page }) => {
        await offline(page.context());
        await signIn(page, user.email);
        await expect(page).toHaveURL(new RegExp(`${user.home}$`));
        await page.context().storageState({ path: authFile(role) });
    });
}
