import { randomUUID } from 'node:crypto';
import { createServer } from 'node:http';
import { once } from 'node:events';
import { expect } from '@playwright/test';
import { createBdd, test as base } from 'playwright-bdd';

export const test = base.extend({
    outage: async ({}, use) => {
        const requests = [];
        const server = createServer((request, response) => {
            requests.push(`${request.method} ${request.url}`);
            response.writeHead(503, { 'Content-Type': 'application/json' });
            response.end('{"error":{"message":"Service unavailable"}}');
        });
        server.listen(0, '127.0.0.1');
        await once(server, 'listening');
        try {
            await use({ url: `http://127.0.0.1:${server.address().port}/v1`, requests });
        } finally {
            server.close();
        }
    },
    account: async ({}, use) => {
        const id = randomUUID();
        await use({
            name: 'Rizztul',
            email: `${id}@example.test`,
            otherEmail: `other-${id}@example.test`,
            password: 'ristulristul',
        });
    },
});

export const { Given, When, Then } = createBdd(test);

export async function fillRegistration(page, account) {
    await page.locator('#name').fill(account.name);
    await page.locator('#email').fill(account.email);
    await page.locator('#password').fill(account.password);
}

export async function register(page, account) {
    await page.goto('/register');
    await fillRegistration(page, account);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL('/login');
}

export async function signIn(page, account) {
    await register(page, account);
    await page.locator('#email').fill(account.email);
    await page.locator('#password').fill(account.password);
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).toHaveURL('/console');
}

export async function settings(page) {
    await page.goto('/profile');
    await page.getByRole('tab', { name: 'Settings' }).click();
}

Given('I am on the "\\/profile" page', async ({ page, account }) => {
    await signIn(page, account);
    await settings(page);
});

Then('I should be redirected to the {string} page', async ({ page }, path) => {
    await expect(page).toHaveURL(path);
});

Then('I should remain on the {string} page', async ({ page }, path) => {
    await expect(page).toHaveURL(path);
});

const messages = {
    'Akun anda berhasil terdaftar': 'Your account has been created successfully.',
    'Email sudah terdaftar': 'This email address is already registered.',
    'Email atau password salah': 'The email address or password is incorrect.',
    'Proses generate gagal, layanan tidak tersedia': 'Test generation failed because the service is unavailable.',
};

Then('I should see the (error )message {string}', async ({ page }, message) => {
    await expect(page.getByText(messages[message] ?? message, { exact: true })).toBeVisible();
});
