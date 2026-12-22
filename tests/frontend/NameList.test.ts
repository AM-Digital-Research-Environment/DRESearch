import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it } from 'vitest';
import NameList from '../../src/svelte/components/NameList.svelte';

const names = (n: number): string[] => Array.from({ length: n }, (_, i) => `Author ${i + 1}`);
const text = (el: HTMLElement): string => (el.textContent ?? '').replace(/\s+/g, ' ').trim();

describe('bylines', () => {
  it('shows ten names or fewer without a button', () => {
    const { container } = render(NameList, { names: names(10), marked: new Map() });
    expect(text(container)).toContain('Author 10');
    expect(screen.queryByRole('button', { name: /Show/ })).toBeNull();
  });

  it('collapses a long byline and shows all of it on request', async () => {
    const { container } = render(NameList, { names: names(40), marked: new Map() });
    expect(text(container)).not.toContain('Author 11');
    const toggle = screen.getByRole('button', { name: 'Show all 40' });
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    await fireEvent.click(toggle);
    expect(text(container)).toContain('Author 40');
    await fireEvent.click(screen.getByRole('button', { name: 'Show fewer' }));
    expect(text(container)).not.toContain('Author 11');
  });

  it('keeps the name the query matched, after a gap', () => {
    const { container } = render(NameList, {
      names: names(40),
      marked: new Map([['Author 33', 'Author 33']]),
    });
    expect(text(container)).toMatch(/Author 10\s*, … \s*Author 33/);
    expect(text(container)).not.toContain('Author 34');
  });
});
