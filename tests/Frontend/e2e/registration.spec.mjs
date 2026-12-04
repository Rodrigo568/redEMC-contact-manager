import { expect, test } from '@playwright/test';
import { directory, endpoint, fillContact, form, holdResponse, seedContacts, submitContact, trackPosts } from './support.mjs';

test('registers once, normalizes the entry and shows it again after reload', { tag: '@critical' }, async ({ page }) => {
    seedContacts();
    await page.goto('/');
    const list = directory(page);
    await expect(list.region.getByRole('heading', { name: 'Todavía no hay contactos' })).toBeVisible();
    const posts = trackPosts(page);
    const navigation = [];
    page.on('framenavigated', (frame) => {
        if (frame === page.mainFrame()) navigation.push(frame.url());
    });
    const pending = await holdResponse(page, 'POST');
    const fields = await fillContact(page, { name: '  Mari\u0301a  Pen\u0303a  ', email: 'MARIA+Agenda@Example.INVALID' });
    await fields.submit.click();
    await expect(page.getByRole('button', { name: 'Registrando…' })).toBeDisabled();
    await page.getByRole('button', { name: 'Registrando…' }).press('Enter');
    expect((await pending.arrived).status()).toBe(201);
    pending.release();
    await pending.finished;

    await expect(fields.saved).toBeVisible();
    await expect(fields.name).toHaveValue('');
    await expect(fields.email).toHaveValue('');
    await expect(list.rows).toHaveCount(1);
    await expect(list.rows.first()).toContainText('María Peña');
    await expect(list.rows.first()).toContainText('maria+agenda@example.invalid');
    await expect(list.rows.first()).toContainText('Sin celular');
    await expect(list.pager).toBeHidden();
    expect(posts).toHaveLength(1);
    expect(navigation).toHaveLength(0);

    await page.reload();
    await expect(list.rows).toHaveCount(1);
    await expect(list.rows.first()).toContainText('maria+agenda@example.invalid');
});

test('associates validation messages and keeps values when the server rejects fields', { tag: '@critical' }, async ({ page }) => {
    seedContacts();
    await page.goto('/');
    const posts = trackPosts(page);
    const fields = await fillContact(page, { name: 'Ana7', email: ' ana@example.invalid ', phone: '091234567 ' });
    await fields.submit.click();
    await expect(fields.name).toBeFocused();
    await expect(fields.name).toHaveAccessibleDescription('Usá solo letras y espacios.');
    await expect(fields.email).toHaveAccessibleDescription(/Ingresá un email válido/);
    await expect(fields.phone).toHaveAccessibleDescription(/Nueve dígitos.*Ingresá nueve dígitos/i);
    await expect(fields.email).toHaveValue(' ana@example.invalid ');
    expect(posts).toHaveLength(0);

    await fillContact(page, { name: 'Ana Torres', email: 'ana@example.invalid', phone: '091234567' });
    await expect(fields.email).not.toHaveAttribute('aria-invalid', 'true');
    await page.route((url) => url.pathname === endpoint, async (route) => {
        if (route.request().method() !== 'POST') return route.fallback();
        const payload = { ...route.request().postDataJSON(), phone: '09' };
        await route.continue({ postData: JSON.stringify(payload) });
    });
    expect((await submitContact(page)).status()).toBe(422);
    await expect(fields.phone).toBeFocused();
    await expect(fields.phone).toHaveAccessibleDescription(/El teléfono debe comenzar con 09/);
    await expect(fields.phone).toHaveValue('091234567');
    await expect(fields.name).toHaveValue('Ana Torres');
    await expect(directory(page).region.getByText('0 contactos')).toBeVisible();
});

test('shows real email and phone conflicts and preserves the form', async ({ page }) => {
    seedContacts([{ name: 'Ana Torres', email: 'ana@example.invalid', phone: '091234567' }]);
    await page.goto('/');
    const fields = await fillContact(page, { name: 'Inés Ruiz', email: 'ANA@example.invalid' });
    expect((await submitContact(page)).status()).toBe(409);
    await expect(fields.email).toBeFocused();
    await expect(fields.email).toHaveAccessibleDescription('El email ya está registrado.');
    await expect(fields.email).toHaveValue('ANA@example.invalid');

    await fields.email.fill('ines@example.invalid');
    await expect(fields.email).not.toHaveAttribute('aria-invalid', 'true');
    await fields.phone.fill('091234567');
    expect((await submitContact(page)).status()).toBe(409);
    await expect(fields.phone).toBeFocused();
    await expect(fields.phone).toHaveAccessibleDescription(/El teléfono ya está registrado/);
    await expect(fields.phone).toHaveValue('091234567');
    await expect(fields.name).toHaveValue('Inés Ruiz');
    await expect(directory(page).region.getByText('1 contacto', { exact: true })).toBeVisible();
});

test('announces a late conflict without closing the theme menu', async ({ page }) => {
    seedContacts([{ name: 'Ana Torres', email: 'ana@example.invalid', phone: null }]);
    await page.goto('/');
    const pending = await holdResponse(page, 'POST');
    const fields = await fillContact(page, { name: 'Inés Ruiz', email: 'ana@example.invalid' });
    await fields.submit.click();
    expect((await pending.arrived).status()).toBe(409);

    await page.getByRole('button', { name: 'Tema' }).press('Enter');
    const menu = page.getByRole('menu', { name: 'Tema' });
    const option = menu.getByRole('menuitemradio', { name: 'Modo claro' });
    await expect(option).toBeFocused();
    pending.release();
    await pending.finished;

    await expect(fields.region.getByRole('alert')).toContainText('El email ya está registrado.');
    await expect(fields.email).toHaveAccessibleDescription('El email ya está registrado.');
    await expect(fields.email).toHaveValue('ana@example.invalid');
    await expect(menu).toBeVisible();
    await expect(option).toBeFocused();
});
