<script lang="ts">
  import type { FilterChipModel } from '../lib/filterChips';
  import { t, withColon } from '../lib/i18n';
  interface Props {
    chip: FilterChipModel;
    onRemove: (chip: FilterChipModel) => void;
  }
  const { chip, onRemove }: Props = $props();
</script>

<!-- data-print: the chip's text is the active filter, which the printed
     results keep (DRE-theme's print sheet drops every other button). -->
<button
  type="button"
  data-print
  class="dre-filter-chip"
  aria-label={t('remove_filter', { label: chip.label, value: chip.display })}
  onclick={() => onRemove(chip)}
>
  <span class="dre-filter-chip__label">{withColon(chip.label)}</span>
  <strong>{chip.display}</strong>
  <span class="dre-filter-chip__remove" aria-hidden="true">×</span>
</button>

<style>
  .dre-filter-chip {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1, 0.25rem);
    max-width: 100%;
    padding: var(--space-1, 0.25rem) var(--space-2, 0.5rem);
    border: 1px solid color-mix(in oklab, var(--primary, #007a50) 40%, var(--border, #dbd7d1));
    border-radius: var(--radius-full, 9999px);
    background: var(--surface, #fdfcf9);
    color: var(--ink, #3c342d);
    font: inherit;
    font-size: var(--text-xs, 0.8125rem);
    text-align: start;
    cursor: pointer;
  }
  .dre-filter-chip:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }
  .dre-filter-chip:hover {
    background: var(--primary, #007a50);
    border-color: var(--primary, #007a50);
    color: var(--primary-contrast, #fcfcf9);
  }
  .dre-filter-chip__label {
    color: var(--muted, #716a66);
  }
  .dre-filter-chip:hover .dre-filter-chip__label {
    color: inherit;
  }
  strong {
    overflow-wrap: anywhere;
  }
  @media print {
    .dre-filter-chip__remove {
      display: none;
    }
  }
</style>
