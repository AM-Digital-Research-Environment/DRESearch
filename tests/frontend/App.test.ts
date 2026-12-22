import { fireEvent, render, screen, waitFor } from '@testing-library/svelte';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import App from '../../src/svelte/App.svelte';
import type { Bootstrap, SearchResponse } from '../../src/svelte/lib/types';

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

function response(found = 2): SearchResponse {
  return {
    available: true,
    found,
    page: 1,
    hits: Array.from({ length: found }, (_, i) => ({ id: String(i + 1), title: `Item ${i + 1}` })),
    facets: [],
  } as SearchResponse;
}

function bootstrap(): Bootstrap {
  return {
    block_id: 7,
    profile: 'research_items',
    card_kind: 'item',
    date_mode: 'single',
    show_year: false,
    year_bounds: null,
    facets: [],
    facet_labels: {},
    default_sort: 'relevance',
    sort_options: [
      { value: 'relevance', label: 'Relevance' },
      { value: 'title', label: 'Title' },
    ],
    per_page: 20,
    views: ['list', 'gallery'],
    item_url_base: '/s/site/item',
    endpoints: { search: '/s', export: '/e', suggest: '/g', map: '/m' },
    initial_response: response(),
    initial_query: '',
  } as Bootstrap;
}

describe('search block history', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/page');
    searchSpy.mockReset();
    searchSpy.mockResolvedValue(response());
    try {
      localStorage.clear();
    } catch {
      /* jsdom storage optional */
    }
  });

  it('ignores a popstate that does not change its state', async () => {
    render(App, { bootstrap: bootstrap() });
    await screen.findByText('Item 1');
    const before = searchSpy.mock.calls.length;
    window.history.pushState({}, '', '/page#footnote');
    window.dispatchEvent(new PopStateEvent('popstate'));
    await new Promise((r) => setTimeout(r, 50));
    expect(searchSpy.mock.calls.length).toBe(before);
  });

  it('returns to the list view when Back leaves a URL without a view', async () => {
    render(App, { bootstrap: bootstrap() });
    await screen.findByText('Item 1');
    window.history.pushState({}, '', '/page?b7.view=gallery');
    window.dispatchEvent(new PopStateEvent('popstate'));
    await waitFor(() =>
      expect(screen.getByRole('button', { name: /Grid/ })).toHaveAttribute('aria-pressed', 'true'),
    );
    window.history.pushState({}, '', '/page');
    window.dispatchEvent(new PopStateEvent('popstate'));
    await waitFor(() =>
      expect(screen.getByRole('button', { name: /List/ })).toHaveAttribute('aria-pressed', 'true'),
    );
  });

  it('never sends a sort this corpus does not offer', async () => {
    render(App, { bootstrap: bootstrap() });
    await screen.findByText('Item 1');
    window.history.pushState({}, '', '/page?b7.sort=bogus&b7.page=1');
    window.dispatchEvent(new PopStateEvent('popstate'));
    await new Promise((r) => setTimeout(r, 50));
    for (const call of searchSpy.mock.calls) {
      expect((call[0] as { sort: string }).sort).not.toBe('bogus');
    }
  });
});

describe('views', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/page');
    searchSpy.mockReset();
    searchSpy.mockResolvedValue(response());
  });

  it('offers the views the server sends, whatever the profile is called', async () => {
    render(App, {
      bootstrap: {
        ...bootstrap(),
        profile: 'field_sites',
        card_kind: 'term',
        views: ['list', 'map'],
      },
    });
    await screen.findByText('Item 1');
    expect(screen.getByRole('button', { name: /Map/ })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Grid/ })).toBeNull();
  });

  it('never switches a server-rendered list to the gallery under the visitor', async () => {
    const pictures = {
      ...response(4),
      hits: response(4).hits.map((hit) => ({ ...hit, thumbnail_url: `/files/${hit.id}.jpg` })),
    } as SearchResponse;
    searchSpy.mockResolvedValue(pictures);
    render(App, { bootstrap: { ...bootstrap(), initial_response: pictures } });
    await screen.findByText('Item 1');
    expect(searchSpy).not.toHaveBeenCalled();
    expect(screen.getByRole('button', { name: /List/ })).toHaveAttribute('aria-pressed', 'true');

    // The visitor's first search: mostly pictures again, still the list.
    window.history.pushState({}, '', '/page?b7.sort=title');
    window.dispatchEvent(new PopStateEvent('popstate'));
    await waitFor(() => expect(searchSpy).toHaveBeenCalled());
    await new Promise((r) => setTimeout(r, 50));
    expect(screen.getByRole('button', { name: /List/ })).toHaveAttribute('aria-pressed', 'true');
  });

  it('shows no toggle when the server sends no views', async () => {
    render(App, { bootstrap: { ...bootstrap(), views: undefined } });
    await screen.findByText('Item 1');
    expect(screen.queryByRole('group', { name: /view/i })).toBeNull();
    expect(screen.queryByRole('button', { name: /Grid/ })).toBeNull();
  });
});

describe('asynchronous states', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/page?b7.sort=title');
    searchSpy.mockReset();
  });

  it('shows a translated failure with Try again, and keeps the detail in the console', async () => {
    const consoleError = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    searchSpy.mockRejectedValueOnce(new Error('Search failed (HTTP 502) [req-123]'));
    searchSpy.mockResolvedValue(response());
    render(App, { bootstrap: { ...bootstrap(), initial_response: undefined } });

    const retry = await screen.findByRole('button', { name: 'Try again' });
    expect(
      screen.getByText('Search is temporarily unavailable.', { selector: 'strong' }),
    ).toBeTruthy();
    expect(document.body.textContent).not.toContain('HTTP 502');
    expect(document.body.textContent).not.toContain('req-123');
    expect(consoleError).toHaveBeenCalled();

    await fireEvent.click(retry);
    await screen.findByText('Item 1');
    expect(searchSpy).toHaveBeenCalledTimes(2);
    expect(screen.queryByRole('button', { name: 'Try again' })).toBeNull();
    consoleError.mockRestore();
  });

  it('keeps one persistent status node and an aria-hidden skeleton', async () => {
    let resolve: (value: SearchResponse) => void = () => undefined;
    searchSpy.mockReturnValue(new Promise<SearchResponse>((r) => (resolve = r)));
    const { container } = render(App, {
      bootstrap: { ...bootstrap(), initial_response: undefined },
    });
    await waitFor(() => expect(container.querySelector('.dre-skeletons')).toBeTruthy());
    expect(container.querySelector('.dre-skeletons')).toHaveAttribute('aria-hidden', 'true');
    expect(container.querySelectorAll('[role="status"]')).toHaveLength(1);
    // In flight: aria-busy says so; the status node says nothing until it settles.
    expect(screen.getByRole('status').textContent?.trim()).toBe('');
    expect(container.querySelector('.dre-search__results')).toHaveAttribute('aria-busy', 'true');

    // An empty corpus with no query or filter: nothing was searched for.
    resolve(response(0));
    await waitFor(() =>
      expect(screen.getByRole('status').textContent?.trim()).toBe('Nothing to show yet.'),
    );
    expect(container.querySelectorAll('[role="status"]')).toHaveLength(1);
    expect(container.querySelector('.dre-search__results')).toHaveAttribute('aria-busy', 'false');
  });

  // The card's button goes with it, and focus fell back to the page's top.
  it('moves focus to the results when the pressed card is no longer among them', async () => {
    const start = response(1);
    start.hits[0]!.project_s = 'Lived Religion';
    searchSpy.mockResolvedValue({ ...response(1), hits: [{ id: '9', title: 'Another record' }] });
    render(App, { bootstrap: { ...bootstrap(), initial_response: start } });
    const chip = screen.getByRole('button', { name: /Lived Religion/ });
    chip.focus();
    await fireEvent.click(chip);
    await screen.findByText('Another record');
    await waitFor(() => expect(document.activeElement).not.toBe(document.body));
    expect(document.activeElement).toBe(screen.getByRole('heading', { name: 'Search results' }));
  });

  it('offers a way out of a filtered link that fails, and blames nothing on the filters', async () => {
    window.history.replaceState({}, '', '/?b7.f.type_s=Book');
    searchSpy.mockRejectedValue(new Error('down'));
    const { initial_response: _dropped, ...rest } = bootstrap();
    render(App, { bootstrap: { ...rest, facets: ['type_s'] } as Bootstrap });
    await screen.findByRole('button', { name: 'Try again' });
    const clear = screen.getAllByRole('button', { name: 'Clear all filters' });
    expect(screen.queryByText('No filter options for the current results.')).toBeNull();
    searchSpy.mockResolvedValue(response(2));
    await fireEvent.click(clear.at(-1)!);
    await screen.findByText('Item 2');
    window.history.replaceState({}, '', '/');
  });
});
