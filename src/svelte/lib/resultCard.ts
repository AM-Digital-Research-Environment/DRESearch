import type { Doc, Suggestion } from './types';
import { firstMarked } from './highlight';
import { externalIds, type ExternalId } from './identifiers';
import {
  chroniclesLabel,
  membersLabel,
  peopleLabel,
  projectsLabel,
  publicationsLabel,
  researchItemsLabel,
  t,
} from './i18n';

/**
 * The fields a result card displays, derived from one indexed document.
 *
 * The RULES the cards follow — which highlight becomes the snippet, how a
 * publication's reference line is punctuated, which association counts show,
 * who leads a research section — used to be written inline in each card
 * component, reachable by a test only by mounting it. They are plain functions
 * of the document here (IwacSearch's lib/resultCard.ts is the model), covered
 * by tests/frontend/resultCard.test.ts. Each card keeps its markup, styles and
 * interactions, and calls these from `$derived`.
 */

/** The Omeka page of a record: `${itemUrlBase}/${id}`. */
export function recordUrl(itemUrlBase: string, id: string): string {
  return `${itemUrlBase}/${encodeURIComponent(id)}`;
}

/**
 * Where a value card leads: the site's search page on the source corpus,
 * filtered on the value (`?profile=…&f.{field}=…`, lib/urlState.ts), or null
 * for a document that names no source. The search page is a sibling of the
 * item pages under the site's base, wherever the router puts it:
 * `/s/{site}/item` → `/s/{site}/dre-search`, and on a site's own host
 * `https://{host}/item` → `https://{host}/dre-search`.
 */
export function valueSearchUrl(itemUrlBase: string, doc: Doc): string | null {
  const profile = doc.filter_profile_s;
  const field = doc.filter_field_s;
  if (!profile || !field || !doc.title) return null;
  const params = new URLSearchParams({ profile });
  params.set(`f.${field}`, doc.title);
  return `${itemUrlBase.replace(/\/item$/, '')}/dre-search?${params.toString()}`;
}

/**
 * Target URL for an autocomplete suggestion: a value corpus opens its source
 * corpus filtered on the value; every other corpus opens the record's own page.
 */
export function suggestionUrl(itemUrlBase: string, suggestion: Suggestion): string {
  if (suggestion.filter_profile && suggestion.filter_field && suggestion.title) {
    const params = new URLSearchParams({ profile: suggestion.filter_profile });
    params.set(`f.${suggestion.filter_field}`, suggestion.title);
    return `${itemUrlBase.replace(/\/item$/, '')}/dre-search?${params.toString()}`;
  }
  return recordUrl(itemUrlBase, suggestion.id);
}

/** The card's name: the title, or "Untitled" for a record without one. */
export function cardTitle(doc: Doc): string {
  return doc.title || t('untitled');
}

/** The title with its query match marked, or null to show the plain title. */
export function titleMarkup(doc: Doc): string | null {
  return doc._highlights?.title?.[0] ?? null;
}

/**
 * The first `limit` chip values, the ones the query matched (keys of
 * `marked`, from markedLookup()) first and otherwise in their stored order.
 * A card that caps its chips and leaves the field out of "Matched in" would
 * otherwise hide the very value a record was found by.
 */
export function cappedChips(
  values: string[],
  marked: Map<string, string>,
  limit: number,
): string[] {
  const hit = values.filter((v) => marked.has(v));
  const rest = values.filter((v) => !marked.has(v));
  return [...hit, ...rest].slice(0, limit);
}

/**
 * The body snippet: the first of `fields` that matched the query (centred on
 * the match), else the first of them that has text, shown plainly.
 */
export function cardSnippet(doc: Doc, fields: readonly ('abstract' | 'description')[]): string {
  const marked = firstMarked(doc, [...fields]);
  if (marked !== null) return marked;
  for (const field of fields) {
    const text = (doc[field] ?? '').trim();
    if (text) return text;
  }
  return '';
}

/** A project's run: "2019", or "2019 – 2025"; '' when it has no start. */
export function yearRange(start: number | undefined, end: number | undefined): string {
  if (start == null) return '';
  return end != null && end !== start ? `${start} – ${end}` : String(start);
}

/** A named contributor with a link to their own record when the index carries its id. */
export interface LinkedPerson {
  name: string;
  /** Their record's page, or null for a name the catalogue does not link. */
  href: string | null;
}

/**
 * A video's playlists with their item ids. An index built since 1.38.0 holds
 * lists (playlist_s, playlist_ids); one built before holds one playlist
 * (playlist_s as a string, playlist_id), and still renders until rebuilt.
 */
export function videoPlaylists(doc: Doc): { name: string; id: string | undefined }[] {
  if (Array.isArray(doc.playlist_s)) {
    return doc.playlist_s
      .map((name, i) => ({ name, id: doc.playlist_ids?.[i] || undefined }))
      .filter((p) => p.name.trim() !== '');
  }
  const name = (doc.playlist_s ?? '').trim();
  return name === '' ? [] : [{ name, id: doc.playlist_id }];
}

/**
 * Pair a list of names with its parallel id list ("" where the name is an
 * unlinked literal), as the podcast hosts and the video speakers are indexed.
 */
export function linkedPeople(
  itemUrlBase: string,
  names: readonly string[] | undefined,
  ids: readonly string[] | undefined,
): LinkedPerson[] {
  const idList = ids ?? [];
  return (names ?? []).map((name, i) => {
    const id = idList[i] ?? '';
    return { name, href: id ? recordUrl(itemUrlBase, id) : null };
  });
}

/** A count an authority card can show, in the order the card lists them. */
export type AssociationKind =
  'projects' | 'items' | 'publications' | 'chronicles' | 'people' | 'members';

const ASSOCIATIONS: Record<AssociationKind, (doc: Doc) => [number, (n: number) => string]> = {
  projects: (doc) => [doc.project_count ?? 0, projectsLabel],
  items: (doc) => [doc.item_count ?? 0, researchItemsLabel],
  publications: (doc) => [doc.publication_count ?? 0, publicationsLabel],
  chronicles: (doc) => [doc.chronicle_count ?? 0, chroniclesLabel],
  people: (doc) => [doc.people_count ?? 0, peopleLabel],
  members: (doc) => [doc.member_count ?? 0, membersLabel],
};

/** The pluralised association counts of `kinds`, leaving out the zero ones. */
export function associationCounts(doc: Doc, kinds: readonly AssociationKind[]): string[] {
  const out: string[] = [];
  for (const kind of kinds) {
    const [n, label] = ASSOCIATIONS[kind](doc);
    if (n > 0) out.push(label(n));
  }
  return out;
}

/**
 * Who leads a research section: its PIs (phase 1), else its spokesperson
 * (phase 2), with the line's label; null when neither is recorded.
 */
export function sectionLeaders(doc: Doc): { label: string; names: string[] } | null {
  const pis = doc.pi_ss ?? [];
  if (pis.length > 0) return { label: t('pis_label'), names: pis };
  const spokespeople = doc.spokesperson_ss ?? [];
  if (spokespeople.length > 0) return { label: t('spokesperson_label'), names: spokespeople };
  return null;
}

/** A trimmed type value, '' when there is none (the organisation and term tags). */
export function cardType(doc: Doc): string {
  return (doc.type_s ?? '').trim();
}

/**
 * A publication's reconciled identifiers, without its DOI: the DOI already
 * has its own link in the card's footer.
 */
export function publicationIds(doc: Doc): ExternalId[] {
  return externalIds(doc.same_as_ss ?? []).filter((ext) => ext.key !== 'doi');
}

/** The bibliographic reference line of a publication card, as its parts. */
export interface PublicationReference {
  /** The journal or book (the venue), or ''. */
  container: string;
  publisher: string;
  /** "vol. 4 (2), pp. 25–48", or ''. */
  metrics: string;
  /** What follows the venue: ", " before the metrics, ". " before a publisher, else ''. */
  sepAfterVenue: string;
  /** What follows the metrics before a publisher: ". ", or " " when they already end on a full stop. */
  sepAfterMetrics: string;
  /** No venue: the editors are the byline ("Ed. by …"). */
  editorsAsByline: boolean;
  /** A venue: the editors sit in the reference ("In: X (eds.), Venue"). */
  editorsInRef: boolean;
  /** "ed." or "eds." */
  editorsLabel: string;
  hasReference: boolean;
}

/**
 * What `pages_s` holds: a page range or a single page ("185–209", "12"), or a
 * monograph's page COUNT, which PublicationMapper writes "370 pp.". The card
 * and the exports (RIS SP/EP, BibTeX pages or pagetotal) read it through this
 * one rule, so a count is never cited as a start page.
 */
export function pagesOf(doc: Doc): { range: string } | { total: string } | null {
  const pages = (doc.pages_s ?? '').trim();
  if (pages === '') return null;
  const total = /^(\S+)\s+pp\.$/.exec(pages)?.[1];
  return total !== undefined ? { total } : { range: pages };
}

/**
 * Volume, issue and pages: "vol. 4 (2)", "vol. 4" or "no. 2", then "pp. 25–48".
 * A range takes the "pp." prefix; a monograph's page COUNT already reads
 * "370 pp." (PublicationMapper), and prefixing it gave "pp. 370 pp.".
 */
export function publicationMetrics(doc: Doc): string {
  const bits: string[] = [];
  const vol = doc.volume_s ?? '';
  const issue = doc.issue_s ?? '';
  if (vol && issue) bits.push(`${t('vol_short')} ${vol} (${issue})`);
  else if (vol) bits.push(`${t('vol_short')} ${vol}`);
  else if (issue) bits.push(`${t('no_short')} ${issue}`);
  const pages = pagesOf(doc);
  if (pages !== null) {
    bits.push(
      'total' in pages ? `${pages.total} ${t('pp_short')}` : `${t('pp_short')} ${pages.range}`,
    );
  }
  return bits.join(', ');
}

/**
 * The reference line's parts, separators included. Every part is optional, so
 * a separator is written only between two parts that exist — a stray ", " or
 * a doubled full stop reads as missing data. Separators are TRAILING (each ends
 * in its own space), so whitespace the template puts between the filter values
 * collapses into it instead of surfacing as a space before a comma.
 */
export function publicationReference(doc: Doc): PublicationReference {
  const editors = doc.editor_ss ?? [];
  const container = doc.container_ss?.[0] ?? '';
  const publisher = doc.publisher_ss?.[0] ?? '';
  const metrics = publicationMetrics(doc);
  const sepAfterVenue = !container ? '' : metrics ? ', ' : publisher ? '. ' : '';
  const sepAfterMetrics = metrics && publisher ? (metrics.endsWith('.') ? ' ' : '. ') : '';
  return {
    container,
    publisher,
    metrics,
    sepAfterVenue,
    sepAfterMetrics,
    editorsAsByline: editors.length > 0 && !container,
    editorsInRef: editors.length > 0 && container !== '',
    // A bibliographic abbreviation, not a count: "ed." for one editor, "eds." for more.
    editorsLabel: editors.length > 1 ? t('eds_short') : t('ed_short'),
    hasReference: Boolean(container || metrics || publisher),
  };
}
