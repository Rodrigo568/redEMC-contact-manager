/**
 * @param {string} value
 * @returns {{term: string, error: null}|{term: null, error: string}}
 */
export function validateSearch(value) {
    if (!value.isWellFormed()) {
        return { term: null, error: 'La búsqueda debe estar codificada en UTF-8.' };
    }
    if (/[\p{Cc}\u2028\u2029]/u.test(value)) {
        return { term: null, error: 'Ingresá la búsqueda en una sola línea, sin caracteres de control.' };
    }

    const term = value.replace(/^ +| +(?![\s\S])/g, '').normalize('NFC');
    if ([...term].length > 254) {
        return { term: null, error: 'La búsqueda no puede superar los 254 caracteres.' };
    }
    return { term, error: null };
}
