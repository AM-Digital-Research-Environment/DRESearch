<script lang="ts">
  import '../styles/a11y.css';
  import type { ViewMode } from '../lib/types';
  import { t } from '../lib/i18n';
  interface Props {
    value: ViewMode;
    options: ViewMode[];
    onChange: (next: ViewMode) => void;
  }
  const { value, options, onChange }: Props = $props();
</script>

<div class="dre-view" role="group" aria-label={t('view_label')}>
  {#each options as option (option)}
    <button
      type="button"
      class={{ 'dre-view__active': value === option }}
      aria-pressed={value === option}
      onclick={() => onChange(option)}
    >
      {#if option === 'list'}<svg viewBox="0 0 20 20" aria-hidden="true">
          <path d="M3 4h2v2H3zm4 0h10v2H7zM3 9h2v2H3zm4 0h10v2H7zM3 14h2v2H3zm4 0h10v2H7z" />
        </svg>
      {:else if option === 'gallery'}<svg viewBox="0 0 20 20" aria-hidden="true">
          <path d="M3 3h6v6H3zm8 0h6v6h-6zM3 11h6v6H3zm8 0h6v6h-6z" />
        </svg>
      {:else}<svg viewBox="0 0 20 20" aria-hidden="true">
          <path d="m2 5 5-2 6 2 5-2v12l-5 2-6-2-5 2zm6-.5v9l4 1.4v-9zm6 1.4v8.6l2-.8V5.1z" />
        </svg>{/if}
      <span class="dre-sr-only-narrow">{t(`view_${option}`)}</span>
    </button>
  {/each}
</div>

<style>
  .dre-view {
    display: inline-flex;
    /* The secondary buttons' outline (styles/buttons.css), which share its row. */
    border: 1px solid var(--border-strong, #bfbab3);
    border-radius: var(--radius-md, 0.5rem);
    overflow: hidden;
  }
  button {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1, 0.25rem);
    /* Less the group's border, so the group is 44px like the sort select
       beside it, not 46px. */
    min-height: calc(var(--size-control-lg, 2.75rem) - 2px);
    min-width: var(--size-control-lg, 2.75rem);
    justify-content: center;
    margin: 0;
    padding: var(--space-1, 0.25rem) var(--space-2, 0.5rem);
    border: 0;
    border-inline-end: 1px solid var(--border, #dbd7d1);
    background: var(--surface, #fdfcf9);
    color: var(--ink-light, #5f5650);
    font: inherit;
    font-size: var(--text-xs, 0.8125rem);
    cursor: pointer;
  }
  button:last-child {
    border-inline-end: 0;
  }
  button:hover,
  .dre-view__active {
    background: var(--surface-sunken, #f3f0eb);
    color: var(--ink, #3c342d);
  }
  .dre-view__active {
    box-shadow: inset 0 -2px var(--primary, #007a50);
    font-weight: 700;
  }
  button:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: -2px;
  }
  /* Forced colours drop the fill and the inset underline that mark the
     current view. */
  @media (forced-colors: active) {
    .dre-view__active {
      outline: 2px solid Highlight;
      outline-offset: -2px;
    }
  }
  svg {
    width: 1rem;
    height: 1rem;
    fill: currentColor;
  }
</style>
