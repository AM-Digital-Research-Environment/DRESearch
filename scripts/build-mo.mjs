#!/usr/bin/env node
/**
 * Compile language/<locale>.po into language/<locale>.mo, the file Omeka loads.
 *
 *   node scripts/build-mo.mjs      (part of npm run i18n)
 *
 * The output is committed, as the template is: a checkout serves French
 * without a gettext toolchain, and the release zip carries what was reviewed.
 * `npm run lint:i18n` fails when it no longer matches its source.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

import { compileMo } from './lib/po.mjs';

const dir = join(import.meta.dirname, '..', 'language');
for (const name of readdirSync(dir)
  .filter((file) => file.endsWith('.po'))
  .sort()) {
  const mo = compileMo(readFileSync(join(dir, name), 'utf8'));
  const out = name.replace(/\.po$/, '.mo');
  writeFileSync(join(dir, out), mo);
  console.log(`Translations: wrote language/${out} (${mo.length} bytes).`);
}
