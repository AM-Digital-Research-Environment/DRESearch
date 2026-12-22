<script lang="ts">
  import type { Doc } from '../lib/types';
  import { t, matchFieldLabel, withColon } from '../lib/i18n';
  import { RESTRICTED_TEXT_FIELD } from '../lib/highlight';
  import Highlight from './Highlight.svelte';

  /**
   * A compact "Matched in …" line for query matches that fall in a searchable
   * field the card doesn't otherwise display (e.g. a Subject or Tag on a research
   * item) — so the reader always sees *why* a result matched. Fields the card
   * already shows highlighted are passed in `exclude`. Renders nothing when there
   * are no off-card matches (the common case), so it's safe to drop on any card.
   *
   * A match in a restricted full text gets a line of its own: the server sends
   * one capped excerpt around it, labelled so the reader knows the complete
   * text is not open to them (the record page does not show it either).
   */
  interface Props {
    doc: Doc;
    /** Fields the card already surfaces highlighted (omit them here). */
    exclude?: string[];
  }

  const { doc, exclude = [] }: Props = $props();

  const items = $derived.by(() => {
    const hl = doc._highlights ?? {};
    const skip = new Set([...exclude, RESTRICTED_TEXT_FIELD]);
    const out: { field: string; label: string; snippet: string }[] = [];
    for (const [field, snippets] of Object.entries(hl)) {
      const snippet = snippets?.[0];
      if (skip.has(field) || snippet === undefined) {
        continue;
      }
      out.push({ field, label: matchFieldLabel(field), snippet });
    }
    return out;
  });

  const restricted = $derived(doc._highlights?.[RESTRICTED_TEXT_FIELD]?.[0] ?? null);
</script>

{#if items.length > 0}
  <p class="dre-match">
    <span class="dre-match__label">{t('matched_in')}</span>
    {#each items as it, i (it.field)}{#if i > 0}<span class="dre-match__sep"> · </span>{/if}<span
        class="dre-match__field"
      >
        {withColon(it.label)}
      </span>
      <Highlight value={it.snippet} />{/each}
  </p>
{/if}
{#if restricted !== null}
  <p class="dre-match dre-match--restricted">
    <span class="dre-match__label">{t('matched_restricted')}</span>
    <span class="dre-match__excerpt"><Highlight value={restricted} /></span>
    <span class="dre-match__note">{t('restricted_note')}</span>
  </p>
{/if}

<style>
  .dre-match {
    margin: var(--space-xs, 0.25rem) 0 0;
    font-size: var(--text-xs, 0.8125rem);
    line-height: var(--leading-normal, 1.6);
    color: var(--ink-light, #5f5650);
  }
  .dre-match__label {
    color: var(--ink-light, #5f5650);
    font-weight: 700;
    font-size: var(--text-xs, 0.8125rem);
    letter-spacing: var(--tracking-wide, 0.04em);
    text-transform: uppercase;
    margin-inline-end: var(--space-1, 0.25rem);
  }
  .dre-match__field {
    color: var(--muted, #716a66);
    font-weight: 600;
  }
  .dre-match__sep {
    color: var(--muted, #716a66);
  }
  .dre-match__label,
  .dre-match__excerpt,
  .dre-match__note {
    overflow-wrap: anywhere;
  }
  .dre-match__note {
    display: block;
    color: var(--muted, #716a66);
    font-style: italic;
  }
</style>
