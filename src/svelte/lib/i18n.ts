/** Locale-aware UI dictionary. Deployments may inject translated key/value
 * overrides as `window.dreSearchTranslations` before the deferred bundle runs. */

const ENGLISH_STRINGS: Record<string, string> = {
  search_placeholder: 'Search research items…',
  search_placeholder_project: 'Search research projects…',
  search_placeholder_publication: 'Search publications…',
  search_placeholder_podcast: 'Search podcasts…',
  search_placeholder_video: 'Search YouTube videos…',
  search_placeholder_chronicle: 'Search the Cluster Chronicles…',
  search_placeholder_person: 'Search people…',
  search_placeholder_section: 'Search research sections…',
  search_placeholder_organisation: 'Search organisations…',
  search_placeholder_term: 'Search terms…',
  search_placeholder_value: 'Search names…',
  clear_search: 'Clear search',

  facet_search_failed: 'Could not load facet values. Edit your search to retry.',
  filters: 'Filters',
  remove_filter: 'Remove filter {label}: {value}',
  add_filter: 'Filter by {label}: {value}',
  // A label standing before its value: French sets a no-break space before the colon.
  label_colon: '{label}:',
  search_to_see_options: 'No filter options for the current results.',
  facet_search_placeholder: 'Search {label}…',
  facet_no_matches: 'No matches',
  show_filters: 'Filters',
  hide_filters: 'Hide filters',
  search_scope: 'Search',

  sort_label: 'Sort',
  sort_relevance: 'Relevance',
  sort_title: 'Title (A–Z)',

  // Shared wording: DRE-theme docs/DESIGN-INTEGRATION.md, "Wording glossary".
  loading: 'Loading…',
  try_again: 'Try again',
  copied: 'Copied',
  copy_failed: 'Could not copy',
  search_results: 'Search results',
  skip_to_results: 'Skip to results',
  open_record: 'Open {name}',
  cite: 'Cite',
  copy_bibtex: 'Copy BibTeX',
  copy_ris: 'Copy RIS',
  download_ris: 'Download .ris',
  result_one: 'result',
  result_other: 'results',
  pagination: 'Pagination',
  previous_page: 'Previous page',
  next_page: 'Next page',
  view_label: 'View as',
  view_list: 'List',
  view_gallery: 'Grid',
  view_map: 'Map',
  result_actions: 'Share and export',
  copy_link: 'Copy link',
  recent_searches: 'Recent searches',
  forget_search: 'Remove from recent searches',
  popular_searches: 'Popular searches',

  // Result export menu.
  export: 'Export',
  exporting: 'Exporting…',
  export_results: 'Export results',
  export_filters_label: 'Filters',
  export_txt: 'Plain text (.txt)',
  export_json: 'JSON (.json)',
  export_ris: 'RIS — Zotero, EndNote (.ris)',
  export_bibtex: 'BibTeX (.bib)',
  export_limit: 'Exports the first {n} results of the current set.',
  export_empty: 'No results to export.',
  export_failed: 'The export could not be completed.',
  // Headers inside the exported .txt file.
  export_query_label: 'Search',
  export_browse_label: 'Browse (no query)',
  export_count_label: 'Exported results',
  // A podcast's guests, as a note in RIS and BibTeX (neither has a field).
  export_guests_label: 'Guests',
  // A second address of the same record, as a note in BibTeX.
  export_available_label: 'Available at',

  no_results_title: 'No records match that search.',
  try_removing_filter: 'Try removing a filter or broadening your search.',
  clear_all_filters: 'Clear all filters',
  try_broader_query: 'Try a different or broader search term.',
  corpus_empty: 'Nothing to show yet.',
  did_you_mean: 'Did you mean “{q}”?',

  search_unavailable: 'Search is temporarily unavailable.',
  mount_failed: 'Search could not be loaded.',
  reload_page: 'Reload the page',
  search_unavailable_hint: 'The search service is not reachable right now.',
  map_label: 'Map of matching locations',
  map_empty: 'No matching locations have coordinates.',
  map_error: 'The map could not be loaded.',
  map_capped: 'The map shows the first 1,000 matching locations.',
  map_coverage: '{mapped} of {found} matching locations have coordinates.',
  map_list: 'List the {n} mapped places',
  // MapLibre's own control labels and gesture hints (see mapLocale()).
  map_zoom_in: 'Zoom in',
  map_zoom_out: 'Zoom out',
  map_reset_bearing: 'Reset bearing to north',
  map_fullscreen: 'Fullscreen',
  map_fullscreen_exit: 'Exit fullscreen',
  map_toggle_attribution: 'Toggle attribution',
  map_close_popup: 'Close popup',
  map_gesture_windows: 'Use Ctrl + scroll to zoom the map',
  map_gesture_mac: 'Use ⌘ + scroll to zoom the map',
  map_gesture_mobile: 'Use two fingers to move the map',

  // Federated header bar + results page.
  search_all_placeholder: 'Search everything…',
  see_all_results: 'See all results for “{q}”',
  result_types: 'Result types',
  all_results: 'All',
  all_no_facets: 'Open a corpus tab to filter these merged results.',
  results_partial: 'Some result types are being updated and are missing from this list.',

  untitled: 'Untitled',
  suggestions: 'Suggestions',

  // Match highlighting — prefix for matches in a field the card doesn't show.
  matched_in: 'Matched in',
  // A match in a private full text: one short excerpt, never the text itself.
  matched_restricted: 'Matched in restricted full text',
  restricted_note: 'The complete text is not publicly accessible.',
  field_title: 'Title',
  field_abstract: 'Abstract',
  field_description: 'Description',
  field_subject: 'Subject',
  field_tag: 'Tag',
  field_author: 'Author',
  field_editor: 'Editor',
  field_contributor: 'Contributor',
  field_container: 'In',
  field_venue: 'Journal / Book',
  field_publisher: 'Publisher',
  field_keyword: 'Keyword',
  field_host: 'Host',
  field_guest: 'Guest',
  field_engineer: 'Sound engineer',
  field_series: 'Series',
  field_speaker: 'Speaker',
  field_playlist: 'Playlist',
  field_transcript: 'Transcript',
  field_alternative: 'Translated title',
  field_place: 'Place',
  field_fulltext: 'Full text',
  field_restricted_text: 'Restricted full text',
  field_pi: 'Principal investigator',
  field_member: 'Member',
  field_institution: 'Institution',
  field_section: 'Research section',
  field_people: 'Associated people',
  field_spokesperson: 'Spokesperson',
  field_affiliation: 'Affiliation',
  field_other_name: 'Other name',
  field_role: 'Role',
  field_language: 'Language',
  field_origin: 'Place of origin',
  field_provenance: 'Current location',
  field_project: 'Project',
  field_type: 'Type',
  field_phase: 'Phase',

  // Research-item card.
  origin_label: 'Place of origin',
  current_location_label: 'Current location',
  language_label: 'Language',

  // Year range slider.
  year_label: 'Year',
  year_from: 'From',
  year_to: 'To',

  // Project card.
  pi_label: 'PI',
  research_items_one: '{n} research item',
  research_items_other: '{n} research items',

  // Publication card.
  in_prefix: 'In:',
  show_all_names: 'Show all {n}',
  show_fewer: 'Show fewer',
  ed_short: 'ed.',
  eds_short: 'eds.',
  vol_short: 'vol.',
  no_short: 'no.',
  pp_short: 'pp.',
  doi_label: 'DOI',
  fulltext_link: 'Full text',

  // Reconciled identifiers (ORCID, Wikidata, GND…) on entity cards.
  identifiers_label: 'Identifiers in other registers',

  // Podcast card.
  episode_label: 'Episode {n}',
  host_label: 'Host',
  guest_label: 'Guest',
  engineer_label: 'Sound engineer',
  listen_label: 'Listen',
  transcript_label: 'Transcript',

  // YouTube-video card.
  speaker_label: 'Speaker',
  watch_label: 'Watch',

  // Cluster Chronicles card.
  chronicle_number: 'No. {n}',
  role_author: 'Author',
  role_photographer: 'Photographer',
  role_artist: 'Artist',
  role_translator: 'Translator',
  role_moderator: 'Moderator',
  role_curator: 'Curator',
  role_depicted: 'Pictured',
  place_label: 'Place',
  chronicle_source_label: 'Cluster website',

  // Person & value cards.
  publications_one: '{n} publication',
  publications_other: '{n} publications',
  chronicles_one: '{n} chronicle',
  chronicles_other: '{n} chronicles',
  records_one: '{n} record',
  records_other: '{n} records',

  // Research-section card.
  pis_label: 'PIs',
  spokesperson_label: 'Spokesperson',
  members_one: '{n} member',
  members_other: '{n} members',
  projects_one: '{n} project',
  projects_other: '{n} projects',

  // Organisation card.
  people_one: '{n} person',
  people_other: '{n} people',
  association_counts: 'Associations: {values}',
};

declare global {
  interface Window {
    dreSearchTranslations?: Record<string, string>;
  }
}

/**
 * A BCP 47 tag Intl accepts. A host page may write a POSIX locale (`de_DE`,
 * as Omeka stores it) or nothing usable into <html lang>; Intl throws a
 * RangeError on those, which at module load would stop every block mounting.
 */
export function intlLocale(raw: string): string {
  const tag = raw.trim().replace(/_/g, '-');
  if (tag === '') return 'en';
  try {
    return Intl.getCanonicalLocales(tag)[0] ?? 'en';
  } catch {
    return 'en';
  }
}

let locale = intlLocale(typeof document !== 'undefined' ? document.documentElement.lang : '');
let strings: Record<string, string> = {
  ...ENGLISH_STRINGS,
  ...(typeof window !== 'undefined' ? window.dreSearchTranslations : {}),
};
let numberFormatter = new Intl.NumberFormat(locale);
let pluralRules = new Intl.PluralRules(locale);

export function configureI18n(nextLocale: string, overrides: Record<string, string> = {}): void {
  locale = intlLocale(nextLocale);
  strings = { ...ENGLISH_STRINGS, ...overrides };
  numberFormatter = new Intl.NumberFormat(locale);
  pluralRules = new Intl.PluralRules(locale);
}

export function formatNumber(value: number): string {
  return numberFormatter.format(value);
}

/** Format ISO-like year/month/day values without applying the browser timezone. */
export function formatDate(raw: string | undefined): string {
  if (!raw) return '';
  const ymd = /^(\d{4})-(\d{2})-(\d{2})/.exec(raw);
  if (ymd) {
    const date = new Date(Date.UTC(Number(ymd[1]), Number(ymd[2]) - 1, Number(ymd[3])));
    return new Intl.DateTimeFormat(locale, {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      timeZone: 'UTC',
    }).format(date);
  }
  const ym = /^(\d{4})-(\d{2})/.exec(raw);
  if (ym) {
    const date = new Date(Date.UTC(Number(ym[1]), Number(ym[2]) - 1, 1));
    return new Intl.DateTimeFormat(locale, {
      month: 'short',
      year: 'numeric',
      timeZone: 'UTC',
    }).format(date);
  }
  const year = /^(\d{4})/.exec(raw);
  return year?.[1] ?? raw;
}

/**
 * Friendly label for a searchable/filterable field, by its Typesense field name.
 * Used for the "Matched in" line and as a fallback label for active-filter chips
 * whose field isn't a sidebar facet (e.g. an author clicked on a result card).
 */
const MATCH_FIELD_KEYS: Record<string, string> = {
  title: 'field_title',
  abstract: 'field_abstract',
  description: 'field_description',
  subject_ss: 'field_subject',
  tag_ss: 'field_tag',
  creator_ss: 'field_author',
  author_ss: 'field_author',
  editor_ss: 'field_editor',
  contributor_ss: 'field_contributor',
  container_ss: 'field_container',
  publisher_ss: 'field_publisher',
  keyword_ss: 'field_keyword',
  host_ss: 'field_host',
  guest_ss: 'field_guest',
  engineer_ss: 'field_engineer',
  series_s: 'field_series',
  speaker_ss: 'field_speaker',
  playlist_s: 'field_playlist',
  transcript: 'field_transcript',
  content: 'field_fulltext',
  alternative_s: 'field_alternative',
  place_ss: 'field_place',
  fulltext: 'field_fulltext',
  restricted_text: 'field_restricted_text',
  pi_ss: 'field_pi',
  member_ss: 'field_member',
  institution_ss: 'field_institution',
  section_ss: 'field_section',
  people_ss: 'field_people',
  spokesperson_ss: 'field_spokesperson',
  affiliation_ss: 'field_affiliation',
  alternative_ss: 'field_other_name',
  roles_ss: 'field_role',
  language_ss: 'field_language',
  origin_ss: 'field_origin',
  provenance_ss: 'field_provenance',
  project_s: 'field_project',
  type_s: 'field_type',
  phase_s: 'field_phase',
  phase_ss: 'field_phase',
};

export function matchFieldLabel(field: string): string {
  const key = MATCH_FIELD_KEYS[field];
  return key ? t(key) : field;
}

/**
 * A field's name where it labels a FILTER (an active-filter chip, a card value's
 * toggle) and the corpus gives the field no facet label of its own. The
 * "Matched in" names are written to follow "Matched in"; a few read wrong in
 * front of a value ("Filter by In: …"), so those have a filter name here.
 */
const FILTER_FIELD_KEYS: Record<string, string> = {
  container_ss: 'field_venue',
  // The project's item id, a link's stable key for project_s (#45).
  project_id_s: 'field_project',
};

export function filterFieldLabel(field: string): string {
  const key = FILTER_FIELD_KEYS[field];
  return key ? t(key) : matchFieldLabel(field);
}

export function t(key: string, vars?: Record<string, string | number>): string {
  let str = strings[key] ?? key;
  if (vars) {
    for (const [name, value] of Object.entries(vars)) {
      str = str.replaceAll(`{${name}}`, String(value));
    }
  }
  return str;
}

/**
 * `${base}_one` or `${base}_other`, chosen by the PAGE locale's plural rules,
 * never by `n === 1`: French says "0 résultat" and "1,5 heure", English
 * "0 results". Languages with more categories (Arabic, Polish…) fall back to
 * `_other` for every count that is not `one`, as the server's translations do.
 */
function plural(base: string, n: number, vars?: Record<string, string | number>): string {
  return t(`${base}_${pluralRules.select(n) === 'one' ? 'one' : 'other'}`, vars);
}

/** A label before its value, with the page language's colon ("Type:", « Type : »). */
export function withColon(label: string): string {
  return t('label_colon', { label });
}

/** "result" or "results" for `n`, without the number (the summary bolds it apart). */
export function resultWord(n: number): string {
  return plural('result', n);
}

/** "{n} results", the count the live region reads. */
export function resultCount(n: number): string {
  return `${formatNumber(n)} ${resultWord(n)}`;
}

/** Pluralised "{n} research items". */
export function researchItemsLabel(n: number): string {
  return plural('research_items', n, { n: formatNumber(n) });
}

/** Pluralised "{n} publications". */
export function publicationsLabel(n: number): string {
  return plural('publications', n, { n: formatNumber(n) });
}

/** Pluralised "{n} chronicles" (Cluster Chronicles works). */
export function chroniclesLabel(n: number): string {
  return plural('chronicles', n, { n: formatNumber(n) });
}

/** Pluralised "{n} records". */
export function recordsLabel(n: number): string {
  return plural('records', n, { n: formatNumber(n) });
}

/** Pluralised "{n} members". */
export function membersLabel(n: number): string {
  return plural('members', n, { n: formatNumber(n) });
}

/** Pluralised "{n} projects". */
export function projectsLabel(n: number): string {
  return plural('projects', n, { n: formatNumber(n) });
}

/** Pluralised "{n} people". */
export function peopleLabel(n: number): string {
  return plural('people', n, { n: formatNumber(n) });
}
