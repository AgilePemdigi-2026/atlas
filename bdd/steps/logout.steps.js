import { expect, request } from '@playwright/test';
import { Given, When, Then, signIn } from './common.steps.js';

async function openProfile(page, account) {
    await signIn(page, account);
    await page.goto('/profile');
}

async function logOut(page) {
    await page.getByRole('button', { name: 'Log Out', exact: true }).click();
}

Given('I am authenticated and on the "\\/profile" page', async ({ page, account }) => {
    await openProfile(page, account);
});

When('I click the "Log Out" button', async ({ page, account }) => {
    account.session = await page.context().storageState();
    await logOut(page);
});

Then('My authenticated session should be terminated', async ({ page, account, baseURL }) => {
    await expect(page.getByRole('link', { name: 'Log in', exact: true }).first()).toBeVisible();
    // The original session must expire even if the browser drops its cookie.
    const previous = await request.newContext({ baseURL, storageState: account.session });
    try {
        const response = await previous.get('/profile', { maxRedirects: 0 });
        expect(response.status()).toBe(302);
        expect(response.headers().location).toMatch(/\/login$/);
    } finally {
        await previous.dispose();
    }
});

Then('I should be redirected to the landing page', async ({ page }) => {
    await expect(page).toHaveURL('/');
});

Given('I have successfully logged out of ATLAS', async ({ page, account }) => {
    await openProfile(page, account);
    await logOut(page);
    await expect(page).toHaveURL('/');
});

When('I attempt to access the "\\/console" page', async ({ page }) => {
    await page.goto('/console');
});

Then('I should not be able to access the Console', async ({ page }) => {
    await expect(page.getByRole('button', { name: 'Sign in', exact: true })).toBeVisible();
    await expect(page.getByLabel('Test Case Name')).toHaveCount(0);
});
