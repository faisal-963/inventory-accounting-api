// `npm run check:i18n`: fails if a text exists in only one language, loses a {placeholder},
// or is used in the code but never defined. Runs in CI.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { messages } from '../messages/index.js';

const PLURALS = ['zero', 'one', 'two', 'few', 'many', 'other'];
const isPlural = (node) => typeof node === 'object' && 'other' in node && Object.keys(node).every((key) => PLURALS.includes(key));
const flatten = (node, prefix = '') =>
    Object.entries(node).flatMap(([key, value]) => (typeof value === 'object' && !isPlural(value) ? flatten(value, `${prefix}${key}.`) : [[prefix + key, value]]));
const placeholders = (value) => [...new Set([...JSON.stringify(value).matchAll(/\{(\w+)\}/g)].map((match) => match[1]))].filter((name) => name !== 'n').sort().join();

const en = new Map(flatten(messages.en));
const ar = new Map(flatten(messages.ar));
const problems = [];

for (const key of en.keys()) if (!ar.has(key)) problems.push(`missing in Arabic: ${key}`);
for (const key of ar.keys()) if (!en.has(key)) problems.push(`missing in English: ${key}`);
for (const [key, value] of en) if (ar.has(key) && placeholders(value) !== placeholders(ar.get(key))) problems.push(`different placeholders: ${key}`);

const files = (dir) => readdirSync(dir).flatMap((name) => (statSync(join(dir, name)).isDirectory() ? files(join(dir, name)) : [join(dir, name)]));
const root = join(import.meta.dirname, '..');
for (const file of files(root).filter((name) => /\.(vue|js)$/.test(name))) {
    // Keys built at run time, t(`stages.${key}`), cannot be checked here.
    for (const [, key] of readFileSync(file, 'utf8').matchAll(/\bt\(\s*'([\w.-]+)'/g)) {
        if (!en.has(key) && !file.endsWith('i18n.js')) problems.push(`used but not defined: ${key} (${file.slice(root.length + 1)})`);
    }
}

console.log(problems.length ? problems.join('\n') : `${en.size} texts, complete in both languages.`);
process.exitCode = problems.length ? 1 : 0;
