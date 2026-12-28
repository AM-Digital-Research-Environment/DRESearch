<script module lang="ts">
  // Per-instance id seed. The theme header mounts this bar more than once
  // (a collapsible mobile one + the desktop one), so every generated id must be
  // unique per instance — otherwise the suggestions listbox and its options
  // collide on duplicate ids and aria-controls/activedescendant break.
  let instanceSeq = 0;
  function nextInstanceId(): number {
    instanceSeq += 1;
    return instanceSeq;
  }
</script>

<script lang="ts">
  import type { SearchBarBootstrap, SuggestGroup, Suggestion } from '../lib/types';
  import { suggestAll } from '../lib/api';
  import { t } from '../lib/i18n';
  import { suggestionUrl } from '../lib/resultCard';
  import { MAX_QUERY_LENGTH } from '../lib/text';
  import { createTypeahead, type Typeahead } from '../lib/typeahead.svelte';

  /**
   * The theme header's federated search box.
   *
   * - Typing (debounced) fetches title suggestions across EVERY corpus from
   *   /suggest-all; the dropdown groups them by corpus with a type label.
   * - A suggestion is a shortcut straight to that record's Omeka page.
   * - Enter with nothing highlighted (or the "See all results" row) navigates to
   *   the federated results page with the typed query.
   * - `collapsible` (mobile): renders a magnifier button that expands the input
   *   as an overlay, so the box doesn't crowd a narrow header.
   *
   * The combobox itself (text, request races, keys, blur) is shared with the
   * block's SearchBox: lib/typeahead.svelte.ts.
   */

  interface Props {
    bootstrap: SearchBarBootstrap;
  }

  const { bootstrap }: Props = $props();

  // svelte-ignore state_referenced_locally
  let expanded = $state(!bootstrap.collapsible);
  let inputEl = $state<HTMLInputElement | undefined>(undefined);
  let toggleEl = $state<HTMLButtonElement | undefined>(undefined);

  const box: Typeahead<SuggestGroup> = createTypeahead<SuggestGroup>({
    fetch: (q, signal) => suggestAll(bootstrap.endpoints.suggest_all, q, signal),
    optionCount: () => optionCount,
    // The list opens for suggestions; "See all results" alone is not worth it.
    hasOptions: () => flat.length > 0,
    onEnter: (index) => {
      const hit = index >= seeAll ? flat[index - seeAll] : undefined;
      if (hit) goItem(hit);
      else submit(); // nothing highlighted, or "See all results"
    },
    onEscape: () => {
      if (!bootstrap.collapsible) return;
      expanded = false;
      // The input unmounts; hand focus back to the toggle that opened it.
      requestAnimationFrame(() => toggleEl?.focus());
    },
    onBlurClose: () => {
      if (bootstrap.collapsible && box.text.trim() === '') expanded = false;
    },
  });

  // Flat view of all suggestions, for keyboard nav across groups.
  const flat: Suggestion[] = $derived(box.items.flatMap((g) => g.suggestions));
  // "See all results" is the first option of the keyboard model (index 0)
  // whenever there is text; suggestions follow it. It used to be a bare link
  // the arrow keys could not reach.
  const seeAll: number = $derived(box.text.trim() !== '' ? 1 : 0);
  const optionCount: number = $derived(flat.length + seeAll);
  // Running index of each group's first suggestion in the option list.
  // The listbox is in the DOM: only then may the input name it
  // (aria-controls) or one of its options (aria-activedescendant).
  const listShown = $derived(box.open && box.items.length > 0);
  const offsets = $derived.by(() => {
    const acc: number[] = [];
    let n = seeAll;
    for (const g of box.items) {
      acc.push(n);
      n += g.suggestions.length;
    }
    return acc;
  });

  function itemUrl(suggestion: Suggestion): string {
    return suggestionUrl(bootstrap.item_url_base, suggestion);
  }

  function resultsUrl(q: string): string {
    const sep = bootstrap.results_url.includes('?') ? '&' : '?';
    return `${bootstrap.results_url}${sep}q=${encodeURIComponent(q)}`;
  }

  // Unique per-instance id namespace (see the module script above).
  const uid = `dre-bar-${nextInstanceId()}`;
  const inputId = `${uid}-input`;
  const suggestId = `${uid}-suggest`;
  const optionId = (i: number): string => `${uid}-opt-${i}`;

  // The desktop bar lives inside the theme's position:sticky header. Browsers
  // scroll a focused / typed-in field "into view" using its in-flow position
  // (near the top of the document), which yanks the page upward on focus and on
  // each keystroke once the visitor has scrolled down. The collapsible (mobile)
  // bar is an absolute overlay, so it is unaffected. Pin the scroll position
  // across these interactions — restore it on the next frame if the browser
  // moved us.
  function pinScroll(): void {
    if (bootstrap.collapsible) return;
    const x = window.scrollX;
    const y = window.scrollY;
    requestAnimationFrame(() => {
      if (Math.abs(window.scrollX - x) > 1 || Math.abs(window.scrollY - y) > 1) {
        window.scrollTo({ left: x, top: y, behavior: 'instant' });
      }
    });
  }

  function handleInput(e: Event): void {
    pinScroll();
    box.input((e.target as HTMLInputElement).value);
  }

  function handleClear(): void {
    box.clear();
    inputEl?.focus();
  }

  function goItem(suggestion: Suggestion): void {
    window.location.href = itemUrl(suggestion);
  }

  function submit(): void {
    const q = box.text.trim();
    if (q === '') {
      return;
    }
    window.location.href = resultsUrl(q);
  }

  // Keep the highlighted option visible: the list scrolls (max-height).
  $effect(() => {
    if (!box.open || box.activeIndex < 0) return;
    document.getElementById(optionId(box.activeIndex))?.scrollIntoView?.({ block: 'nearest' });
  });

  // A native click on the in-flow desktop field both focuses it and scrolls it
  // "into view" inside the sticky header, yanking the page upward. Focus it
  // ourselves with `preventScroll` instead (flicker-free). Skip when it is
  // already focused so a click to reposition the caret still behaves normally.
  function handlePointerDown(e: PointerEvent): void {
    if (bootstrap.collapsible || document.activeElement === inputEl) return;
    e.preventDefault();
    inputEl?.focus({ preventScroll: true });
  }

  function handleFocus(): void {
    pinScroll();
    box.focus();
  }

  function expand(): void {
    expanded = true;
  }

  // Focus the input when it expands (mobile toggle).
  $effect(() => {
    if (expanded && bootstrap.collapsible) {
      inputEl?.focus();
    }
  });
  $effect(() => () => box.destroy());
</script>

<div
  class={[
    'dre-search-bar',
    { 'dre-search-bar--collapsible': bootstrap.collapsible, 'dre-search-bar--expanded': expanded },
  ]}
  role="search"
>
  {#if bootstrap.collapsible && !expanded}
    <button
      bind:this={toggleEl}
      type="button"
      class="dre-search-bar__toggle"
      aria-label={bootstrap.placeholder || t('search_all_placeholder')}
      aria-expanded={expanded}
      onclick={expand}
    >
      <svg
        xmlns="http://www.w3.org/2000/svg"
        width="20"
        height="20"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
      >
        <circle cx="11" cy="11" r="8" />
        <path d="m21 21-4.3-4.3" />
      </svg>
    </button>
  {/if}

  {#if expanded}
    <div class="dre-search-bar__input-wrap">
      <span class="dre-search-bar__icon" aria-hidden="true">
        <svg
          xmlns="http://www.w3.org/2000/svg"
          width="18"
          height="18"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <circle cx="11" cy="11" r="8" />
          <path d="m21 21-4.3-4.3" />
        </svg>
      </span>
      <input
        bind:this={inputEl}
        id={inputId}
        name="q"
        class="dre-search-bar__input"
        type="search"
        autocomplete="off"
        autocapitalize="off"
        spellcheck="false"
        maxlength={MAX_QUERY_LENGTH}
        inputmode="search"
        role="combobox"
        aria-label={bootstrap.placeholder || t('search_all_placeholder')}
        aria-autocomplete="list"
        aria-expanded={box.open}
        aria-controls={listShown ? suggestId : undefined}
        aria-activedescendant={listShown && box.activeIndex >= 0
          ? optionId(box.activeIndex)
          : undefined}
        placeholder={bootstrap.placeholder || t('search_all_placeholder')}
        value={box.text}
        oninput={handleInput}
        onpointerdown={handlePointerDown}
        onfocus={handleFocus}
        onblur={() => box.blur()}
        onkeydown={(e) => box.keydown(e)}
      />
      {#if box.text !== ''}
        <button
          type="button"
          class="dre-search-bar__clear"
          aria-label={t('clear_search')}
          onmousedown={(e) => e.preventDefault()}
          onclick={handleClear}
        >
          ×
        </button>
      {/if}
    </div>

    {#if listShown}
      <div
        class="dre-search-bar__suggest"
        id={suggestId}
        role="listbox"
        aria-label={t('suggestions')}
      >
        {#if box.text.trim() !== ''}
          <a
            class={[
              'dre-search-bar__see-all',
              { 'dre-search-bar__option--active': box.activeIndex === 0 },
            ]}
            id={optionId(0)}
            role="option"
            tabindex="-1"
            aria-selected={box.activeIndex === 0}
            href={resultsUrl(box.text.trim())}
            onmousedown={(e) => e.preventDefault()}
          >
            {t('see_all_results', { q: box.text.trim() })}
          </a>
        {/if}

        {#each box.items as g, gi (g.profile)}
          <div class="dre-search-bar__group" role="group" aria-label={g.label}>
            <div class="dre-search-bar__group-label" aria-hidden="true">{g.label}</div>
            {#each g.suggestions as s, si (s.id)}
              {const idx = $derived((offsets[gi] ?? 0) + si)}
              <a
                class={[
                  'dre-search-bar__option',
                  { 'dre-search-bar__option--active': idx === box.activeIndex },
                ]}
                id={optionId(idx)}
                href={itemUrl(s)}
                role="option"
                tabindex="-1"
                aria-selected={idx === box.activeIndex}
                onmousedown={(e) => e.preventDefault()}
              >
                <span class="dre-search-bar__option-title">{s.title}</span>
                {#if s.subtitle}
                  <span class="dre-search-bar__option-meta">{s.subtitle}</span>
                {/if}
              </a>
            {/each}
          </div>
        {/each}
      </div>
    {/if}
  {/if}
</div>

<style>
  /*
   * The public styling surface. A host theme sets these custom properties on
   * .dre-search-bar (or any ancestor) instead of overriding the internal
   * classes, which are not a contract; README "Styling the header search bar"
   * lists them. Every fallback is the bar's own default.
   */
  .dre-search-bar {
    position: var(--dre-search-bar-position, relative);
    width: 100%;
  }

  /* ── Mobile toggle (collapsed) ───────────────────────────────────────────── */
  .dre-search-bar__toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: var(--size-control-lg, 2.75rem);
    height: var(--size-control-lg, 2.75rem);
    padding: 0;
    margin: 0;
    border: 0;
    background: transparent;
    color: var(--ink, #3c342d);
    cursor: pointer;
    border-radius: var(--radius-full, 9999px);
  }
  .dre-search-bar__toggle:hover {
    background: color-mix(in oklab, currentColor 12%, transparent);
    color: var(--ink-strong, #261d15);
  }
  .dre-search-bar__toggle:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }

  /* When collapsible & expanded, float the input as an overlay so it never
     reflows the header cluster. Desktop (non-collapsible) keeps it in flow. */
  .dre-search-bar--collapsible.dre-search-bar--expanded .dre-search-bar__input-wrap {
    position: absolute;
    inset-inline-start: var(--dre-search-bar-overlay-inset-inline-start, auto);
    inset-inline-end: var(--dre-search-bar-overlay-inset-inline-end, 0);
    top: var(--dre-search-bar-overlay-top, 50%);
    transform: var(--dre-search-bar-overlay-transform, translateY(-50%));
    width: var(--dre-search-bar-overlay-width, min(20rem, 80vw));
    z-index: var(--z-dropdown, 100);
  }

  .dre-search-bar__input-wrap {
    position: relative;
    display: flex;
    align-items: center;
    min-height: var(--dre-search-bar-min-height, auto);
  }
  .dre-search-bar__icon {
    position: absolute;
    inset-inline-start: var(--space-sm, 0.5rem);
    display: inline-flex;
    color: var(--muted, #716a66);
    pointer-events: none;
  }
  .dre-search-bar__input {
    width: 100%;
    height: var(--size-control-lg, 2.75rem);
    /* leave room for the leading icon and the trailing clear button */
    padding-inline: var(--space-8, 2rem)
      calc(var(--size-control-lg, 2.75rem) + var(--space-xs, 0.25rem));
    margin: 0;
    font-size: var(--text-sm, 0.9375rem);
    color: var(--ink, #3c342d);
    background: var(--surface, #fdfcf9);
    border: 1px solid var(--field-border, #8b857f);
    /* Pill, not --radius-md: the theme's own header search field is one. */
    border-radius: var(--dre-search-bar-radius, var(--radius-full, 9999px));
    box-shadow: var(--shadow-xs, 0 1px 2px 0 rgba(52, 37, 26, 0.07));
    transition:
      border-color var(--transition-fast, 150ms cubic-bezier(0.25, 1, 0.5, 1)),
      box-shadow var(--transition-fast, 150ms cubic-bezier(0.25, 1, 0.5, 1));
  }
  /* iOS Safari zooms the page into a focused field under 16px. */
  @media (pointer: coarse) {
    .dre-search-bar__input {
      font-size: max(1rem, var(--text-sm, 0.9375rem));
    }
  }
  .dre-search-bar__input::placeholder {
    color: var(--muted, #716a66);
  }
  .dre-search-bar__input::-webkit-search-cancel-button {
    -webkit-appearance: none;
    appearance: none;
    display: none;
  }
  .dre-search-bar__input:focus {
    /* The theme's field focus (DRE-theme base/elements/_fields.scss): the ring is
       a box-shadow, which forced-colors mode drops, so the outline stays —
       transparent — and is painted in the system focus colour there. */
    outline: 2px solid transparent;
    border-color: var(--primary, #007a50);
    box-shadow: var(--ring-focus, 0 0 0 3px rgba(0, 122, 80, 0.32));
  }

  /*
   * Quiet, transparent × — its own background/color reset the native button
   * chrome.
   */
  .dre-search-bar__clear {
    position: absolute;
    inset-inline-end: 0;
    top: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: var(--size-control-lg, 2.75rem);
    height: var(--size-control-lg, 2.75rem);
    margin: 0;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--muted, #716a66);
    font-size: var(--text-lg, 1.1875rem);
    line-height: 1;
    cursor: pointer;
    border-radius: var(--radius-full, 9999px);
    -webkit-appearance: none;
    appearance: none;
  }
  .dre-search-bar__clear:hover {
    background: color-mix(in oklab, currentColor 16%, transparent);
    color: var(--ink, #3c342d);
  }
  .dre-search-bar__clear:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: 2px;
  }

  /* ── Suggestions dropdown ────────────────────────────────────────────────── */
  .dre-search-bar__suggest {
    position: absolute;
    z-index: var(--z-dropdown, 100);
    inset-inline-start: var(--dre-search-bar-suggest-inset-inline-start, auto);
    inset-inline-end: var(--dre-search-bar-suggest-inset-inline-end, 0);
    top: calc(100% + var(--dre-search-bar-suggest-offset, var(--space-1, 0.25rem)));
    width: var(--dre-search-bar-suggest-width, min(26rem, 92vw));
    max-width: var(--dre-search-bar-suggest-max-width, none);
    margin: 0;
    padding: var(--space-1, 0.25rem);
    background: var(--surface, #fdfcf9);
    border: 1px solid var(--border, #dbd7d1);
    border-radius: var(--radius-md, 0.5rem);
    box-shadow: var(
      --shadow-lg,
      0 10px 15px -3px rgba(42, 28, 16, 0.14),
      0 4px 6px -4px rgba(52, 37, 26, 0.07)
    );
    max-height: 28rem;
    overflow-y: auto;
  }
  .dre-search-bar__group + .dre-search-bar__group {
    margin-top: var(--space-1, 0.25rem);
    border-top: 1px solid var(--border-light, #eae8e3);
    padding-top: var(--space-1, 0.25rem);
  }
  .dre-search-bar__group-label {
    padding: var(--space-2, 0.5rem) var(--space-sm, 0.5rem) var(--space-1, 0.25rem);
    font-size: var(--text-xs, 0.8125rem);
    font-weight: 700;
    letter-spacing: var(--tracking-wide, 0.04em);
    text-transform: uppercase;
    color: var(--ink-light, #5f5650);
  }
  .dre-search-bar__option {
    display: flex;
    flex-direction: column;
    gap: 0;
    padding: var(--space-xs, 0.25rem) var(--space-sm, 0.5rem);
    border-radius: var(--radius-sm, 0.375rem);
    color: var(--ink, #3c342d);
    text-decoration: none;
  }
  .dre-search-bar__option--active,
  .dre-search-bar__option:hover {
    background: var(--surface-sunken, #f3f0eb);
  }
  /* The option the arrow keys are on. The fill alone was 1.1:1 against the
     list, so nobody could see it; the pointer keeps the quiet fill. */
  .dre-search-bar__option--active {
    outline: 2px solid var(--primary, #007a50);
    outline-offset: -2px;
  }
  @media (forced-colors: active) {
    .dre-search-bar__option--active {
      outline: 2px solid Highlight;
      outline-offset: -2px;
    }
  }
  .dre-search-bar__option-title {
    font-size: var(--text-sm, 0.9375rem);
    font-weight: 600;
    line-height: var(--leading-snug, 1.25);
  }
  .dre-search-bar__option-meta {
    font-size: var(--text-xs, 0.8125rem);
    color: var(--ink-light, #5f5650);
  }
  /* Pinned at the top of the dropdown so it's always reachable without scrolling
     past the grouped suggestions. */
  .dre-search-bar__see-all {
    display: block;
    margin-bottom: var(--space-1, 0.25rem);
    padding: var(--space-sm, 0.5rem);
    border-bottom: 1px solid var(--border-light, #eae8e3);
    color: var(--primary-text, #006440);
    font-size: var(--text-sm, 0.9375rem);
    font-weight: 600;
    text-decoration: none;
    border-radius: var(--radius-sm, 0.375rem) var(--radius-sm, 0.375rem) 0 0;
  }
  .dre-search-bar__see-all:hover {
    background: var(--surface-sunken, #f3f0eb);
  }
</style>
