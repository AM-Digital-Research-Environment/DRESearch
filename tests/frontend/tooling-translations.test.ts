import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
// @ts-expect-error — a plain-JS Node module with no type declarations.
import { compileMo, FRENCH_PLURALS } from '../../scripts/lib/po.mjs';
// @ts-expect-error — a plain-JS Node module with no type declarations.
import { translationProblems } from '../../scripts/shared/translations.mjs';

/**
 * What `npm run lint:i18n` refuses in language/fr.po. Each case is a mistake
 * that shows on a French page and nowhere else.
 */

const NBSP = '\u{a0}';
let dir: string;

beforeEach(() => {
  dir = mkdtempSync(join(tmpdir(), 'dre-i18n-'));
});
afterEach(() => rmSync(dir, { recursive: true, force: true }));

function entries(strings: Record<string, string>): string {
  return Object.entries(strings)
    .map(([id, text]) => `msgid ${JSON.stringify(id)}\nmsgstr ${JSON.stringify(text)}\n`)
    .join('\n');
}

/** The problems of a catalogue holding `strings`, compiled unless `mo` says otherwise. */
function problems(strings: Record<string, string>, mo?: Buffer): string[] {
  const head =
    'msgid ""\nmsgstr ""\n"Content-Type: text/plain; charset=UTF-8\\n"\n' +
    `"Language: fr\\n"\n"Plural-Forms: ${FRENCH_PLURALS}\\n"\n\n`;
  const po = head + entries(strings);
  const blank = Object.fromEntries(Object.keys(strings).map((id) => [id, '']));
  writeFileSync(join(dir, 'template.pot'), head + entries(blank));
  writeFileSync(join(dir, 'fr.po'), po);
  writeFileSync(join(dir, 'fr.mo'), mo ?? compileMo(po));
  return (translationProblems(dir) as { problems: string[] }).problems;
}

describe('translationProblems', () => {
  it('accepts a complete, compiled catalogue', () => {
    expect(problems({ '{label}:': `{label}${NBSP}:`, '%s items': '%s contenus' })).toEqual([]);
  });

  it.each([
    ['a missing translation', { Filters: '' }],
    ['a client value left out', { 'Filter by {label}': 'Filtrer' }],
    ['a client value misspelt', { 'Filter by {label}': 'Filtrer par {libelle}' }],
    ['a printf value left out', { '%s items': 'contenus' }],
    ['a plain space before a colon', { 'Type:': 'Type :' }],
    ['a straight apostrophe', { Reset: "Remettre à l'état initial" }],
  ])('refuses %s', (_, strings) => {
    expect(problems(strings as Record<string, string>)).toHaveLength(1);
  });

  it('refuses an .mo compiled from another version of the .po', () => {
    expect(problems({ Filters: 'Filtres' }, Buffer.from('old'))).toHaveLength(1);
  });
});
