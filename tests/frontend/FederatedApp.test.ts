import { fireEvent, render, screen } from '@testing-library/svelte';
import { afterEach, describe, expect, it, vi } from 'vitest';
import FederatedApp from '../../src/svelte/components/FederatedApp.svelte';
import { searchAll, searchUnion } from '../../src/svelte/lib/api';

vi.mock('../../src/svelte/lib/api', () => ({
  searchAll: vi.fn(),
  searchUnion: vi.fn(),
  SearchApi: class {},
}));

afterEach(() => {
  window.history.replaceState({}, '', '/');
  vi.unstubAllGlobals();
});

describe('the All results page in the URL', () => {
  const union = (page: number, found: number) => ({
    available: true,
    found,
    page,
    per_page: 20,
    facets: [],
    hits: [{ id: `${page}`, title: `Hit on page ${page}`, is_public: true, _profile: 'first' }],
  });

  const mount = (names: string[] = ['first']) =>
    render(FederatedApp, {
      bootstrap: {
        variant: 'federated',
        available: true,
        item_url_base: '/items',
        initial_query: '',
        default_profile: 'first',
        profiles: names.map((name) => ({
          name,
          label: name,
          kind: 'item',
          date_mode: 'none',
          show_year: false,
          year_bounds: null,
          facets: [],
          facet_labels: {},
          default_sort: 'relevance',
          sort_options: [{ value: 'relevance', label: 'Relevance' }],
          per_page: 20,
        })),
        endpoints: {
          search: '/search',
          export: '/export',
          search_all: '/all',
          union: '/union',
          map: '/map',
          suggest: '/suggest',
          suggest_all: '/suggest-all',
        },
      },
    } as never);

  it('opens a shared link on its page and records paging', async () => {
    // jsdom has no layout: the pager scrolls the panel into view.
    Object.defineProperty(Element.prototype, 'scrollIntoView', {
      value: vi.fn(),
      configurable: true,
      writable: true,
    });
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener() {},
      removeEventListener() {},
    }));
    window.history.replaceState({}, '', '/?q=islam&profile=all&page=3');
    vi.mocked(searchAll).mockResolvedValue({ available: true, counts: {}, active: union(1, 0) });
    vi.mocked(searchUnion).mockImplementation(async (_url, req) => union(req.page ?? 1, 100));
    mount();
    await screen.findByText('Hit on page 3');
    // The merged hits' h3 titles sit under an h2, as a corpus tab's do.
    expect(screen.getByRole('heading', { level: 2, name: 'Search results' })).toBeTruthy();
    expect(screen.getByRole('heading', { level: 3, name: 'Hit on page 3' })).toBeTruthy();
    expect(vi.mocked(searchUnion).mock.calls[0]?.[1]).toMatchObject({ q: 'islam', page: 3 });
    await fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await screen.findByText('Hit on page 4');
    expect(new URL(window.location.href).searchParams.get('page')).toBe('4');
  });

  it('lands a link past the end on the last page', async () => {
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener() {},
      removeEventListener() {},
    }));
    vi.mocked(searchUnion).mockReset();
    window.history.replaceState({}, '', '/?q=islam&profile=all&page=9');
    vi.mocked(searchAll).mockResolvedValue({ available: true, counts: {}, active: union(1, 0) });
    vi.mocked(searchUnion).mockImplementation(async (_url, req) => union(req.page ?? 1, 30));
    mount();
    await screen.findByText('Hit on page 2');
    expect(new URL(window.location.href).searchParams.get('page')).toBe('2');
  });

  it("removes a corpus tab's query chip from the shell, not only from the tab", async () => {
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener() {},
      removeEventListener() {},
    }));
    window.history.replaceState({}, '', '/?q=islam&profile=first');
    vi.mocked(searchAll).mockReset();
    vi.mocked(searchAll).mockResolvedValue({
      available: true,
      counts: { first: 1 },
      active: union(1, 1),
    });
    mount();
    const chip = await screen.findByRole('button', { name: 'Remove filter Search: islam' });
    await fireEvent.click(chip);
    // The shell owns the query: the address bar and the shared box follow.
    await vi.waitFor(() => expect(new URL(window.location.href).searchParams.get('q')).toBeNull());
    expect((screen.getByRole('searchbox') as HTMLInputElement).value).toBe('');
    expect(vi.mocked(searchAll).mock.calls.at(-1)?.[1]).toMatchObject({ profile: 'first', q: '' });
  });

  // Back on a tab already seen, the page handed the App the other tab's cards.
  it('shows each corpus its own results when tabs are switched back and forth', async () => {
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener() {},
      removeEventListener() {},
    }));
    window.history.replaceState({}, '', '/?q=islam&profile=first');
    vi.mocked(searchAll).mockReset();
    vi.mocked(searchAll).mockImplementation(async (_url, req) => ({
      available: true,
      counts: { first: 1, second: 1 },
      active: {
        ...union(1, 1),
        hits: [{ id: String(req.profile), title: `Record of ${req.profile}` }],
      },
    }));
    mount(['first', 'second']);
    await screen.findByText('Record of first');
    await fireEvent.click(screen.getByRole('tab', { name: /second/ }));
    await screen.findByText('Record of second');
    expect(screen.queryByText('Record of first')).toBeNull();
    await fireEvent.click(screen.getByRole('tab', { name: /first/ }));
    await screen.findByText('Record of first');
    expect(screen.queryByText('Record of second')).toBeNull();
  });

  it('says when a merged list is missing a paused corpus', async () => {
    vi.stubGlobal('matchMedia', () => ({
      matches: false,
      addEventListener() {},
      removeEventListener() {},
    }));
    window.history.replaceState({}, '', '/?q=islam&profile=all');
    vi.mocked(searchUnion).mockReset();
    vi.mocked(searchUnion).mockResolvedValue({ ...union(1, 1), partial: true });
    mount();
    expect(await screen.findByText(/missing from this list/)).toBeTruthy();
  });
});
