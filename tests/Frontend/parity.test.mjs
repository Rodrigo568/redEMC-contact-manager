import assert from 'node:assert/strict';
import { test } from 'node:test';
import { validateContact } from '../../public/assets/js/contact-validation.js';
import { runCompose } from './compose.mjs';
import { validationCases } from './validation-cases.mjs';

const project = `contact-ui-parity-${process.pid}`;
let phpResults;
try {
    runCompose(project, ['build', 'tests'], { stdio: 'inherit' });
    const output = runCompose(project, ['run', '--rm', '--no-deps', '-T', 'tests', 'php', 'tests/Frontend/validate.php'], {
        input: JSON.stringify(validationCases.map(({ input }) => input)),
        encoding: 'utf8',
        stdio: ['pipe', 'pipe', 'inherit'],
    });
    phpResults = JSON.parse(output);
} finally {
    runCompose(project, ['down'], { stdio: 'inherit' });
}

assert.equal(validationCases.length, 70);
assert.equal(phpResults.length, validationCases.length);
validationCases.forEach(({ name, input, expected }, index) => {
    test(name, () => {
        const { errors, values } = validateContact(input);
        const invalidFields = Object.keys(errors);
        const javascript = invalidFields.length ? { errors: invalidFields } : { values };
        assert.deepEqual(phpResults[index], expected, 'PHP validator');
        assert.deepEqual(javascript, expected, 'JavaScript validator');
    });
});
