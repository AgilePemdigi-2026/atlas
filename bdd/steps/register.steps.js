import { Given, When, register, fillRegistration } from './common.steps.js';

Given('I am on the "\\/register" page', async ({ page }) => {
    await page.goto('/register');
});

Given('I fill in {string} with {string}', async ({ page, account }, field, value) => {
    await page.locator(`#${field.toLowerCase()}`).fill(value === 'ristulop@gmail.com' ? account.email : value);
});

Given('I fill in "Email" with an already registered email "ristulop@gmail.com"', async ({ page, account }) => {
    await register(page, account);
    await page.goto('/register');
    await fillRegistration(page, account);
});

When('I press the "Register" button', async ({ page }) => {
    await page.getByRole('button', { name: 'Create account' }).click();
});
