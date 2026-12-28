<script lang="ts">
  import type { Doc } from '../lib/types';
  import { cardTitleTag } from '../lib/headings';
  import { formatDate, t } from '../lib/i18n';
  import { markedLookup } from '../lib/highlight';
  import { cardSnippet, cardTitle, linkedPeople, recordUrl, titleMarkup } from '../lib/resultCard';
  import { safeExternalUrl } from '../lib/text';
  import FilterLink from './FilterLink.svelte';
  import Highlight from './Highlight.svelte';
  import FilterButton from './FilterButton.svelte';
  import MatchedIn from './MatchedIn.svelte';
  import RecordLink from './RecordLink.svelte';
  import CardThumb from './CardThumb.svelte';
  import '../styles/card.css';

  /**
   * One podcast-episode card:
   *
   *   ┌────────────────────────────────────────────────┐
   *   │ ┌────┐  EPISODE 34 · 28 Jan 2026                 │
   *   │ │logo│  Episode title                            │
   *   │ │    │  [Cluster Conversations]   ← series chip   │
   *   │ └────┘  Guest: Ute Fendler        ← person link   │
   *   │         Short abstract…                           │
   *   │         [ Listen ↗ ]                              │
   *   └────────────────────────────────────────────────┘
   *
   * The thumbnail is the podcast SERIES logo (every episode of a series shares it).
   * The series chip adds that series as a facet filter; hosts and guests link to
   * their person page; "Listen" opens the external episode/audio link. Matched
   * query terms are highlighted in the title, byline and snippet.
   */

  interface Props {
    doc: Doc;
    itemUrlBase: string;
  }

  const { doc, itemUrlBase }: Props = $props();
  const titleTag = cardTitleTag();

  const url = $derived(recordUrl(itemUrlBase, doc.id));
  const title = $derived(cardTitle(doc));
  const titleHl = $derived(titleMarkup(doc));

  const episode = $derived(doc.episode);
  const dateLabel = $derived(formatDate(doc.date_s));

  const series = $derived(doc.series_s ?? '');

  const hosts = $derived(linkedPeople(itemUrlBase, doc.host_ss, doc.host_ids));
  const hostHl = $derived(markedLookup(doc, 'host_ss'));
  const guests = $derived(linkedPeople(itemUrlBase, doc.guest_ss, doc.guest_ids));
  const guestHl = $derived(markedLookup(doc, 'guest_ss'));
  const engineers = $derived(linkedPeople(itemUrlBase, doc.engineer_ss, doc.engineer_ids));
  const engineerHl = $derived(markedLookup(doc, 'engineer_ss'));

  const languages = $derived(doc.language_ss ?? []);
  const hasTranscript = $derived(doc.has_transcript === true);

  // Abstract: the matched window when it matched, else the plain abstract.
  const snippet = $derived(cardSnippet(doc, ['abstract']));

  const listen = $derived(safeExternalUrl(doc.url_s));
</script>

<article
  class={['dre-shell dre-shell--media dre-pcard', { 'dre-shell--no-thumb': !doc.thumbnail_url }]}
>
  <CardThumb href={url} url={doc.thumbnail_url} shape="logo" />

  <div class="dre-shell__body">
    <header class="dre-shell__head dre-pcard__head">
      {#if episode != null}
        <span class="dre-pcard__episode">{t('episode_label', { n: episode })}</span>
      {/if}
      {#if dateLabel}
        <span class="dre-pcard__date">{dateLabel}</span>
      {/if}
    </header>

    <svelte:element this={titleTag} class="dre-shell__title">
      <a href={url}><Highlight value={titleHl ?? title} /></a>
    </svelte:element>

    {#if series}
      <ul class="dre-shell__chips">
        <li>
          <FilterButton
            field="series_s"
            value={series}
            class="dre-shell__chip dre-shell__chip--accent"
          >
            {series}
          </FilterButton>
          <RecordLink {itemUrlBase} id={doc.series_id} name={series} />
        </li>
      </ul>
    {/if}

    {#if hosts.length > 0}
      <p class="dre-shell__line">
        <span class="dre-shell__label">{t('host_label')}</span>
        {#each hosts as p, i (p.name + '|' + i)}{i > 0 ? ', ' : ''}{#if p.href}<a
              class="dre-shell__person"
              href={p.href}
            >
              <Highlight value={hostHl.get(p.name) ?? p.name} />
            </a>{:else}<span><Highlight value={hostHl.get(p.name) ?? p.name} /></span>{/if}{/each}
      </p>
    {/if}

    {#if guests.length > 0}
      <p class="dre-shell__line">
        <span class="dre-shell__label">{t('guest_label')}</span>
        {#each guests as p, i (p.name + '|' + i)}{i > 0 ? ', ' : ''}{#if p.href}<a
              class="dre-shell__person"
              href={p.href}
            >
              <Highlight value={guestHl.get(p.name) ?? p.name} />
            </a>{:else}<span><Highlight value={guestHl.get(p.name) ?? p.name} /></span>{/if}{/each}
      </p>
    {/if}

    {#if engineers.length > 0}
      <p class="dre-shell__line">
        <span class="dre-shell__label">{t('engineer_label')}</span>
        {#each engineers as p, i (p.name + '|' + i)}{i > 0 ? ', ' : ''}{#if p.href}<a
              class="dre-shell__person"
              href={p.href}
            >
              <Highlight value={engineerHl.get(p.name) ?? p.name} />
            </a>{:else}<span>
              <Highlight value={engineerHl.get(p.name) ?? p.name} />
            </span>{/if}{/each}
      </p>
    {/if}

    {#if snippet}
      <p class="dre-shell__snippet"><Highlight value={snippet} /></p>
    {/if}

    {#if languages.length > 0}
      <p class="dre-shell__meta">
        <span class="dre-shell__label">{t('language_label')}</span>
        {#each languages as l, i (l + '|' + i)}{i > 0 ? ' · ' : ''}<FilterLink
            field="language_ss"
            value={l}
          >
            {l}
          </FilterLink>{/each}
      </p>
    {/if}

    {#if hasTranscript || listen}
      <div class="dre-shell__footer">
        {#if hasTranscript}
          <span class="dre-shell__badge" title={t('transcript_label')}>
            {t('transcript_label')}
          </span>
        {/if}
        {#if listen}
          <a class="dre-shell__external" href={listen} target="_blank" rel="noopener noreferrer">
            {t('listen_label')}
          </a>
        {/if}
      </div>
    {/if}

    <MatchedIn {doc} exclude={['title', 'abstract', 'host_ss', 'guest_ss', 'engineer_ss']} />
  </div>
</article>

<style>
  /* The shell, thumbnail, title, chips, bylines and footer are styles/card.css. */
  .dre-pcard__head {
    justify-content: normal;
    color: var(--ink-light, #5f5650);
    font-size: var(--text-xs, 0.8125rem);
    font-weight: 600;
    letter-spacing: var(--tracking-wide, 0.04em);
    font-variant-numeric: tabular-nums;
  }
  .dre-pcard__episode {
    text-transform: uppercase;
    color: var(--primary-text, #006440);
  }
  /* A separator only between an episode number and the date: keyed on
     the number, as the chronicle card does, not on the thumbnail (an
     episode with a thumbnail and no number began with a stray "·"). */
  .dre-pcard__episode + .dre-pcard__date::before {
    content: '· ';
    color: var(--muted, #716a66);
  }
  /* The language is a FilterLink span — see that component for the styling. */
</style>
