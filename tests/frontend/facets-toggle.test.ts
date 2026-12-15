import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import App from '../../src/svelte/App.svelte';
import type { Bootstrap, SearchResponse } from '../../src/svelte/lib/types';

/**
 * The narrow-screen filters toggle (App.svelte): a disclosure button above
 * the layout that shows and hides the facet sidebar. Whether the toggle and
 * the collapsed sidebar are displayed is a media query, which jsdom does not
 * apply; tests/browser/search.spec.ts checks that on a phone viewport. Here:
 * its state, its wiring to the panel, its label and count, and where focus
 * goes.
 */

const searchSpy = vi.fn();

if (typeof window.matchMedia !== 'function') {
  window.matchMedia = ((query: string) => ({
    matches: false,
    media: query,
    onchange: null,
    addEventListener: () => undefined,
    removeEventListener: () => undefined,
    addListener: () => undefined,
    removeListener: () => undefined,
    dispatchEvent: () => false,
  })) as unknown as typeof window.matchMedia;
}

vi.mock('../../src/svelte/lib/api', () => ({
  SearchApi: class {
    search(...args: unknown[]) {
      return searchSpy(...args);
    }
    facet() {
      return Promise.resolve([]);
    }
    suggest() {
      return Promise.resolve([]);
    }
    popular() {
      return Promise.resolve([]);
    }
    map() {
      return Promise.resolve({ available: true, found: 0, mapped: 0, capped: false, docs: [] });
    }
    export() {
      return Promise.resolve({});
    }
  },
}));

function response(): SearchResponse {
  return {
    available: true,
    found: 2,
    page: 1,
    hits: [
      { id: '1', title: 'Item 1' },
      { id: '2', title: 'Item 2' },
    ],
    facets: [
      {
        field: 'type_s',
        label: 'Type',
        counts: [
          { value: 'Photograph', count: 1 },
          { value: 'Audio', count: 1 },
        ],
      },
    ],
  } as SearchResponse;
}

function bootstrap(overrides: Partial<Bootstrap> = {}): Bootstrap {
  return {
    block_id: 7,
    profile: 'research_items',
    card_kind: 'item',
    date_mode: 'single',
    show_year: false,
    year_bounds: null,
    facets: ['type_s'],
    facet_labels: { type_s: 'Type' },
    default_sort: 'relevance',
    sort_options: [{ value: 'relevance', label: 'Relevance' }],
    per_page: 20,
    item_url_base: '/s/site/item',
    endpoints: { search: '/s', export: '/e', suggest: '/g', map: '/m' },
    initial_response: response(),
    initial_query: '',
    ...overrides,
  } as Bootstrap;
}

/** The toggle, whatever its label currently says. */
const toggle = (): HTMLElement => screen.getByRole('button', { name: /^(Filters|Hide filters)/ });

describe('the filters toggle', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/page');
    searchSpy.mockReset();
    searchSpy.mockResolvedValue(response());
  });

  it('starts collapsed and controls the filters panel', () => {
    render(App, { bootstrap: bootstrap() });
    const button = screen.getByRole('button', { name: 'Filters', expanded: false });
    const panel = screen.getByRole('complementary', { name: 'Filters' });
    expect(button).toHaveAttribute('aria-controls', panel.id);
    expect(panel.id).toBe('dre-facets-7');
    expect(panel).not.toHaveClass('dre-search__facets--open');
  });

  it('opens the panel, moves focus into it, and closes it again', async () => {
    render(App, { bootstrap: bootstrap() });
    const button = screen.getByRole('button', { name: 'Filters', expanded: false });
    const panel = screen.getByRole('complementary', { name: 'Filters' });

    await fireEvent.click(button);
    expect(button).toHaveAttribute('aria-expanded', 'true');
    expect(button).toHaveAccessibleName('Hide filters');
    expect(panel).toHaveClass('dre-search__facets--open');
    // Focus lands on the panel's first control on the next frame.
    await waitFor(() => expect(panel).toContainElement(document.activeElement as HTMLElement));

    await fireEvent.click(button);
    expect(button).toHaveAttribute('aria-expanded', 'false');
    expect(button).toHaveAccessibleName('Filters');
    expect(panel).not.toHaveClass('dre-search__facets--open');
  });

  it('counts the active filters, the year window as one', async () => {
    render(App, {
      bootstrap: bootstrap({ show_year: true, year_bounds: { min: 1900, max: 2020 } }),
    });
    expect(toggle()).toHaveAccessibleName('Filters');

    await fireEvent.click(screen.getByRole('checkbox', { name: /Audio/ }));
    await fireEvent.click(screen.getByRole('checkbox', { name: /Photograph/ }));
    await waitFor(() => expect(toggle()).toHaveTextContent(/^Filters\s*2$/));

    await fireEvent.change(screen.getByRole('spinbutton', { name: 'From' }), {
      target: { value: '1950' },
    });
    await waitFor(() => expect(toggle()).toHaveTextContent(/^Filters\s*3$/));

    await fireEvent.click(screen.getByRole('button', { name: 'Clear all filters' }));
    await waitFor(() => expect(toggle()).toHaveTextContent(/^Filters$/));
  });

  it('stays open while filters are applied, so several can be picked in a row', async () => {
    render(App, { bootstrap: bootstrap() });
    await fireEvent.click(screen.getByRole('button', { name: 'Filters', expanded: false }));
    await fireEvent.click(screen.getByRole('checkbox', { name: /Audio/ }));
    await waitFor(() => expect(searchSpy).toHaveBeenCalled());
    expect(toggle()).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByRole('complementary', { name: 'Filters' })).toHaveClass(
      'dre-search__facets--open',
    );
  });

  it('is absent when the corpus has neither facets nor a year slider', () => {
    render(App, { bootstrap: bootstrap({ facets: [], facet_labels: {} }) });
    expect(screen.queryByRole('button', { name: 'Filters' })).toBeNull();
    expect(screen.queryByRole('complementary', { name: 'Filters' })).toBeNull();
  });
});
