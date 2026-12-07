// Membundel whitebox.test.mjs dengan esbuild (bawaan Vite) lalu menjalankannya di Node.
import { build } from 'esbuild';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';
import { tmpdir } from 'node:os';

const here = dirname(fileURLToPath(import.meta.url));
const outfile = join(tmpdir(), 'bringit-whitebox.bundle.mjs');
await build({ entryPoints: [join(here, 'whitebox.test.mjs')], bundle: true, platform: 'node', format: 'esm', outfile, logLevel: 'error', define: { 'import.meta.url': JSON.stringify(new URL('./whitebox.test.mjs', import.meta.url).href) } });
const r = spawnSync(process.execPath, [outfile, ...process.argv.slice(2)], { stdio: 'inherit' });
process.exit(r.status ?? 1);
