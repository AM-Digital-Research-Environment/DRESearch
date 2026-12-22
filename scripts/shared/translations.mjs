/**
 * The checks of language/*.po that `npm run lint:i18n` runs: DRE-theme's
 * (scripts/lib/po.mjs: complete, printf placeholders kept, French typography,
 * the .mo compiled from this .po), and one for what only this module has. Its
 * client strings name their values, `{n}` or `{label}`, and t() replaces them
 * by name: a translation that misspells one prints the braces to the reader.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

import { checkCatalogues, checkTranslations, parsePo } from '../lib/po.mjs';

const named = (text) => [...new Set(text.match(/\{[a-z_]+\}/g) ?? [])].sort().join(' ');

/** Client placeholders a translation lost, or that its msgid does not have. */
export function namedPlaceholderProblems(poText, file) {
  return parsePo(poText)
    .filter((entry) => entry.msgid)
    .flatMap((entry) =>
      entry.msgstr
        .filter((text) => text && named(text) !== named(entry.msgid))
        .map(
          (text) =>
            `${file}:${entry.line}  has ${named(text) || 'no placeholder'} where msgid ` +
            `${JSON.stringify(entry.msgid)} has ${named(entry.msgid) || 'none'}`,
        ),
    );
}

/** Every problem of the catalogues under `languageDir`, and how many there are. */
export function translationProblems(languageDir) {
  const { problems } = checkCatalogues(languageDir);
  const names = readdirSync(languageDir)
    .filter((name) => name.endsWith('.po'))
    .sort();
  return {
    files: names.length,
    problems: [
      ...problems,
      ...checkTranslations(languageDir),
      ...names.flatMap((name) =>
        namedPlaceholderProblems(readFileSync(join(languageDir, name), 'utf8'), `language/${name}`),
      ),
    ],
  };
}
