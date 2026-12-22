/**
 * COPIED from DRE-theme (scripts/lib/po.mjs, commit cb822e5): change it there
 * first, then copy it again, so that every catalogue is compiled and judged by
 * the same rules. What only this module's strings need, the client's `{name}`
 * placeholders, is in scripts/check-translations.mjs. (Not in
 * VENDORED.sha256: `npm run vendor:lint` over there does not write this file.)
 */
/**
 * The translation catalogues in language/*.po, checked for what breaks a page.
 *
 * Omeka passes a translated string to sprintf() wherever the msgid has
 * placeholders (`sprintf($translate('%s items'), $count)`). Under PHP 8 a
 * translation with a placeholder the msgid does not have throws an
 * ArgumentCountError (or a ValueError for an unknown conversion): the page
 * fails, in that language only. One that drops a placeholder silently loses
 * the value. So a translation must use the same placeholders as its msgid,
 * in any order: `%s … %d` may become `%2$d … %1$s`.
 *
 * And the other half of a translation: Omeka loads `<locale>.mo`, never the
 * `.po`, and the release zip can only carry a committed one, so the compiled
 * file is in the repository beside its source. compileMo() writes it (there is
 * no msgfmt on the maintainers' machines) and checkCompiled() proves the pair
 * still agree. A `.mo` left behind serves English for every reworded string
 * without an error anywhere.
 *
 * Used by `npm run i18n:check` (scripts/extract-translations.mjs --check) and
 * `npm run build:mo` (scripts/build-mo.mjs).
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

/** Unescape the body of one .po string literal. */
function unquote(literal) {
    return literal.slice(1, -1).replace(/\\(.)/g, (_, ch) => ({ n: '\n', t: '\t', r: '\r' })[ch] ?? ch);
}

/**
 * Entries of a .po file: `{ msgid, msgidPlural, msgstr: [..], fuzzy, line }`.
 * Continuation lines ("…") are joined; obsolete (`#~`) entries are skipped.
 */
export function parsePo(text) {
    const entries = [];
    let entry = null;
    let field = null;
    let flags = '';
    const flush = () => {
        if (entry) entries.push(entry);
        entry = null;
        field = null;
    };
    text.replace(/\r\n/g, '\n').split('\n').forEach((raw, i) => {
        const line = raw.trim();
        if (!line) { flush(); flags = ''; return; }
        if (line.startsWith('#~')) return;
        if (line.startsWith('#,')) { flags += line; return; }
        if (line.startsWith('#')) return;
        const m = /^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+("(?:[^"\\]|\\.)*")$/.exec(line);
        if (m) {
            if ((m[1] === 'msgid' || m[1] === 'msgctxt') && entry?.msgid !== undefined) flush();
            entry ??= { msgstr: [], line: i + 1, fuzzy: /\bfuzzy\b/.test(flags) };
            const value = unquote(m[3]);
            if (m[1] === 'msgctxt') field = ['msgctxt'];
            else if (m[1] === 'msgid') field = ['msgid'];
            else if (m[1] === 'msgid_plural') field = ['msgidPlural'];
            else field = ['msgstr', Number(m[2] ?? 0)];
            if (field[0] === 'msgstr') entry.msgstr[field[1]] = value;
            else entry[field[0]] = value;
            return;
        }
        if (/^"(?:[^"\\]|\\.)*"$/.test(line) && entry && field) {
            if (field[0] === 'msgstr') entry.msgstr[field[1]] += unquote(line);
            else entry[field[0]] += unquote(line);
        }
    });
    flush();
    return entries;
}

/**
 * The printf placeholders of a string, as a sorted set of `<argument>$<type>`:
 * `%s and %d` → ['1$s', '2$d'], and so does `%2$d and %1$s`. `%%` is a literal
 * percent sign. The space flag is not recognised, so prose such as "50% de"
 * reads as text rather than as a `% d` conversion.
 */
export function placeholders(text) {
    const found = new Set();
    let next = 1;
    for (const m of text.matchAll(/%%|%(?:(\d+)\$)?[-+0]*(?:'.)?\d*(?:\.\d+)?([bcdeEfFgGhHosuxX])/g)) {
        if (m[0] === '%%') continue;
        const argument = m[1] ? Number(m[1]) : next++;
        found.add(`${argument}$${m[2]}`);
    }
    return [...found].sort();
}

const same = (a, b) => a.length === b.length && a.every((value, i) => value === b[i]);

/** Placeholder mismatches in one .po text, as messages naming `file:line`. */
export function placeholderMismatches(text, file = 'language/xx.po') {
    const problems = [];
    for (const entry of parsePo(text)) {
        if (!entry.msgid || entry.fuzzy) continue;
        const singular = placeholders(entry.msgid);
        const plural = entry.msgidPlural === undefined ? null : placeholders(entry.msgidPlural);
        const show = (list) => (list.length ? list.join(', ') : 'none');
        entry.msgstr.forEach((translation, index) => {
            if (!translation) return; // untranslated: gettext falls back to the msgid
            const used = placeholders(translation);
            if (plural === null) {
                if (!same(used, singular)) {
                    problems.push(`${file}:${entry.line}  msgstr uses ${show(used)} but msgid "${entry.msgid}" has ${show(singular)}`);
                }
                return;
            }
            // A plural form may leave the count out ("one item"), but may not
            // ask for an argument neither source form supplies.
            const allowed = new Set([...singular, ...plural]);
            const extra = used.filter((p) => !allowed.has(p));
            if (extra.length) {
                problems.push(`${file}:${entry.line}  msgstr[${index}] uses ${extra.join(', ')}, which msgid "${entry.msgid}" / msgid_plural do not have`);
            }
        });
    }
    return problems;
}

/** Mismatches across every language/*.po under `languageDir`. */
export function checkCatalogues(languageDir) {
    let names;
    try {
        names = readdirSync(languageDir).filter((name) => name.endsWith('.po')).sort();
    } catch (error) {
        if (error.code === 'ENOENT') return { files: 0, problems: [] };
        throw error;
    }
    const problems = names.flatMap((name) =>
        placeholderMismatches(readFileSync(join(languageDir, name), 'utf8'), `language/${name}`));
    return { files: names.length, problems };
}

// --- Completeness and typography ------------------------------------------

const show = (msgid) => JSON.stringify(msgid.length > 70 ? `${msgid.slice(0, 70)}…` : msgid);

/**
 * What a translation lacks against the template, as messages naming the file:
 * an untranslated, fuzzy or missing string, one the source no longer has, or
 * the wrong number of plural forms. Any of the first three prints English in
 * the middle of a translated page.
 */
export function coverageProblems(potText, poText, file) {
    const template = new Map(parsePo(potText).filter((e) => e.msgid).map((e) => [e.msgid, e]));
    const entries = parsePo(poText);
    const header = entries.find((e) => e.msgid === '');
    const forms = Number(/nplurals\s*=\s*(\d+)/.exec(header?.msgstr[0] ?? '')?.[1] ?? 0);
    const problems = [];
    const seen = new Set();
    for (const entry of entries) {
        if (!entry.msgid) continue;
        if (seen.has(entry.msgid)) problems.push(`${file}:${entry.line}  ${show(entry.msgid)} is translated twice`);
        seen.add(entry.msgid);
        const source = template.get(entry.msgid);
        if (!source) {
            problems.push(`${file}:${entry.line}  ${show(entry.msgid)} is no longer in template.pot`);
            continue;
        }
        if (source.msgidPlural !== entry.msgidPlural) {
            problems.push(`${file}:${entry.line}  ${show(entry.msgid)} has another plural than template.pot`);
        }
        const wanted = source.msgidPlural === undefined ? 1 : forms;
        if (entry.fuzzy || entry.msgstr.length !== wanted || entry.msgstr.some((form) => !form)) {
            problems.push(`${file}:${entry.line}  ${show(entry.msgid)} is not fully translated (${wanted} form(s) needed)`);
        }
    }
    for (const msgid of template.keys()) {
        if (!seen.has(msgid)) problems.push(`${file}  ${show(msgid)} is missing`);
    }
    return problems;
}

/**
 * The plural rule of Omeka core's French catalogue. Omeka merges the theme's
 * and every module's catalogue into core's, and Laminas throws when two of
 * them declare a different number of plural forms: every French page fails.
 */
export const FRENCH_PLURALS = 'nplurals=3; plural=(n == 0 || n == 1) ? 0 : n != 0 && n % 1000000 == 0 ? 1 : 2;';

/**
 * French-only rules: core's plural rule, and the no-break spaces that keep a
 * line from starting with a punctuation mark. U+00A0 before `:` and inside
 * `« »`, the narrow U+202F before `;`, `!`, `?` and `%`.
 */
export function frenchProblems(poText, file) {
    const problems = [];
    for (const entry of parsePo(poText)) {
        if (entry.msgid === '') {
            if (!entry.msgstr[0].includes(`Plural-Forms: ${FRENCH_PLURALS}\n`)) {
                problems.push(`${file}:${entry.line}  Plural-Forms must be core's: ${FRENCH_PLURALS}`);
            }
            continue;
        }
        for (const text of entry.msgstr) {
            const wrong = /[^\u00A0]:(?=\s|$)|«[^\u00A0]|[^\u00A0]»|[^\u202F][;!?](?=\s|$)|[ \u00A0]%(?=\s|$)|'/u.exec(text);
            if (wrong) problems.push(`${file}:${entry.line}  spacing or a straight apostrophe at ${JSON.stringify(wrong[0])} in ${show(text)}`);
        }
    }
    return problems;
}

// --- .mo files --------------------------------------------------------------
//
// Format: GNU gettext manual, "The Format of GNU MO Files". Little-endian,
// revision 0, without the optional hash table. Ported from IwacVisualizations.

const MO_MAGIC = 0x950412de;
const MO_HEADER_BYTES = 28;

/** What msgfmt would compile: `key → value`, untranslated and fuzzy entries left out. */
function catalogueOf(poText) {
    const catalogue = new Map();
    for (const entry of parsePo(poText)) {
        if (entry.msgctxt !== undefined) throw new Error(`msgctxt is not supported (line ${entry.line})`);
        if (entry.msgid && (entry.fuzzy || !entry.msgstr.some(Boolean))) continue;
        const key = entry.msgidPlural === undefined ? entry.msgid : `${entry.msgid}\0${entry.msgidPlural}`;
        catalogue.set(key, entry.msgstr.join('\0'));
    }
    return catalogue;
}

/** The bytes of the `.mo` for one `.po` text. */
export function compileMo(poText) {
    // Sorted by UTF-8 bytes: readers binary-search the table.
    const items = [...catalogueOf(poText)]
        .map(([key, value]) => [Buffer.from(key, 'utf8'), Buffer.from(value, 'utf8')])
        .sort((a, b) => Buffer.compare(a[0], b[0]));
    const tableBytes = items.length * 8;
    const head = Buffer.alloc(MO_HEADER_BYTES + tableBytes * 2);
    [MO_MAGIC, 0, items.length, MO_HEADER_BYTES, MO_HEADER_BYTES + tableBytes, 0, 0]
        .forEach((value, i) => head.writeUInt32LE(value, i * 4));
    const strings = [];
    let offset = head.length;
    for (const column of [0, 1]) {
        items.forEach((item, i) => {
            const at = MO_HEADER_BYTES + column * tableBytes + i * 8;
            head.writeUInt32LE(item[column].length, at);
            head.writeUInt32LE(offset, at + 4);
            strings.push(item[column], Buffer.from([0]));
            offset += item[column].length + 1;
        });
    }
    return Buffer.concat([head, ...strings]);
}

/** Whether `mo` is what `poText` compiles to. */
export const isCompiled = (poText, mo) => mo !== null && compileMo(poText).equals(mo);

/** Every check of the committed translations beyond placeholders. */
export function checkTranslations(languageDir) {
    const read = (name, encoding) => {
        try { return readFileSync(join(languageDir, name), encoding); } catch (error) {
            if (error.code === 'ENOENT') return null;
            throw error;
        }
    };
    const pot = (read('template.pot', 'utf8') ?? '').replace(/\r\n/g, '\n');
    return readdirSync(languageDir).filter((name) => name.endsWith('.po')).sort().flatMap((name) => {
        const file = `language/${name}`;
        const po = read(name, 'utf8');
        const problems = coverageProblems(pot, po, file);
        if (/^fr\b/.test(name)) problems.push(...frenchProblems(po, file));
        if (!isCompiled(po, read(name.replace(/\.po$/, '.mo'), null))) {
            problems.push(`${file}  is newer than its compiled .mo: run npm run build:mo`);
        }
        return problems;
    });
}
