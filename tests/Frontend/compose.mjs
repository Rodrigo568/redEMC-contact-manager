import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const composeFile = fileURLToPath(new URL('../../compose.test.yaml', import.meta.url));

export function runCompose(project, args, options) {
    return execFileSync('docker', ['compose', '--env-file', '/dev/null', '-f', composeFile, '-p', project, ...args], options);
}
