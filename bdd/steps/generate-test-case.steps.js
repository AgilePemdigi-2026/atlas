import { randomUUID } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { expect } from '@playwright/test';
import { createBdd, test } from 'playwright-bdd';

const { Given, When, Then } = createBdd(test);

const TARGET_URL = process.env.BDD_TARGET_URL ?? 'http://127.0.0.1:8000/register';
const LLM_MODEL = process.env.BDD_LLM_MODEL ?? 'gpt-6-luna';
const PASSWORD = 'AtlasBdd!2026';

const USER_STORY = 'Sebagai pengunjung, saya ingin mendaftar akun baru lewat halaman register.';
const ACCEPTANCE_CRITERIA = `Scenario: Register Success
Given I am on the "${TARGET_URL}" page
And I fill in "Full name" with "Atlas BDD"
And I fill in "Email address" with "atlas.bdd@example.test"
And I fill in "Password" with "Password123!"
When I press the "Create account" button
Then I should see the message "Your account has been created successfully."`;

async function createTestCase(page, name) {
    await page.goto('/console');
    await page.getByLabel('Test Case Name').fill(name);
    await page.getByRole('button', { name: 'Create', exact: true }).click();
    await expect(page.locator('#test-case-name')).toHaveValue(name);
}

async function fillUserStory(page) {
    await page.locator('#user-story').fill(USER_STORY);
    await page.locator('#acceptance-criteria').fill(ACCEPTANCE_CRITERIA);
    await page.locator('#base-url').fill(TARGET_URL);
}

async function fillScenarioUrls(page) {
    const urls = page.locator('[data-scenario-url]');
    await expect(urls.first()).toBeVisible();

    for (let index = 0; index < (await urls.count()); index++) {
        await urls.nth(index).fill(TARGET_URL);
    }
}

Given('saya adalah pengguna baru yang sudah masuk', async ({ page }) => {
    const email = `atlas.bdd.${Date.now()}.${randomUUID().slice(0, 8)}@example.test`;

    await page.goto('/register');
    await page.locator('#name').fill('Atlas BDD');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Create account' }).click();

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByText('Your account has been created successfully.')).toBeVisible();

    await page.locator('#email').fill(email);
    await page.locator('#password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();

    await expect(page).toHaveURL(/\/console/);
});

When('saya mengatur API key LLM yang tidak valid di profil', async ({ page }) => {
    await page.goto('/profile');
    await page.getByRole('tab', { name: 'Settings' }).click();
    await page.locator('#llm_model').fill(LLM_MODEL);
    await page.locator('#llm_api_key').fill('sk-atlas-bdd-invalid-key');
    await page.getByRole('button', { name: 'Save LLM configuration' }).click();
    await expect(page.getByText('LLM configuration saved.')).toBeVisible();
});

When('saya membuat test case {string}', async ({ page }, name) => {
    await createTestCase(page, name);
});

When('saya mengisi user story, user story scenario, dan base URL', async ({ page }) => {
    await fillUserStory(page);
});

When('saya menyimpan user story', async ({ page }) => {
    await page.getByRole('button', { name: /^(Continue|Synchronize)$/ }).click();
    await expect(page).toHaveURL(/tab=scenario/);
    await expect(page.locator('[data-generate-form]')).toBeVisible();
});

When('saya mengisi semua Initial URL dengan URL target', async ({ page }) => {
    await fillScenarioUrls(page);
});

When('saya menekan tombol {string}', async ({ page }, name) => {
    // Generate waits for the LLM and the redirect, which can take up to 180s.
    await page.getByRole('button', { name, exact: true }).click({ timeout: 240_000 });
});

Then('saya melihat pesan {string}', async ({ page }, message) => {
    await expect(page.getByText(message, { exact: true })).toBeVisible();
});

Then('script yang dihasilkan memuat {string} dan URL target', async ({ page }, snippet) => {
    const script = page.locator('[data-subpanel="script"]');

    await expect(script).toContainText(snippet);
    await expect(script).toContainText(TARGET_URL);
});

Then('script dapat diunduh sebagai file Python', async ({ page }) => {
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('link', { name: 'Download Script' }).click(),
    ]);

    expect(download.suggestedFilename()).toMatch(/^test_.+\.py$/);
    await expect(await readFile(await download.path(), 'utf8')).toContain('from selenium import webdriver');
});

Then('tidak ada script yang berhasil dibuat', async ({ page }) => {
    await expect(page.getByText('Script generated successfully', { exact: true })).toHaveCount(0);
    await expect(page.locator('[data-generate-form]')).toBeVisible();
});
