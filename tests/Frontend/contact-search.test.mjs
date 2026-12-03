import assert from 'node:assert/strict';
import { test } from 'node:test';
import { validateSearch } from '../../public/assets/js/contact-search.js';

test('normalizes Unicode and trims only exterior ASCII spaces', () => {
    assert.deepEqual(validateSearch('  Mari\u0301a  Pen\u0303a  '), { term: 'María  Peña', error: null });
    assert.deepEqual(validateSearch('\u00a0María\u00a0'), { term: '\u00a0María\u00a0', error: null });
    assert.deepEqual(validateSearch('   '), { term: '', error: null });
});

test('preserves search punctuation and characters that must be escaped by the server', () => {
    const term = '+%_!\\<>&';
    assert.deepEqual(validateSearch(term), { term, error: null });
});

test('counts Unicode code points after normalization', () => {
    for (const [input, normalized] of [['e\u0301', 'é'], ['🙂', '🙂']]) {
        assert.deepEqual(validateSearch(input.repeat(254)), { term: normalized.repeat(254), error: null });
        assert.deepEqual(validateSearch(input.repeat(255)), {
            term: null, error: 'La búsqueda no puede superar los 254 caracteres.',
        });
    }
});

test('rejects line separators, control characters and malformed Unicode', () => {
    for (const control of ['\r\n', '\t', '\0', '\u0085', '\u2028', '\u2029']) {
        assert.deepEqual(validateSearch(`Ana${control}`), {
            term: null, error: 'Ingresá la búsqueda en una sola línea, sin caracteres de control.',
        });
    }
    assert.deepEqual(validateSearch('\ud800'), {
        term: null, error: 'La búsqueda debe estar codificada en UTF-8.',
    });
});
