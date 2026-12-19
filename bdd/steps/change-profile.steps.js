import { expect } from '@playwright/test';
import { Given, When, Then, register, settings } from './common.steps.js';

async function editProfile(page, email) {
    await page.locator('#name').fill('Updated Tester');
    await page.locator('#email').fill(email);
}

async function saveProfile(page) {
    await page.getByRole('button', { name: 'Save Changes' }).click();
}

When('I update my name and email with valid information and save', async ({ page, account }) => {
    await editProfile(page, account.otherEmail);
    await saveProfile(page);
});

Then('My profile information should be updated', async ({ page, account }) => {
    await expect(page.getByText('Changes saved successfully.')).toBeVisible();
    await settings(page);
    await expect(page.locator('#name')).toHaveValue('Updated Tester');
    await expect(page.locator('#email')).toHaveValue(account.otherEmail);
});

Given('Another account already uses the email address I entered', async ({ browser, page, account }) => {
    const other = await browser.newPage();
    try {
        await register(other, { ...account, email: account.otherEmail });
    } finally {
        await other.close();
    }
    await editProfile(page, account.otherEmail);
});

When('I save the profile changes', async ({ page }) => {
    await saveProfile(page);
});

Then('My profile should not be updated', async ({ page, account }) => {
    // The form echoes rejected values. Read the saved profile in a separate tab.
    const saved = await page.context().newPage();
    await settings(saved);
    await expect(saved.locator('#name')).toHaveValue(account.name);
    await expect(saved.locator('#email')).toHaveValue(account.email);
    await saved.close();
});

Then('I should see an email validation message', async ({ page }) => {
    await expect(page.locator('#account-form').getByText(/email.*already.*taken/i)).toBeVisible();
});
