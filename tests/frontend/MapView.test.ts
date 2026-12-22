import { render, screen, waitFor } from '@testing-library/svelte';
import { afterEach, describe, expect, it, vi } from 'vitest';
import MapView from '../../src/svelte/components/MapView.svelte';
import type { Doc } from '../../src/svelte/lib/types';

/**
 * A stand-in MapLibre: it records fitBounds and holds the `load` handler so a
 * test decides when the map becomes ready, before or after the data arrives.
 */
const fake = vi.hoisted(() => {
  const state = {
    fitBounds: [] as unknown[],
    fireLoad: null as null | (() => void),
    fireError: null as null | ((event: unknown) => void),
  };
  class FakeMap {
    sources = new Map<string, { setData: (value: unknown) => void }>();
    on(event: string, layerOrHandler: unknown): void {
      if (event === 'load' && typeof layerOrHandler === 'function') {
        state.fireLoad = layerOrHandler as () => void;
      }
      if (event === 'error') state.fireError = layerOrHandler as (event: unknown) => void;
    }
    once(): void {}
    addSource(id: string): void {
      this.sources.set(id, { setData: () => {} });
    }
    addLayer(): void {}
    addControl(): void {}
    getSource(id: string): unknown {
      return this.sources.get(id);
    }
    getCanvas(): HTMLCanvasElement {
      return document.createElement('canvas');
    }
    setPaintProperty(): void {}
    setStyle(): void {}
    easeTo(): void {}
    fitBounds(bounds: unknown): void {
      state.fitBounds.push(bounds);
    }
    remove(): void {}
  }
  const lib = { Map: FakeMap, Popup: class {}, NavigationControl: class {} };
  return { state, lib };
});

vi.mock('../../src/svelte/lib/maplibreLoader', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../../src/svelte/lib/maplibreLoader')>()),
  loadMapLibre: () => Promise.resolve(fake.lib),
}));

// Far from the initial view (centre 2°E 10°N, zoom 3.2): only fitBounds shows it.
const bayreuth: Doc = { id: '1', title: 'Bayreuth', geo: [49.94, 11.58] } as Doc;
const lagos: Doc = { id: '2', title: 'Lagos', geo: [6.52, 3.38] } as Doc;

function props(docs: Doc[]) {
  return { docs, loading: false, capped: false, itemUrlBase: '/s/amira/item' };
}

afterEach(() => {
  fake.state.fitBounds = [];
  fake.state.fireLoad = null;
});

describe('MapView bounds', () => {
  it('frames locations that arrived before the map was ready', async () => {
    render(MapView, props([bayreuth, lagos]));
    await waitFor(() => expect(fake.state.fireLoad).not.toBeNull());
    expect(fake.state.fitBounds).toHaveLength(0);

    fake.state.fireLoad!();

    await waitFor(() => expect(fake.state.fitBounds).toHaveLength(1));
    expect(fake.state.fitBounds[0]).toEqual([
      [3.38, 6.52],
      [11.58, 49.94],
    ]);
  });

  it('frames locations that arrive after the map is ready', async () => {
    const view = render(MapView, props([]));
    await waitFor(() => expect(fake.state.fireLoad).not.toBeNull());
    fake.state.fireLoad!();
    await Promise.resolve();
    expect(fake.state.fitBounds).toHaveLength(0);

    await view.rerender(props([bayreuth]));

    await waitFor(() => expect(fake.state.fitBounds).toHaveLength(1));
    expect(fake.state.fitBounds[0]).toEqual([
      [11.58, 49.94],
      [11.58, 49.94],
    ]);
  });
});

describe('MapView errors', () => {
  it('offers a retry when the basemap never loads, but not over one failed tile', async () => {
    const log = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    render(MapView, props([bayreuth]));
    await waitFor(() => expect(fake.state.fireError).not.toBeNull());
    fake.state.fireError!({ sourceId: 'carto', error: new Error('tile') });
    expect(screen.queryByRole('button', { name: 'Try again' })).toBeNull();
    fake.state.fireError!({ error: new Error('style.json: 503') });
    expect(await screen.findByRole('button', { name: 'Try again' })).toBeTruthy();
    log.mockRestore();
  });
});
