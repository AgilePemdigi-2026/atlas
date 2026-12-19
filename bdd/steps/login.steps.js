import { expect } from '@playwright/test';
import { Given, When, Then, register } from './common.steps.js';

Given('I am on the "\\/login" page', async ({ page, account }) => {
    await register(page, account);
});

Given('I fill in an incorrect email or password', async ({ page, account }) => {
    await page.locator('#email').fill(account.email);
    await page.locator('#password').fill('IncorrectPassword');
});

When('I press the "Login" button', async ({ page }) => {
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
});

Then('I should be redirected to the "\\/dashboard"', async ({ page }) => {
    await expect(page).toHaveURL('/console');
    await expect(page.getByLabel('Test Case Name')).toBeVisible();
});
