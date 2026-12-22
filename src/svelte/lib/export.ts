import type { ActiveFilters, CardKind, Doc } from './types';
import { filterFieldLabel, t, withColon } from './i18n';
import { safeExternalUrl } from './text';
import { pagesOf, valueSearchUrl, videoPlaylists } from './resultCard';

/**
 * Client-side serializers for the result-export menu: plain text, JSON, RIS
 * (Zotero / EndNote) and BibTeX, built from the citation metadata the export
 * fetch ships (see SearchProxy::export / QueryBuilder::export server-side).
 *
 * DRE spans many corpora, so serialization is `kind`-aware:
 *   - publications are the rich bibliographic case — authors / editors / venue
 *     (container_ss = dcterms:isPartOf) / publisher / volume / issue / pages /
 *     DOI map to real @article/@incollection/@book/… entries, keyed off the
 *     dcterms:type vocabulary;
 *   - research items carry creators + year + subjects (a @misc / GEN work),
 *     cited at their holder's address or DOI when they have one (see links());
 *   - podcasts / videos are SOUND / VIDEO records (series / playlist as the
 *     container, the external listen/watch link alongside the Omeka page),
 *     a podcast's guests in a labelled note;
 *   - Cluster Chronicles works credit their author, artist, photographer or
 *     speaker, with the translator as translator (RIS A4) and the work on
 *     the cluster's website beside the Omeka page;
 *   - people / organisations / sections / authority terms aren't citeable works
 *     but still export as @misc / GEN rows (most useful as txt / json), so the
 *     button behaves consistently on every corpus.
 *
 * The canonical URL is the Omeka item page (`${item_url_base}/${id}`, made
 * absolute against the current origin), except for a research item held
 * elsewhere, which follows DRE SEO's citation rule so an export and the record
 * page cite the same place. The export reads only indexed fields and does not
 * call any companion SEO/citation module at runtime.
 */

export type ExportFormat = 'txt' | 'json' | 'ris' | 'bibtex';

export interface ExportMeta {
  /** The free-text query the export was run with ('' = browse). */
  query: string;
  /** Total matches in the result set (may exceed the exported count). */
  found: number;
  /** Active facet filters (field => selected values) at export time. */
  filters: ActiveFilters;
  /** Active year-range bounds (null = unconstrained at that end). */
  yearFrom: number | null;
  yearTo: number | null;
  /** field => human label, so the header reads "Type" not "type_s". */
  facetLabels: Record<string, string>;
}

/**
 * Hard cap on exported hits — mirror of QueryBuilder::EXPORT_MAX_HITS (the
 * server pages there). Drives the "exports the first N" hint in the menu.
 */
export const EXPORT_MAX_HITS = 1000;

export const EXPORT_FORMATS: ReadonlyArray<{
  format: ExportFormat;
  extension: string;
  mime: string;
}> = [
  { format: 'txt', extension: 'txt', mime: 'text/plain;charset=utf-8' },
  { format: 'json', extension: 'json', mime: 'application/json;charset=utf-8' },
  { format: 'ris', extension: 'ris', mime: 'application/x-research-info-systems;charset=utf-8' },
  { format: 'bibtex', extension: 'bib', mime: 'application/x-bibtex;charset=utf-8' },
];

export function serialize(
  format: ExportFormat,
  docs: Doc[],
  meta: ExportMeta,
  kind: CardKind,
  itemUrlBase: string,
): string {
  switch (format) {
    case 'json':
      return toJson(docs, meta);
    case 'ris':
      return toRis(docs, kind, itemUrlBase);
    case 'bibtex':
      return toBibtex(docs, kind, itemUrlBase);
    default:
      return toTxt(docs, meta, kind, itemUrlBase);
  }
}

/** Trigger a browser download of `content` as `filename`. */
export function download(filename: string, mime: string, content: string): void {
  const blob = new Blob([content], { type: mime });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  // Keep the object URL alive through the browser's asynchronous download handoff.
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function exportFilename(extension: string): string {
  const stamp = new Date().toISOString().slice(0, 10);
  return `dre-search-${stamp}.${extension}`;
}

// ─── Shared field helpers ────────────────────────────────────────────────

/** Absolute Omeka item URL — the stable citation target for every kind. */
function itemUrl(d: Doc, base: string): string {
  if (!d.id) return '';
  const path = `${base.replace(/\/+$/, '')}/${encodeURIComponent(d.id)}`;
  try {
    return new URL(path, window.location.origin).href;
  } catch {
    return path;
  }
}

/**
 * Every link for a doc, the citation target first.
 *
 * A research item published elsewhere is cited where it lives, as its record
 * page cites it (DRE SEO's CitationData): the address its holder gives it
 * (url_s, fabio:hasURL), else its DOI; only a record with neither is cited at
 * its page here. The page here follows as a second link. Everything else is
 * cited at its page here, with any external media link after it — a podcast's,
 * video's or Chronicle's fabio:hasURL is a listen or watch link, not where the
 * work is held.
 */
function links(d: Doc, kind: CardKind, base: string): string[] {
  if (kind === 'value') {
    const filterPath = valueSearchUrl(base, d);
    if (!filterPath) return [];
    try {
      return [new URL(filterPath, window.location.origin).href];
    } catch {
      return [filterPath];
    }
  }
  const page = itemUrl(d, base);
  const out: string[] = [];
  if (kind === 'item') {
    const doi = bareDoi(d);
    out.push(safeExternalUrl(d.url_s) || (doi ? `https://doi.org/${doi}` : ''), page);
  } else {
    out.push(page);
    if ((kind === 'podcast' || kind === 'video' || kind === 'chronicle') && d.url_s) {
      out.push(safeExternalUrl(d.url_s));
    }
  }
  return Array.from(new Set(out.filter((s) => s !== '')));
}

/** Primary creators (the "author" line), by corpus kind. */
function creators(d: Doc, kind: CardKind): string[] {
  switch (kind) {
    case 'publication':
      return d.author_ss ?? [];
    case 'item':
      return d.creator_ss ?? [];
    case 'podcast':
      return d.host_ss ?? [];
    case 'video':
      return d.speaker_ss ?? [];
    case 'chronicle':
      return [
        ...(d.author_ss ?? []),
        ...(d.artist_ss ?? []),
        ...(d.photographer_ss ?? []),
        ...(d.speaker_ss ?? []),
      ];
    case 'project':
      return d.pi_ss ?? [];
    default:
      return [];
  }
}

/**
 * Editors → RIS A2, BibTeX editor. Only publications have them: a podcast's
 * guests and a Chronicle's translators were written here once, and a
 * reference manager then listed them as the work's editors.
 */
function editors(d: Doc, kind: CardKind): string[] {
  return kind === 'publication' ? (d.editor_ss ?? []) : [];
}

/** Translators → RIS A4 (Zotero's translator), BibTeX translator (biblatex). */
function translators(d: Doc, kind: CardKind): string[] {
  return kind === 'chronicle' ? (d.translator_ss ?? []) : [];
}

/** Podcast guests: neither format has a field for them, so a labelled note. */
function guestNote(d: Doc, kind: CardKind): string {
  const guests = kind === 'podcast' ? (d.guest_ss ?? []).map(oneLine).filter(Boolean) : [];
  return guests.length > 0 ? `${withColon(t('export_guests_label'))} ${guests.join('; ')}` : '';
}

/** Container / venue: journal or book (publications), series, playlist. */
function container(d: Doc, kind: CardKind): string {
  if (kind === 'publication') return (d.container_ss?.[0] ?? '').trim();
  if (kind === 'podcast') return (d.series_s ?? '').trim();
  if (kind === 'video') return (videoPlaylists(d)[0]?.name ?? '').trim();
  return '';
}

/** Subject keywords, union across the corpora that carry any. */
function keywords(d: Doc): string[] {
  const all = [...(d.keyword_ss ?? []), ...(d.subject_ss ?? []), ...(d.tag_ss ?? [])];
  return Array.from(new Set(all.map((s) => s.trim()).filter((s) => s !== '')));
}

function year(d: Doc): string {
  if (d.year) return String(d.year);
  if (d.year_start) return String(d.year_start);
  return '';
}

/**
 * "185–209" → [start, end]; single page → [page, '']. A monograph's page
 * count ("370 pp.") is not a range: RIS has no field for it, so it yields
 * nothing rather than a start page of "370 pp.".
 */
function pageRange(d: Doc): [string, string] {
  const pages = pagesOf(d);
  if (pages === null || 'total' in pages) return ['', ''];
  const m = pages.range.split(/[–—-]/).map((s) => s.trim());
  return [m[0] ?? '', m[1] ?? ''];
}

/** Bare DOI (no resolver prefix) for the RIS DO / BibTeX doi fields. */
function bareDoi(d: Doc): string {
  return (d.doi_s ?? '').replace(/^https?:\/\/(dx\.)?doi\.org\//i, '').trim();
}

/**
 * Coarse publication class from the dcterms:type vocabulary (free-text, so
 * matched by substring rather than an exact map). Falls back to "article" when a
 * venue is present, else "other".
 */
type PubClass =
  'article' | 'chapter' | 'book' | 'thesis' | 'masters' | 'report' | 'conference' | 'other';
function pubClass(d: Doc, kind: CardKind): PubClass {
  const s = (d.type_s ?? '').toLowerCase();
  // "Book section" (Zotero's and EPub's name for a chapter) before `book`.
  if (/(chapter|chapitre|contribution|kapitel|book\s*section)/.test(s)) return 'chapter';
  // A master's or bachelor's thesis before the doctoral catch-all: AMIRA's
  // labels are "Master's thesis" and "Bachelor's thesis" beside "Doctoral
  // thesis" and "Habilitation", and all four used to export as @phdthesis.
  if (/(master|magister|diplom|bachelor|zulassungsarbeit|m[ée]moire)/.test(s)) return 'masters';
  if (/(thesis|dissertation|th[èe]se|phd|doctoral|habilitation)/.test(s)) return 'thesis';
  if (/(report|rapport|working\s*paper|preprint)/.test(s)) return 'report';
  if (/(conference|proceeding|communication|congr[èe]s|symposium)/.test(s)) return 'conference';
  // "Book review" is a review article, not a book — catch it before `book`.
  if (/(review|compte\s*rendu|rezension)/.test(s)) return 'article';
  if (/(book|monograph|livre|ouvrage|buch|edited\s*volume)/.test(s)) return 'book';
  if (/(article|journal|revue|essay|paper|aufsatz)/.test(s)) return 'article';
  return container(d, kind) ? 'article' : 'other';
}

// ─── Search-context helpers (recorded in the export header) ────────────────

/** Whether any facet filter is active. */
function hasFilters(filters: ActiveFilters): boolean {
  return Object.values(filters ?? {}).some((v) => v && v.length > 0);
}

/** Human-readable label for a year-range constraint, or '' when unbounded. */
function yearLabel(from: number | null, to: number | null): string {
  if (from != null && to != null) return from === to ? String(from) : `${from}–${to}`;
  if (from != null) return `≥ ${from}`;
  if (to != null) return `≤ ${to}`;
  return '';
}

/** Indented "Label: v1, v2" lines for each active filter, plus the year range. */
function filterLines(meta: ExportMeta): string[] {
  const lines: string[] = [];
  for (const [field, values] of Object.entries(meta.filters ?? {})) {
    if (!values || values.length === 0) continue;
    // A filter's name, as its chip shows it ("Project", not the "In" that
    // reads after "Matched in", nor a raw project_id_s).
    const label = meta.facetLabels?.[field] ?? filterFieldLabel(field);
    lines.push(`  ${label}: ${values.join(', ')}`);
  }
  const yr = yearLabel(meta.yearFrom, meta.yearTo);
  if (yr) lines.push(`  ${t('year_label')}: ${yr}`);
  return lines;
}

// ─── Plain text ──────────────────────────────────────────────────────────

function toTxt(docs: Doc[], meta: ExportMeta, kind: CardKind, base: string): string {
  const origin = typeof window !== 'undefined' ? window.location.origin : '';
  const lines: string[] = [
    `DRE Search${origin ? ' — ' + origin : ''}`,
    meta.query ? `${t('export_query_label')}: ${meta.query}` : t('export_browse_label'),
  ];
  const fl = filterLines(meta);
  if (fl.length > 0) {
    lines.push(`${t('export_filters_label')}:`, ...fl);
  }
  lines.push(`${t('export_count_label')}: ${docs.length} / ${meta.found}`, '');
  for (const d of docs) {
    const parts: string[] = [];
    const authors = creators(d, kind).join(', ');
    const y = year(d);
    parts.push(`${authors ? authors + ' ' : ''}${y ? `(${y})` : ''}`.trim());
    parts.push(d.title ?? '');
    const cont = container(d, kind);
    if (cont) {
      const vol = (d.volume_s ?? '').trim();
      const iss = (d.issue_s ?? '').trim();
      const volIss = vol && iss ? `${vol}(${iss})` : vol || (iss ? `(${iss})` : '');
      const pages = (d.pages_s ?? '').trim();
      parts.push([cont, volIss, pages].filter(Boolean).join(', '));
    }
    if (d.type_s) {
      parts.push(`[${d.type_s}]`);
    }
    const url = links(d, kind, base)[0];
    if (url) parts.push(url);
    // One record per line: a newline inside a title or venue would otherwise
    // start a line that reads as a forged record ("- …") of its own.
    lines.push('- ' + parts.filter(Boolean).map(oneLine).join('. '));
  }
  return lines.join('\n') + '\n';
}

// ─── JSON ────────────────────────────────────────────────────────────────

function toJson(docs: Doc[], meta: ExportMeta): string {
  return JSON.stringify(
    {
      source: 'DRE Search',
      site: typeof window !== 'undefined' ? window.location.origin : null,
      exported_at: new Date().toISOString(),
      query: meta.query || null,
      filters: hasFilters(meta.filters) ? meta.filters : null,
      year_from: meta.yearFrom ?? null,
      year_to: meta.yearTo ?? null,
      total_found: meta.found,
      exported: docs.length,
      results: docs,
    },
    null,
    2,
  );
}

// ─── RIS ─────────────────────────────────────────────────────────────────

const RIS_PUB_TYPES: Record<PubClass, string> = {
  article: 'JOUR',
  chapter: 'CHAP',
  book: 'BOOK',
  thesis: 'THES',
  masters: 'THES',
  report: 'RPRT',
  conference: 'CONF',
  other: 'GEN',
};

/** Research-item dcterms:type → RIS TY (the primary-source media kinds). */
const RIS_ITEM_TYPES: Record<string, string> = {
  manuscript: 'MANSCPT',
  image: 'FIGURE',
  audio: 'SOUND',
  'moving image': 'VIDEO',
  dataset: 'DATA',
  cartographic: 'MAP',
};

/** Cluster Chronicles type (from the resource class) → RIS TY; essays, poems and events are GEN. */
const RIS_CHRONICLE_TYPES: Record<string, string> = {
  Image: 'FIGURE',
  Video: 'VIDEO',
};

function risType(d: Doc, kind: CardKind): string {
  if (kind === 'publication') return RIS_PUB_TYPES[pubClass(d, kind)];
  if (kind === 'item') return RIS_ITEM_TYPES[(d.type_s ?? '').toLowerCase()] ?? 'GEN';
  if (kind === 'podcast') return 'SOUND';
  if (kind === 'video') return 'VIDEO';
  if (kind === 'chronicle') return RIS_CHRONICLE_TYPES[d.type_s ?? ''] ?? 'GEN';
  return 'GEN';
}

function toRis(docs: Doc[], kind: CardKind, base: string): string {
  const out: string[] = [];
  for (const d of docs) {
    const tag = (name: string, value: string | undefined | null): void => {
      const v = (value ?? '').replace(/[\r\n]+/g, ' ').trim();
      if (v !== '') out.push(`${name}  - ${v}`);
    };
    out.push(`TY  - ${risType(d, kind)}`);
    tag('TI', d.title);
    for (const a of creators(d, kind)) tag('AU', a);
    for (const e of editors(d, kind)) tag('A2', e);
    for (const tr of translators(d, kind)) tag('A4', tr);
    // The degree, which THES alone does not say ("Habilitation").
    if (risType(d, kind) === 'THES') tag('M3', d.type_s);
    tag('T2', container(d, kind));
    // For chapters the container is the book, so the publisher still goes to PB.
    if (kind === 'publication' && pubClass(d, kind) !== 'article') {
      tag('PB', d.publisher_ss?.[0]);
    }
    tag('VL', d.volume_s);
    tag('IS', d.issue_s);
    const [sp, ep] = pageRange(d);
    tag('SP', sp);
    tag('EP', ep);
    tag('PY', year(d));
    tag('DA', d.date_s);
    tag('LA', d.language_ss?.[0]);
    for (const kw of keywords(d)) tag('KW', kw);
    tag('AB', d.abstract ?? d.description);
    tag('DO', bareDoi(d));
    for (const url of links(d, kind, base)) tag('UR', url);
    tag('N1', guestNote(d, kind));
    tag('ID', d.id);
    out.push('ER  - ', '');
  }
  return out.join('\r\n');
}

// ─── BibTeX ──────────────────────────────────────────────────────────────

const BIBTEX_PUB_TYPES: Record<PubClass, string> = {
  article: 'article',
  chapter: 'incollection',
  book: 'book',
  // A bachelor's thesis has no type of its own in BibTeX: @mastersthesis
  // with `type` naming the degree is the standard styles' way to say so, as
  // @phdthesis with `type` is for a habilitation (see toBibtex).
  thesis: 'phdthesis',
  masters: 'mastersthesis',
  report: 'techreport',
  conference: 'inproceedings',
  other: 'misc',
};

function bibtexType(d: Doc, kind: CardKind): string {
  return kind === 'publication' ? BIBTEX_PUB_TYPES[pubClass(d, kind)] : 'misc';
}

/** Minimal BibTeX escaping for the DRE value space. */
function bib(value: string): string {
  return (
    value
      // One pass: backslashes and braces are dropped, TeX specials escaped.
      .replace(/[\\{}&%#_$^~]/g, (c) => {
        if ('\\{}'.includes(c)) return ' ';
        if (c === '~') return '\\textasciitilde{}';
        // \^ alone is an accent on whatever follows it.
        return c === '^' ? '\\^{}' : '\\' + c;
      })
      .replace(/\s+/g, ' ')
      .trim()
  );
}

/**
 * A BibTeX name list. BibTeX splits names on a top-level "and" and reads one
 * without a comma as "First Last", so a corporate creator ("Ministry of
 * Health and Public Hygiene") became two people. People are stored
 * "Surname, Forename"; a name with no comma, or one holding an "and" of its
 * own ("Institute for Peace, Security and Development"), is kept whole in
 * braces.
 */
function bibNames(names: string[]): string {
  return names
    .map((name) => bib(oneLine(name)))
    .filter((name) => name !== '')
    .map((name) => (name.includes(',') && !/\sand\s/i.test(name) ? name : `{${name}}`))
    .join(' and ');
}

/**
 * Verbatim fields (biblatex reads doi and url literally): TeX escapes would
 * end up inside the identifier (`10.1000/abc\_def`), so only what could break
 * the braces or the field is dropped.
 */
function bibVerbatim(value: string): string {
  return value.replace(/[{}\s\\]/g, '').trim();
}

/** Collapse line breaks so a value cannot span (and forge) lines. */
function oneLine(value: string): string {
  return value.replace(/[\r\n\u2028\u2029]+/g, ' ').trim();
}

function toBibtex(docs: Doc[], kind: CardKind, base: string): string {
  const entries: string[] = [];
  for (const d of docs) {
    const type = bibtexType(d, kind);
    const cls = kind === 'publication' ? pubClass(d, kind) : 'other';
    const fields: Array<[string, string]> = [];
    const add = (name: string, value: string | undefined | null): void => {
      const v = (value ?? '').trim();
      if (v !== '') fields.push([name, name === 'doi' || name === 'url' ? bibVerbatim(v) : bib(v)]);
    };
    // Already escaped by bibNames(), which adds the braces bib() would drop.
    const addNames = (name: string, names: string[]): void => {
      const v = bibNames(names);
      if (v !== '') fields.push([name, v]);
    };

    add('title', d.title);
    addNames('author', creators(d, kind));
    addNames('editor', editors(d, kind));
    addNames('translator', translators(d, kind));
    add('year', year(d));

    const cont = container(d, kind);
    if (type === 'article') {
      add('journal', cont);
      add('volume', d.volume_s);
      add('number', d.issue_s);
    } else if (type === 'incollection' || type === 'inproceedings') {
      // A conference paper's container is its proceedings volume.
      add('booktitle', cont);
      add('publisher', d.publisher_ss?.[0]);
    } else if (type === 'phdthesis' || type === 'mastersthesis') {
      add('school', d.publisher_ss?.[0]);
      // The degree as AMIRA records it: standard styles print `type` in
      // place of "PhD thesis" / "Master's thesis", so a habilitation or a
      // bachelor's thesis is not cited as the other degree.
      add('type', d.type_s);
    } else if (type === 'techreport') {
      add('institution', d.publisher_ss?.[0]);
    } else if (type === 'book') {
      add('publisher', d.publisher_ss?.[0]);
    } else if (cont) {
      add('howpublished', cont);
    }

    const pages = pagesOf(d);
    if (pages !== null && 'range' in pages) add('pages', pages.range.replace(/[–—]/g, '--'));
    else if (pages !== null) add('pagetotal', pages.total);
    add('language', d.language_ss?.[0]);
    add('keywords', keywords(d).join(', '));
    add('doi', bareDoi(d));
    const all = links(d, kind, base);
    add('url', all[0]);
    add(
      'note',
      [
        all.length > 1 ? `${withColon(t('export_available_label'))} ${all[1]}` : '',
        guestNote(d, kind),
      ]
        .filter(Boolean)
        .join('. '),
    );
    if (cls === 'other' && d.type_s) add('type', d.type_s);

    const key = `dre${d.id}`;
    const body = fields.map(([n, v]) => `  ${n} = {${v}}`).join(',\n');
    entries.push(`@${type}{${key},\n${body}\n}`);
  }
  return entries.join('\n\n') + '\n';
}
