<script lang="ts">
  import { t } from '../lib/i18n';
  import FilterLink from './FilterLink.svelte';
  import Highlight from './Highlight.svelte';

  /**
   * A byline's names, each a filter value. A paper with a hundred authors
   * filled a phone screen with its byline alone, so past {@link LIMIT} names
   * the rest wait behind a button — except a name the query matched, which is
   * why the record is in the list ("Matched in" leaves these fields out).
   */
  interface Props {
    names: string[];
    /** name => the name with its match marked (lib/highlight.ts markedLookup). */
    marked: Map<string, string>;
    separator?: string;
  }

  const { names, marked, separator = ', ' }: Props = $props();

  const LIMIT = 10;
  let expanded = $state(false);
  const shown = $derived(
    names
      .map((name, index) => ({ name, index }))
      .filter(({ name, index }) => expanded || index < LIMIT || marked.has(name)),
  );
  /** What stands before the name at `i`: nothing, the separator, or a gap in the list. */
  function before(i: number): string {
    if (i === 0) return '';
    const gap = (shown[i]?.index ?? 0) - (shown[i - 1]?.index ?? 0) > 1;
    return gap ? `${separator}… ` : separator;
  }
</script>

{#each shown as { name, index }, i (index)}{before(i)}<FilterLink field="creator_ss" value={name}>
    <Highlight value={marked.get(name) ?? name} />
  </FilterLink>{/each}{#if names.length > LIMIT}{expanded || shown.length === names.length
    ? ' '
    : '… '}<button
    type="button"
    class="dre-names__toggle"
    aria-expanded={expanded}
    onclick={() => (expanded = !expanded)}
  >
    {expanded ? t('show_fewer') : t('show_all_names', { n: names.length })}
  </button>{/if}

<style>
  .dre-names__toggle {
    /* A text button inside the line, not a pill of its own. */
    min-height: 1.5rem;
    margin: 0;
    padding: 0;
    border: 0;
    background: none;
    color: var(--primary-text, #006440);
    font: inherit;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
  }
  .dre-names__toggle:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }
</style>
