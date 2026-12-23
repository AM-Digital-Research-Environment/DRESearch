import { readFileSync } from 'node:fs';
import { extname, join, normalize } from 'node:path';
import type { Page, Route } from '@playwright/test';
// @ts-expect-error — a plain-JS Node module with no type declarations.
import { parsePo } from '../../scripts/lib/po.mjs';

/**
 * A static stand-in for an Omeka page carrying a DRE Search surface: the shell
 * markup the PHP templates render (view/common/block-layout/
 * dre-search-block.phtml, src/View/Helper/FederatedSearch.php), the BUILT
 * bundle from asset/dist, the theme's tokens, and stubbed JSON for every API
 * endpoint (shapes from src/svelte/lib/types.ts). Everything is served through
 * page.route(), so the tests need no server.
 */

const ROOT = join(import.meta.dirname, '..', '..');

const MIME: Record<string, string> = {
  '.js': 'text/javascript',
  '.css': 'text/css',
  '.json': 'application/json',
  '.html': 'text/html',
};

/**
 * The theme's tokens as CSS, generated from the table vendored from DRE-theme
 * (scripts/lib/dre-tokens-fallback.json): light on :root, dark under the
 * resolved [data-theme="dark"] the theme writes to <html> and <body>.
 */
function tokenCss(): string {
  const table = JSON.parse(
    readFileSync(join(ROOT, 'scripts', 'lib', 'dre-tokens-fallback.json'), 'utf8'),
  ) as Record<string, Record<string, string>>;
  const block = (values: Record<string, string> = {}): string =>
    Object.entries(values)
      .map(([name, value]) => `${name}: ${value};`)
      .join('\n');
  return `:root { ${block(table.shared)}\n${block(table.light)} }
[data-theme="dark"] { ${block(table.dark)} }
body { margin: 0; padding: 1rem; background: var(--background); color: var(--ink);
  font-family: system-ui, sans-serif; }`;
}

interface PoEntry {
  msgid: string;
  msgstr: string[];
}

/** language/fr.po: what `translate()` answers in PHP on a French site. */
const FRENCH = new Map(
  (parsePo(readFileSync(join(ROOT, 'language', 'fr.po'), 'utf8')) as PoEntry[]).map((entry) => [
    entry.msgid,
    entry.msgstr[0] ?? '',
  ]),
);

/** The French of an interface string; a test that names one must find it. */
export function french(english: string): string {
  const text = FRENCH.get(english);
  if (!text) throw new Error(`language/fr.po has no "${english}"`);
  return text;
}

/** The client's strings in French, as src/View/ClientStrings.php prints them. */
function frenchClientStrings(): string {
  const table = JSON.parse(
    readFileSync(join(ROOT, 'data', 'client-strings.json'), 'utf8'),
  ) as Record<string, string>;
  return JSON.stringify(
    Object.fromEntries(Object.entries(table).map(([key, text]) => [key, french(text)])),
  );
}

/** A bootstrap or response with its labels, and nothing else, in French. */
function withFrenchLabels(value: unknown, key = ''): unknown {
  if (typeof value === 'string')
    return key === 'label' || key === '_profile_label' ? french(value) : value;
  if (Array.isArray(value)) return value.map((item) => withFrenchLabels(item));
  if (value && typeof value === 'object')
    return Object.fromEntries(
      Object.entries(value).map(([name, item]) => [
        name,
        withFrenchLabels(item, key === 'facet_labels' ? 'label' : name),
      ]),
    );
  return value;
}

export interface Hit {
  id: string;
  title: string;
  [key: string]: unknown;
}

export const HITS: Hit[] = [
  {
    id: '101',
    title: 'Photograph of the Bayreuth market',
    type_s: 'Photograph',
    creator_ss: ['Madore, Frédérick'],
    project_s: 'Lived Religion in West Africa',
    year: 1932,
    abstract: 'A street scene recorded for the research collection.',
  },
  {
    id: '102',
    title: 'Interview recording, Lagos',
    type_s: 'Audio',
    creator_ss: ['Vierke, Clarissa'],
    year: 2014,
    abstract: 'An interview about Swahili poetry and its audiences.',
  },
];

const LONG_TITLE =
  'Learning from the margins: Qur’anic schooling, vernacular print and the making of Muslim publics in West Africa, 1890–1960';
const LONG_WORD =
  'Donaudampfschifffahrtselektrizitätenhauptbetriebswerkbauunterbeamtengesellschaft';
const crowd = (n: number): string[] =>
  Array.from({ length: n }, (_, i) => `Surname-Doublebarrelled ${i + 1}, Forename`);

/**
 * One record per card kind with everything that has overflowed a phone:
 * long titles, a word nothing can break, crowded bylines, every count and
 * link, and a match in a field the card shows in muted text.
 */
const WORST: Hit[] = [
  {
    _kind: 'item',
    type_s: 'Manuscript',
    creator_ss: crowd(40),
    project_s: LONG_TITLE,
    origin_ss: ['Bobo-Dioulasso', LONG_WORD],
    provenance_ss: ['Institut Fondamental d’Afrique Noire Cheikh Anta Diop'],
    language_ss: ['Arabic', 'French', 'Hausa'],
    year: 1932,
  },
  {
    _kind: 'project',
    pi_ss: crowd(6),
    section_ss: ['Affiliations', 'Arts and Aesthetics'],
    institution_ss: [LONG_TITLE],
    phase_ss: ['Phase 1', 'Phase 2'],
    year_start: 2019,
    year_end: 2025,
    item_count: 12345,
  },
  {
    _kind: 'publication',
    type_s: 'Journal Article',
    author_ss: crowd(120),
    editor_ss: crowd(12),
    container_ss: ['Journal of African Cultural Studies and Neighbouring Disciplines'],
    volume_s: '27',
    issue_s: '3',
    pages_s: '141–165',
    year: 2014,
    doi_s: 'https://doi.org/10.1163/15700666-12340000-a-very-long-suffix-of-the-publisher',
    has_fulltext: 'Yes',
    fulltext_url_s: 'https://epub.example.org/1',
    keyword_ss: ['Islam', LONG_WORD, 'print culture'],
    _highlights: {
      container_ss: ['Journal of \u{E000}African\u{E001} Cultural Studies'],
      keyword_ss: ['\u{E000}print\u{E001} culture'],
    },
  },
  {
    _kind: 'podcast',
    series_s: 'Cluster Conversations',
    series_id: '5',
    episode: 34,
    host_ss: crowd(3),
    guest_ss: crowd(5),
    engineer_ss: crowd(2),
    language_ss: ['English'],
    url_s: 'https://example.org/listen',
    date_s: '2026-01-28',
    has_transcript: true,
  },
  {
    _kind: 'video',
    playlist_s: ['Cinema Africa 2024/25', LONG_TITLE],
    playlist_ids: ['1', '2'],
    speaker_ss: crowd(4),
    url_s: 'https://example.org/watch',
    date_s: '2026-01-28',
    has_transcript: true,
  },
  {
    _kind: 'chronicle',
    type_s: 'Essay',
    alternative_s: LONG_TITLE,
    number: 12,
    author_ss: crowd(2),
    translator_ss: crowd(2),
    place_ss: ['Lagos', LONG_WORD],
    date_s: '2025-11-02',
  },
  {
    _kind: 'person',
    affiliation_ss: [LONG_TITLE],
    roles_ss: ['Author', 'Principal investigator', 'Contributor'],
    item_count: 1234,
    publication_count: 56,
    same_as_ss: ['https://orcid.org/0000-0003-0959-2092', 'https://www.wikidata.org/entity/Q1'],
  },
  {
    _kind: 'section',
    phase_s: 'Phase 1',
    pi_ss: crowd(8),
    member_count: 123,
    project_count: 45,
  },
  {
    _kind: 'organisation',
    type_s: 'Institution',
    roles_ss: ['Funder', 'Host institution'],
    people_count: 210,
    project_count: 33,
    item_count: 4567,
  },
  { _kind: 'term', type_s: 'Country', item_count: 1234, publication_count: 56, chronicle_count: 7 },
  {
    _kind: 'value',
    record_count: 12,
    filter_profile_s: 'research_items',
    filter_field_s: 'type_s',
  },
].map((doc, i) => ({
  id: String(900 + i),
  title: `${LONG_TITLE} ${LONG_WORD}`,
  _profile: 'research_items',
  _profile_label: 'Research items',
  abstract: `${LONG_TITLE}. ${LONG_WORD}.`,
  ...doc,
}));

/** The card kinds {@link WORST} covers; the test holds them against CARD_KINDS. */
export const WORST_KINDS = WORST.map((doc) => String(doc._kind));

const FACETS = [
  {
    field: 'type_s',
    label: 'Type',
    counts: [
      { value: 'Photograph', count: 1 },
      { value: 'Audio', count: 1 },
    ],
  },
];

export function searchResponse(hits: Hit[]) {
  return { available: true, found: hits.length, page: 1, hits, facets: FACETS };
}

const PROFILES = [
  {
    name: 'research_items',
    label: 'Research items',
    kind: 'item',
    date_mode: 'single',
    show_year: false,
    year_bounds: null,
    facets: ['type_s'],
    facet_labels: { type_s: 'Type' },
    default_sort: 'relevance',
    sort_options: [
      { value: 'relevance', label: 'Relevance' },
      { value: 'title', label: 'Title (A–Z)' },
    ],
    per_page: 20,
    views: ['list', 'gallery'],
  },
  {
    name: 'research_projects',
    label: 'Research projects',
    kind: 'project',
    date_mode: 'range',
    show_year: false,
    year_bounds: null,
    facets: [],
    facet_labels: {},
    default_sort: 'relevance',
    sort_options: [{ value: 'relevance', label: 'Relevance' }],
    per_page: 20,
  },
];

/**
 * AMIRA's longest labels, for a page in another language: every corpus tab the
 * results page has, and the facets and the sort whose French is longest.
 */
const LONG_FACETS = [
  { field: 'type_s', label: 'Type', values: ['Photograph', 'Audio'] },
  { field: 'digitisation_ss', label: 'Digitisation method', values: ['reformatted digital'] },
  { field: 'section_ss', label: 'Research section', values: ['Affiliations'] },
  { field: 'has_items', label: 'Has research items', values: ['Yes', 'No'] },
  { field: 'has_fulltext', label: 'Full text available', values: ['Yes'] },
].map(({ field, label, values }) => ({
  field,
  label,
  counts: values.map((value) => ({ value, count: 1234 })),
}));

const LONG_PROFILES = [
  ['research_items', 'Research items'],
  ['research_projects', 'Research projects'],
  ['research_publications', 'Publications'],
  ['research_podcasts', 'Podcasts'],
  ['research_videos', 'YouTube videos'],
  ['research_chronicles', 'Cluster Chronicles'],
  ['research_people', 'People'],
  ['research_sections', 'Research sections'],
  ['research_organisations', 'Organisations'],
  ['research_genres', 'Genres'],
  ['research_languages', 'Languages'],
  ['research_locations', 'Locations'],
  ['research_subjects', 'Subjects & tags'],
].map(([name, label]) => ({
  ...PROFILES[0]!,
  name,
  label,
  facets: LONG_FACETS.map((facet) => facet.field),
  facet_labels: Object.fromEntries(LONG_FACETS.map((facet) => [facet.field, facet.label])),
  default_sort: 'count',
  sort_options: [
    { value: 'count', label: 'Most research items' },
    { value: 'relevance', label: 'Relevance' },
  ],
}));

const ENDPOINTS = {
  facet: '/dre-search/api/facet',
  search: '/dre-search/api/search',
  export: '/dre-search/api/export',
  search_all: '/dre-search/api/search-all',
  union: '/dre-search/api/union',
  map: '/dre-search/api/map',
  suggest: '/dre-search/api/suggest',
  suggest_all: '/dre-search/api/suggest-all',
};

/** The year slider's bounds on the `year-block` surface. */
export const YEAR_BOUNDS = { min: 1900, max: 2020 };

function blockPage(title: string, year = false): string {
  const bootstrap = {
    block_id: 5,
    profile: 'research_items',
    card_kind: 'item',
    date_mode: 'single',
    show_year: year,
    year_bounds: year ? YEAR_BOUNDS : null,
    facets: ['type_s'],
    facet_labels: { type_s: 'Type' },
    default_sort: 'relevance',
    sort_options: PROFILES[0]!.sort_options,
    per_page: 20,
    views: PROFILES[0]!.views,
    item_url_base: '/s/site/item',
    endpoints: ENDPOINTS,
    initial_response: searchResponse(HITS),
    initial_query: '',
  };
  const heading = title
    ? `<section class="dre-search-block" aria-labelledby="dre-search-title-5">
  <h2 class="dre-search-block__title" id="dre-search-title-5">${title}</h2>`
    : `<section class="dre-search-block" aria-label="Search Research items">`;
  return `${heading}
  <div data-dre-search-root data-dre-block-id="5" data-dre-heading-level="${title ? 3 : 2}"
       class="dre-search-block__root" id="dre-search-root-5">
    <div class="dre-search-block__skeleton" aria-hidden="true"></div>
  </div>
  <script type="application/json" id="dre-search-state-5">${JSON.stringify(bootstrap)}</script>
</section>`;
}

/**
 * The item-page Project records block
 * (view/common/resource-page-block-layout/dre-search-project-records.phtml):
 * no block id, the project item as `scope_item`, and `r<item id>` as the
 * mount and state-script key.
 */
function projectRecordsPage(): string {
  const bootstrap = {
    block_id: null,
    scope_item: 1797,
    profile: 'research_items',
    card_kind: 'item',
    date_mode: 'single',
    show_year: false,
    year_bounds: null,
    facets: ['type_s'],
    facet_labels: { type_s: 'Type' },
    default_sort: 'relevance',
    sort_options: PROFILES[0]!.sort_options,
    per_page: 20,
    views: PROFILES[0]!.views,
    item_url_base: '/s/site/item',
    endpoints: ENDPOINTS,
    initial_response: searchResponse(HITS),
  };
  return `<h2 class="dre-search-project-records__heading" id="dre-search-title-r1797">Records of this project</h2>
<details class="dre-search-project-records dre-search-block" aria-labelledby="dre-search-title-r1797" open>
  <summary class="dre-search-project-records__head">
    <span class="dre-search-project-records__headwrap">
      <span class="dre-search-project-records__title">Records of this project</span>
      <span class="dre-search-project-records__count">2</span>
    </span>
    <span class="dre-search-project-records__chevron" aria-hidden="true"></span>
  </summary>
  <div class="dre-search-project-records__panel">
    <div data-dre-search-root data-dre-block-id="r1797" data-dre-heading-level="3"
         class="dre-search-block__root" id="dre-search-root-r1797">
      <div class="dre-search-block__skeleton" aria-hidden="true"></div>
    </div>
    <script type="application/json" id="dre-search-state-r1797">${JSON.stringify(bootstrap)}</script>
  </div>
</details>`;
}

function federatedPage(lang = 'en'): string {
  const page = {
    variant: 'federated',
    available: true,
    item_url_base: '/s/site/item',
    initial_query: '',
    default_profile: 'research_items',
    profiles: lang === 'fr' ? LONG_PROFILES : PROFILES,
    endpoints: ENDPOINTS,
  };
  const bootstrap = lang === 'fr' ? withFrenchLabels(page) : page;
  return `<section class="dre-federated-page">
  <div class="dre-federated" data-dre-federated-root data-dre-fed-id="main">
    <div class="dre-federated__skeleton" aria-hidden="true"><div class="dre-federated__skeleton-row"></div></div>
  </div>
  <noscript><p>Search requires JavaScript to be enabled.</p></noscript>
  <script type="application/json" id="dre-federated-state-main">${JSON.stringify(bootstrap)}</script>
</section>`;
}

/**
 * The theme header's federated search bars (src/View/Helper/SearchBar.php):
 * the in-flow desktop one and the collapsible one narrow screens get.
 */
function headerBars(): string {
  const bar = (id: string, collapsible: boolean): string => {
    const bootstrap = {
      variant: 'bar',
      available: true,
      item_url_base: '/s/site/item',
      results_url: '/search',
      placeholder: '',
      collapsible,
      endpoints: { suggest_all: ENDPOINTS.suggest_all },
    };
    return `<div data-dre-search-bar data-dre-bar-id="${id}"></div>
  <script type="application/json" id="dre-search-bar-state-${id}">${JSON.stringify(bootstrap)}</script>`;
  };
  return `<header>${bar('desktop', false)}${bar('mobile', true)}</header>`;
}

function shell(body: string, h1: string, header = '', lang = 'en'): string {
  return `<!doctype html>
<html lang="${lang}" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>${h1}</title>
  <link rel="stylesheet" href="/tokens.css">
  <link rel="stylesheet" href="/css/dre-search.css">
  <link rel="stylesheet" href="/dist/dre-search.css">
  ${lang === 'fr' ? `<script>window.dreSearchTranslations = ${frenchClientStrings()};</script>` : ''}
  <script type="module" src="/dist/dre-search.js"></script>
</head>
<body data-theme="light">
  ${header}
  <main>
    <h1>${h1}</h1>
    ${body}
  </main>
</body>
</html>`;
}

/** What the stubbed API should do; tests flip these between steps. */
export interface ApiStub {
  /** Answer this many search requests with HTTP 500 before recovering. */
  failSearches: number;
  /** Request bodies the search endpoint received, in order. */
  searches: Array<Record<string, unknown>>;
}

function json(route: Route, body: unknown, status = 200): Promise<void> {
  return route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
}

/**
 * Serve the fixture origin on `page` and return the API stub. `surface` picks
 * the page: a titled block, an untitled block, a block with the year slider,
 * or the federated results page, in English or (`federated-fr`) in French with
 * AMIRA's longest labels. `worst-cards` is the federated page whose merged list
 * holds one overfull record per card kind.
 */
export async function serve(
  page: Page,
  surface:
    | 'block'
    | 'titled-block'
    | 'year-block'
    | 'federated'
    | 'federated-fr'
    | 'worst-cards'
    | 'project-records'
    | 'header' = 'block',
): Promise<ApiStub> {
  const stub: ApiStub = { failSearches: 0, searches: [] };

  await page.route('**/*', async (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname;

    if (path === '/' || path === '/search') {
      const html =
        surface === 'federated' || surface === 'federated-fr' || surface === 'worst-cards'
          ? surface === 'federated-fr'
            ? shell(federatedPage('fr'), french('Search'), '', 'fr')
            : shell(federatedPage(), 'Search')
          : surface === 'project-records'
            ? shell(projectRecordsPage(), 'Muslim Youth in Kenya')
            : shell(
                blockPage(
                  surface === 'titled-block' ? 'Find research items' : '',
                  surface === 'year-block',
                ),
                'Collection',
                surface === 'header' ? headerBars() : '',
              );
      return route.fulfill({ contentType: 'text/html', body: html });
    }
    if (path === '/tokens.css') {
      return route.fulfill({ contentType: 'text/css', body: tokenCss() });
    }
    if (path.startsWith('/dist/') || path.startsWith('/css/')) {
      const file = normalize(join(ROOT, 'asset', path));
      if (!file.startsWith(join(ROOT, 'asset'))) return route.abort();
      return route.fulfill({
        contentType: MIME[extname(file)] ?? 'application/octet-stream',
        body: readFileSync(file),
      });
    }
    if (path.startsWith('/s/site/item/')) {
      return route.fulfill({
        contentType: 'text/html',
        body: '<!doctype html><title>Item</title>',
      });
    }

    const body = (route.request().postDataJSON() ?? {}) as Record<string, unknown>;
    switch (path) {
      case '/dre-search/api/search': {
        stub.searches.push(body);
        if (stub.failSearches > 0) {
          stub.failSearches--;
          return json(
            route,
            { error: { code: 'upstream', message: 'Typesense timed out', request_id: 'req-42' } },
            500,
          );
        }
        const q = String(body.q ?? '');
        const filters = (body.filters ?? {}) as Record<string, string[]>;
        let hits = q === 'nothing' ? [] : HITS;
        if (filters.type_s?.length)
          hits = hits.filter((h) => filters.type_s!.includes(String(h.type_s)));
        if (surface === 'federated-fr')
          return json(route, withFrenchLabels({ ...searchResponse(hits), facets: LONG_FACETS }));
        // 'many' finds more than one page (the same two hits), so the pager renders.
        if (q === 'many') return json(route, { ...searchResponse(hits), found: 45 });
        // 'mbira' matches only a restricted full text: one capped excerpt,
        // with an unbroken OCR run to test the line's wrapping.
        if (q === 'mbira') {
          const excerpt = `…the \u{E000}mbira\u{E001} was tuned before ${'x'.repeat(80)} the dance…`;
          const interview = HITS.find((h) => h.id === '102');
          if (!interview) throw new Error('The fixture lost its interview hit.');
          return json(
            route,
            searchResponse([{ ...interview, _highlights: { restricted_text: [excerpt] } }]),
          );
        }
        return json(route, searchResponse(hits));
      }
      case '/dre-search/api/suggest': {
        const q = url.searchParams.get('q') ?? '';
        const suggestions = HITS.filter((h) => h.title.toLowerCase().includes(q.toLowerCase())).map(
          (h) => ({ id: h.id, title: h.title, subtitle: String(h.year) }),
        );
        return json(route, { available: true, suggestions });
      }
      case '/dre-search/api/suggest-all': {
        const q = (url.searchParams.get('q') ?? '').toLowerCase();
        const suggestions = HITS.filter((h) => q !== '' && h.title.toLowerCase().includes(q)).map(
          (h) => ({ id: h.id, title: h.title, subtitle: String(h.year) }),
        );
        const groups = suggestions.length
          ? [{ profile: 'research_items', label: 'Research items', kind: 'item', suggestions }]
          : [];
        return json(route, { available: true, groups });
      }
      case '/dre-search/api/facet':
        return json(route, { available: true, counts: [] });
      case '/dre-search/api/search-all': {
        const profile = String(body.profile ?? 'research_items');
        const hits =
          profile === 'research_projects'
            ? [{ id: '201', title: 'Lived Religion in West Africa', pi_ss: ['Madore, Frédérick'] }]
            : HITS;
        if (surface === 'federated-fr') {
          const active = { ...searchResponse(HITS), facets: LONG_FACETS };
          const counts = Object.fromEntries(LONG_PROFILES.map(({ name }) => [name, 1234]));
          return json(route, withFrenchLabels({ available: true, counts, active }));
        }
        return json(route, {
          available: true,
          counts: { research_items: HITS.length, research_projects: 1 },
          active: searchResponse(hits),
        });
      }
      case '/dre-search/api/union':
        if (surface === 'worst-cards') return json(route, searchResponse(WORST));
        if (body.q === 'zzz') return json(route, searchResponse([]));
        return json(
          route,
          searchResponse([
            ...HITS.map((h) => ({
              ...h,
              _profile: 'research_items',
              _profile_label: 'Research items',
              _kind: 'item',
            })),
            // A publication, so the merged list carries a card with Cite.
            {
              id: '301',
              title: 'Swahili poetry and its audiences',
              author_ss: ['Vierke, Clarissa'],
              container_ss: ['Journal of African Cultural Studies'],
              year: 2014,
              _profile: 'research_publications',
              _profile_label: 'Publications',
              _kind: 'publication',
            },
          ]),
        );
      default:
        return route.fulfill({ status: 404, body: '' });
    }
  });

  return stub;
}
