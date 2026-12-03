import { runCompose } from '../compose.mjs';

export const endpoint = '/api/contacts';

export function seedContacts(contacts = []) {
    runCompose(process.env.CONTACT_E2E_PROJECT, ['--profile', 'e2e', 'exec', '-T', 'ui-fixtures', 'php', 'tests/Frontend/seed.php'], {
        input: JSON.stringify(contacts),
        stdio: ['pipe', 'pipe', 'pipe'],
    });
}

export function catalog(size) {
    return Array.from({ length: size }, (_, index) => ({
        name: `Contacto de Prueba ${String.fromCharCode(65 + Math.floor(index / 26), 65 + (index % 26))}`,
        email: `catalog.${index + 1}@example.invalid`,
        phone: null,
    }));
}

export function form(page) {
    const region = page.getByRole('region', { name: 'Nuevo contacto' });
    return {
        region,
        name: region.getByRole('textbox', { name: 'Nombre' }),
        email: region.getByRole('textbox', { name: 'Email' }),
        phone: region.getByRole('textbox', { name: 'Celular (opcional)' }),
        submit: region.getByRole('button', { name: 'Registrar contacto' }),
        saved: region.getByRole('status').filter({ hasText: 'Contacto registrado.' }),
    };
}

export async function fillContact(page, { name, email, phone = null }) {
    const fields = form(page);
    await fields.name.fill(name);
    await fields.email.fill(email);
    await fields.phone.fill(phone ?? '');
    return fields;
}

export function directory(page) {
    const region = page.getByRole('region', { name: 'Directorio' });
    const pager = region.getByRole('navigation', { name: 'Paginación de contactos' });
    return {
        region,
        pager,
        rows: region.getByRole('listitem'),
        title: region.getByRole('heading', { name: 'Directorio', exact: true }),
        pageNumber: (number) => pager.getByRole('button', { name: `Página ${number}`, exact: true }),
        retry: region.getByRole('button', { name: 'Reintentar' }),
    };
}

export function isContactRequest(request, method, page) {
    const url = new URL(request.url());
    return url.pathname === endpoint && request.method() === method
        && (page === undefined || url.searchParams.get('page') === String(page));
}

export function trackPosts(page) {
    const requests = [];
    page.on('request', (request) => {
        if (isContactRequest(request, 'POST')) requests.push(request);
    });
    return requests;
}

export async function submitContact(page) {
    const response = page.waitForResponse((incoming) => isContactRequest(incoming.request(), 'POST'));
    await form(page).submit.click();
    return response;
}

export async function holdResponse(page, method, number) {
    const arrived = Promise.withResolvers();
    const gate = Promise.withResolvers();
    const finished = Promise.withResolvers();
    await page.route((url) => url.pathname === endpoint, async (route) => {
        if (!isContactRequest(route.request(), method, number)) return route.fallback();
        try {
            const response = await route.fetch();
            arrived.resolve(response);
            if (await gate.promise) await route.fulfill({ response });
        } catch (error) {
            arrived.reject(error);
            finished.reject(error);
            return;
        }
        finished.resolve();
    });
    return { arrived: arrived.promise, release: () => gate.resolve(true), cancel: () => gate.resolve(false), finished: finished.promise };
}
