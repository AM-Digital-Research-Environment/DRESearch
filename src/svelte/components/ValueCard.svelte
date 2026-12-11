<script lang="ts">
  import type { Doc } from '../lib/types';
  import { cardTitleTag } from '../lib/headings';
  import { publicationsLabel } from '../lib/i18n';
  import { cardTitle, titleMarkup, valueSearchUrl } from '../lib/resultCard';
  import Highlight from './Highlight.svelte';
  import '../styles/card.css';

  /**
   * One value of a value corpus: an ICDL author or subject, which is a plain
   * string on the records rather than a record of its own.
   *
   *   ┌──────────────────────────────────────────────────┐
   *   │ Hackett, Rosalind I. J.                             │  ← opens the bibliography filtered on it
   *   │ 12 publications                                     │
   *   └──────────────────────────────────────────────────┘
   *
   * There is no page to link to, so the name opens the site's search on the
   * source corpus with this value as a filter.
   */

  interface Props {
    doc: Doc;
    itemUrlBase: string;
  }

  const { doc, itemUrlBase }: Props = $props();
  const titleTag = cardTitleTag();

  const url = $derived(valueSearchUrl(itemUrlBase, doc));
  const name = $derived(cardTitle(doc));
  const nameHl = $derived(titleMarkup(doc));
  const count = $derived(doc.record_count ?? 0);
</script>

<article class="dre-shell dre-value">
  <svelte:element this={titleTag} class="dre-shell__title">
    {#if url}
      <a href={url}><Highlight value={nameHl ?? name} /></a>
    {:else}
      <Highlight value={nameHl ?? name} />
    {/if}
  </svelte:element>
  {#if count > 0}
    <p class="dre-shell__counts">{publicationsLabel(count)}</p>
  {/if}
</article>

<style>
  /* The shell, name and counts are styles/card.css. */
  .dre-value {
    display: flex;
    flex-direction: column;
    gap: var(--space-xs, 0.25rem);
  }
</style>
