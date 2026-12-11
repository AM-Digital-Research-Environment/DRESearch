<script lang="ts">
  import type { Doc } from '../lib/types';
  import { provideCardFilters } from '../lib/cardFilters';
  import { filterFieldLabel } from '../lib/i18n';
  import { cardFor } from './cards';
  interface Props {
    doc: Doc;
    itemUrlBase: string;
    filterableFields?: string[];
    onHandoff: (profile: string, field?: string, value?: string) => void;
  }
  const { doc, itemUrlBase, filterableFields, onHandoff }: Props = $props();
  const profile = $derived(doc._profile ?? '');
  const Card = $derived(cardFor(doc._kind));
  // The merged list has no filters of its own: a card value is never pressed,
  // and pressing one opens its corpus's tab filtered by it.
  provideCardFilters({
    isActive: () => false,
    canFilter: (field) => filterableFields === undefined || filterableFields.includes(field),
    toggle: (field, value) => onHandoff(profile, field, value),
    label: filterFieldLabel,
  });
</script>

<div class="dre-mixed">
  <!-- data-print: the corpus label is part of the hit, so it prints. -->
  <button type="button" data-print class="dre-mixed__source" onclick={() => onHandoff(profile)}>
    {doc._profile_label ?? profile}
  </button>
  <Card {doc} {itemUrlBase} {profile} />
</div>

<style>
  .dre-mixed {
    display: flex;
    flex-direction: column;
    gap: var(--space-xs, 0.25rem);
  }
  .dre-mixed__source {
    align-self: flex-end;
    margin: 0;
    min-height: 1.5rem;
    padding: 0 var(--space-2, 0.5rem);
    border: 1px solid var(--border, #dbd7d1);
    border-radius: var(--radius-full, 9999px);
    background: var(--surface-sunken, #f3f0eb);
    color: var(--primary-text, #006440);
    font: inherit;
    font-size: var(--text-xs, 0.8125rem);
    font-weight: 600;
    cursor: pointer;
  }
  /* It opens the corpus's tab: show that it reacts, as the card chips do. */
  .dre-mixed__source:hover {
    border-color: var(--primary, #007a50);
    background: var(--primary-muted, #e4f0e6);
  }
  .dre-mixed__source:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }
</style>
