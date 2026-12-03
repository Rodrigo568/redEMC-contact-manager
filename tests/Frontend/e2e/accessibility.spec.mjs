import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { catalog, directory, form, seedContacts } from './support.mjs';

async function axeCheck(page, label) {
    const result = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'])
        .analyze();
    const findings = result.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }));
    expect(findings, label).toEqual([]);
}

test('supports keyboard navigation, persistence and system theme changes', async ({ page, browserName }) => {
    seedContacts();
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto('/');
    const root = page.locator('html');
    const trigger = page.getByRole('button', { name: 'Tema' });
    const menu = page.getByRole('menu', { name: 'Tema' });
    await expect(root).toHaveCSS('color-scheme', 'light');

    const skip = page.getByRole('link', { name: 'Ir al contenido' });
    let tab = 'Tab';
    await page.keyboard.press(tab);
    if (browserName === 'webkit' && !await skip.evaluate((link) => link === document.activeElement)) {
        // WebKit can reserve plain Tab for a subset of controls according to platform settings.
        tab = 'Alt+Tab';
        await page.reload();
        await expect(trigger).toBeVisible();
        await page.keyboard.press(tab);
    }
    await expect(skip).toBeFocused();
    await page.keyboard.press(tab);
    await expect(trigger).toBeFocused();
    await trigger.press('Enter');
    await expect(menu.getByRole('menuitemradio', { name: 'Modo claro' })).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(menu.getByRole('menuitemradio', { name: 'Modo oscuro' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await expect(trigger).toBeFocused();

    await trigger.press('Enter');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    await expect(root).toHaveCSS('color-scheme', 'dark');
    await page.reload();
    await expect(root).toHaveCSS('color-scheme', 'dark');
    await trigger.press('ArrowUp');
    const system = menu.getByRole('menuitemradio', { name: 'Usar sistema' });
    await expect(system).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(trigger).toBeFocused();
    await page.emulateMedia({ colorScheme: 'light' });
    await expect(root).toHaveCSS('color-scheme', 'light');
    await page.reload();
    await trigger.press('Enter');
    await expect(system).toHaveAttribute('aria-checked', 'true');
    await page.keyboard.press('Escape');
    await page.emulateMedia({ colorScheme: 'dark' });
    await expect(root).toHaveCSS('color-scheme', 'dark');
});

test('checks both themes, the menu and validation errors with axe', async ({ page }) => {
    seedContacts(catalog(9));
    await page.goto('/');
    await expect(directory(page).rows).toHaveCount(8);
    await axeCheck(page, 'light contact list');

    const trigger = page.getByRole('button', { name: 'Tema' });
    await trigger.press('Enter');
    await axeCheck(page, 'open theme menu');
    await page.getByRole('menuitemradio', { name: 'Modo oscuro' }).press('Enter');
    await expect(page.locator('html')).toHaveCSS('color-scheme', 'dark');
    await axeCheck(page, 'dark contact list');

    await form(page).submit.click();
    await expect(form(page).name).toHaveAccessibleDescription('Ingresá el nombre.');
    await axeCheck(page, 'dark validation errors');
});

test('keeps long rows and numbered pagination inside responsive viewports', async ({ page }) => {
    const contacts = catalog(41);
    contacts.at(-1).name = 'María José Fernández de la Cruz y González del Valle';
    contacts.at(-1).email = 'maria.jose+seguimiento.de.contactos@directorio-de-prueba.example.invalid';
    seedContacts(contacts);
    await page.goto('/');
    const list = directory(page);
    await expect(list.rows.first()).toContainText(contacts.at(-1).email);
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 844 });
        const numbers = list.pager.getByRole('button', { name: /^Página \d+$/ });
        await expect(numbers).toHaveCount(width < 576 ? 3 : 5);
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    }
});
