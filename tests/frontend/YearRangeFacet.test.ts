import { fireEvent, render, screen } from '@testing-library/svelte';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import YearRangeFacet from '../../src/svelte/components/YearRangeFacet.svelte';

describe('typed years', () => {
  const facet = () => {
    const onChange = vi.fn();
    render(YearRangeFacet, { min: 1500, max: 2026, from: 1500, to: 2026, onChange });
    return {
      from: screen.getByRole('spinbutton', { name: 'From' }) as HTMLInputElement,
      to: screen.getByRole('spinbutton', { name: 'To' }) as HTMLInputElement,
      onChange,
    };
  };

  it('commits a typed year at once', async () => {
    const { from, onChange } = facet();
    await fireEvent.change(from, { target: { value: '1990' } });
    expect(onChange).toHaveBeenCalledWith(1990, 2026);
  });

  it('clamps to the bounds and keeps the range in order', async () => {
    const { from, to, onChange } = facet();
    await fireEvent.change(to, { target: { value: '3000' } });
    expect(onChange).toHaveBeenLastCalledWith(1500, 2026);
    await fireEvent.change(to, { target: { value: '1900' } });
    await fireEvent.change(from, { target: { value: '1950' } });
    expect(onChange).toHaveBeenLastCalledWith(1900, 1900);
    expect(from.value).toBe('1900');
  });

  it('restores the current year for an empty entry without searching', async () => {
    const { from, onChange } = facet();
    await fireEvent.change(from, { target: { value: '' } });
    expect(onChange).not.toHaveBeenCalled();
    expect(from.value).toBe('1500');
  });
});

describe('range slider', () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  const slider = (props: Partial<{ from: number; to: number }> = {}) => {
    const onChange = vi.fn();
    const view = render(YearRangeFacet, {
      min: 1500,
      max: 2026,
      from: props.from ?? 1500,
      to: props.to ?? 2026,
      onChange,
    });
    return {
      ...view,
      onChange,
      lo: () => screen.getByRole('slider', { name: 'From (1500–2026)' }) as HTMLInputElement,
      hi: () => screen.getByRole('slider', { name: 'To (1500–2026)' }) as HTMLInputElement,
    };
  };

  it('names each thumb with its role and the bounds, and carries the current years', () => {
    const { lo, hi } = slider({ from: 1900, to: 2000 });
    expect(lo()).toHaveAttribute('min', '1500');
    expect(lo()).toHaveAttribute('max', '2026');
    expect(lo().value).toBe('1900');
    expect(hi().value).toBe('2000');
  });

  it('commits a drag once, 200 ms after the last input, with the latest years', async () => {
    const { lo, hi, onChange } = slider();
    await fireEvent.input(lo(), { target: { value: '1600' } });
    await fireEvent.input(lo(), { target: { value: '1700' } });
    vi.advanceTimersByTime(150);
    await fireEvent.input(hi(), { target: { value: '1950' } });
    vi.advanceTimersByTime(199);
    expect(onChange).not.toHaveBeenCalled();
    vi.advanceTimersByTime(1);
    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange).toHaveBeenCalledWith(1700, 1950);
  });

  it('moves the typed years and the heading badge with the thumbs, before the commit', async () => {
    const { lo, onChange } = slider();
    expect(screen.getByRole('button', { expanded: true })).not.toHaveTextContent('–');
    await fireEvent.input(lo(), { target: { value: '1800' } });
    expect(onChange).not.toHaveBeenCalled();
    expect((screen.getByRole('spinbutton', { name: 'From' }) as HTMLInputElement).value).toBe(
      '1800',
    );
    expect(screen.getByRole('button', { expanded: true })).toHaveTextContent('1800–2026');
  });

  it('never lets the low thumb pass the high one', async () => {
    const { lo, hi, onChange } = slider({ from: 1600, to: 1700 });
    await fireEvent.input(lo(), { target: { value: '1900' } });
    expect(lo().value).toBe('1700');
    expect(hi().value).toBe('1700');
    vi.advanceTimersByTime(200);
    expect(onChange).toHaveBeenLastCalledWith(1700, 1700);
  });

  it('never lets the high thumb pass below the low one', async () => {
    const { lo, hi, onChange } = slider({ from: 1600, to: 1700 });
    await fireEvent.input(hi(), { target: { value: '1550' } });
    expect(hi().value).toBe('1600');
    expect(lo().value).toBe('1600');
    vi.advanceTimersByTime(200);
    expect(onChange).toHaveBeenLastCalledWith(1600, 1600);
  });

  it('keeps the thumb that can still move on top when the two meet', async () => {
    const { lo, hi } = slider();
    // Both at the ceiling: only the low thumb can move (down), so it is on top.
    await fireEvent.input(lo(), { target: { value: '2026' } });
    expect(lo().style.zIndex).toBe('4');
    expect(hi().style.zIndex).toBe('2');
    // Both at the floor: only the high thumb can move (up).
    await fireEvent.input(hi(), { target: { value: '1500' } });
    await fireEvent.input(lo(), { target: { value: '1500' } });
    await fireEvent.input(hi(), { target: { value: '1500' } });
    expect(hi().style.zIndex).toBe('4');
    expect(lo().style.zIndex).toBe('2');
  });

  it('lets a typed year supersede a drag still waiting to commit', async () => {
    const { lo, onChange } = slider();
    await fireEvent.input(lo(), { target: { value: '1600' } });
    await fireEvent.change(screen.getByRole('spinbutton', { name: 'To' }), {
      target: { value: '1990' },
    });
    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange).toHaveBeenCalledWith(1600, 1990);
    vi.advanceTimersByTime(500);
    expect(onChange).toHaveBeenCalledTimes(1);
  });

  it('drops a pending drag when the slider is removed', async () => {
    const { lo, onChange, unmount } = slider();
    await fireEvent.input(lo(), { target: { value: '1600' } });
    unmount();
    vi.advanceTimersByTime(500);
    expect(onChange).not.toHaveBeenCalled();
  });

  it('follows its parent when the parent resets the range', async () => {
    const { lo, hi, rerender } = slider({ from: 1600, to: 1700 });
    await rerender({ from: 1500, to: 2026 });
    expect(lo().value).toBe('1500');
    expect(hi().value).toBe('2026');
    expect(screen.getByRole('button', { expanded: true })).not.toHaveTextContent('–');
  });

  it('collapses and reopens from its heading', async () => {
    slider();
    const heading = screen.getByRole('button', { name: /Year/ });
    expect(heading).toHaveAttribute('aria-expanded', 'true');
    await fireEvent.click(heading);
    expect(heading).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByRole('slider')).toBeNull();
    await fireEvent.click(heading);
    expect(screen.getAllByRole('slider')).toHaveLength(2);
  });
});
