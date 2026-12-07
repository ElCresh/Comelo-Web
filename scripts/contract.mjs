// Copies the shared API contract (and the design tokens and package shapes) from the pinned
// comelo-shared package into resources/contract/, where the application and the tests read it.
import { cpSync, existsSync, mkdirSync, rmSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const source = join(root, 'node_modules', 'comelo-shared');
const target = join(root, 'resources', 'contract');

const files = ['api/openapi.yaml', 'data/packaging-shapes.json', 'api/fixtures', 'assets/shapes', 'tokens/tokens.json'];

if (!existsSync(source)) {
    console.error('comelo-shared is not installed: run "npm install" first.');
    process.exit(1);
}

rmSync(target, { recursive: true, force: true });

for (const file of files) {
    const from = join(source, file);

    if (!existsSync(from)) {
        console.error(`Missing ${file} in comelo-shared.`);
        process.exit(1);
    }

    const to = join(target, file);
    mkdirSync(dirname(to), { recursive: true });
    cpSync(from, to, { recursive: true });
}

console.log(`Contract copied to ${target}`);
