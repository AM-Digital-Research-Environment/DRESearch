<script lang="ts">
  import '../styles/a11y.css';
  import { t } from '../lib/i18n';
  import { surfaceAnnouncer } from '../lib/announce';
  import { createCopyFeedback } from '../lib/clipboard.svelte';
  import '../styles/buttons.css';

  // The label reads the outcome for two seconds and the theme's shared status
  // region (else the surface's status node) says it; feedback.status is the
  // last resort, for a button rendered outside any search surface.
  const surface = surfaceAnnouncer();
  const feedback = createCopyFeedback<'link'>(surface);
  $effect(() => feedback.destroy);
</script>

<!-- Lucide "link", and "check" while it reads Copied: on phones the label is
     hidden, as the view switch's are, and the check is the visible feedback. -->
<button
  type="button"
  class="dre-button-secondary"
  onclick={() => feedback.copy('link', window.location.href)}
>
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
    aria-hidden="true"
  >
    {#if feedback.copied('link')}<path d="M20 6 9 17l-5-5" />{:else}<path
        d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"
      /><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" />{/if}
  </svg><span class="dre-sr-only-narrow">{feedback.label('link', t('copy_link'))}</span>
</button>{#if !surface}<span class="dre-sr-only" role="status">{feedback.status}</span>{/if}

<style>
  /* The shared secondary button (styles/buttons.css), at the toolbar's size. */
  button {
    gap: var(--space-1, 0.25rem);
    padding-inline: var(--space-3, 0.75rem);
  }
  svg {
    flex: none;
  }
  @media (max-width: 599px) {
    button {
      min-width: var(--size-control-lg, 2.75rem);
      padding-inline: 0;
    }
  }
</style>
