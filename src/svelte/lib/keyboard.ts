/**
 * Alt + / moves focus to the search box. A bare "/" did until 1.52: a shortcut
 * that is one printable character must be possible to switch off (WCAG 2.1.4),
 * because dictation software types the words it hears and a stray key press
 * then moves focus. With a modifier it needs no switch. macOS types "÷" for
 * Option + /, on layouts that have the key.
 */
export function installSearchShortcut(input: () => HTMLInputElement | undefined): () => void {
  const listener = (event: KeyboardEvent): void => {
    if (
      event.defaultPrevented ||
      !(event.key === '/' || event.key === '÷') ||
      !event.altKey ||
      event.ctrlKey ||
      event.metaKey
    )
      return;
    const target = event.target as HTMLElement | null;
    if (target?.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target?.tagName ?? ''))
      return;
    event.preventDefault();
    input()?.focus();
  };
  window.addEventListener('keydown', listener);
  return () => window.removeEventListener('keydown', listener);
}
