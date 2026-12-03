import { validateContact } from './contact-validation.js';

/** Shares field validation and error associations between the two contact forms. */
export function setupContactFields(form, alert, rejectionMessage) {
    const fields = Object.fromEntries([...form.querySelectorAll('input')].map((field) => [field.name, field]));
    const descriptionsByName = Object.fromEntries(Object.entries(fields).map(([name, field]) => [
        name, (field.getAttribute('aria-describedby') ?? '').split(/ +/).filter(Boolean),
    ]));
    const rejectedValues = new Map();

    function readForm() {
        return Object.fromEntries(Object.entries(fields).map(([name, input]) => [name, input.value]));
    }

    function setFieldError(name, message) {
        const field = fields[name];
        const error = field.closest('.contact-field').querySelector('.field-error');
        error.textContent = message ?? '';
        error.hidden = !message;

        const descriptions = descriptionsByName[name].slice();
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
            alert.textContent = `${rejectionMessage} ${firstInvalid.message}`;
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

    for (const field of Object.values(fields)) {
        field.addEventListener('input', (event) => {
            if (!event.isComposing) recheckField(field, false);
        });
        field.addEventListener('blur', () => recheckField(field, true));
        field.addEventListener('paste', rejectMultiline);
        field.addEventListener('drop', rejectMultiline);
    }

    return {
        fields,
        readForm,
        showFieldErrors,
        clearRejectedValues: () => rejectedValues.clear(),
        resetErrors() {
            rejectedValues.clear();
            for (const name of Object.keys(fields)) setFieldError(name, null);
        },
    };
}
