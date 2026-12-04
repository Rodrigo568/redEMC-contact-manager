import { expect, test } from '@playwright/test';
import { catalog, directory, endpoint, fillContact, holdResponse, seedContacts, submitContact, trackPosts } from './support.mjs';

test('shows initial loading and replaces it with real contacts', async ({ page }) => {
    seedContacts(catalog(1));
    const pending = await holdResponse(page, 'GET', 1);
    await page.goto('/');
    const list = directory(page);
    await expect(list.region.getByRole('status')).toHaveText('Cargando contactos…');
    await expect(list.rows).toHaveCount(0);
    expect((await pending.arrived).status()).toBe(200);
    pending.release();
    await pending.finished;
    await expect(list.rows).toHaveCount(1);
    await expect(list.region.getByRole('status')).toHaveText('Página 1 de 1. Contactos 1–1 de 1.');
    await expect(list.pager).toBeHidden();
});

test('paginates real contacts and returns to the first page after saving', { tag: '@critical' }, async ({ page }, testInfo) => {
    seedContacts(catalog(17));
    await page.goto('/');
    const list = directory(page);
    await expect(list.rows).toHaveCount(8);
    await expect(list.region.getByText('1–8 de 17', { exact: true })).toBeVisible();
    await expect(list.pager.getByRole('button', { name: 'Anterior' })).toBeDisabled();
    await list.pager.getByRole('button', { name: 'Siguiente' }).click();
    await expect(list.region.getByText('9–16 de 17', { exact: true })).toBeVisible();
    await expect(list.rows).toHaveCount(8);
    if (testInfo.project.name.endsWith('-mobile')) {
        await expect(list.title).toBeFocused();
        await expect(list.rows.first()).toBeInViewport();
    }

    await list.pageNumber(3).click();
    await expect(list.pageNumber(3)).toHaveAttribute('aria-current', 'page');
    await expect(list.rows).toHaveCount(1);
    await expect(list.region.getByText('17–17 de 17', { exact: true })).toBeVisible();
    await expect(list.pager.getByRole('button', { name: 'Siguiente' })).toBeDisabled();

    await fillContact(page, { name: 'María Suárez', email: 'maria.suarez@example.invalid' });
    expect((await submitContact(page)).status()).toBe(201);
    await expect(list.region.getByText('1–8 de 18', { exact: true })).toBeVisible();
    await expect(list.rows.first()).toContainText('María Suárez');
    await expect(list.rows.first()).toHaveCSS('animation-name', 'none');
    await expect(list.pageNumber(1)).toHaveAttribute('aria-current', 'page');
});

test('keeps the recent page when another response is superseded', async ({ page }) => {
    seedContacts(catalog(17));
    const pending = await holdResponse(page, 'GET', 2);
    await page.goto('/');
    const list = directory(page);
    await list.pageNumber(2).click();
    expect((await pending.arrived).status()).toBe(200);
    await expect(list.region.getByText('1–8 de 17', { exact: true })).toBeVisible();
    await expect(list.region.getByRole('status')).toHaveText('Cargando página 2…');

    await list.pageNumber(3).click();
    await expect(list.pageNumber(3)).toHaveAttribute('aria-current', 'page');
    pending.cancel();
    await pending.finished;
    await expect(list.region.getByText('17–17 de 17', { exact: true })).toBeVisible();
    await expect(list.region.getByRole('alert')).toBeEmpty();
});

test('reveals the failed page, keeps its previous results and gives focus to retry', { tag: '@critical' }, async ({ page }) => {
    seedContacts(catalog(17));
    const requestId = 'a'.repeat(32);
    await page.route((url) => url.pathname === endpoint && url.searchParams.get('page') === '2', (route) => route.fulfill({
        status: 500,
        headers: { 'X-Request-ID': requestId },
        json: { message: 'Ocurrió un error interno.', request_id: requestId },
    }), { times: 1 });
    await page.goto('/');
    const list = directory(page);
    await list.pager.getByRole('button', { name: 'Siguiente' }).click();
    await expect(list.region.getByRole('alert')).toHaveText('No pudimos cargar la página 2. Seguís viendo la página 1.');
    await expect(list.region.getByText(`Referencia: ${requestId}`)).toBeVisible();
    await expect(list.region.getByText('1–8 de 17', { exact: true })).toBeVisible();
    await expect(list.retry).toBeFocused();
    await expect(list.retry).toBeInViewport();

    await list.retry.press('Enter');
    await expect(list.region.getByText('9–16 de 17', { exact: true })).toBeVisible();
    await expect(list.retry).toBeHidden();
    await expect(list.title).toBeFocused();
});

test('retries only the directory when a confirmed registration cannot refresh it', async ({ page }) => {
    seedContacts(catalog(9));
    await page.goto('/');
    const list = directory(page);
    await list.pageNumber(2).click();
    await expect(list.pageNumber(2)).toHaveAttribute('aria-current', 'page');
    await page.route((url) => url.pathname === endpoint && url.searchParams.get('page') === '1', (route) => route.abort(), { times: 1 });
    const posts = trackPosts(page);
    const fields = await fillContact(page, { name: 'Clara Rivero', email: 'clara.rivero@example.invalid' });
    expect((await submitContact(page)).status()).toBe(201);
    await expect(fields.saved).toBeVisible();
    await expect(fields.email).toHaveValue('');
    await expect(list.region.getByRole('alert')).toHaveText('El contacto se guardó. No pudimos actualizar el directorio.');
    await expect(list.region.getByText('9–9 de 9', { exact: true })).toBeVisible();

    await list.retry.click();
    await expect(list.region.getByText('1–8 de 10', { exact: true })).toBeVisible();
    await expect(list.rows.first()).toContainText('Clara Rivero');
    await expect(list.retry).toBeHidden();
    expect(posts).toHaveLength(1);
});

test('offers to consult the directory after losing a committed POST response', async ({ page }) => {
    seedContacts();
    await page.goto('/');
    const list = directory(page);
    await expect(list.region.getByRole('heading', { name: 'Todavía no hay contactos' })).toBeVisible();
    const posts = trackPosts(page);
    await page.route((url) => url.pathname === endpoint, async (route) => {
        if (route.request().method() !== 'POST') return route.fallback();
        expect((await route.fetch()).status()).toBe(201);
        await route.abort();
    });
    const fields = await fillContact(page, { name: 'Luis Torres', email: 'luis.torres@example.invalid' });
    await fields.submit.click();
    await expect(fields.region.getByRole('alert')).toContainText('No pudimos confirmar el registro.');
    await expect(fields.email).toHaveValue('luis.torres@example.invalid');
    await expect(fields.saved).toBeHidden();

    await fields.region.getByRole('button', { name: 'Consultar directorio' }).click();
    await expect(list.rows).toHaveCount(1);
    await expect(list.rows.first()).toContainText('luis.torres@example.invalid');
    await expect(fields.email).toHaveValue('luis.torres@example.invalid');
    expect(posts).toHaveLength(1);
});
