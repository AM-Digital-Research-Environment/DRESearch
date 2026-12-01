<script lang="ts">
  import { tick, type Snippet } from 'svelte';
  import type { ActiveFilters, Facet, FacetSearch } from '../lib/types';
  import { t, filterFieldLabel } from '../lib/i18n';
  import FacetGroup from './FacetGroup.svelte';
  import FilterChip from './FilterChip.svelte';
  import { buildFilterChips, type FilterChipModel, type ValueLabels } from '../lib/filterChips';

  interface Props {
    /** Facet counts from the latest response (arbitrary order). */
    facets: Facet[];
    searchValues?: FacetSearch;
    /** Changes whenever the search scope does, so searched facet lists refresh. */
    scopeKey?: string;
    /** Display order (the block's configured facet list). */
    order: string[];
    /** field => label. */
    labels: Record<string, string>;
    /** What a chip shows for an id filter value (lib/filterChips.ts). */
    valueLabels?: ValueLabels;
    selected: ActiveFilters;
    activeCount: number;
    onToggle: (field: string, value: string, checked: boolean) => void;
    onClearAll: () => void;
    /** Optional extra control rendered above the facet groups (e.g. a year slider). */
    prepend?: Snippet;
    /** 3 under a titled block's <h2>, else 2 (see lib/headings.ts). */
    headingLevel?: 2 | 3;
  }

  const {
    facets,
    order,
    labels,
    valueLabels = {},
    selected,
    activeCount,
    onToggle,
    onClearAll,
    prepend,
    searchValues,
    scopeKey = '',
    headingLevel = 2,
  }: Props = $props();

  function labelFor(field: string): string {
    // Sidebar facets carry a server-translated label; a filter added from a result
    // card may target a non-sidebar field (e.g. an author) — fall back to its
    // friendly name so the active-filter chip never reads a raw field id.
    return labels[field] ?? filterFieldLabel(field);
  }

  // Order the response facets by the configured order; drop empty ones.
  const orderedFacets = $derived(
    order
      .map((field) => facets.find((f) => f.field === field))
      .filter((f): f is Facet => !!f && f.counts.length > 0),
  );

  const chips = $derived(buildFilterChips(selected, labels, null, null, '', valueLabels));
  let rootEl = $state<HTMLElement>();
  let headingEl = $state<HTMLElement>();
  async function removeChip(chip: FilterChipModel): Promise<void> {
    const index = chips.indexOf(chip);
    onToggle(chip.field, chip.value, false);
    // The pressed chip unmounts with its filter: hand focus to the chip that
    // takes its place, else the previous one, else the Filters heading,
    // rather than drop it to the page.
    await tick();
    const left = rootEl?.querySelectorAll<HTMLButtonElement>('.dre-facets__chips button') ?? [];
    (left[Math.min(index, left.length - 1)] ?? headingEl)?.focus();
  }
</script>

<div class="dre-facets" bind:this={rootEl}>
  <header class="dre-facets__header">
    <svelte:element
      this={`h${headingLevel}`}
      class="dre-facets__heading"
      tabindex="-1"
      bind:this={headingEl}
    >
      {t('filters')}
    </svelte:element>
    {#if activeCount > 0}
      <button type="button" class="dre-facets__clear-all" onclick={onClearAll}>
        {t('clear_all_filters')}
      </button>
    {/if}
  </header>

  {#if chips.length > 0}
    <section class="dre-facets__active" aria-label={t('active_filters')}>
      <ul class="dre-facets__chips">
        {#each chips as chip (chip.field + '|' + chip.value)}
          <li>
            <FilterChip {chip} onRemove={(c) => void removeChip(c)} />
          </li>
        {/each}
      </ul>
    </section>
  {/if}

  {#if orderedFacets.length === 0 && !prepend}
    <p class="dre-facets__empty">{t('search_to_see_options')}</p>
  {:else}
    <div class="dre-facets__groups">
      {@render prepend?.()}
      {#each orderedFacets as facet (facet.field)}
        {#if facet.field === 'has_fulltext'}
          <button
            type="button"
            class:dre-facets__fulltext-active={(selected.has_fulltext ?? []).includes('Yes')}
            class="dre-facets__fulltext"
            aria-pressed={(selected.has_fulltext ?? []).includes('Yes')}
            onclick={() =>
              onToggle('has_fulltext', 'Yes', !(selected.has_fulltext ?? []).includes('Yes'))}
          >
            {labelFor(facet.field)}
          </button>
        {:else}
          <FacetGroup
            field={facet.field}
            label={labelFor(facet.field)}
            counts={facet.counts}
            selected={selected[facet.field] ?? []}
            {onToggle}
            {searchValues}
            {scopeKey}
          />
        {/if}
      {/each}
    </div>
  {/if}
</div>

<style>
  .dre-facets {
    display: flex;
    flex-direction: column;
  }
  .dre-facets__header {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-sm, 0.5rem);
    padding-block: var(--space-xs, 0.25rem) var(--space-sm, 0.5rem);
    border-bottom: 1px solid var(--border, #dbd7d1);
  }
  .dre-facets__heading {
    margin: 0;
    /* It's a heading, so the host theme would render it in the display serif;
       force the body face so it reads as a UI eyebrow, like the facet-group
       labels below it (Spectral caps at 13px look out of place here). */
    font-family: var(
      --font-body,
      'Hanken Grotesk',
      system-ui,
      -apple-system,
      'Segoe UI',
      Roboto,
      'Helvetica Neue',
      sans-serif
    );
    font-size: var(--text-xs, 0.8125rem);
    font-weight: 700;
    letter-spacing: var(--tracking-wide, 0.04em);
    text-transform: uppercase;
    color: var(--ink-strong, #261d15);
  }
  .dre-facets__clear-all {
    /* Plain text link — reset the native button chrome. */
    background: none;
    border: none;
    color: var(--primary, #007a50);
    cursor: pointer;
    font-size: var(--text-xs, 0.8125rem);
    padding: 0;
  }
  .dre-facets__clear-all:hover {
    color: var(--primary, #007a50);
    text-decoration: underline;
  }
  .dre-facets__clear-all:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }

  .dre-facets__active {
    padding-block: var(--space-sm, 0.5rem);
  }
  .dre-facets__chips {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-xs, 0.25rem);
  }
  .dre-facets__groups {
    display: flex;
    flex-direction: column;
  }
  .dre-facets__fulltext {
    margin-block: var(--space-md, 1rem) 0;
    min-height: var(--size-control-md, 2.5rem);
    padding: var(--space-2, 0.5rem) var(--space-3, 0.75rem);
    /* A control's border, not a separator's (DESIGN-INTEGRATION.md, Form
       controls): --border is too faint to mark the button's edge. */
    border: 1px solid var(--border-strong, #bfbab3);
    border-radius: var(--radius-md, 0.5rem);
    background: var(--surface, #fdfcf9);
    color: var(--ink, #3c342d);
    font: inherit;
    font-size: var(--text-sm, 0.9375rem);
    text-align: start;
    cursor: pointer;
  }
  .dre-facets__fulltext:hover,
  .dre-facets__fulltext-active {
    border-color: var(--primary, #007a50);
    background: color-mix(in srgb, var(--primary, #007a50) 12%, var(--surface, #fdfcf9));
  }
  .dre-facets__fulltext:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }
  /* Forced colours repaint the border and fill that mark the active toggle. */
  @media (forced-colors: active) {
    .dre-facets__fulltext-active {
      outline: 2px solid Highlight;
    }
  }
  .dre-facets__empty {
    padding-block: var(--space-md, 1rem);
    color: var(--muted, #716a66);
    font-size: var(--text-sm, 0.9375rem);
    margin: 0;
  }
</style>
