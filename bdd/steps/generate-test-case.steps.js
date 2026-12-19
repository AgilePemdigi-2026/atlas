import { readFile } from 'node:fs/promises';
import { expect } from '@playwright/test';
import { Given, When, Then, settings, signIn } from './common.steps.js';

const target = process.env.BDD_TARGET_URL ?? new URL('/register', process.env.BDD_BASE_URL ?? 'http://127.0.0.1:8000').href;
const criteria = `Scenario: Register Success
Given I am on the "${target}" page
And I fill in "Full name" with "Atlas BDD"
And I fill in "Email address" with "atlas.bdd@example.test"
And I fill in "Password" with "Password123!"
When I press the "Create account" button
Then I should see the message "Your account has been created successfully."`;

export async function createTestCase(page, name) {
    await page.goto('/console');
    const collection = page.getByRole('button', { name: 'Options for Default', exact: true });
    if (await collection.isVisible()) {
        await collection.click();
        await page.getByRole('menuitem', { name: 'New Test Case' }).click();
        const draft = page.locator('[data-draft-composer]').getByPlaceholder('Test Case Name');
        await draft.fill(name);
        await draft.press('Enter');
    } else {
        await page.getByPlaceholder('Test Case Name').fill(name);
        await page.getByRole('button', { name: 'Create', exact: true }).click();
    }
    await expect(page.locator('#test-case-name')).toHaveValue(name);
}

export async function saveStory(page) {
    await page.locator('#user-story').fill('As a visitor, I want to register a new account.');
    await page.locator('#acceptance-criteria').fill(criteria);
    await page.locator('#base-url').fill(target);
    await page.getByRole('button', { name: 'Continue', exact: true }).click();
    await expect(page).toHaveURL(/tab=scenario/);
    await expect(page.locator('[data-scenario-url]')).toHaveCount(1);
    await page.locator('[data-scenario-url]').fill(target);
}

Given('I am logged in and on the "Test Case" page', async ({ page, account }) => {
    await signIn(page, account);
    await createTestCase(page, 'Register Success');
});

Given('I fill in the User Story \\/ Acceptance Criteria and optional Base URL', async ({ page }) => {
    await saveStory(page);
});

Given('I have filled in the test case generation data', async ({ page, account, outage }) => {
    await signIn(page, account);
    await createTestCase(page, 'Unavailable provider');
    await saveStory(page);
    // Configure the failure only after synchronization, in a second tab.
    const profile = await page.context().newPage();
    await settings(profile);
    await profile.locator('#llm_base_url').fill(outage.url);
    await profile.locator('#llm_model').fill('atlas-bdd-model');
    await profile.locator('#llm_api_key').fill('atlas-bdd-test-key');
    await profile.getByRole('button', { name: 'Save LLM configuration' }).click();
    await expect(profile.getByText('LLM configuration saved.')).toBeVisible();
    await profile.close();
});

When('I press the "Generate" button', async ({ page }) => {
    await page.getByRole('button', { name: 'Continue & Generate' }).click({ timeout: 240_000 });
});

When('The LLM service encounters a timeout or server error', async ({ page, outage }) => {
    expect(outage.requests).toContain('POST /v1/chat/completions');
    await expect(page.locator('[data-generate-form]')).toBeVisible();
    await expect(page.getByText('Script generated successfully', { exact: true })).toHaveCount(0);
    await expect(page.locator('a[download], a[href$="/script/download"]')).toHaveCount(0);
});

Then('I should see a confirmation that the script was successfully generated', async ({ page }) => {
    await expect(page.getByText('Script generated successfully', { exact: true })).toBeVisible();
    const script = page.locator('[data-subpanel="script"]');
    await expect(script).toContainText('from selenium import webdriver');
    await expect(script).toContainText(target);
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('link', { name: 'Download Script' }).click(),
    ]);
    expect(download.suggestedFilename()).toMatch(/^test_.+\.py$/);
    expect(await readFile(await download.path(), 'utf8')).toContain('from selenium import webdriver');
});

Then('I should still in “Test Case” page', async ({ page }) => {
    await expect(page).toHaveURL(/\/console\?/);
    await expect(page.locator('#test-case-name')).toHaveValue('Register Success');
});
