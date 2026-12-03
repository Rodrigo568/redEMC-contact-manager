import { deleteContact, getRequestId, readContact, readContactVersion, updateContact } from './contact-api.js';
import { setupContactFields } from './contact-fields.js';
import { setupContactMenu } from './contact-menu.js';
import { validateContact } from './contact-validation.js';

export function setupContactActions(list, { canOpen, restoreFocus, refresh }) {
    const template = document.getElementById('contact-management-template');
    const dialog = template.content.firstElementChild.cloneNode(true);
    document.body.append(dialog);
    const form = dialog.querySelector('form');
    const title = dialog.querySelector('#management-title');
    const description = dialog.querySelector('#management-description');
    const status = dialog.querySelector('[data-management-status]');
    const alert = dialog.querySelector('[data-management-alert]');
    const failure = dialog.querySelector('[data-management-error]');
    const errorMessage = dialog.querySelector('[data-management-message]');
    const reference = dialog.querySelector('[data-management-reference]');
    const review = dialog.querySelector('[data-management-review]');
    const versionReview = dialog.querySelector('[data-version-review]');
    const useCurrent = dialog.querySelector('[data-use-current]');
    const keepDraft = dialog.querySelector('[data-keep-draft]');
    const editFields = dialog.querySelector('[data-management-fields]');
    const deleteName = dialog.querySelector('[data-delete-contact]');
    const cancel = dialog.querySelector('[data-management-cancel]');
    const submit = dialog.querySelector('[data-management-submit]');
    const { fields, readForm, resetErrors, showFieldErrors, clearRejectedValues } = setupContactFields(
        form, alert, 'No se pudo guardar el contacto.',
    );

    let session = null;
    let lookup = null;
    let writing = false;
    const menu = setupContactMenu(list, open, canOpen);

    function setControls(message = '') {
        const { mode, version } = session;
        const isEdit = mode === 'edit';
        status.textContent = message;
        editFields.setAttribute('aria-busy', String(!!lookup || writing));
        editFields.disabled = writing;
        submit.disabled = !version || !!lookup || writing;
        // Keep the focused cancel control available to assistive technology while processing.
        cancel.setAttribute('aria-disabled', String(writing));
        submit.textContent = writing
            ? (isEdit ? 'Guardando…' : 'Eliminando…')
            : (isEdit ? 'Guardar cambios' : 'Eliminar contacto');
    }

    function clearFailure() {
        if (review === document.activeElement) cancel.focus();
        failure.hidden = true;
        alert.textContent = '';
    }

    function showFailure(message, xhr, retry = '') {
        failure.hidden = false;
        errorMessage.textContent = message;
        alert.textContent = message;
        const id = getRequestId(xhr);
        reference.textContent = id ? `Referencia: ${id}` : '';
        reference.hidden = !id;
        review.textContent = retry;
        review.hidden = !retry;
    }

    function populate(contact) {
        for (const field of Object.values(fields)) field.value = contact[field.name] ?? '';
        resetErrors();
    }

    function markMissing(xhr) {
        session.version = null;
        session.missing = true;
        deleteName.hidden = true;
        showFailure('El contacto ya no está disponible. El directorio se actualizará al cerrar.', xhr);
        setControls();
    }

    function finish(message, contact) {
        const { id, mode } = session;
        session = null;
        dialog.close();
        restoreFocus(id);
        refresh({ id, mode, message, contact });
    }

    function applyVersion(version, state) {
        const { contact } = version;
        const initial = !state.loaded;
        if (state.mode === 'delete') {
            state.version = version;
            state.loaded = true;
            deleteName.textContent = contact.name;
            deleteName.hidden = false;
            if (!initial) status.textContent = 'Revisá el contacto actual antes de confirmar.';
            return;
        }

        if (initial) {
            state.version = version;
            state.loaded = true;
            editFields.hidden = false;
            populate(contact);
            fields.name.focus();
            return;
        }

        if (state.uncertain && state.submitted && Object.keys(fields).every((name) => state.submitted[name] === contact[name])) {
            finish('El contacto ya tiene los cambios.', contact);
            return;
        }

        state.reviewed = version;
        versionReview.querySelector('[data-current-name]').textContent = contact.name;
        versionReview.querySelector('[data-current-email]').textContent = contact.email;
        versionReview.querySelector('[data-current-phone]').textContent = contact.phone ?? 'Sin celular';
        versionReview.hidden = false;
        status.textContent = 'Compará la versión actual con tu borrador antes de guardar.';
        useCurrent.focus();
    }

    function loadVersion() {
        const state = session;
        state.version = null;
        state.reviewed = null;
        versionReview.hidden = true;
        clearFailure();
        lookup = readContact(state.id);
        setControls('Consultando el contacto…');
        lookup.always(() => {
            if (session === state && dialog.open) {
                lookup = null;
                setControls();
            }
        }).done((contact, _status, xhr) => {
            if (session !== state || !dialog.open) return;
            const version = readContactVersion(contact, state.id, xhr);
            if (version) applyVersion(version, state);
            else showFailure('No pudimos obtener una versión válida. Volvé a consultar el contacto.', xhr, 'Consultar contacto');
            if (dialog.open) setControls(status.textContent);
        }).fail((xhr, result) => {
            if (session !== state || !dialog.open || result === 'abort') return;
            if (xhr.status === 404 && state.uncertain && state.mode === 'delete') {
                const unavailable = xhr.responseJSON?.message;
                if (unavailable === 'El contacto no existe.') {
                    finish('El contacto ya no está en el directorio.');
                    return;
                }
            }
            if (xhr.status === 404) markMissing(xhr);
            else showFailure('No pudimos consultar el contacto. Volvé a intentarlo.', xhr, 'Consultar contacto');
        });
    }

    function open(mode, id) {
        if (dialog.open || writing) return;
        session = { mode, id, version: null, loaded: false };
        form.reset();
        resetErrors();
        editFields.hidden = true;
        deleteName.hidden = true;
        clearFailure();
        versionReview.hidden = true;
        const isEdit = mode === 'edit';
        title.textContent = isEdit ? 'Editar contacto' : '¿Eliminar contacto?';
        description.textContent = isEdit ? 'Actualizá los datos del contacto.' : 'Esta acción es definitiva y no se puede deshacer.';
        submit.classList.toggle('destructive-action', !isEdit);
        dialog.showModal();
        loadVersion();
    }

    function chooseVersion(loadFields) {
        if (!session?.reviewed) return;
        const current = session.reviewed;
        if (loadFields) populate(current.contact);
        else resetErrors();
        session.version = current;
        session.reviewed = null;
        session.uncertain = false;
        versionReview.hidden = true;
        setControls(loadFields ? 'Cargaste los datos actuales.' : 'Conservaste tu borrador. Revisalo antes de guardar.');
        fields.name.focus();
    }

    function writeFailure(xhr, values) {
        const { status: code, responseJSON } = xhr;
        if (code === 404) return markMissing(xhr);
        if (code === 412 || code === 428) {
            session.version = null;
            setControls();
            return showFailure('El contacto cambió. Consultá la versión actual antes de continuar.', xhr, 'Consultar versión actual');
        }
        if (session.mode === 'edit' && [409, 422].includes(code) && responseJSON?.errors
            && showFieldErrors(responseJSON.errors, values, document.activeElement)) return;
        if ([400, 403, 409, 413, 415, 422].includes(code)) {
            return showFailure('No pudimos completar la operación. Revisá los datos o cerrá el diálogo.', xhr);
        }

        session.version = null;
        session.uncertain = true;
        setControls();
        showFailure('No pudimos confirmar el resultado. Consultá el contacto antes de volver a intentarlo.', xhr, 'Verificar resultado');
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!session?.version || writing || lookup) return;
        const { mode, id, version } = session;
        const isEdit = mode === 'edit';
        let values;
        if (isEdit) {
            const checked = validateContact(readForm());
            clearRejectedValues();
            if (showFieldErrors(checked.errors)) return;
            values = checked.values;
        }

        clearFailure();
        session.submitted = values;
        session.uncertain = false;
        writing = true;
        // The submit button is disabled while processing. Keep focus within the dialog.
        if (document.activeElement === submit) cancel.focus();
        setControls(isEdit ? 'Guardando los cambios…' : 'Eliminando el contacto…');
        const request = isEdit ? updateContact(id, version.tag, values) : deleteContact(id, version.tag);
        const complete = (xhr) => {
            if (xhr.status === (isEdit ? 200 : 204)) {
                finish(isEdit ? 'Contacto actualizado.' : 'Contacto eliminado.', isEdit ? version.contact : undefined);
            } else {
                writeFailure(xhr, values);
            }
        };

        request.always(() => {
            writing = false;
            setControls();
        }).done((_contact, _status, xhr) => complete(xhr))
            .fail((xhr) => complete(xhr));
    });

    cancel.addEventListener('click', () => { if (!writing) dialog.close(); });
    dialog.addEventListener('cancel', (event) => { if (writing) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        if (dialog.open || !session) return;
        const closed = session;
        session = null;
        lookup?.abort();
        lookup = null;
        restoreFocus(closed.id);
        if (closed.missing || closed.uncertain) refresh({ id: closed.id });
    });
    review.addEventListener('click', loadVersion);
    useCurrent.addEventListener('click', () => chooseVersion(true));
    keepDraft.addEventListener('click', () => chooseVersion(false));

    return menu;
}
