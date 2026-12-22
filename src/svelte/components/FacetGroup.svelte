<script lang="ts">
  import { untrack } from 'svelte';
  import type { FacetCount, FacetSearch } from '../lib/types';
  import { formatNumber, t } from '../lib/i18n';
  import { foldAccents } from '../lib/text';

  interface Props {
    field: string;
    searchValues?: FacetSearch;
    label: string;
    counts: FacetCount[];
    selected: string[];
    onToggle: (field: string, value: string, checked: boolean) => void;
    /** Changes with the search scope: a searched list re-counts, kept on screen. */
    scopeKey?: string;
  }

  const { field, label, counts, selected, onToggle, searchValues, scopeKey = '' }: Props = $props();

  const COLLAPSED = 8;
  // Unique per mounted group (several blocks may facet the same field).
  const uid = $props.id();
  const headingId = `dre-facet-${uid}`;

  let open = $state(true);
  let query = $state('');
  let remote = $state<FacetCount[] | null>(null);
  let loading = $state(false);
  let failed = $state(false);

  // The text the current remote list answers. Not reactive: it only decides
  // whether a re-run is a new search (clear the list) or a re-count of the same
  // search under a changed scope (keep the list, swap counts when they arrive —
  // ticking a value must not empty the list it was ticked in).
  let answeredQuery = '';

  $effect(() => {
    const value = query.trim();
    void scopeKey;
    const search = searchValues;
    const controller = new AbortController();
    if (value !== answeredQuery) {
      remote = null;
    }
    failed = false;
    // Untracked: the answer this effect stores in `remote` must not re-run it,
    // or every answer schedules the next request, four a second for as long as
    // the box holds text.
    loading = value !== '' && !!search && untrack(() => remote === null);
    if (!value || !search) {
      answeredQuery = '';
      return;
    }
    const timer = window.setTimeout(() => {
      search(field, value, controller.signal)
        .then((result) => {
          if (!controller.signal.aborted) {
            remote = result;
            answeredQuery = value;
          }
        })
        .catch(() => {
          if (!controller.signal.aborted) failed = true;
        })
        .finally(() => {
          if (!controller.signal.aborted) loading = false;
        });
    }, 250);
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  });

  // Once a facet has more values than fit comfortably, offer a type-to-filter box
  // and scroll the list — no "show N more" expander.
  // Kept while the box holds text: a narrowed result set can drop the facet to
  // a few values, and unmounting the box then would strand its filter with no
  // way to clear it.
  const searchable = $derived(counts.length > COLLAPSED || query.trim() !== '');

  const searching = $derived(query.trim() !== '');
  // Match accent-insensitively (fold diacritics + lowercase on both sides), so
  // "Rudiger" finds "Rüdiger" — same behaviour as the server-side search bar.
  const visible = $derived.by(() => {
    const q = foldAccents(query.trim());
    if (q === '') {
      return counts;
    }
    if (searchValues) return remote ?? [];
    return counts.filter((c) => foldAccents(c.value).includes(q));
  });
</script>

<section class="dre-facet">
  <button
    type="button"
    id={headingId}
    class="dre-facet__heading"
    aria-expanded={open}
    onclick={() => (open = !open)}
  >
    <span class="dre-facet__label">{label}</span>
    {#if selected.length > 0}
      <span class="dre-facet__badge">{selected.length}</span>
    {/if}
    <span class="dre-facet__chevron" aria-hidden="true">{open ? '▾' : '▸'}</span>
  </button>

  {#if open}
    {#if searchable}
      <div class="dre-facet__search">
        <input
          type="search"
          class="dre-facet__search-input"
          placeholder={t('facet_search_placeholder', { label })}
          aria-label={t('facet_search_placeholder', { label })}
          bind:value={query}
        />
      </div>
    {/if}

    {#if searchable}
      <!-- Persistent while the value search exists: a live region inserted
           together with its text is often not announced. -->
      <p class="dre-facet__status" role="status">
        {loading ? t('loading') : failed ? t('facet_search_failed') : ''}
      </p>
    {/if}

    {#if visible.length > 0}
      <!-- The group wraps the list: role="group" on the <ul> itself stripped its
           list semantics and orphaned the <li>s (axe "listitem"). -->
      <div role="group" aria-labelledby={headingId}>
        <ul class="dre-facet__list">
          {#each visible as c (c.value)}
            <li>
              <label class="dre-facet__option">
                <input
                  type="checkbox"
                  checked={selected.includes(c.value)}
                  onchange={(e) =>
                    onToggle(field, c.value, (e.currentTarget as HTMLInputElement).checked)}
                />
                <span class="dre-facet__value" title={c.value}>{c.value}</span>
                {#if c.count !== null}
                  <span class="dre-facet__count">{formatNumber(c.count)}</span>
                {/if}
              </label>
            </li>
          {/each}
        </ul>
      </div>
    {:else if searching && !loading && !failed}
      <p class="dre-facet__nomatch">{t('facet_no_matches')}</p>
    {/if}
  {/if}
</section>

<style>
  .dre-facet {
    padding-block: var(--space-md, 1rem);
    border-bottom: 1px solid var(--border-light, #eae8e3);
  }
  .dre-facet:last-child {
    border-bottom: none;
  }
  .dre-facet__heading {
    display: flex;
    align-items: center;
    gap: var(--space-xs, 0.25rem);
    width: 100%;
    padding: 0;
    /* Reset the native button chrome — this toggle reads as a plain heading. */
    background: none;
    border: none;
    cursor: pointer;
    font: inherit;
    color: var(--ink-strong, #261d15);
    font-size: var(--text-xs, 0.8125rem);
    font-weight: 700;
    letter-spacing: var(--tracking-wide, 0.04em);
    text-transform: uppercase;
    text-align: start;
  }
  .dre-facet__heading:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }
  .dre-facet__heading:hover {
    color: var(--primary-text, #006440);
  }
  .dre-facet__label {
    flex: 1;
  }
  .dre-facet__badge {
    background: var(--primary, #007a50);
    color: var(--primary-contrast, #fcfcf9);
    border-radius: var(--radius-full, 9999px);
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 var(--space-2, 0.5rem);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: var(--text-xs, 0.8125rem);
    font-weight: 600;
    letter-spacing: var(--tracking-normal, 0);
    font-variant-numeric: tabular-nums;
  }
  .dre-facet__chevron {
    color: var(--ink-light, #5f5650);
    font-size: var(--text-xs, 0.8125rem);
  }

  .dre-facet__search {
    margin-top: var(--space-sm, 0.5rem);
  }
  /* Reset the host theme's generic input chrome and apply a compact field. */
  .dre-facet__search-input {
    box-sizing: border-box;
    width: 100%;
    /* A dense control: --size-control-sm, as the contract allows for filters. */
    height: var(--size-control-sm, 2.25rem);
    margin: 0;
    padding: 0 var(--space-2, 0.5rem);
    border: 1px solid var(--field-border, #8b857f);
    border-radius: var(--radius-md, 0.5rem);
    background: var(--surface, #fdfcf9);
    color: var(--ink, #3c342d);
    font: inherit;
    font-size: var(--text-sm, 0.9375rem);
    box-shadow: none;
    -webkit-appearance: none;
    appearance: none;
  }
  /* iOS Safari zooms the page into a focused field under 16px. */
  @media (pointer: coarse) {
    .dre-facet__search-input {
      font-size: max(1rem, var(--text-sm, 0.9375rem));
    }
  }
  .dre-facet__search-input::placeholder {
    color: var(--muted, #716a66);
  }
  .dre-facet__search-input:focus,
  .dre-facet__search-input:focus-visible {
    /* The theme's field focus (DRE-theme base/elements/_fields.scss): the ring is
       a box-shadow, which forced-colors mode drops, so the outline stays —
       transparent — and is painted in the system focus colour there. */
    outline: 2px solid transparent;
    border-color: var(--primary, #007a50);
    box-shadow: var(--ring-focus, 0 0 0 3px rgba(0, 122, 80, 0.32));
  }

  .dre-facet__status:empty {
    display: none;
  }
  .dre-facet__status {
    margin: var(--space-sm, 0.5rem) 0 0;
    color: var(--muted, #716a66);
    font-size: var(--text-sm, 0.9375rem);
  }

  .dre-facet__list {
    list-style: none;
    margin: var(--space-sm, 0.5rem) 0 0;
    /* The end padding keeps the right-aligned counts clear of the scrollbar.
       An overlay scrollbar (Firefox and macOS by default) takes no layout
       space and drew over them, clipping "229" to "22"; scrollbar-gutter
       reserves the space of a classic one. */
    padding: 0 var(--space-3, 0.75rem) 0 0;
    display: flex;
    flex-direction: column;
    gap: var(--space-1, 0.25rem);
    /* Keep a long (searched) list from dominating the sidebar; scroll within. */
    max-height: 22rem;
    overflow-y: auto;
    scrollbar-gutter: stable;
    scrollbar-width: thin;
    scrollbar-color: var(--border-strong, #bfbab3) transparent;
  }
  /* The theme tints checkboxes from its form-field rules; set here too, so
     the boxes keep the brand colour where those rules are absent. */
  .dre-facet__option input {
    accent-color: var(--primary, #007a50);
  }
  .dre-facet__option {
    display: flex;
    align-items: center;
    gap: var(--space-sm, 0.5rem);
    padding: var(--space-1, 0.25rem);
    border-radius: var(--radius-sm, 0.375rem);
    cursor: pointer;
    font-size: var(--text-sm, 0.9375rem);
    color: var(--ink, #3c342d);
  }
  .dre-facet__option:hover {
    background: var(--surface-sunken, #f3f0eb);
  }
  .dre-facet__value {
    flex: 1;
    /* min-width:0 is what lets the ellipsis below actually fire: a flex item's
       default min-width is `auto` (≈ its content's min-content width), so a long
       unbreakable label would otherwise refuse to shrink and push the whole rail
       past the viewport on mobile (where the column is an uncapped 1fr). The full
       value stays available via the `title` tooltip. */
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .dre-facet__count {
    color: var(--ink-light, #5f5650);
    font-size: var(--text-xs, 0.8125rem);
    font-variant-numeric: tabular-nums;
  }
  .dre-facet__nomatch {
    margin: var(--space-sm, 0.5rem) 0 0;
    padding: var(--space-1, 0.25rem);
    color: var(--muted, #716a66);
    font-size: var(--text-sm, 0.9375rem);
  }
</style>
