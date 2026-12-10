// Runner umum: membundel berkas uji dengan esbuild (bawaan Vite) lalu menjalankannya di Node.
//   node tests/run.mjs <berkas-uji.mjs> [hasil.json]
import { build } from 'esbuild';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { basename, dirname, join } from 'node:path';
import { tmpdir } from 'node:os';

const here = dirname(fileURLToPath(import.meta.url));
const entry = process.argv[2] || 'whitebox.test.mjs';
const outfile = join(tmpdir(), `bringit-${basename(entry, '.mjs')}.bundle.mjs`);
await build({
  entryPoints: [join(here, entry)], bundle: true, platform: 'node', format: 'esm', outfile, logLevel: 'error',
  define: { 'import.meta.url': JSON.stringify(new URL(`./${entry}`, import.meta.url).href) },
});
const r = spawnSync(process.execPath, [outfile, ...process.argv.slice(3)], { stdio: 'inherit' });
process.exit(r.status ?? 1);
