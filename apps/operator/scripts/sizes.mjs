// Prints the built bundle sizes (raw and gzip) so "first load under 2 s" can be checked against them (docs/progress.md).
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { gzipSync } from 'node:zlib';

const dir = fileURLToPath(new URL('../../../assets/operator/', import.meta.url));
const manifest = JSON.parse(readFileSync(join(dir, '.vite/manifest.json'), 'utf8'));
const kb = (n) => `${(n / 1024).toFixed(1)} KB`;
const size = (file) => {
  const data = readFileSync(join(dir, file));
  return { raw: data.length, gz: gzipSync(data).length };
};
const initial = (key, seen = new Set()) => {
  const entry = manifest[key];
  if (!entry || seen.has(key)) return [];
  seen.add(key);
  return [entry.file, ...(entry.css ?? []), ...(entry.imports ?? []).flatMap((k) => initial(k, seen))];
};
for (const name of ['src/main.tsx']) {
  const files = [...new Set(initial(name))];
  const total = files.map(size).reduce((a, b) => ({ raw: a.raw + b.raw, gz: a.gz + b.gz }), { raw: 0, gz: 0 });
  console.log(`${name}: first load ${kb(total.raw)} (${kb(total.gz)} gzip) in ${files.length} files`);
}
const lazy = readdirSync(join(dir, 'assets')).filter((f) => f.endsWith('.js')).map((f) => ({ f, ...size(join('assets', f)) }));
for (const { f, raw, gz } of lazy.sort((a, b) => b.gz - a.gz)) console.log(`  ${f}: ${kb(raw)} (${kb(gz)} gzip)`);
console.log(`sw.js: ${kb(statSync(join(dir, 'sw.js')).size)}`);
