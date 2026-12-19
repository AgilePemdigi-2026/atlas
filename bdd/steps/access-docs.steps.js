import { expect } from '@playwright/test';
import { Given, When, Then, signIn } from './common.steps.js';

Given('I am an unauthenticated visitor on the ATLAS landing page', async ({ page }) => {
    await page.goto('/');
});

Given('I am authenticated in ATLAS', async ({ page, account }) => {
    await signIn(page, account);
    await page.goto('/');
});

When('I click the "Docs" navigation link', async ({ page }) => {
    await page.getByRole('link', { name: 'Docs', exact: true }).click();
});

Then('The documentation page should be displayed', async ({ page }) => {
    await expect(page).toHaveURL('/docs');
    await expect(page.getByRole('heading', { name: 'Introduction', level: 1 })).toBeVisible();
});

Then('I should be able to access the documentation without authentication', async ({ page }) => {
    await expect(page.getByRole('link', { name: 'Log in' })).toBeVisible();
});

Then('My authenticated session should remain active', async ({ page, account }) => {
    await page.goto('/profile');
    await expect(page).toHaveURL('/profile');
    await expect(page.locator('#email')).toHaveValue(account.email);
});
