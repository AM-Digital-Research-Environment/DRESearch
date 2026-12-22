import { announce, COPY_FEEDBACK_MS } from './announce';
import { t } from './i18n';

/**
 * Copying to the clipboard, and what the button that did it says next — the
 * record's "Cite" menu and the "Copy link" button, which each carried a copy
 * of this and both read "Copied" whether or not anything had been.
 */

/** Put `text` on the clipboard; false when the browser refused it. */
export async function copyText(text: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch {
    // No clipboard API (a page served over http) or no permission: the
    // selection-based copy still works in most browsers.
  }
  const previous = document.activeElement as HTMLElement | null;
  const area = document.createElement('textarea');
  area.value = text;
  // In view, or selecting it would scroll the page to its end.
  area.style.position = 'fixed';
  area.style.insetBlockStart = '0';
  document.body.append(area);
  area.select();
  let copied: boolean;
  try {
    copied = document.execCommand('copy');
  } catch {
    copied = false;
  }
  area.remove();
  previous?.focus({ preventScroll: true });
  return copied;
}

export interface CopyFeedback<K extends string> {
  /** What a button reads: its own label, or the outcome for two seconds after a press. */
  label(key: K, idle: string): string;
  /** Whether `key`'s button was just pressed and its text copied. */
  copied(key: K): boolean;
  /** For a status node of the widget's own, when nothing else announces. */
  readonly status: string;
  copy(key: K, text: string): Promise<void>;
  /** Clear the timer (the component is unmounting). */
  destroy(): void;
}

/**
 * The feedback of one widget's copy buttons (call during component init). The
 * outcome is spoken through the theme's shared status region, else `surface`
 * (lib/announce.ts), else left in {@link CopyFeedback.status}.
 */
export function createCopyFeedback<K extends string>(
  surface: ((message: string) => void) | undefined,
): CopyFeedback<K> {
  let last = $state<{ key: K; ok: boolean } | null>(null);
  let status = $state('');
  let timer: number | undefined;
  return {
    label(key, idle) {
      if (last?.key !== key) return idle;
      return last.ok ? t('copied') : t('copy_failed');
    },
    copied: (key) => last?.key === key && last.ok,
    get status() {
      return status;
    },
    async copy(key, text) {
      const ok = await copyText(text);
      last = { key, ok };
      const message = ok ? t('copied') : t('copy_failed');
      if (!announce(message, surface)) status = message;
      window.clearTimeout(timer);
      timer = window.setTimeout(() => {
        last = null;
        status = '';
      }, COPY_FEEDBACK_MS);
    },
    destroy: () => window.clearTimeout(timer),
  };
}
