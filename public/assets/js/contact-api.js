import $ from '../third-party/jquery/4.1.0/jquery.module.min.js';

const endpoint = '/api/contacts';
const pageSize = 8;
const maxContactId = 4294967295;

/** @typedef {{id: number, name: string, email: string, phone: ?string, created_at: string}} Contact */
/** @typedef {{page: number, pageSize: number, total: number, totalPages: number}} Pagination */

export function listContacts(page, search = '') {
    const data = search === '' ? { page } : { page, search };
    return $.ajax({ url: endpoint, method: 'GET', data, dataType: 'json', jsonp: false, timeout: 15000 });
}

/** @param {{name: string, email: string, phone: ?string}} contact */
export function createContact(contact) {
    return $.ajax({
        url: endpoint,
        method: 'POST',
        data: JSON.stringify(contact),
        processData: false,
        contentType: 'application/json; charset=UTF-8',
        dataType: 'json',
        jsonp: false,
        timeout: 30000,
    });
}

export function getContactId(contact) {
    const id = contact?.id;
    return Number.isInteger(id) && id > 0 && id <= maxContactId ? id : null;
}

function isContact(contact) {
    return getContactId(contact) !== null
        && typeof contact.name === 'string'
        && typeof contact.email === 'string'
        && (contact.phone === null || typeof contact.phone === 'string')
        && typeof contact.created_at === 'string'
        && Number.isFinite(Date.parse(contact.created_at));
}

/** @returns {{data: Contact[], pagination: Pagination}|null} */
export function readDirectoryPage(response, requestedPage) {
    const { data, pagination } = response ?? {};
    if (!pagination || pagination.page !== requestedPage || pagination.pageSize !== pageSize
        || !Number.isSafeInteger(pagination.total) || pagination.total < 0
        || pagination.totalPages !== Math.ceil(pagination.total / pageSize)
        || !Array.isArray(data) || data.length > pageSize) {
        return null;
    }

    const expectedCount = requestedPage > pagination.totalPages
        ? 0
        : Math.min(pageSize, pagination.total - (requestedPage - 1) * pageSize);
    return data.length === expectedCount && data.every(isContact) ? { data, pagination } : null;
}

export function getRequestId(xhr) {
    const ids = [xhr.getResponseHeader('X-Request-ID'), xhr.responseJSON?.request_id];
    return ids.find((id) => typeof id === 'string' && /^[0-9a-f]{32}(?![\s\S])/.test(id)) ?? null;
}
