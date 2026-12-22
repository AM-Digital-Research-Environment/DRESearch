/**
 * Client-side types. These mirror the JSON the PHP layer emits:
 *   - Bootstrap     : the per-block <script type="application/json"> blob
 *   - SearchResponse: what SearchProxy::search() returns
 *   - Suggestion    : one row from SearchProxy::suggest()
 */

export type SortKey = 'relevance' | 'newest' | 'oldest' | 'title' | 'count' | 'episode';
export type ViewMode = 'list' | 'gallery' | 'map';

/** One sort choice offered for a corpus (server-built, label already translated). */
export interface SortOption {
  value: SortKey;
  label: string;
}

/**
 * The profile kinds, each with its result card. The server's list is
 * `Indexer\MapperRegistry::default()`; `npm run lint:schema` fails unless this
 * one names exactly the same kinds, so a kind added on one side only is caught
 * before it renders the fallback card or a placeholder key.
 */
export const CARD_KINDS = [
  'item',
  'project',
  'publication',
  'podcast',
  'video',
  'chronicle',
  'person',
  'section',
  'organisation',
  'term',
  'value',
] as const;

/** Which result card to render — selected by the profile's `kind`. */
export type CardKind = (typeof CARD_KINDS)[number];

/**
 * Single origin year vs a start/end range; 'none': a date-less corpus (people,
 * terms, organisations, sections, …).
 */
export type DateMode = 'single' | 'range' | 'none';

/** Global year span for the range slider. */
export interface YearBounds {
  min: number;
  max: number;
}

/** Per-block config the server inlines; read once on mount. */
export interface Bootstrap {
  /** Persisted Omeka block id. Null on the federated surface and on an item page. */
  block_id: number | null;
  /**
   * A research project's item id, set by the item-page Project records block:
   * the server locks the search to that project's records (`scope_item`).
   */
  scope_item?: number | null;
  /** Search profile (corpus) this block queries, e.g. "research_projects". */
  profile: string;
  /** Result card to render. */
  card_kind: CardKind;
  /** Corpus-specific search-box placeholder; null → use the kind-derived default. */
  search_placeholder?: string | null;
  /** Date handling for this corpus. */
  date_mode: DateMode;
  /** Whether to show the year range slider (range profiles only). */
  show_year: boolean;
  /** Slider bounds (range profiles), or null. */
  year_bounds: YearBounds | null;
  /** Facet fields to show, in order. */
  facets: string[];
  /** field => translated label (so the client needs no hardcoded strings). */
  facet_labels: Record<string, string>;
  /** All fields the server accepts in filter_by (sidebar facets + faceted display fields). */
  filterable_fields?: string[];
  default_sort: SortKey;
  /** Sort choices to show, in order (varies by corpus — e.g. no year sorts when date-less). */
  sort_options?: SortOption[];
  per_page: number;
  /**
   * Result views to offer, `list` first; decided by the server from what the
   * profile indexes (thumbnails, coordinates), never from its name. Absent →
   * the list only.
   */
  views?: ViewMode[];
  /** Result links are built as `${item_url_base}/${doc.id}`. */
  item_url_base: string;
  endpoints: {
    facet?: string;
    search: string;
    export: string;
    suggest: string;
    map: string;
    /** Present only when the instance opted in to popular searches. */
    popular?: string;
  };
  /** Server-rendered first page, so the block paints without a round-trip. */
  initial_response?: SearchResponse;
  /** Seed query (federated results page reuses App per corpus with a shared query). */
  initial_query?: string;
  /**
   * The initial response already reflects the URL's corpus state (filters,
   * sort, page, year) — set by the federated page, which requests it itself.
   */
  initial_state_applied?: boolean;
}

/** A Typesense document, trimmed to the fields the cards render. */
export interface Doc {
  /** Name variants, acronyms and translations of an authority record (1.38.0+). */
  alternative_ss?: string[];
  id: string;
  title: string;
  /** Source markers injected centrally for mixed Typesense union results. */
  _profile?: string;
  _profile_label?: string;
  _kind?: CardKind;

  // Research-item fields.
  type_s?: string;
  project_s?: string;
  /** The project_s project's item id: a filter key that survives a title change. */
  project_id_s?: string;
  /** Place of origin — the specific place as recorded (dcterms:spatial, e.g. "Bayreuth"). */
  origin_ss?: string[];
  /** Country of origin — dcterms:spatial rolled up to country (broad-browse facet). */
  country_ss?: string[];
  /** Current location — where the item is held now (dcterms:provenance: place or institution). */
  provenance_ss?: string[];
  language_ss?: string[];
  subject_ss?: string[];
  tag_ss?: string[];
  audience_ss?: string[];
  digitisation_ss?: string[];
  creator_ss?: string[];
  year?: number;

  // Research-project fields.
  institution_ss?: string[];
  section_ss?: string[];
  pi_ss?: string[];
  /** Person item ids, parallel to pi_ss ("" where the PI is an unlinked literal). */
  pi_ids?: string[];
  member_ss?: string[];
  people_ss?: string[];
  year_start?: number;
  year_end?: number;
  item_count?: number;
  has_items?: string;
  /** "Phase 1" / "Phase 2": the phase of the project's research sections. */
  phase_ss?: string[];

  // Publication fields. Authors and editors are shown as separate bylines but
  // merged into the creator_ss facet (shared with research items) for filtering.
  author_ss?: string[];
  editor_ss?: string[];
  /** Journal or book title (and any series), the venue. */
  container_ss?: string[];
  publisher_ss?: string[];
  keyword_ss?: string[];
  volume_s?: string;
  issue_s?: string;
  /** Normalised page range / count, e.g. "141–165" or "121 pp.". */
  pages_s?: string;
  /** Resolvable DOI link, e.g. "https://doi.org/10.1163/…". */
  doi_s?: string;
  /**
   * Reconciled identifiers as URIs (dcterms:identifier): ORCID, Wikidata, GND,
   * LCSH… — people, organisations, terms and publications.
   */
  same_as_ss?: string[];
  /** "Yes" when the open-access repository (EPub Bayreuth) holds the record. */
  has_fulltext?: string;
  /** That repository's landing page, which carries the PDF. */
  fulltext_url_s?: string;

  // Podcast fields. people_ss (union of hosts + guests) and language_ss are shared
  // with the corpora above; series_s is single-valued.
  /** Podcast series, e.g. "Cluster Conversations". */
  series_s?: string;
  /** Series item id, so the card links the series to its Omeka page. */
  series_id?: string;
  /** Episode number (the default sort). */
  episode?: number;
  host_ss?: string[];
  /** Person item ids, parallel to host_ss ("" where the host is unlinked). */
  host_ids?: string[];
  guest_ss?: string[];
  /** Person item ids, parallel to guest_ss ("" where the guest is unlinked). */
  guest_ids?: string[];
  /** Sound engineer(s) — an optional production credit line. */
  engineer_ss?: string[];
  /** Person item ids, parallel to engineer_ss ("" where unlinked). */
  engineer_ids?: string[];
  /** External "Listen" / "Watch" link (audio / streaming / episode / YouTube page). */
  url_s?: string;
  /** Publication date, shown verbatim on the card (e.g. "2026-01-28"). */
  date_s?: string;
  /** Whether the episode / video has a transcript (the full text isn't shipped). */
  has_transcript?: boolean;

  // YouTube-video fields. language_ss, url_s, date_s, has_transcript, year and the
  // transcript (search_only, never shipped) are shared with the podcast fields above.
  /**
   * YouTube playlists, e.g. "Cinema Africa 2024/25": a list since 1.38.0, a
   * single string in an index built before. Read through videoPlaylists().
   */
  playlist_s?: string | string[];
  /** Playlist item ids, parallel to playlist_s (1.38.0+): each chip links its Omeka page. */
  playlist_ids?: string[];
  /** The one playlist's id, in an index built before 1.38.0. */
  playlist_id?: string;
  /** Speakers credited on the video (marcrel:spk). */
  speaker_ss?: string[];
  /** Person item ids, parallel to speaker_ss ("" where the speaker is unlinked). */
  speaker_ids?: string[];

  // Cluster Chronicles fields. type_s (Essay, Poem, …) comes from the resource
  // class; speaker_ss / speaker_ids, language_ss, url_s, date_s and year are
  // shared with the fields above; the full text (content) is search_only.
  /** The title in the work's other language (dcterms:alternative). */
  alternative_s?: string;
  /** The work's place in its writer's sequence (bibo:number). */
  number?: number;
  /** Linked and literal places (dcterms:spatial). */
  place_ss?: string[];
  /** The people credited in each role, each with parallel person ids ("" where unlinked). */
  author_ids?: string[];
  photographer_ss?: string[];
  photographer_ids?: string[];
  artist_ss?: string[];
  artist_ids?: string[];
  translator_ss?: string[];
  translator_ids?: string[];
  moderator_ss?: string[];
  moderator_ids?: string[];
  curator_ss?: string[];
  curator_ids?: string[];
  /** The people a photograph or drawing depicts (foaf:depicts). */
  depicted_ss?: string[];
  depicted_ids?: string[];
  /** Whether the work has a full text (the text itself isn't shipped). */
  has_content?: boolean;

  // Person fields.
  affiliation_ss?: string[];
  roles_ss?: string[];
  /** Number of publications the person authored/edited. */
  publication_count?: number;

  // Research-section fields.
  /** "Phase 1" / "Phase 2" (absent for the External section). */
  phase_s?: string;
  spokesperson_ss?: string[];
  member_count?: number;
  project_count?: number;

  // Organisation fields (institutions & groups). type_s = "Institution" / "Group";
  // roles_ss = Funder / Contributor / Host institution. project_count and item_count
  // are shared with the sections/projects corpora.
  /** Number of people who name this organisation as their affiliation. */
  people_count?: number;

  // Authority-term fields (genres, languages, locations, subjects & tags). Reuses
  // type_s (sub-type, e.g. Country / Tag — absent for genres & languages) and the
  // shared item_count / publication_count association figures.
  /** Cluster Chronicles linking the term (subjects & tags, languages, locations). */
  chronicle_count?: number;

  // Shared.
  /** Typesense geopoint order: [latitude, longitude]. */
  geo?: [number, number];
  has_coords?: boolean;
  abstract?: string;
  description?: string;
  thumbnail_url?: string;

  // Value-corpus fields (ICDL people and subjects): one distinct value of a
  // property across another corpus, and where its records are.
  record_count?: number;
  filter_profile_s?: string;
  filter_field_s?: string;
  /**
   * Per-field match highlights for the current query: field name => one or more
   * snippets with matched tokens wrapped in private-use sentinels (NOT HTML).
   * Only present for fields that actually matched. The client renders these as
   * text + <mark> via lib/highlight.ts. Empty/absent on a browse (no query).
   */
  _highlights?: Record<string, string[]>;
}

export interface FacetCount {
  value: string;
  /**
   * Null for a selected value outside the top values the server recounted:
   * results exist (it is selected) but the number is unknown — never show 0.
   */
  count: number | null;
}

export interface Facet {
  field: string;
  label: string;
  counts: FacetCount[];
}

export interface SearchResponse {
  available: boolean;
  found: number;
  page: number;
  hits: Doc[];
  facets: Facet[];
  search_time_ms?: number;
  /** A merged list without the corpora that are paused just now. */
  partial?: boolean;
  /** Typesense stopped at its time limit: `found` is a lower bound. */
  cut_off?: boolean;
  error?: ApiError | null;
}

export interface ApiError {
  code: string;
  message: string;
  request_id?: string;
}

export interface Suggestion {
  id: string;
  title: string;
  /** A short "·"-joined meta line (type · year, or section · year range). */
  subtitle?: string | null;
  /** Value corpora: source corpus and facet field the suggestion filters on. */
  filter_profile?: string;
  filter_field?: string;
}

/** field => selected values. */
export type ActiveFilters = Record<string, string[]>;

export interface SearchRequest {
  q: string;
  page: number;
  per_page: number;
  sort: SortKey;
  filters: ActiveFilters;
  facets: string[];
  /** Server resolves any saved locked filter from this id. */
  block_id?: number;
  /** Server locks the search to this project item's records. */
  scope_item?: number;
  /** Year bounds — null means "no constraint at that end". */
  year_from?: number | null;
  year_to?: number | null;
}

/**
 * Bulk-export request for the current result set. No page / per_page / facets:
 * the server pages internally up to its export cap and ships citation fields
 * only. Same query / filter / sort / year scope as the live search.
 */
export interface ExportRequest {
  q: string;
  sort: SortKey;
  filters: ActiveFilters;
  block_id?: number;
  scope_item?: number;
  year_from?: number | null;
  year_to?: number | null;
}

export interface ExportResponse {
  available: boolean;
  /** Total matches (may exceed the capped `docs` length). */
  found: number;
  exported: number;
  capped: boolean;
  /** False only when the operation failed; capping is represented separately. */
  complete: boolean;
  /** The exported documents (citation / display fields only). */
  docs: Doc[];
  error?: ApiError | null;
}

export interface MapRequest {
  q: string;
  sort: SortKey;
  filters: ActiveFilters;
  year_from?: number | null;
  year_to?: number | null;
}

export interface MapResponse {
  available: boolean;
  found: number;
  mapped: number;
  capped: boolean;
  docs: Doc[];
  error?: ApiError | null;
}

// ── Federated search (header bar + grouped results page) ─────────────────────

/** One corpus's suggestions in the federated autocomplete, tagged for a badge. */
export interface SuggestGroup {
  profile: string;
  label: string;
  kind: CardKind;
  suggestions: Suggestion[];
}

export interface SuggestAllResponse {
  available: boolean;
  groups: SuggestGroup[];
}

/** Per-corpus metadata the federated page needs to render a tab + its App. */
export interface ProfileMeta {
  name: string;
  label: string;
  kind: CardKind;
  date_mode: DateMode;
  show_year: boolean;
  year_bounds: YearBounds | null;
  facets: string[];
  facet_labels: Record<string, string>;
  filterable_fields?: string[];
  default_sort: SortKey;
  sort_options: SortOption[];
  per_page: number;
  placeholder?: string | null;
  /** {@link Bootstrap.views} */
  views?: ViewMode[];
}

/** Bootstrap for the theme header search bar (variant 'bar'). */
export interface SearchBarBootstrap {
  variant: 'bar';
  available: boolean;
  /** Suggestion links are built as `${item_url_base}/${id}`. */
  item_url_base: string;
  /** Where a full search (Enter / "see all") navigates: `${results_url}?q=…`. */
  results_url: string;
  placeholder: string;
  /** Mobile: render as a toggle button that expands the input. */
  collapsible?: boolean;
  endpoints: { suggest_all: string };
}

/** Bootstrap for the federated results page (variant 'federated'). */
export interface FederatedBootstrap {
  variant: 'federated';
  available: boolean;
  item_url_base: string;
  initial_query: string;
  default_profile: string;
  profiles: ProfileMeta[];
  endpoints: {
    facet?: string;
    search: string;
    export: string;
    search_all: string;
    union: string;
    map: string;
    suggest: string;
    suggest_all: string;
  };
}

export interface SearchAllResponse {
  available: boolean;
  /** profile name => total matches for the shared query (tab badges). */
  counts: Record<string, number>;
  active: SearchResponse;
}

/**
 * Request for the federated search: the shared query, and the active corpus
 * tab's state from the URL (filters, sort, page, years, facets).
 */
export interface SearchAllRequest {
  record_query?: boolean;
  profile: string;
  q: string;
  page?: number;
  per_page?: number;
  sort?: SortKey;
  filters?: ActiveFilters;
  facets?: string[];
  /** Skip the expensive per-corpus fan-out when tab counts are already cached. */
  include_counts?: boolean;
  year_from?: number | null;
  year_to?: number | null;
}

export interface UnionSearchRequest {
  q: string;
  page?: number;
  per_page?: number;
}

export type FacetSearch = (
  field: string,
  query: string,
  signal: AbortSignal,
) => Promise<FacetCount[]>;
