const namePattern = /^[\p{L} ]+(?![\s\S])/u;
const phonePattern = /^09[0-9]{7}(?![\s\S])/;
const emailAtom = "[A-Za-z0-9!#$%&'*+/=?^_\\x60{|}\\x7E-]+";
const domainLabel = '[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?';
const emailPattern = new RegExp(`^(${emailAtom}(?:\\.${emailAtom})*)@${domainLabel}(?:\\.${domainLabel})+(?![\\s\\S])`);
const utf8 = new TextEncoder();

function nameError(value) {
    if (typeof value !== 'string') return 'El nombre debe ser texto.';
    if (value === '') return 'Ingresá el nombre.';
    if ([...value].length > 150) return 'El nombre admite hasta 150 caracteres.';
    if (!namePattern.test(value)) return 'Usá solo letras y espacios.';
    return null;
}

function emailError(value) {
    if (typeof value !== 'string') return 'El email debe ser texto.';
    if (value === '') return 'Ingresá el email.';
    if (utf8.encode(value).length > 254) return 'El email admite hasta 254 caracteres ASCII.';

    const match = emailPattern.exec(value);
    if (!match) return 'Ingresá un email válido, como nombre@ejemplo.com.';
    if (match[1].length > 64) return 'Usá hasta 64 caracteres antes de la @.';
    return null;
}

function phoneError(value) {
    if (value === null) return null;
    if (typeof value !== 'string') return 'El celular debe ser texto.';
    if (!phonePattern.test(value)) return 'Ingresá nueve dígitos, empezando por 09.';
    return null;
}

/**
 * Mirrors the registration constraints enforced by the API.
 * @param {{name?: unknown, email?: unknown, phone?: unknown}} input
 * @returns {{values: {name: string, email: string, phone: ?string}, errors: Record<string, string>}}
 */
export function validateContact({ name = '', email = '', phone = null }) {
    const normalizedName = typeof name === 'string' ? name.replace(/^ +| +(?![\s\S])/g, '').normalize('NFC') : name;
    const normalizedPhone = phone === '' ? null : phone;
    const errors = Object.fromEntries(Object.entries({
        name: nameError(normalizedName),
        email: emailError(email),
        phone: phoneError(normalizedPhone),
    }).filter(([, error]) => error !== null));

    return {
        values: {
            name: typeof normalizedName === 'string' ? normalizedName : '',
            email: typeof email === 'string' && !errors.email ? email.toLowerCase() : '',
            phone: typeof normalizedPhone === 'string' ? normalizedPhone : null,
        },
        errors,
    };
}
