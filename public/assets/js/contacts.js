import { validateContact } from './contact-validation.js';
import { createContact, getContactId, getRequestId, listContacts, readDirectoryPage } from './contact-api.js';
import { validateSearch } from './contact-search.js';
import { setupConfirmation } from './confirmation.js';
import { setupContactFields } from './contact-fields.js';
import { setupContactActions } from './contact-actions.js';

const form = document.getElementById('contact-form');
const registerButton = form.querySelector('[data-register]');
const registerLabel = form.querySelector('[data-register-label]');
const registerSpinner = form.querySelector('[data-register-spinner]');
const registerStatus = form.querySelector('[data-register-status]');
let confirmationContactId = null;
const confirmRegistration = setupConfirmation(
    form.querySelector('[data-form-success]'), form.querySelector('[data-confirmation-status]'), () => {
        if (confirmationContactId !== null) restoreContactFocus(confirmationContactId);
        else registerButton.focus({ preventScroll: true });
    },
);
const formFailure = form.querySelector('[data-form-failure]');
const formAlert = form.querySelector('[data-form-alert]');
const reviewButton = form.querySelector('[data-review-directory]');
const { fields, readForm, showFieldErrors, clearRejectedValues } = setupContactFields(
    form, formAlert, 'No se pudo registrar el contacto.',
);

const heading = document.getElementById('directory-title');
const count = document.querySelector('[data-directory-count]');
const range = document.querySelector('[data-directory-range]');
const footer = document.querySelector('[data-directory-footer]');
const content = document.querySelector('[data-directory-content]');
const searchInput = document.getElementById('directory-search');
const searchError = document.getElementById('directory-search-error');
const clearSearchButton = document.querySelector('[data-search-clear]');
const directoryStatus = document.querySelector('[data-directory-status]');
const directoryFailure = document.querySelector('[data-directory-failure]');
const directoryAlert = document.querySelector('[data-directory-alert]');
const retryButton = directoryFailure.querySelector('[data-directory-retry]');
const empty = content.querySelector('[data-directory-empty]');
const searchEmpty = content.querySelector('[data-search-empty]');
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
const searchDelay = 300;
let saving = false;
let pageRequest = null;
let pageGeneration = 0;
let currentSearch = '';
let searchTimer = null;
let composing = false;
let interruptedQuery = null;
/** @typedef {{page: number, search: string}} DirectoryQuery */
/** @type {?DirectoryQuery} */
let pendingQuery = null;
/** @type {?DirectoryQuery} */
let displayedQuery = null;
/** @type {?DirectoryQuery} */
let failedQuery = null;
let directoryChange = null;
let newContactId = null;
const management = document.documentElement.dataset.contactManagementEnabled === 'true'
    ? setupContactActions(list, {
        canOpen: () => displayedQuery && displayedQuery.search === currentSearch && !composing,
        restoreFocus: restoreContactFocus,
        refresh: refreshAfterManagement,
    }) : null;

function restoreContactFocus(id, nearby = 0) {
    const same = list.querySelector(`[data-contact-id="${id}"] [data-contact-menu]`);
    const actions = list.querySelectorAll('[data-contact-menu]');
    (same ?? actions[Math.min(nearby, actions.length - 1)] ?? heading).focus({ preventScroll: !!same });
}

function refreshAfterManagement(change) {
    const search = currentSearch ?? displayedQuery?.search ?? '';
    const page = pendingQuery?.search === search ? pendingQuery.page
        : displayedQuery?.search === search ? displayedQuery.page : 1;
    if (change.message) {
        confirmationContactId = change.id;
        confirmRegistration(change.message);
        directoryChange = { ...change, search };
    }
    loadPage({ page, search });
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
    const hadSearch = currentSearch !== '' || validateSearch(searchInput.value).term !== '';
    clearSearchInput();
    currentSearch = '';
    interruptedQuery = null;
    confirmationContactId = null;
    confirmRegistration(hadSearch ? 'Contacto registrado. Se limpió la búsqueda.' : 'Contacto registrado.');
    newContactId = getContactId(contact);
    directoryChange = { message: 'Contacto registrado.' };
    loadPage({ page: 1, search: '' });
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
    clearRejectedValues();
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
    management?.add(row, contact);
    return row;
}

function filteredEditNotice(query, data, totalPages) {
    const change = directoryChange;
    if (change?.mode !== 'edit' || !query.search || query.search !== change.search
        || data.some(({ id }) => id === change.id)) return '';

    const contact = change.contact;
    const compare = (other) => Date.parse(contact.created_at) - Date.parse(other.created_at) || contact.id - other.id;
    const withinPage = data.length === 0 || ((query.page === 1 || compare(data[0]) < 0)
        && (query.page === totalPages || compare(data.at(-1)) > 0));
    return withinPage ? 'Contacto actualizado. Ya no coincide con el filtro.'
        : 'Contacto actualizado. Ya no aparece en esta página con el filtro actual.';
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
function renderDirectory({ data, pagination }, query, navigationFocus) {
    const { page, pageSize, total, totalPages } = pagination;
    const hadRetryFocus = document.activeElement === retryButton;
    const revealNewPage = stackedRows.matches && document.activeElement === navigationFocus;
    const activeRow = document.activeElement?.closest('[data-contact-id]');
    const nearby = activeRow ? [...list.children].indexOf(activeRow) : 0;
    const start = (page - 1) * pageSize + 1;
    const end = start + data.length - 1;

    displayedQuery = query;
    const filtered = query.search !== '';
    const countLabel = filtered ? ['resultado', 'resultados'] : ['contacto', 'contactos'];
    count.textContent = `${formatNumber.format(total)} ${countLabel[total === 1 ? 0 : 1]}`;
    count.hidden = false;
    range.textContent = data.length ? `${formatNumber.format(start)}–${formatNumber.format(end)} de ${formatNumber.format(total)}` : '';
    clearDirectoryFailure();
    empty.hidden = data.length > 0 || filtered;
    searchEmpty.hidden = data.length > 0 || !filtered;
    list.hidden = data.length === 0;
    management?.close();
    list.replaceChildren(...data.map((contact) => makeContactRow(contact, newContactId)));
    renderPagination(page, totalPages);
    footer.hidden = data.length === 0;
    if (hadRetryFocus && filtered) searchInput.focus();
    else if (hadRetryFocus || revealNewPage) heading.focus();
    else if (activeRow) restoreContactFocus(Number(activeRow.dataset.contactId), nearby);

    const filterNotice = filteredEditNotice(query, data, totalPages);
    if (filterNotice) confirmRegistration(filterNotice);
    directoryChange = null;
    if (page === 1) newContactId = null;
    directoryStatus.classList.add('visually-hidden');
    const pageMessage = data.length
        ? `Página ${page} de ${totalPages}. ${filtered ? 'Resultados' : 'Contactos'} ${range.textContent}.`
        : (filtered ? 'No encontramos contactos.' : 'Todavía no hay contactos.');
    if (filterNotice) directoryStatus.classList.remove('visually-hidden');
    directoryStatus.textContent = filterNotice ? `${filterNotice} ${pageMessage}` : pageMessage;
}

function clearDirectoryFailure() {
    failedQuery = null;
    directoryFailure.hidden = true;
    directoryAlert.textContent = '';
}

function showDirectoryFailure(query, xhr, navigationFocus, retryQuery = query) {
    failedQuery = retryQuery;
    directoryFailure.hidden = false;
    const sameSearch = displayedQuery?.search === query.search;
    let message = 'No pudimos cargar los contactos. Volvé a intentarlo.';
    if (directoryChange) {
        const confirmed = directoryChange.mode ? directoryChange.message : 'El contacto se guardó.';
        message = `${confirmed} No pudimos actualizar el directorio.`;
    } else if (!list.hidden && sameSearch && query.page !== displayedQuery.page) {
        message = `No pudimos cargar la página ${query.page}. Seguís viendo la página ${displayedQuery.page}.`;
    } else if (query.search) {
        message = 'No pudimos completar la búsqueda. Volvé a intentarlo.';
    }
    if (!list.hidden && !sameSearch) {
        message += ' Seguís viendo los resultados anteriores.';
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

function cancelDirectoryRequest() {
    clearTimeout(searchTimer);
    searchTimer = null;
    pageGeneration += 1;
    pageRequest?.abort();
    pageRequest = null;
    pendingQuery = null;
}

function hidePreviousSummary() {
    if (footer.contains(document.activeElement)) searchInput.focus({ preventScroll: true });
    count.hidden = true;
    footer.hidden = true;
}

function showDirectoryLoading(query) {
    content.setAttribute('aria-busy', 'true');
    retryButton.setAttribute('aria-disabled', 'true');
    directoryStatus.classList.remove('visually-hidden');
    let message = list.hidden ? 'Cargando contactos…' : `Cargando página ${query.page}…`;
    if (displayedQuery && displayedQuery.search !== query.search) {
        hidePreviousSummary();
        message = query.search ? 'Buscando contactos…' : 'Cargando el directorio completo…';
        if (!list.hidden) message += ' Seguís viendo los resultados anteriores.';
    } else if (query.search && list.hidden) {
        message = 'Buscando contactos…';
    }
    if (directoryStatus.textContent !== message) directoryStatus.textContent = message;
    skeleton.hidden = !list.hidden;
    empty.hidden = true;
    searchEmpty.hidden = true;
}

function finishDirectoryLoading() {
    content.setAttribute('aria-busy', 'false');
    if (failedQuery && failedQuery.search !== currentSearch) retryButton.setAttribute('aria-disabled', 'true');
    else retryButton.removeAttribute('aria-disabled');
    skeleton.hidden = true;
}

/** @param {DirectoryQuery} query */
function loadPage(query, { navigationFocus = null, corrected = false } = {}) {
    cancelDirectoryRequest();
    const generation = pageGeneration;
    const { page, search } = query;
    pendingQuery = query;
    showDirectoryLoading(query);

    pageRequest = listContacts(page, search);
    pageRequest
        .done((response, _status, xhr) => {
            if (generation !== pageGeneration) return;

            const result = readDirectoryPage(response, page);
            if (xhr.status !== 200 || !result) {
                showDirectoryFailure(query, xhr, navigationFocus);
                return;
            }
            const last = Math.max(1, result.pagination.totalPages);
            if (page > last) {
                if (corrected) showDirectoryFailure(query, xhr, navigationFocus, { page: 1, search });
                else loadPage({ page: last, search }, { navigationFocus, corrected: true });
                return;
            }
            renderDirectory(result, query, navigationFocus);
        })
        .fail((xhr, status) => {
            if (generation === pageGeneration && status !== 'abort') showDirectoryFailure(query, xhr, navigationFocus);
        })
        .always(() => {
            if (generation !== pageGeneration) return;
            pageRequest = null;
            pendingQuery = null;
            finishDirectoryLoading();
        });
}

function navigateToPage(page) {
    if (!displayedQuery || currentSearch !== displayedQuery.search || composing) return;
    loadPage({ page, search: currentSearch }, { navigationFocus: document.activeElement });
}

function setSearchError(message) {
    searchError.hidden = !message;
    if (searchError.textContent !== (message ?? '')) searchError.textContent = message ?? '';
    if (message) {
        searchInput.setAttribute('aria-invalid', 'true');
        searchInput.setAttribute('aria-describedby', searchError.id);
    } else {
        searchInput.removeAttribute('aria-invalid');
        searchInput.removeAttribute('aria-describedby');
    }
}

function clearSearchInput() {
    if (document.activeElement === clearSearchButton) searchInput.focus({ preventScroll: true });
    searchInput.value = '';
    clearSearchButton.hidden = true;
    setSearchError(null);
}

function updateSearch({ interrupted = null } = {}) {
    const { term, error } = validateSearch(searchInput.value);
    setSearchError(error);
    if (term === currentSearch && !interrupted) return;

    const query = term === currentSearch ? interrupted : { page: 1, search: term };
    currentSearch = term;
    cancelDirectoryRequest();
    if (!directoryChange) clearDirectoryFailure();
    management?.close();

    if (term === null) {
        hidePreviousSummary();
        empty.hidden = true;
        searchEmpty.hidden = true;
        finishDirectoryLoading();
        directoryStatus.classList.remove('visually-hidden');
        directoryStatus.textContent = list.hidden ? '' : 'Seguís viendo los resultados anteriores.';
        return;
    }

    if (term === '') loadPage(query);
    else {
        pendingQuery = query;
        showDirectoryLoading(query);
        searchTimer = setTimeout(() => loadPage(query), searchDelay);
    }
}

form.addEventListener('submit', submitContact);
form.querySelector('fieldset').disabled = false;
reviewButton.addEventListener('click', () => {
    if (currentSearch === null) {
        searchInput.focus();
        return;
    }
    heading.focus();
    loadPage({ page: 1, search: currentSearch });
});
retryButton.addEventListener('click', () => {
    if (failedQuery && retryButton.getAttribute('aria-disabled') !== 'true') loadPage(failedQuery);
});
previousButton.addEventListener('click', () => {
    if (displayedQuery && previousButton.getAttribute('aria-disabled') !== 'true') navigateToPage(displayedQuery.page - 1);
});
nextButton.addEventListener('click', () => {
    if (displayedQuery && nextButton.getAttribute('aria-disabled') !== 'true') navigateToPage(displayedQuery.page + 1);
});
pageNumbers.addEventListener('click', (event) => {
    const target = event.target.closest('[data-page]');
    if (target && Number(target.dataset.page) !== displayedQuery?.page) navigateToPage(Number(target.dataset.page));
});

searchInput.addEventListener('input', (event) => {
    clearSearchButton.hidden = searchInput.value === '';
    if (!composing && !event.isComposing) updateSearch();
});
searchInput.addEventListener('compositionstart', () => {
    composing = true;
    interruptedQuery = pendingQuery;
    if (interruptedQuery) cancelDirectoryRequest();
});
searchInput.addEventListener('compositionend', () => {
    composing = false;
    clearSearchButton.hidden = searchInput.value === '';
    updateSearch({ interrupted: interruptedQuery });
    interruptedQuery = null;
});
for (const eventName of ['paste', 'drop']) {
    searchInput.addEventListener(eventName, (event) => {
        const text = (event.clipboardData ?? event.dataTransfer)?.getData('text/plain');
        if (text && /[\r\n]/.test(text)) {
            event.preventDefault();
            setSearchError(validateSearch(text).error);
        }
    });
}
clearSearchButton.addEventListener('click', () => {
    clearSearchInput();
    searchInput.focus({ preventScroll: true });
    updateSearch();
});

const skeletonRow = document.getElementById('directory-skeleton-template');
for (let index = 0; index < 4; index += 1) skeleton.append(skeletonRow.content.cloneNode(true));
document.querySelector('[data-directory-search]').hidden = false;
loadPage({ page: 1, search: '' });
