<script module lang="ts">
  // Page-unique menu id for the trigger's aria-controls.
  let exportUid = 0;
  function nextExportMenuId(): string {
    return `dre-export-menu-${++exportUid}`;
  }
</script>

<script lang="ts">
  import type { ActiveFilters, CardKind, ExportResponse } from '../lib/types';
  import {
    download,
    exportFilename,
    serialize,
    EXPORT_FORMATS,
    EXPORT_MAX_HITS,
    type ExportFormat,
    type ExportMeta,
  } from '../lib/export';
  import { formatNumber, t } from '../lib/i18n';
  import { dismissOnEscapeOrOutside } from '../lib/popover';
  import '../styles/buttons.css';
  import '../styles/a11y.css';

  /**
   * "Export" disclosure in the results toolbar: a small outlined trigger (same
   * control vocabulary as SortSelect) opening a menu of download formats. Picking
   * one fetches the CURRENT result set (same query / filters / sort / year,
   * capped server-side), serializes client-side and triggers a file download —
   * the server only ships JSON, the is_public:=true constraint applies unchanged.
   */
  interface Props {
    /** Fetch the current result set's docs (capped) + the total found. */
    fetchDocs: () => Promise<ExportResponse>;
    /** The live query string, embedded in the export header metadata. */
    query: string;
    /** Total results of the current search — drives the cap hint. */
    found: number;
    /** Corpus kind — selects the citation mapping (publication vs item vs …). */
    kind: CardKind;
    /** Base for building each result's absolute Omeka item URL. */
    itemUrlBase: string;
    /** Active facet filters at export time — recorded in the export header. */
    filters: ActiveFilters;
    /** Active year-range bounds (null = unconstrained at that end). */
    yearFrom: number | null;
    yearTo: number | null;
    /** field => label, so the header reads "Type" not "type_s". */
    facetLabels: Record<string, string>;
  }

  const {
    fetchDocs,
    query,
    found,
    kind,
    itemUrlBase,
    filters,
    yearFrom,
    yearTo,
    facetLabels,
  }: Props = $props();

  const menuId = nextExportMenuId();

  let open = $state(false);
  let busy = $state(false);
  let error = $state<string | null>(null);
  let root: HTMLElement | null = $state(null);
  let trigger: HTMLButtonElement | null = $state(null);

  /** Close the panel and hand focus back to the button that opened it. */
  function close(): void {
    open = false;
    requestAnimationFrame(() => trigger?.focus());
  }

  // Escape closes and refocuses the trigger; a press outside just closes —
  // the shared popover behaviour (lib/popover.ts), as Cite and Share do.
  $effect(() => {
    if (!open || !root) return;
    return dismissOnEscapeOrOutside(root, (returnFocus) => {
      if (returnFocus) close();
      else open = false;
    });
  });

  // Unmounted while a pull was in flight (another tab, a new search): its
  // file is not wanted any more.
  let mounted = true;
  $effect(() => () => {
    mounted = false;
  });

  async function run(format: ExportFormat, pressed: HTMLElement | null = null): Promise<void> {
    if (busy) return;
    busy = true;
    error = null;
    let done = false;
    // What the visitor asked to export, read before the wait: the filters
    // can change while the documents download, and the file's header must
    // describe the documents in it.
    const asked = { query: query.trim(), filters, yearFrom, yearTo, facetLabels };
    try {
      const res = await fetchDocs();
      if (!mounted) return;
      if (!res.available || !res.complete || res.exported !== res.docs.length) {
        throw new Error(res.error?.message || 'Export response incomplete');
      }
      if (res.docs.length === 0) {
        error = t('export_empty');
        return;
      }
      const meta: ExportMeta = { ...asked, found: res.found };
      const spec = EXPORT_FORMATS.find((f) => f.format === format)!;
      download(
        exportFilename(spec.extension),
        spec.mime,
        serialize(format, res.docs, meta, kind, itemUrlBase),
      );
      done = true;
      close();
    } catch (e) {
      // The reason is for the console; the visitor gets the translated message
      // and can pick a format again.
      console.error('[dre-search] export failed', e);
      error = t('export_failed');
    } finally {
      busy = false;
      // Disabling the pressed button while busy dropped keyboard focus to the
      // page. A failed or empty export keeps the panel open with its message:
      // hand focus back to the format that was chosen, so a retry is one key.
      if (!done && pressed) requestAnimationFrame(() => pressed.focus());
    }
  }
</script>

<div class="dre-export" bind:this={root}>
  <!-- A disclosure, not role="menu": a menu promises arrow-key navigation and
       focus management this panel of buttons never had. Tab moves through it. -->
  <button
    bind:this={trigger}
    type="button"
    class="dre-export__trigger dre-button-secondary"
    aria-expanded={open}
    aria-controls={open ? menuId : undefined}
    aria-label={t('export_results')}
    disabled={busy}
    onclick={() => (open = !open)}
  >
    <span class="dre-export__icon" aria-hidden="true">
      <svg
        xmlns="http://www.w3.org/2000/svg"
        width="16"
        height="16"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
        <polyline points="7 10 12 15 17 10" />
        <line x1="12" x2="12" y1="15" y2="3" />
      </svg>
    </span>
    <span class="dre-sr-only-narrow">{busy ? t('exporting') : t('export')}</span>
  </button>

  {#if open}
    <div class="dre-export__menu" id={menuId} role="group" aria-label={t('export_results')}>
      {#each EXPORT_FORMATS as spec (spec.format)}
        <button
          type="button"
          class="dre-export__item"
          disabled={busy}
          onclick={(event) => run(spec.format, event.currentTarget)}
        >
          {t(`export_${spec.format}`)}
        </button>
      {/each}
      {#if found > EXPORT_MAX_HITS}
        <p class="dre-export__hint">
          {t('export_limit', { n: formatNumber(EXPORT_MAX_HITS) })}
        </p>
      {/if}
      {#if error}
        <p class="dre-export__error" role="alert">{error}</p>
      {/if}
    </div>
  {/if}
</div>

<style>
  .dre-export {
    position: relative;
    display: inline-flex;
  }

  /* The trigger is the shared secondary button (styles/buttons.css). */
  .dre-export__trigger {
    gap: var(--space-xs, 0.25rem);
  }
  .dre-export__trigger:disabled {
    opacity: 0.6;
    cursor: progress;
  }
  .dre-export__icon {
    display: inline-flex;
    align-items: center;
  }
  /* Below 600px the trigger is its icon alone, as the view switch's buttons
     are; its accessible name is the aria-label either way. */
  @media (max-width: 599px) {
    .dre-export__trigger {
      min-width: var(--size-control-lg, 2.75rem);
      padding-inline: 0;
    }
  }

  /* Floating format menu. */
  .dre-export__menu {
    position: absolute;
    inset-inline-end: 0;
    inset-block-start: calc(100% + var(--space-xs, 0.25rem));
    z-index: var(--z-dropdown, 100);
    min-width: 15rem;
    background: var(--surface, #fdfcf9);
    border: 1px solid var(--border, #dbd7d1);
    border-radius: var(--radius-md, 0.5rem);
    /* The theme's elevation, not a cold black rgba that ignored the mode. */
    box-shadow: var(
      --shadow-md,
      0 4px 6px -1px rgba(42, 28, 16, 0.14),
      0 2px 4px -2px rgba(52, 37, 26, 0.07)
    );
    overflow: hidden;
  }
  .dre-export__item {
    min-height: var(--size-control-lg, 2.75rem);
    display: block;
    width: 100%;
    margin: 0;
    padding: var(--space-sm, 0.5rem) var(--space-md, 1rem);
    appearance: none;
    background: transparent;
    border: 0;
    border-bottom: 1px solid var(--border-light, #eae8e3);
    color: var(--ink, #3c342d);
    font: inherit;
    font-size: var(--text-sm, 0.9375rem);
    text-align: start;
    cursor: pointer;
    transition: background var(--transition-fast, 150ms cubic-bezier(0.25, 1, 0.5, 1));
  }
  .dre-export__item:last-of-type {
    border-bottom: none;
  }
  .dre-export__item:hover,
  .dre-export__item:focus-visible {
    background: color-mix(in oklab, var(--primary, #007a50) 8%, var(--surface, #fdfcf9));
    color: var(--ink, #3c342d);
  }
  /* Inset: the menu clips its overflow, so an outside offset would be cut. */
  .dre-export__item:focus-visible {
    outline: 2px solid var(--focus-color, #007a50);
    outline-offset: -2px;
  }
  .dre-export__item:disabled {
    opacity: 0.6;
    cursor: progress;
  }
  .dre-export__hint,
  .dre-export__error {
    margin: 0;
    padding: var(--space-xs, 0.25rem) var(--space-md, 1rem) var(--space-sm, 0.5rem);
    font-size: var(--text-xs, 0.8125rem);
    color: var(--ink-light, #5f5650);
    border-top: 1px solid var(--border-light, #eae8e3);
  }
  .dre-export__error {
    color: var(--error, #cc272e);
  }
</style>
