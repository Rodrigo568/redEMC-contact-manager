import { validateContact } from './contact-validation.js';
import { createContact, getContactId, getRequestId, listContacts, readDirectoryPage } from './contact-api.js';

const form = document.getElementById('contact-form');
const fields = Object.fromEntries([...form.querySelectorAll('input')].map((field) => [field.name, field]));
const rejectedValues = new Map();
const registerButton = form.querySelector('[data-register]');
const registerLabel = form.querySelector('[data-register-label]');
const registerSpinner = form.querySelector('[data-register-spinner]');
const registerStatus = form.querySelector('[data-register-status]');
const success = form.querySelector('[data-form-success]');
const formFailure = form.querySelector('[data-form-failure]');
const formAlert = form.querySelector('[data-form-alert]');
const reviewButton = form.querySelector('[data-review-directory]');

const heading = document.getElementById('directory-title');
const count = document.querySelector('[data-directory-count]');
const range = document.querySelector('[data-directory-range]');
const footer = document.querySelector('[data-directory-footer]');
const content = document.querySelector('[data-directory-content]');
const directoryStatus = document.querySelector('[data-directory-status]');
const directoryFailure = document.querySelector('[data-directory-failure]');
const directoryAlert = document.querySelector('[data-directory-alert]');
const retryButton = directoryFailure.querySelector('[data-directory-retry]');
const empty = content.querySelector('[data-directory-empty]');
const skeleton = content.querySelector('[data-directory-skeleton]');
const list = content.querySelector('.contact-list');
const paginationNav = document.querySelector('[data-directory-pagination]');
const previousButton = paginationNav.querySelector('[data-page-previous]');
const nextButton = paginationNav.querySelector('[data-page-next]');
const pageNumbers = paginationNav.querySelector('[data-page-numbers]');
const rowTemplate = document.getElementById('contact-row-template');

const formatDate = new Intl.DateTimeFormat('es-UY', { dateStyle: 'medium', timeZone: 'America/Montevideo' });
const formatNumber = new Intl.NumberFormat('es-UY');
const stackedRows = window.matchMedia('(max-width: 767.98px)');
let saving = false;
let pageRequest = null;
let pageGeneration = 0;
let displayedPage = 1;
let failedPage = 1;
let refreshAfterSave = false;
let newContactId = null;

function readForm() {
    return Object.fromEntries(Object.entries(fields).map(([name, input]) => [name, input.value]));
}

function setFieldError(name, message) {
    const field = fields[name];
    const error = document.getElementById(`${name}-error`);
    error.textContent = message ?? '';
    error.hidden = !message;

    const descriptions = name === 'phone' ? ['phone-hint'] : [];
    if (message) {
        field.setAttribute('aria-invalid', 'true');
        descriptions.push(error.id);
    } else {
        field.removeAttribute('aria-invalid');
    }

    if (descriptions.length) {
        field.setAttribute('aria-describedby', descriptions.join(' '));
    } else {
        field.removeAttribute('aria-describedby');
    }
}

function showFieldErrors(errors, submittedValues, focusAtSubmit) {
    let firstInvalid;
    for (const name of Object.keys(fields)) {
        const message = Object.hasOwn(errors, name) && typeof errors[name] === 'string' && errors[name].trim();
        setFieldError(name, message || null);
        if (message) {
            if (submittedValues) rejectedValues.set(name, submittedValues[name]);
            firstInvalid ??= { field: fields[name], message };
        }
    }
    if (!firstInvalid) return false;

    const active = document.activeElement;
    if (!submittedValues || form.contains(active) || active === focusAtSubmit) {
        firstInvalid.field.focus();
    } else {
        formAlert.textContent = `No se pudo registrar el contacto. ${firstInvalid.message}`;
    }
    return true;
}

function recheckField(field, updateMessage) {
    if (!field.hasAttribute('aria-invalid')) return;

    const { errors, values } = validateContact(readForm());
    if (rejectedValues.has(field.name) && rejectedValues.get(field.name) === values[field.name] && !errors[field.name]) {
        return;
    }

    if (updateMessage || !errors[field.name]) {
        rejectedValues.delete(field.name);
        setFieldError(field.name, errors[field.name]);
    }
}

function rejectMultiline(event) {
    const transfer = event.clipboardData ?? event.dataTransfer;
    if (transfer && /[\r\n]/.test(transfer.getData('text/plain'))) {
        event.preventDefault();
        rejectedValues.delete(event.currentTarget.name);
        setFieldError(event.currentTarget.name, 'Ingresá el dato en una sola línea.');
    }
}

function showReference(node, id) {
    node.textContent = id ? `Referencia: ${id}` : '';
    node.hidden = !id;
}

function showFormFailure(message, xhr, uncertain = false) {
    formAlert.textContent = message;
    formFailure.hidden = false;
    formFailure.querySelector('[data-form-error]').textContent = message;
    showReference(formFailure.querySelector('[data-form-request-id]'), getRequestId(xhr));
    reviewButton.hidden = !uncertain;
}

function setSaving(inProgress) {
    saving = inProgress;
    for (const field of Object.values(fields)) field.readOnly = inProgress;
    registerButton.setAttribute('aria-disabled', String(inProgress));
    registerSpinner.hidden = !inProgress;
    registerLabel.textContent = inProgress ? 'Registrando…' : 'Registrar contacto';
    registerStatus.textContent = inProgress ? 'Registrando contacto…' : '';
}

function confirmSave(contact) {
    form.reset();
    success.replaceChildren(document.getElementById('contact-success-template').content.cloneNode(true));
    newContactId = getContactId(contact);
    refreshAfterSave = true;
    loadPage(1);
}

function handleSaveFailure(xhr, values, focusAtSubmit) {
    const status = xhr.status;
    if (status === 201) {
        confirmSave();
        return;
    }

    const errors = xhr.responseJSON?.errors;
    if ((status === 409 || status === 422) && errors && showFieldErrors(errors, values, focusAtSubmit)) return;

    if ([400, 403, 409, 413, 415, 422].includes(status)) {
        const message = status === 403
            ? 'Este sitio no tiene permiso para registrar contactos.'
            : 'No pudimos registrar el contacto. Revisá los datos e intentá de nuevo.';
        showFormFailure(message, xhr);
        return;
    }

    showFormFailure('No pudimos confirmar el registro. Consultá el directorio antes de volver a enviarlo.', xhr, true);
}

function submitContact(event) {
    event.preventDefault();
    if (saving) return;

    const { values, errors } = validateContact(readForm());
    rejectedValues.clear();
    success.replaceChildren();
    if (showFieldErrors(errors)) return;

    formFailure.hidden = true;
    formAlert.textContent = '';
    const focusAtSubmit = document.activeElement;
    setSaving(true);
    createContact(values)
        .always(() => setSaving(false))
        .done((contact, _status, xhr) => {
            if (xhr.status === 201) confirmSave(contact);
            else handleSaveFailure(xhr, values, focusAtSubmit);
        })
        .fail((xhr) => handleSaveFailure(xhr, values, focusAtSubmit));
}

function makeContactRow(contact, highlightId) {
    const row = rowTemplate.content.firstElementChild.cloneNode(true);
    const initials = contact.name.split(/ +/).filter(Boolean).slice(0, 2).map((word) => {
        const [initial] = word;
        const [uppercase] = initial.toLocaleUpperCase('es-UY');
        return uppercase;
    }).join('');
    row.querySelector('.contact-avatar').textContent = initials;
    row.querySelector('.contact-name').textContent = contact.name;

    const email = row.querySelector('.contact-email');
    const separator = contact.email.lastIndexOf('@') + 1;
    email.append(contact.email.slice(0, separator), document.createElement('wbr'), contact.email.slice(separator));

    row.querySelector('.contact-phone').textContent = contact.phone ?? 'Sin celular';
    const date = row.querySelector('time');
    date.dateTime = contact.created_at;
    date.textContent = formatDate.format(new Date(contact.created_at));
    row.classList.toggle('contact-arrival', contact.id === highlightId);
    return row;
}

function firstPageInWindow(page, totalPages, limit) {
    return Math.max(1, Math.min(page - Math.floor(limit / 2), totalPages - limit + 1));
}

function renderPagination(page, totalPages) {
    const active = document.activeElement;
    const focusedNumber = pageNumbers.contains(active) ? active.dataset.page : null;
    const navHadFocus = paginationNav.contains(active);
    paginationNav.hidden = totalPages < 2;

    previousButton.setAttribute('aria-disabled', String(page <= 1));
    nextButton.setAttribute('aria-disabled', String(page >= totalPages));
    pageNumbers.replaceChildren();

    if (paginationNav.hidden) {
        if (navHadFocus) heading.focus();
        return;
    }

    const start = firstPageInWindow(page, totalPages, 5);
    const end = Math.min(totalPages, start + 4);
    const compactStart = firstPageInWindow(page, totalPages, 3);
    for (let number = start; number <= end; number += 1) {
        const button = document.createElement('button');
        button.className = 'page-button';
        button.type = 'button';
        button.dataset.page = String(number);
        button.textContent = formatNumber.format(number);
        button.setAttribute('aria-label', `Página ${formatNumber.format(number)}`);
        if (number === page) button.setAttribute('aria-current', 'page');
        if (number < compactStart || number > compactStart + 2) button.classList.add('page-wide');
        pageNumbers.append(button);
    }

    if (focusedNumber) {
        const replacement = [...pageNumbers.children].find((button) => button.dataset.page === focusedNumber);
        const focusTarget = replacement?.getClientRects().length ? replacement : pageNumbers.querySelector('[aria-current]');
        focusTarget?.focus();
    }
}

/** @param {{data: import('./contact-api.js').Contact[], pagination: import('./contact-api.js').Pagination}} result */
function renderDirectory({ data, pagination }, navigationFocus) {
    const { page, pageSize, total, totalPages } = pagination;
    const hadRetryFocus = document.activeElement === retryButton;
    const revealNewPage = stackedRows.matches && document.activeElement === navigationFocus;
    const start = (page - 1) * pageSize + 1;
    const end = start + data.length - 1;

    displayedPage = page;
    count.textContent = `${formatNumber.format(total)} ${total === 1 ? 'contacto' : 'contactos'}`;
    range.textContent = data.length ? `${formatNumber.format(start)}–${formatNumber.format(end)} de ${formatNumber.format(total)}` : '';
    directoryFailure.hidden = true;
    directoryAlert.textContent = '';
    empty.hidden = data.length > 0;
    list.hidden = data.length === 0;
    list.replaceChildren(...data.map((contact) => makeContactRow(contact, newContactId)));
    renderPagination(page, totalPages);
    footer.hidden = data.length === 0;
    if (hadRetryFocus || revealNewPage) heading.focus();

    refreshAfterSave = false;
    if (page === 1) newContactId = null;
    directoryStatus.classList.add('visually-hidden');
    directoryStatus.textContent = data.length
        ? `Página ${page} de ${totalPages}. Contactos ${range.textContent}.`
        : 'Todavía no hay contactos.';
}

function showDirectoryFailure(page, xhr, navigationFocus, retryPage = page) {
    failedPage = retryPage;
    directoryFailure.hidden = false;
    let message = 'No pudimos cargar los contactos. Volvé a intentarlo.';
    if (refreshAfterSave) {
        message = 'El contacto se guardó. No pudimos actualizar el directorio.';
    } else if (!list.hidden && page !== displayedPage) {
        message = `No pudimos cargar la página ${page}. Seguís viendo la página ${displayedPage}.`;
    }
    directoryFailure.querySelector('[data-directory-error]').textContent = message;
    directoryAlert.textContent = message;
    showReference(directoryFailure.querySelector('[data-directory-request-id]'), getRequestId(xhr));
    directoryStatus.textContent = '';
    if (document.activeElement === navigationFocus) {
        retryButton.focus({ preventScroll: true });
        directoryFailure.scrollIntoView({ block: 'nearest' });
    }
}

function loadPage(page, { navigationFocus = null, corrected = false } = {}) {
    const generation = ++pageGeneration;
    pageRequest?.abort();
    content.setAttribute('aria-busy', 'true');
    retryButton.setAttribute('aria-disabled', 'true');
    directoryStatus.classList.remove('visually-hidden');
    directoryStatus.textContent = list.hidden ? 'Cargando contactos…' : `Cargando página ${page}…`;
    skeleton.hidden = !list.hidden;
    empty.hidden = true;

    pageRequest = listContacts(page);
    pageRequest
        .done((response, _status, xhr) => {
            if (generation !== pageGeneration) return;

            const result = readDirectoryPage(response, page);
            if (xhr.status !== 200 || !result) {
                showDirectoryFailure(page, xhr, navigationFocus);
                return;
            }
            const last = result.pagination.totalPages;
            if (last > 0 && page > last) {
                if (corrected) showDirectoryFailure(page, xhr, navigationFocus, 1);
                else loadPage(last, { navigationFocus, corrected: true });
                return;
            }
            renderDirectory(result, navigationFocus);
        })
        .fail((xhr, status) => {
            if (generation === pageGeneration && status !== 'abort') showDirectoryFailure(page, xhr, navigationFocus);
        })
        .always(() => {
            if (generation !== pageGeneration) return;
            pageRequest = null;
            content.setAttribute('aria-busy', 'false');
            retryButton.removeAttribute('aria-disabled');
            skeleton.hidden = true;
        });
}

function navigateToPage(page) {
    loadPage(page, { navigationFocus: document.activeElement });
}

for (const field of Object.values(fields)) {
    field.addEventListener('input', (event) => {
        if (!event.isComposing) recheckField(field, false);
    });
    field.addEventListener('blur', () => recheckField(field, true));
    field.addEventListener('paste', rejectMultiline);
    field.addEventListener('drop', rejectMultiline);
}
form.addEventListener('submit', submitContact);
form.querySelector('fieldset').disabled = false;
reviewButton.addEventListener('click', () => {
    heading.focus();
    loadPage(1);
});
retryButton.addEventListener('click', () => {
    if (retryButton.getAttribute('aria-disabled') !== 'true') loadPage(failedPage);
});
previousButton.addEventListener('click', () => {
    if (previousButton.getAttribute('aria-disabled') !== 'true') navigateToPage(displayedPage - 1);
});
nextButton.addEventListener('click', () => {
    if (nextButton.getAttribute('aria-disabled') !== 'true') navigateToPage(displayedPage + 1);
});
pageNumbers.addEventListener('click', (event) => {
    const target = event.target.closest('[data-page]');
    if (target && Number(target.dataset.page) !== displayedPage) navigateToPage(Number(target.dataset.page));
});

const skeletonRow = document.getElementById('directory-skeleton-template');
for (let index = 0; index < 4; index += 1) skeleton.append(skeletonRow.content.cloneNode(true));
loadPage(1);
