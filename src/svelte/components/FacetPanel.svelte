<script lang="ts">
  import type { Snippet } from 'svelte';
  import type { ActiveFilters, Facet, FacetSearch } from '../lib/types';
  import { t, filterFieldLabel } from '../lib/i18n';
  import FacetGroup from './FacetGroup.svelte';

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
    selected: ActiveFilters;
    activeCount: number;
    onToggle: (field: string, value: string, checked: boolean) => void;
    onClearAll: () => void;
    /** Optional extra control rendered above the facet groups (e.g. a year slider). */
    prepend?: Snippet;
    /** No results yet, or the search failed: there is no set to say anything about. */
    pending?: boolean;
    /** 3 under a titled block's <h2>, else 2 (see lib/headings.ts). */
    headingLevel?: 2 | 3;
  }

  const {
    facets,
    order,
    labels,
    selected,
    activeCount,
    onToggle,
    onClearAll,
    prepend,
    searchValues,
    scopeKey = '',
    pending = false,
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
</script>

<!-- The active filters show once, as chips beside the result count
     (ResultSummary); a second row here only repeated them. -->
<div class="dre-facets">
  <header class="dre-facets__header">
    <svelte:element this={`h${headingLevel}`} class="dre-facets__heading" tabindex="-1">
      {t('filters')}
    </svelte:element>
    {#if activeCount > 0}
      <button type="button" class="dre-facets__clear-all" onclick={onClearAll}>
        {t('clear_all_filters')}
      </button>
    {/if}
  </header>

  {#if orderedFacets.length === 0 && !prepend}
    {#if !pending}<p class="dre-facets__empty">{t('search_to_see_options')}</p>{/if}
  {:else}
    <div class="dre-facets__groups">
      {@render prepend?.()}
      {#each orderedFacets as facet (facet.field)}
        {#if facet.field === 'has_fulltext'}
          <button
            type="button"
            class={[
              'dre-facets__fulltext',
              { 'dre-facets__fulltext-active': (selected.has_fulltext ?? []).includes('Yes') },
            ]}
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
    color: var(--primary-text, #006440);
    cursor: pointer;
    font-size: var(--text-xs, 0.8125rem);
    padding: 0;
  }
  .dre-facets__clear-all:hover {
    color: var(--primary-text, #006440);
    text-decoration: underline;
  }
  .dre-facets__clear-all:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }

  .dre-facets__groups {
    display: flex;
    flex-direction: column;
  }
  .dre-facets__fulltext {
    margin-block: var(--space-md, 1rem) 0;
    min-height: var(--size-control-md, 2.5rem);
    padding: var(--space-2, 0.5rem) var(--space-3, 0.75rem);
    /* A control's border, not a separator's (DESIGN.md, Neutral): the
       border families are hairlines; --field-border clears 3:1. */
    border: 1px solid var(--field-border, #8b857f);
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
    background: var(--primary-muted, #e4f0e6);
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
