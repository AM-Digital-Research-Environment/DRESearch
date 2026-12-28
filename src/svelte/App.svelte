<script lang="ts">
  import type {
    ActiveFilters,
    Bootstrap,
    CardKind,
    SearchResponse,
    SortKey,
    SortOption,
    ViewMode,
  } from './lib/types';
  import { tick, untrack } from 'svelte';
  import { SearchApi } from './lib/api';
  import { seedAnswersFirstSearch, usableInitialResponse } from './lib/initialState';
  import { createMapResults, createSearchResults } from './lib/searchResults.svelte';
  import {
    embeddedUrlPrefix,
    onUrlPop,
    readUrlState,
    createTypingBurst,
    syncToUrl,
    type UrlSearchState,
    type UrlSyncOptions,
  } from './lib/urlState';
  import { t } from './lib/i18n';
  import {
    buildFilterChips,
    learnValueLabels,
    type FilterChipModel as ChipModel,
    type ValueLabels,
  } from './lib/filterChips';
  import { provideHeadingLevel, type HeadingLevel } from './lib/headings';
  import {
    ANNOUNCE_DELAY_MS,
    COPY_FEEDBACK_MS,
    provideAnnouncer,
    resultAnnouncement,
  } from './lib/announce';
  import SearchBox from './components/SearchBox.svelte';
  import SortSelect from './components/SortSelect.svelte';
  import ExportMenu from './components/ExportMenu.svelte';
  import FacetPanel from './components/FacetPanel.svelte';
  import YearRangeFacet from './components/YearRangeFacet.svelte';
  import ResultsList from './components/ResultsList.svelte';
  import ResultSummary from './components/ResultSummary.svelte';
  import ResultSkeleton from './components/ResultSkeleton.svelte';
  import ViewToggle from './components/ViewToggle.svelte';
  import CopyLinkButton from './components/CopyLinkButton.svelte';
  import MapView from './components/MapView.svelte';
  import './styles/buttons.css';
  import './styles/a11y.css';

  /**
   * One instance per mounted block. Owns the search state (query, page, sort,
   * filters). Seeds from the server-rendered first page so it paints instantly,
   * and — on surfaces that sync — mirrors its state to the URL so a search is
   * shareable and back/forward works (see {@link syncUrl} / {@link urlOptions}).
   */

  interface Props {
    bootstrap: Bootstrap;
    /** Hide the built-in search box (the federated page owns a shared box). */
    showSearchBox?: boolean;
    /**
     * Mirror this block's state (query, sort, facets, page, year) to the URL.
     * Defaults to on for any block that owns its search box; several blocks on a
     * page stay clash-free by namespacing under their own `b{block_id}.` prefix.
     * The federated page passes explicit values: it keeps its reused per-corpus
     * App in URL sync but with a bare prefix and `includeQuery=false`, since the
     * shell owns the shared ?q/?profile.
     */
    syncUrl?: boolean;
    /**
     * URL key namespace. Bare ('') on the federated page; `b{block_id}.` per
     * block; `r{item_id}.` for an item page's Project records.
     */
    urlPrefix?: string;
    /** Whether this App owns the `q` key (false on the federated page — the shell does). */
    includeQuery?: boolean;
    /**
     * Where a query change goes when this App does not own the query (the
     * federated page's corpus tabs): removing the "Search: …" chip or taking
     * "Did you mean" changes the SHELL's query, so the address bar, the shared
     * box and the tab counts follow. Without it the App changed only its own
     * copy, which it never writes to the URL.
     */
    onQueryChange?: (q: string) => void;
    /**
     * Level of this surface's headings: 3 under a titled block's <h2>, else 2
     * (an untitled block, the federated page under its <h1>). Card titles sit
     * one level below. See lib/headings.ts.
     */
    headingLevel?: HeadingLevel;
  }

  const {
    bootstrap,
    showSearchBox = true,
    syncUrl: syncUrlProp,
    urlPrefix: urlPrefixProp,
    includeQuery: includeQueryProp,
    onQueryChange,
    headingLevel = 2,
  }: Props = $props();
  // svelte-ignore state_referenced_locally
  provideHeadingLevel(headingLevel);

  // A widget's brief message ("Copied") when the theme's shared status region
  // is absent: spoken by this surface's one status node, then cleared.
  let notice = $state('');
  let noticeTimer: number | undefined;
  provideAnnouncer((message) => {
    notice = message;
    window.clearTimeout(noticeTimer);
    noticeTimer = window.setTimeout(() => (notice = ''), COPY_FEEDBACK_MS);
  });
  $effect(() => () => window.clearTimeout(noticeTimer));

  const api = $derived.by(
    () =>
      new SearchApi(
        bootstrap.endpoints,
        bootstrap.profile,
        bootstrap.block_id,
        bootstrap.scope_item ?? null,
      ),
  );

  // URL ↔ state sync config. A block that owns its search box syncs by default;
  // the federated page overrides these so its reused per-corpus App writes the
  // corpus's facets/sort/page/year while the shell keeps ?q/?profile.
  const syncUrl = $derived(syncUrlProp ?? showSearchBox);
  // `b{block_id}.` for a page block, `r{item_id}.` for an item page's Project
  // records; it also keys this instance's element ids.
  const embeddedPrefix = $derived(embeddedUrlPrefix(bootstrap));
  const urlPrefix = $derived(urlPrefixProp ?? embeddedPrefix ?? `b${bootstrap.block_id}.`);
  const instanceKey = $derived(
    bootstrap.block_id != null
      ? String(bootstrap.block_id)
      : bootstrap.scope_item != null
        ? `r${bootstrap.scope_item}`
        : bootstrap.profile,
  );
  const includeQuery = $derived(includeQueryProp ?? true);
  const urlOptions = $derived<UrlSyncOptions>({
    prefix: urlPrefix,
    defaultSort: bootstrap.default_sort ?? 'relevance',
    includeQuery,
    filterable: bootstrap.filterable_fields,
  });

  // Year range slider (range profiles only). null at either end = no constraint.
  const showYear = $derived(bootstrap.show_year && bootstrap.year_bounds != null);
  const hasSidebar = $derived(bootstrap.facets.length > 0 || showYear);

  // Compact two-up corpora whose cards vary in height pack better as a masonry
  // than a row-aligned grid (which leaves ragged gaps under short cards). People
  // and organisations always qualify (their role/affiliation chips vary); a term
  // corpus qualifies when it has facets — those Type/role chips are what render on
  // the card, so faceted terms (locations, subjects) are ragged while facet-less
  // ones (genres, languages) are uniform and stay on the grid.
  const masonryLayout = $derived(
    bootstrap.card_kind === 'person' ||
      bootstrap.card_kind === 'organisation' ||
      (bootstrap.card_kind === 'term' && bootstrap.facets.length > 0),
  );
  /** Each kind's search-box hint; a Record, so a new kind fails the type check until it has one. */
  const PLACEHOLDER_KEYS: Record<CardKind, string> = {
    item: 'search_placeholder',
    project: 'search_placeholder_project',
    publication: 'search_placeholder_publication',
    podcast: 'search_placeholder_podcast',
    video: 'search_placeholder_video',
    chronicle: 'search_placeholder_chronicle',
    person: 'search_placeholder_person',
    section: 'search_placeholder_section',
    organisation: 'search_placeholder_organisation',
    term: 'search_placeholder_term',
    value: 'search_placeholder_value',
  };
  // A corpus may set its own placeholder (e.g. the authority-term corpora, which
  // share a card kind); otherwise fall back to a kind-derived default.
  // An unknown kind (a server newer than this bundle) gets the generic hint.
  const placeholder = $derived(
    bootstrap.search_placeholder?.trim()
      ? bootstrap.search_placeholder
      : t(PLACEHOLDER_KEYS[bootstrap.card_kind] ?? 'search_placeholder'),
  );

  // svelte-ignore state_referenced_locally
  const initialResponse = usableInitialResponse(bootstrap.initial_response);

  // Hydrate initial state from the URL on surfaces that sync; otherwise seed from
  // the bootstrap (the federated page passes its shared query via initial_query).
  // svelte-ignore state_referenced_locally
  const urlInitial = syncUrl ? readUrlState(window.location.href, urlOptions) : null;
  // The server decides the views from what the profile indexes; an unknown
  // value is dropped, and the list is always there to fall back on.
  const viewOptions = $derived<ViewMode[]>([
    'list',
    ...(bootstrap.views ?? []).filter((v) => v === 'gallery' || v === 'map'),
  ]);
  // svelte-ignore state_referenced_locally
  const viewStorageKey = `dre-search:view:${bootstrap.profile}`;
  const storedView = (() => {
    try {
      const stored = localStorage.getItem(viewStorageKey) as ViewMode | null;
      return stored && viewOptions.includes(stored) ? stored : null;
    } catch {
      return null;
    }
  })();
  // svelte-ignore state_referenced_locally
  const explicitInitialView =
    urlInitial?.view && viewOptions.includes(urlInitial.view) ? urlInitial.view : storedView;
  // svelte-ignore state_referenced_locally
  const defaultSort: SortKey = bootstrap.default_sort ?? 'relevance';
  // A URL-seeded sort is validated against this corpus's offered sorts so a stale
  // or hand-edited ?sort= can't wedge the dropdown on an unsupported value.
  // svelte-ignore state_referenced_locally
  const validSorts = new Set((bootstrap.sort_options ?? []).map((o) => o.value));
  // svelte-ignore state_referenced_locally
  const seedQuery =
    syncUrl && includeQuery
      ? urlInitial?.q || (bootstrap.initial_query ?? '')
      : (bootstrap.initial_query ?? '');
  const seedSort: SortKey =
    urlInitial && validSorts.size > 0 && validSorts.has(urlInitial.sort)
      ? urlInitial.sort
      : defaultSort;

  let query = $state(seedQuery);
  let page = $state(urlInitial?.page ?? 1);
  let sort = $state<SortKey>(seedSort);
  let filters = $state<ActiveFilters>(urlInitial?.filters ?? {});
  let yearFrom = $state<number | null>(urlInitial?.yearFrom ?? null);
  let yearTo = $state<number | null>(urlInitial?.yearTo ?? null);
  let view = $state<ViewMode>(explicitInitialView ?? 'list');
  let viewExplicit = explicitInitialView !== null;

  // Visually hidden heading the results region is announced by; focus lands
  // here after paging or removing filters, so it never falls back to <body>.
  let resultsHeading = $state<HTMLElement | undefined>(undefined);

  // Mobile only: the sidebar is collapsed by default and toggled open. Ignored
  // on wider viewports, where the sidebar is always shown (see styles).
  let facetsOpen = $state(false);

  // Root element, so paging can scroll back to the top of this block's results.
  let rootEl = $state<HTMLElement | undefined>(undefined);

  // The client reads the CURRENT api on every call, so the search effect keeps
  // depending on it as it did when it called api.search() itself.
  const client = {
    search: (...args: Parameters<SearchApi['search']>) => api.search(...args),
    suggest: (...args: Parameters<SearchApi['suggest']>) => api.suggest(...args),
    map: (...args: Parameters<SearchApi['map']>) => api.map(...args),
  };

  // Skip the first search only when the seed already answers the seeded
  // state: a shared link with facets, a sort, page 2 or a year must fetch.
  // svelte-ignore state_referenced_locally
  const adoptSeed = seedAnswersFirstSearch({
    initialResponse,
    url: urlInitial,
    seedSort,
    defaultSort,
    seedQuery,
    initialQuery: bootstrap.initial_query ?? '',
    includeQuery,
    stateApplied: bootstrap.initial_state_applied === true,
  });

  // What the search state turns into (lib/searchResults.svelte.ts). A failed
  // request shows a translated message and "Try again", which re-runs the
  // effect below; the technical detail is logged by api.ts, never shown.
  // svelte-ignore state_referenced_locally
  const results = createSearchResults(client, {
    facets: bootstrap.facets,
    perPage: bootstrap.per_page,
    initialResponse,
    adoptInitial: adoptSeed,
    onPageOverflow: (lastPage) => (page = lastPage),
    onSettled: suggestGallery,
  });
  const mapResults = createMapResults(client);
  const response = $derived(results.response);
  const isLoading = $derived(results.isLoading);
  const failed = $derived(results.failed);

  /**
   * A corpus offering the gallery whose first results are mostly pictures opens
   * on the gallery, once per mount and only while the visitor has not chosen a view.
   */
  function suggestGallery(r: SearchResponse): void {
    if (viewExplicit || view !== 'list' || !viewOptions.includes('gallery')) return;
    if (r.hits.length < 4) return;
    const ratio = r.hits.filter((hit) => Boolean(hit.thumbnail_url)).length / r.hits.length;
    if (ratio > 0.6) {
      // The visitor did not ask for this switch: record it as already in the
      // URL snapshot so the sync REPLACES history instead of adding a Back
      // step they never took.
      if (prevUrlState) prevUrlState = { ...prevUrlState, view: 'gallery' };
      view = 'gallery';
    }
    viewExplicit = true; // one suggestion per mount, regardless of outcome
  }

  // Previous URL snapshot, so the sync can choose pushState vs replaceState.
  let prevUrlState: UrlSearchState | null = null;

  // An adopted server seed is the first result set on screen, and it spends
  // the one suggestion: the block stays on the list it was rendered as.
  // Otherwise the suggestion waited for the visitor's first search and
  // switched the layout under them mid-task. Opening the seed in the gallery
  // instead would load the gallery's larger images on every page view
  // (about 1 MB against 70 KB on the Lighthouse block fixture).
  if (adoptSeed) viewExplicit = true;

  // Facet value search reads the CURRENT scope when it runs. A stable function
  // (not a $derived closure) matters: a new closure on every filter change made
  // each facet group reset its searched list, so ticking a value in a searched
  // list emptied it and dropped focus. Groups watch facetScopeKey instead.
  function searchFacetValues(field: string, value: string, signal: AbortSignal) {
    return api.facet(
      {
        q: query,
        sort,
        filters,
        year_from: yearFrom,
        year_to: yearTo,
        page: 1,
        per_page: 1,
        facets: bootstrap.facets,
      },
      field,
      value,
      signal,
    );
  }
  const facetScopeKey = $derived(JSON.stringify([query, filters, yearFrom, yearTo]));
  // The map draws from /map; the list request then only feeds the facets and
  // the count, so it asks for a single hit. A $derived so that switching
  // between list and gallery (same value) does not refetch.
  const listHits = $derived(view === 'map' ? 1 : bootstrap.per_page);

  // Typing writes ONE history step per burst (lib/urlState.ts createTypingBurst):
  // the box flags its debounced commits, and the effect below turns the
  // burst's later commits into replaceState. Plain variables — the effect must
  // not depend on them.
  const typingBurst = createTypingBurst();
  let typingCommit = false;

  // Mirror state → URL whenever anything observable changes. The first run is a
  // no-op (the URL already reflects the seeded state); pagination-only changes
  // and a continuing typing burst replace history, everything else pushes a
  // back-button-able step.
  $effect(() => {
    if (!syncUrl) return;
    const next: UrlSearchState = { q: query, page, sort, filters, yearFrom, yearTo, view };
    let continuesBurst = false;
    if (typingCommit) continuesBurst = typingBurst.typed();
    // Any other change — a facet, a sort, a page, a pick — ends the burst.
    else typingBurst.end();
    typingCommit = false;
    syncToUrl(next, prevUrlState, urlOptions, window.location.pathname, continuesBurst);
    // Plain, proxy-free deep copy for the next diff (filters is a Svelte proxy).
    prevUrlState = {
      q: next.q,
      page: next.page,
      sort: next.sort,
      filters: Object.fromEntries(Object.entries(next.filters).map(([k, v]) => [k, [...v]])),
      yearFrom: next.yearFrom,
      yearTo: next.yearTo,
      view: next.view,
    };
  });

  // Back / forward → re-hydrate state from the URL. The federated App (includeQuery
  // =false) leaves the shared query to the shell, which remounts it if ?q changed.
  $effect(() => {
    if (!syncUrl) return;
    return onUrlPop((s) => {
      // Assign only what changed: popstate also fires for a #fragment link or
      // another block's history step, which must not refetch this block.
      const nextSort = validSorts.size === 0 || validSorts.has(s.sort) ? s.sort : defaultSort;
      // The URL omits the default view, so "no view" means list — otherwise
      // Back from map/gallery kept the old view and wrote it back to the URL.
      const nextView = s.view && viewOptions.includes(s.view) ? s.view : 'list';
      if (includeQuery && s.q !== query) query = s.q;
      if (s.page !== page) page = s.page;
      if (nextSort !== sort) sort = nextSort;
      if (JSON.stringify(s.filters) !== JSON.stringify(filters)) filters = s.filters;
      if (s.yearFrom !== yearFrom) yearFrom = s.yearFrom;
      if (s.yearTo !== yearTo) yearTo = s.yearTo;
      if (nextView !== view) view = nextView;
    }, urlOptions);
  });

  // Every value the search is made from is read here, so any change re-runs
  // it; the module decides whether to fetch (lib/searchResults.svelte.ts).
  $effect(() =>
    results.run({ q: query, page, sort, filters, yearFrom, yearTo, perPage: listHits }),
  );

  // The map draws from /map while the Map view is active.
  $effect(() => {
    if (view !== 'map') {
      mapResults.reset();
      return;
    }
    return mapResults.run({ q: query, sort, filters, yearFrom, yearTo });
  });

  /** Move focus to the results heading without jumping the page. */
  function focusResults(): void {
    requestAnimationFrame(() => resultsHeading?.focus({ preventScroll: true }));
  }

  // Per instance: several blocks can share a page, and a skip link that jumped
  // to another block's results would be worse than none.
  const resultsHeadingId = $derived(`dre-results-${instanceKey}`);

  /**
   * The skip link moves focus itself rather than following its #fragment: a
   * fragment would land in the address bar, and from there in every link the
   * visitor copies.
   */
  function skipToResults(event: MouseEvent): void {
    event.preventDefault();
    resultsHeading?.focus();
    resultsHeading?.scrollIntoView?.({ block: 'start' });
  }

  const facets = $derived(response?.facets ?? []);

  // Sort choices come from the server (they vary by corpus). Fall back to a
  // minimal set for any older bootstrap blob that predates sort_options.
  const sortOptions = $derived<SortOption[]>(
    bootstrap.sort_options && bootstrap.sort_options.length > 0
      ? bootstrap.sort_options
      : [
          { value: 'relevance', label: t('sort_relevance') },
          { value: 'title', label: t('sort_title') },
        ],
  );

  const activeCount = $derived(
    Object.values(filters).reduce((n, values) => n + (values?.length ?? 0), 0) +
      (yearFrom != null || yearTo != null ? 1 : 0),
  );
  // The titles the hits carry for id filters (a project link's f.project_id_s),
  // remembered across responses so a chip keeps its title when a later search
  // finds nothing. Plain, not $state: it only accumulates.
  const knownValueLabels: ValueLabels = {};
  const valueLabels = $derived(learnValueLabels(knownValueLabels, response?.hits ?? []));
  const scopeChips = $derived(
    buildFilterChips(filters, bootstrap.facet_labels, yearFrom, yearTo, query, valueLabels),
  );

  // A search or a filter that matches nothing, as against a corpus that is
  // simply empty.
  const emptyTitle = $derived(
    query.trim() !== '' || activeCount > 0 ? t('no_results_title') : t('corpus_empty'),
  );
  // The one persistent, polite, atomic status node of this surface (DRE-theme
  // integration contract, "Asynchronous states"): the settled result count,
  // the empty message or the failure — never "Loading…", a stray number or the
  // contents of an open menu. aria-busy on the results says a request is in
  // flight. The skeleton and the visible empty/error boxes are not live
  // regions of their own.
  const settledAnnouncement = $derived(
    resultAnnouncement({ loading: isLoading, failed, response, emptyMessage: emptyTitle }),
  );
  // The text in the node, held one beat behind the settled state
  // (ANNOUNCE_DELAY_MS): one sentence per pause in typing, and nothing for a
  // response superseded a moment later. A block's first paint is not news, so
  // its seeded count is in place at mount, unspoken; an App the federated page
  // mounts for a tab or a new query does speak its count.
  let announced = $state('');
  // svelte-ignore state_referenced_locally
  let quietMount = bootstrap.initial_state_applied !== true;
  $effect(() => {
    const next = settledAnnouncement;
    const atMount = quietMount;
    quietMount = false;
    if (next === null || next === untrack(() => announced)) return;
    if (atMount) {
      announced = next;
      return;
    }
    const timer = window.setTimeout(() => (announced = next), ANNOUNCE_DELAY_MS);
    return () => window.clearTimeout(timer);
  });
  // A widget's own message ("Copied") answers a press, so it is spoken at once.
  const announcement = $derived(notice || announced);

  function retry(): void {
    results.retry();
    // The button that was focused is about to be replaced by the results.
    focusResults();
  }

  function handleQueryChange(next: string, typed = false): void {
    // Flag only a commit that changes the query: an unchanged one never runs
    // the URL effect, and a stale flag would mistake the next facet for typing.
    if (next !== query) typingCommit = typed;
    query = next;
    page = 1;
  }

  /** A query change from the results (a chip, "Did you mean"), routed to its owner. */
  function changeQuery(next: string): void {
    if (!includeQuery && onQueryChange) onQueryChange(next);
    else handleQueryChange(next);
  }

  function handleSortChange(next: SortKey): void {
    sort = next;
    page = 1;
  }

  // Export fetch: the CURRENT result set (query + filters + sort + year window),
  // capped server-side. Handed to the ExportMenu, which serializes + downloads.
  function handleExportFetch(): ReturnType<SearchApi['export']> {
    return api.export({
      q: query,
      sort,
      filters,
      year_from: yearFrom,
      year_to: yearTo,
    });
  }

  function handleFacetToggle(field: string, value: string, checked: boolean): void {
    const current = filters[field] ?? [];
    if (checked) {
      if (!current.includes(value)) {
        filters = { ...filters, [field]: [...current, value] };
      }
    } else {
      const kept = current.filter((v) => v !== value);
      if (kept.length === 0) {
        const next = { ...filters };
        delete next[field];
        filters = next;
      } else {
        filters = { ...filters, [field]: kept };
      }
    }
    page = 1;
  }

  function handleClearAll(): void {
    filters = {};
    yearFrom = null;
    yearTo = null;
    page = 1;
    // The control that was focused just removed itself.
    focusResults();
  }

  function handleRemoveChip(chip: ChipModel): void {
    if (chip.kind === 'query') changeQuery('');
    else if (chip.kind === 'year') {
      yearFrom = null;
      yearTo = null;
      page = 1;
    } else handleFacetToggle(chip.field, chip.value, false);
    focusResults();
  }

  function handleViewChange(next: ViewMode): void {
    if (!viewOptions.includes(next)) return;
    view = next;
    viewExplicit = true;
    try {
      localStorage.setItem(viewStorageKey, next);
    } catch {
      /* optional preference */
    }
  }

  function handleYearChange(from: number, to: number): void {
    const bounds = bootstrap.year_bounds;
    yearFrom = bounds && from <= bounds.min ? null : from;
    yearTo = bounds && to >= bounds.max ? null : to;
    page = 1;
  }

  /** A card's filter value: add it, or remove it when it is already active. */
  function handleToggleFilter(field: string, value: string): void {
    refocusResults = true;
    handleFacetToggle(field, value, !(filters[field]?.includes(value) ?? false));
  }

  // The card whose value was pressed may not be among the results that follow,
  // and its button takes the focus with it: then the results take it. A card
  // that stays keeps it. Plain, not $state: only the next response reads it.
  let refocusResults = false;
  $effect(() => {
    void response;
    if (isLoading || !refocusResults) return;
    refocusResults = false;
    void tick().then(() => {
      if (document.activeElement === null || document.activeElement === document.body) {
        focusResults();
      }
    });
  });

  function handlePageChange(next: number): void {
    page = next;
    focusResults();
    // Jump back to the top of this block so the new page starts from the first
    // result instead of leaving the viewport down at the pager.
    if (rootEl) {
      const reduce =
        typeof window !== 'undefined' &&
        window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
      rootEl.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    }
  }

  function toggleFacets(): void {
    facetsOpen = !facetsOpen;
    if (facetsOpen) {
      requestAnimationFrame(() => {
        rootEl
          ?.querySelector<HTMLElement>('.dre-search__facets input, .dre-search__facets button')
          ?.focus();
      });
    }
  }
</script>

<div class="dre-search" bind:this={rootEl}>
  {#if showSearchBox}
    <SearchBox
      value={query}
      {placeholder}
      {api}
      itemUrlBase={bootstrap.item_url_base}
      instanceId={instanceKey}
      onQueryChange={handleQueryChange}
      onTypingEnd={() => typingBurst.end()}
    />
  {/if}

  {#if response && !response.available}
    <div class="dre-search__notice" role="status">
      <strong>{t('search_unavailable')}</strong>
      <p>{t('search_unavailable_hint')}</p>
    </div>
  {:else}
    {#snippet yearSlider()}
      {#if showYear && bootstrap.year_bounds}
        <YearRangeFacet
          min={bootstrap.year_bounds.min}
          max={bootstrap.year_bounds.max}
          from={yearFrom ?? bootstrap.year_bounds.min}
          to={yearTo ?? bootstrap.year_bounds.max}
          onChange={handleYearChange}
        />
      {/if}
    {/snippet}

    {#if hasSidebar}
      <button
        type="button"
        class="dre-search__facets-toggle dre-button-secondary"
        aria-expanded={facetsOpen}
        aria-controls="dre-facets-{instanceKey}"
        onclick={toggleFacets}
      >
        <span>{facetsOpen ? t('hide_filters') : t('show_filters')}</span>
        {#if activeCount > 0}
          <span class="dre-search__facets-toggle-badge">{activeCount}</span>
        {/if}
      </button>
    {/if}

    <div class={['dre-search__layout', { 'dre-search__layout--no-facets': !hasSidebar }]}>
      {#if hasSidebar}
        <!-- In-block bypass: the first stop after the search box, ahead of every
             facet. The theme's own skip link lands above the block, from where
             the first result was a facet column of Tab presses away. -->
        <a class="dre-search__skip dre-sr-only" href="#{resultsHeadingId}" onclick={skipToResults}>
          {t('skip_to_results')}
        </a>
        <aside
          id="dre-facets-{instanceKey}"
          class={['dre-search__facets', { 'dre-search__facets--open': facetsOpen }]}
          aria-label={t('filters')}
        >
          <FacetPanel
            searchValues={bootstrap.endpoints.facet ? searchFacetValues : undefined}
            scopeKey={facetScopeKey}
            {facets}
            order={bootstrap.facets}
            labels={bootstrap.facet_labels}
            selected={filters}
            {activeCount}
            pending={failed || !response}
            {headingLevel}
            onToggle={handleFacetToggle}
            onClearAll={handleClearAll}
            prepend={showYear ? yearSlider : undefined}
          />
        </aside>
      {/if}

      <div class="dre-search__results" aria-busy={isLoading}>
        <svelte:element
          this={`h${headingLevel}`}
          id={resultsHeadingId}
          class="dre-sr-only"
          tabindex="-1"
          bind:this={resultsHeading}
        >
          {t('search_results')}
        </svelte:element>
        <p class="dre-sr-only" role="status" aria-live="polite" aria-atomic="true">
          {announcement}
        </p>
        {#if failed}
          <div class="dre-search__error">
            <strong>{t('search_unavailable')}</strong>
            <span class="dre-search__error-actions">
              {#if activeCount > 0 && !response}<button
                  type="button"
                  class="dre-button-secondary"
                  onclick={handleClearAll}
                >
                  {t('clear_all_filters')}
                </button>{/if}
              <button type="button" class="dre-button-secondary" onclick={retry}>
                {t('try_again')}
              </button>
            </span>
          </div>
        {/if}
        {#if response}
          {#snippet summaryTools()}
            <SortSelect value={sort} options={sortOptions} onChange={handleSortChange} />
            {#if viewOptions.length > 1}<ViewToggle
                value={view}
                options={viewOptions}
                onChange={handleViewChange}
              />{/if}
          {/snippet}
          {#snippet summaryActions()}
            <CopyLinkButton />
            {#if (response?.found ?? 0) > 0}
              <ExportMenu
                fetchDocs={handleExportFetch}
                {query}
                found={response?.found ?? 0}
                kind={bootstrap.card_kind}
                itemUrlBase={bootstrap.item_url_base}
                {filters}
                {yearFrom}
                {yearTo}
                facetLabels={bootstrap.facet_labels}
              />
            {/if}
          {/snippet}
          <ResultSummary
            found={view === 'map' ? (mapResults.response?.found ?? response.found) : response.found}
            chips={scopeChips}
            onRemove={handleRemoveChip}
            tools={summaryTools}
            actions={summaryActions}
          />
        {/if}

        {#if isLoading && !response}
          <ResultSkeleton {view} count={view === 'gallery' ? 8 : 6} />
        {:else if response && response.found === 0 && !isLoading}
          <div class="dre-search__empty">
            <strong>{emptyTitle}</strong>
            {#if activeCount > 0}
              <p>{t('try_removing_filter')}</p>
              <button
                type="button"
                class="dre-search__clear-link dre-button-secondary"
                onclick={handleClearAll}
              >
                {t('clear_all_filters')}
              </button>
            {:else if query.trim() !== ''}
              {#if results.correction}
                <button
                  type="button"
                  class="dre-search__clear-link dre-button-secondary"
                  onclick={() => changeQuery(results.correction ?? '')}
                >
                  {t('did_you_mean', { q: results.correction })}
                </button>
              {:else}<p>{t('try_broader_query')}</p>{/if}
            {/if}
          </div>
        {:else if response && view === 'map'}
          {#if mapResults.failed}
            <div class="dre-search__error">
              <strong>{t('map_error')}</strong>
              <button type="button" class="dre-button-secondary" onclick={() => mapResults.retry()}>
                {t('try_again')}
              </button>
            </div>
          {/if}
          <MapView
            docs={mapResults.response?.docs ?? []}
            loading={mapResults.loading}
            capped={mapResults.response?.capped ?? false}
            found={mapResults.response?.found ?? 0}
            mapped={mapResults.response?.mapped ?? 0}
            itemUrlBase={bootstrap.item_url_base}
            dataFailed={mapResults.failed}
          />
        {:else if response}
          <!-- Previous results stay visible, dimmed, while the next page or scope
               loads: swapping them for a skeleton dropped focus and jumped the
               page. -->
          <div class={['dre-search__stale', { 'dre-search__stale--loading': isLoading }]}>
            <ResultsList
              hits={response.hits}
              found={response.found}
              page={response.page}
              perPage={bootstrap.per_page}
              itemUrlBase={bootstrap.item_url_base}
              cardKind={bootstrap.card_kind}
              profile={bootstrap.profile}
              masonry={masonryLayout}
              {view}
              onPageChange={handlePageChange}
              {filters}
              facetLabels={bootstrap.facet_labels}
              filterableFields={bootstrap.filterable_fields}
              onToggleFilter={handleToggleFilter}
            />
          </div>
        {/if}
      </div>
    </div>
  {/if}
</div>

<style>
  .dre-search {
    display: flex;
    flex-direction: column;
    gap: var(--space-md, 1rem);
    color: var(--ink, #3c342d);
    font-size: var(--text-base, 1.0625rem);
  }

  .dre-search__layout {
    display: grid;
    /* The min track on each column is 0, not the default `auto` (≈ content
       min-content): without it a long facet label or a wide result card would
       expand its track and overflow the page horizontally. */
    grid-template-columns: minmax(14rem, 17rem) minmax(0, 1fr);
    gap: var(--space-xl, 2rem);
    align-items: start;
  }
  .dre-search__layout--no-facets {
    grid-template-columns: 1fr;
  }

  /* Mobile-only filters toggle — hidden on wider viewports where the sidebar is
     always visible. The shared secondary button (styles/buttons.css). */
  .dre-search__facets-toggle {
    display: none;
    gap: var(--space-xs, 0.25rem);
    width: 100%;
  }
  .dre-search__facets-toggle-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 var(--space-2, 0.5rem);
    border-radius: var(--radius-full, 9999px);
    background: var(--primary, #007a50);
    color: var(--primary-contrast, #fcfcf9);
    font-size: var(--text-xs, 0.8125rem);
    font-variant-numeric: tabular-nums;
    font-weight: 600;
  }

  .dre-search__facets {
    position: sticky;
    /* Clear DRE-theme's sticky header, as its own record rail does:
       --sticky-top is the header's measured height plus a gap, and only the
       gap once the header has slid away (DRE-theme 2.56+). */
    top: var(--sticky-top, calc(4.625rem + 1.5rem));
    transition: top 0.3s var(--ease-out-quart, cubic-bezier(0.25, 1, 0.5, 1));
    align-self: start;
    /* Let the grid item shrink below its content's min-content width so its
       contents (which truncate internally) can never widen the column. */
    min-width: 0;
    max-height: calc(100vh - var(--sticky-top, calc(4.625rem + 1.5rem)) - var(--space-md, 1rem));
    overflow-y: auto;
    scrollbar-width: thin;
    scrollbar-color: var(--border-strong, #bfbab3) transparent;
    /* A left gutter so the rail's controls aren't glued to the page edge; it
       lands the headings on the search box's text edge (both = --space-md). */
    padding-inline: var(--space-md, 1rem);
    border-inline-end: 1px solid var(--border-light, #eae8e3);
  }

  @media (prefers-reduced-motion: reduce) {
    .dre-search__facets {
      transition: none;
    }
  }

  .dre-search__results {
    display: flex;
    flex-direction: column;
    gap: var(--space-md, 1rem);
    min-width: 0;
  }
  /* Skip link: visually hidden until focused (the sr-only clip, not an
     off-screen offset), then a control at the top of the layout, spanning both
     columns but only as wide as its label. Once static it is a grid item; out
     of the flow it takes no cell. */
  .dre-search__skip:focus,
  .dre-search__skip:focus-visible {
    position: static;
    width: auto;
    height: auto;
    overflow: visible;
    clip: auto;
    white-space: normal;
    grid-column: 1 / -1;
    justify-self: start;
    padding: var(--space-1, 0.25rem) var(--space-4, 1rem);
    border: 1px solid var(--border, #dbd7d1);
    border-radius: var(--radius-md, 0.5rem);
    background: var(--surface, #fdfcf9);
    /* The theme paints links (and visited ones) in its link green. */
    color: var(--ink-strong, #261d15);
    font-size: var(--text-sm, 0.9375rem);
    font-weight: 600;
    text-decoration: none;
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }
  .dre-search__stale {
    transition: opacity var(--transition-fast, 150ms cubic-bezier(0.25, 1, 0.5, 1));
  }
  .dre-search__stale--loading {
    opacity: 0.55;
    pointer-events: none;
  }
  @media (prefers-reduced-motion: reduce) {
    .dre-search__stale {
      transition: none;
    }
  }

  .dre-search__error,
  .dre-search__notice {
    border-radius: var(--radius-md, 0.5rem);
    padding: var(--space-md, 1rem);
    display: flex;
    flex-direction: column;
    gap: var(--space-xs, 0.25rem);
  }
  .dre-search__error {
    flex-direction: row;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-sm, 0.5rem);
  }
  .dre-search__error-actions {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-sm, 0.5rem);
  }
  .dre-search__error {
    background: var(--error-bg, #ffe8e4);
    border: 1px solid color-mix(in oklab, var(--error, #cc272e) 35%, transparent);
    color: var(--ink-strong, #261d15);
  }
  .dre-search__notice {
    background: var(--surface-sunken, #f3f0eb);
    border: 1px dashed var(--border, #dbd7d1);
    color: var(--muted, #716a66);
    text-align: center;
  }
  .dre-search__notice p {
    margin: 0;
  }

  .dre-search__empty {
    background: var(--surface-sunken, #f3f0eb);
    border: 1px dashed var(--border, #dbd7d1);
    border-radius: var(--radius-md, 0.5rem);
    padding: var(--space-2xl, 3rem) var(--space-lg, 1.5rem);
    text-align: center;
    color: var(--muted, #716a66);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: var(--space-sm, 0.5rem);
  }
  .dre-search__empty strong {
    color: var(--ink-strong, #261d15);
    font-size: var(--text-lg, 1.1875rem);
  }
  .dre-search__empty p {
    margin: 0;
  }
  .dre-search__clear-link {
    margin-top: var(--space-xs, 0.25rem);
  }

  /* Print: the results print, their controls do not — without leaning on the
     theme's global print rule that hides every button (DRE-theme integration
     contract, "Print"). */
  @media print {
    .dre-search__skip,
    .dre-search__facets,
    .dre-search__facets-toggle,
    .dre-search__error,
    .dre-search__clear-link {
      display: none;
    }
    .dre-search__layout {
      grid-template-columns: minmax(0, 1fr);
    }
    .dre-search__stale--loading {
      opacity: 1;
    }
  }

  @media (max-width: 767px) {
    .dre-search__layout {
      /* minmax(0, …) again here — the single mobile column must be allowed to
         shrink below content width, or the facet panel overflows the screen. */
      grid-template-columns: minmax(0, 1fr);
      gap: var(--space-md, 1rem);
    }
    .dre-search__facets-toggle {
      display: flex;
    }
    /* Collapsed by default; the toggle reveals it as an inline panel. */
    .dre-search__facets {
      display: none;
      position: static;
      max-height: none;
      overflow: visible;
      padding-inline: 0;
      border-inline-end: none;
      border-bottom: 1px solid var(--border-light, #eae8e3);
      padding-block-end: var(--space-md, 1rem);
    }
    .dre-search__facets--open {
      display: block;
    }
  }
</style>
