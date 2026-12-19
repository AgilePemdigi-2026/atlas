import { expect } from '@playwright/test';
import { Given, When, Then, settings, signIn } from './common.steps.js';

const provider = 'https://provider.example/v1';
const model = 'atlas-bdd-model';

async function openSettings({ page, account }) {
    await signIn(page, account);
    await settings(page);
}

Given('I am authenticated and on the Profile Settings page', openSettings);
Given('I am on the API \\/ Integrations section', openSettings);

Given('I enter an API key and a model name', async ({ page }) => {
    await page.locator('#llm_api_key').fill('atlas-bdd-test-key');
    await page.locator('#llm_model').fill(model);
});

Given('I enter a valid LLM Base URL when required', async ({ page }) => {
    await page.locator('#llm_base_url').fill(provider);
});

Given('I do not have a saved API key', async ({ page }) => {
    await expect(page.getByText(/API key saved\./)).toHaveCount(0);
});

Given('I enter a model name', async ({ page }) => {
    await page.locator('#llm_model').fill(model);
});

Given('I leave the API Key field empty', async ({ page }) => {
    await page.locator('#llm_api_key').clear();
});

When('I click the "Save LLM configuration" button', async ({ page }) => {
    await page.getByRole('button', { name: 'Save LLM configuration' }).click();
});

Then('My LLM configuration should be saved', async ({ page }) => {
    await expect(page.getByText(/API key saved\./)).toBeVisible();
});

Then('The configuration should not be saved', async ({ page }) => {
    await expect(page.getByText(/API key saved\./)).toHaveCount(0);
    await expect(page.getByText('LLM configuration saved.')).toHaveCount(0);
});

Then('I should see {string}', async ({ page }, message) => {
    await expect(page.getByText(message, { exact: true })).toBeVisible();
    await settings(page);
    const saved = message === 'LLM configuration saved.';
    await expect(page.locator('#llm_model')).toHaveValue(saved ? model : '');
    await expect(page.locator('#llm_api_key')).toHaveValue('');
    if (saved) {
        await expect(page.locator('#llm_base_url')).toHaveValue(provider);
        await expect(page.getByText(/API key saved\./)).toBeVisible();
    }
});
