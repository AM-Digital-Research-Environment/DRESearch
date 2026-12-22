#!/usr/bin/env node
/**
 * Fail on a translation that would show English, lose a value or break a page
 * (npm run lint:i18n). The rules are in scripts/shared/translations.mjs.
 */
import { join } from 'node:path';

import { translationProblems } from './shared/translations.mjs';

const { files, problems } = translationProblems(join(import.meta.dirname, '..', 'language'));
if (problems.length > 0) {
  console.error(problems.join('\n'));
  console.error(`\n${problems.length} translation problem(s). After editing a .po: npm run i18n`);
  process.exit(1);
}
console.log(`Translations: ${files} catalogue(s) complete, compiled and consistent.`);
