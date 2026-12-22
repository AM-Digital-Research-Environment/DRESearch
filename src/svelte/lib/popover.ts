/**
 * Disclosure popovers — the export menu and the per-record "Cite" menu —
 * close the same way, as the shared contract asks (DRE-theme
 * docs/DESIGN-INTEGRATION.md, "Shared widgets"): Escape closes the open popover
 * and returns focus to its trigger; a press outside closes it without moving
 * focus. The export menu did this on its own; the <details> menus did neither,
 * so one Escape closed one menu and not the other.
 */

/**
 * While a popover is open, close it on Escape (`returnFocus` true) or on a
 * pointer press outside `root` (`returnFocus` false). Returns the cleanup.
 */
export function dismissOnEscapeOrOutside(
  root: HTMLElement,
  close: (returnFocus: boolean) => void,
): () => void {
  const onPointerDown = (event: PointerEvent): void => {
    if (!root.contains(event.target as Node)) close(false);
  };
  const onKeydown = (event: KeyboardEvent): void => {
    if (event.key === 'Escape') close(true);
  };
  window.addEventListener('pointerdown', onPointerDown);
  window.addEventListener('keydown', onKeydown);
  return () => {
    window.removeEventListener('pointerdown', onPointerDown);
    window.removeEventListener('keydown', onKeydown);
  };
}

/** The least distance a panel keeps from the edges of the screen. */
const EDGE_PX = 8;

/**
 * Slide an open panel back inside the screen. A panel is anchored to its
 * trigger, and a trigger near the left edge of a phone put 86 px of the "Cite"
 * menu off screen, where nothing could scroll to it.
 */
export function keepInViewport(panel: HTMLElement): void {
  panel.style.translate = '';
  const box = panel.getBoundingClientRect();
  const width = document.documentElement.clientWidth;
  const over = Math.max(0, box.right - (width - EDGE_PX));
  // A panel wider than the screen starts at its left edge.
  const shift = Math.max(EDGE_PX - box.left, -over);
  if (shift > 0 || over > 0) panel.style.translate = `${Math.round(shift)}px`;
}

/** Svelte action for a `<details>` popover; its panel follows the `<summary>`. */
export function detailsPopover(node: HTMLDetailsElement): { destroy(): void } {
  let stop: (() => void) | null = null;
  const sync = (): void => {
    stop?.();
    stop = null;
    if (!node.open) return;
    const panel = node.querySelector<HTMLElement>('summary + *');
    if (panel) keepInViewport(panel);
    stop = dismissOnEscapeOrOutside(node, (returnFocus) => {
      node.open = false;
      if (returnFocus) node.querySelector('summary')?.focus();
    });
  };
  node.addEventListener('toggle', sync);
  sync();
  return {
    destroy() {
      node.removeEventListener('toggle', sync);
      stop?.();
    },
  };
}
