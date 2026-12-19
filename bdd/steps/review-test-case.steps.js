import { expect } from '@playwright/test';
import { Given, When, Then, signIn } from './common.steps.js';
import { createTestCase, saveStory } from './generate-test-case.steps.js';

const name = 'Registration review';

async function prepareCase(page) {
    await createTestCase(page, name);
    await saveStory(page);
    await page.goto('/profile');
}

Given('I am logged in and on the Profile page', async ({ page, account }) => {
    await signIn(page, account);
    await page.goto('/profile');
});

Given('I have previously created Test Cases', async ({ page }) => {
    await createTestCase(page, 'Empty draft');
    await prepareCase(page);
});

When('I open the Test History section', async ({ page }) => {
    await page.getByRole('tab', { name: 'Test History' }).click();
});

Then('I should see my Test Cases and their scenario counts', async ({ page }) => {
    const history = page.locator('#panel-history');
    await expect(history.getByRole('link', { name: 'Empty draft' })).toContainText('Scenario count: 0');
    await expect(history.getByRole('link', { name })).toContainText('Scenario count: 1');
});

Given('I select a Test Case that does not have a generated script', async ({ page, account }) => {
    await signIn(page, account);
    await prepareCase(page);
    await expect(page.getByRole('link', { name })).toBeVisible();
});

When('I open the Test Case in the Console', async ({ page }) => {
    await page.getByRole('link', { name }).click();
    await expect(page.locator('#test-case-name')).toHaveValue(name);
});

Then('The Scenario tab should be available', async ({ page }) => {
    await page.getByRole('tab', { name: 'Scenario URL' }).click();
    await expect(page.locator('[data-scenario-url]')).toBeVisible();
});

Then('A nonexistent script should not be presented as an available result', async ({ page }) => {
    await page.getByRole('tab', { name: 'Generated Script' }).click();
    await expect(page.getByText('No Test Case results yet.')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Download Script' })).toHaveCount(0);
});
