import { fireEvent } from '@testing-library/svelte';
import { afterEach, describe, expect, it } from 'vitest';
import { installSearchShortcut } from '../../src/svelte/lib/keyboard';

let remove: (() => void) | undefined;

afterEach(() => {
  remove?.();
  document.body.replaceChildren();
});

describe('the search shortcut', () => {
  function setUp(): HTMLInputElement {
    const input = document.createElement('input');
    document.body.append(input);
    remove = installSearchShortcut(() => input);
    return input;
  }

  // WCAG 2.1.4: a shortcut of one printable character needs an off switch.
  it('leaves a bare slash alone', async () => {
    const input = setUp();
    await fireEvent.keyDown(document.body, { key: '/' });
    expect(document.activeElement).not.toBe(input);
  });

  it('focuses the box on Alt + /, which macOS types as ÷', async () => {
    const input = setUp();
    await fireEvent.keyDown(document.body, { key: '/', altKey: true });
    expect(document.activeElement).toBe(input);
    input.blur();
    await fireEvent.keyDown(document.body, { key: '÷', altKey: true });
    expect(document.activeElement).toBe(input);
  });

  it('does not take the key from another field', async () => {
    const input = setUp();
    const other = document.createElement('textarea');
    document.body.append(other);
    other.focus();
    await fireEvent.keyDown(other, { key: '/', altKey: true });
    expect(document.activeElement).not.toBe(input);
  });
});
