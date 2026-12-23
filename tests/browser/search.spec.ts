import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { serve, YEAR_BOUNDS, type ApiStub } from './fixture';

/** axe violations a visitor would hit: serious and critical only. */
async function seriousViolations(page: Page): Promise<string[]> {
  const results = await new AxeBuilder({ page }).include('main').analyze();
  return results.violations
    .filter((v) => v.impact === 'serious' || v.impact === 'critical')
    .map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`);
}

async function setTheme(page: Page, mode: 'light' | 'dark'): Promise<void> {
  // The theme writes the resolved mode to both <html> and <body>.
  await page.evaluate((value) => {
    document.documentElement.dataset.theme = value;
    document.body.dataset.theme = value;
  }, mode);
  // Buttons ease their colours over 200ms; an axe scan inside that window
  // measures a half-switched contrast pair and fails one run in four.
  await page.waitForFunction(() =>
    document.getAnimations().every((animation) => animation.playState !== 'running'),
  );
}

test.describe('search block', () => {
  test('mounts from the built bundle and renders result cards', async ({ page }) => {
    await serve(page);
    await page.goto('/');
    const card = page.getByRole('article').filter({ hasText: 'Photograph of the Bayreuth market' });
    await expect(card).toBeVisible();
    await expect(
      card.getByRole('heading', { level: 3, name: 'Photograph of the Bayreuth market' }),
    ).toBeVisible();
    await expect(
      card.getByRole('link', { name: 'Photograph of the Bayreuth market' }),
    ).toHaveAttribute('href', '/s/site/item/101');
    await expect(page.getByRole('status')).toHaveCount(1);
  });

  test('autocomplete opens, follows the arrow keys, closes on Escape and opens a record', async ({
    page,
  }) => {
    await serve(page);
    await page.goto('/');
    const box = page.getByRole('combobox', { name: 'Search research items…' });
    await box.fill('Bayreuth');
    const listbox = page.getByRole('listbox');
    await expect(
      listbox.getByRole('option', { name: /Photograph of the Bayreuth market/ }),
    ).toBeVisible();
    await expect(box).toHaveAttribute('aria-expanded', 'true');

    await box.press('ArrowDown');
    const active = listbox.getByRole('option').first();
    await expect(active).toHaveAttribute('aria-selected', 'true');
    // More than a tint: the fill alone was 1.1:1 against the list.
    await expect(active).toHaveCSS('outline-style', 'solid');
    await box.press('Escape');
    await expect(listbox).toBeHidden();
    await expect(box).toHaveValue('Bayreuth');
    await expect(box).toHaveAttribute('aria-expanded', 'false');

    await box.fill('Bayreut');
    await page.getByRole('option', { name: /Photograph of the Bayreuth market/ }).click();
    await expect(page).toHaveURL(/\/s\/site\/item\/101$/);
  });

  test('a facet toggles a filter and narrows the results', async ({ page }) => {
    const stub = await serve(page);
    await page.goto('/');
    await page.getByRole('checkbox', { name: /Audio/ }).check();
    await expect(page.getByRole('article')).toHaveCount(1);
    await expect(page.getByRole('article')).toContainText('Interview recording, Lagos');
    expect(stub.searches.at(-1)?.filters).toEqual({ type_s: ['Audio'] });
    await page.getByRole('button', { name: 'Clear all filters' }).click();
    await expect(page.getByRole('article')).toHaveCount(2);
  });

  test('card filter values are labelled toggles that add and remove their filter', async ({
    page,
  }) => {
    const stub = await serve(page);
    await page.goto('/');
    // The card's value, not the summary's chip of the same filter.
    const card = page.getByRole('article').filter({ hasText: 'Photograph of the Bayreuth market' });
    const add = card.getByRole('button', { name: 'Filter by Author: Madore, Frédérick' });
    await expect(add).toHaveAttribute('aria-pressed', 'false');
    await add.click();
    await expect
      .poll(() => stub.searches.at(-1)?.filters)
      .toEqual({
        creator_ss: ['Madore, Frédérick'],
      });
    const remove = card.getByRole('button', { name: 'Remove filter Author: Madore, Frédérick' });
    await expect(remove).toHaveAttribute('aria-pressed', 'true');
    await remove.click();
    await expect.poll(() => stub.searches.at(-1)?.filters).toEqual({});
    await expect(add).toHaveAttribute('aria-pressed', 'false');
  });

  test('a pressed card chip keeps its own look on hover, with no lift or bleed', async ({
    page,
  }) => {
    await serve(page);
    await page.goto('/');
    const name = 'Lived Religion in West Africa';
    const card = page.getByRole('article').filter({ hasText: 'Photograph of the Bayreuth market' });
    await card.getByRole('button', { name: `Filter by Project: ${name}` }).click();
    const chip = card.getByRole('button', { name: `Remove filter Project: ${name}` });
    await expect(chip).toHaveAttribute('aria-pressed', 'true');
    // Wait out the chip's 150ms colour transition before measuring.
    const settled = () =>
      page.waitForFunction(() =>
        document.getAnimations().every((animation) => animation.playState !== 'running'),
      );
    await settled();
    const style = () =>
      chip.evaluate((el) => {
        const cs = getComputedStyle(el);
        return { background: cs.backgroundColor, shadow: cs.boxShadow, transform: cs.transform };
      });
    const pressed = await style();
    // The pressed ring is drawn; nothing lifts the chip.
    expect(pressed.shadow).toContain('inset');
    expect(pressed.transform).toBe('none');
    await chip.hover();
    await settled();
    expect(await style()).toEqual(pressed);
    // The pressed state also passes the contrast scan.
    expect(await seriousViolations(page)).toEqual([]);
  });

  test('a search that matches nothing says so, through the one status node', async ({ page }) => {
    await serve(page);
    await page.goto('/');
    const box = page.getByRole('combobox', { name: 'Search research items…' });
    await box.fill('nothing');
    await box.press('Enter');
    await expect(
      page.getByText('No records match that search.', { exact: true }).first(),
    ).toBeVisible();
    await expect(page.getByRole('status')).toHaveText('No records match that search.');
    await expect(page.getByRole('article')).toHaveCount(0);
  });

  test('a match in a restricted full text shows its excerpt under its own label', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await serve(page);
    await page.goto('/');
    const box = page.getByRole('combobox', { name: 'Search research items…' });
    await box.fill('mbira');
    await box.press('Enter');
    const card = page.getByRole('article').filter({ hasText: 'Interview recording, Lagos' });
    await expect(card.getByText('Matched in restricted full text')).toBeVisible();
    await expect(card.getByText('The complete text is not publicly accessible.')).toBeVisible();
    await expect(card.locator('mark', { hasText: 'mbira' })).toBeVisible();
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
    expect(await seriousViolations(page)).toEqual([]);
    await setTheme(page, 'dark');
    expect(await seriousViolations(page)).toEqual([]);
  });

  test('a failed search offers Try again and keeps the detail out of the page', async ({
    page,
  }) => {
    const stub = await serve(page);
    const logged: string[] = [];
    page.on('console', (message) => {
      if (message.type() === 'error') logged.push(message.text());
    });
    await page.goto('/');
    stub.failSearches = 1;
    const box = page.getByRole('combobox', { name: 'Search research items…' });
    await box.fill('market');
    await box.press('Enter');

    const retry = page.getByRole('button', { name: 'Try again' });
    await expect(retry).toBeVisible();
    await expect(page.getByText('Search is temporarily unavailable.').first()).toBeVisible();
    await expect(page.locator('main')).not.toContainText('req-42');
    await expect(page.locator('main')).not.toContainText('500');
    // ...and in the console, for whoever debugs it.
    expect(logged.join('\n')).toContain('req-42');

    await retry.click();
    await expect(retry).toBeHidden();
    await expect(page.getByRole('article').first()).toBeVisible();
  });

  test('a skip link after the search box jumps past the facets to the results', async ({
    page,
    browserName,
  }) => {
    await serve(page);
    await page.goto('/');
    const skip = page.getByRole('link', { name: 'Skip to results' });
    // Hidden until focused: a clipped 1px box, not a control in the layout.
    expect((await skip.boundingBox())?.width).toBeLessThanOrEqual(1);

    await page.getByRole('combobox', { name: 'Search research items…' }).focus();
    // WebKit, like Safari's default setting, moves Tab past links (and its
    // Option-Tab is not available off macOS): the tab order is Chromium's to
    // check; WebKit still checks the reveal and the jump.
    if (browserName === 'webkit') await skip.focus();
    else await page.keyboard.press('Tab');
    await expect(skip).toBeFocused();
    const box = await skip.boundingBox();
    expect(box?.width).toBeGreaterThan(40);
    // Above the facet column, not inside it.
    const facets = await page.getByRole('complementary', { name: 'Filters' }).boundingBox();
    expect((box?.y ?? 0) + (box?.height ?? 0)).toBeLessThanOrEqual((facets?.y ?? 0) + 1);

    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Search results' })).toBeFocused();
    // Focus moved; the address did not pick up a #fragment.
    expect(new URL(page.url()).hash).toBe('');
  });

  test('a titled block nests its headings under the block title', async ({ page }) => {
    await serve(page, 'titled-block');
    await page.goto('/');
    await expect(
      page.getByRole('heading', { level: 2, name: 'Find research items' }),
    ).toBeVisible();
    await expect(page.getByRole('heading', { level: 3, name: 'Filters' })).toBeVisible();
    await expect(
      page.getByRole('heading', { level: 4, name: 'Photograph of the Bayreuth market' }),
    ).toBeVisible();
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
  });

  test('follows the theme into dark mode', async ({ page }) => {
    await serve(page);
    await page.goto('/');
    const card = page.getByRole('article').first();
    await expect(card).toBeVisible();
    const light = await card.evaluate((el) => getComputedStyle(el).backgroundColor);
    await setTheme(page, 'dark');
    const dark = await card.evaluate((el) => getComputedStyle(el).backgroundColor);
    expect(dark).not.toBe(light);
    expect(await seriousViolations(page)).toEqual([]);
  });

  test('has no serious or critical axe violations', async ({ page }) => {
    await serve(page);
    await page.goto('/');
    await expect(page.getByRole('article').first()).toBeVisible();
    expect(await seriousViolations(page)).toEqual([]);
  });

  test('does not scroll sideways at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await serve(page);
    await page.goto('/');
    await expect(page.getByRole('article').first()).toBeVisible();
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
  });
});

test.describe('federated results page', () => {
  test('corpus tabs: arrows move focus, Enter selects, the panel is named by its tab', async ({
    page,
  }) => {
    await serve(page, 'federated');
    await page.goto('/search');
    const items = page.getByRole('tab', { name: /Research items/ });
    await expect(items).toHaveAttribute('aria-selected', 'true');
    await expect(page.getByRole('tabpanel')).toHaveAttribute(
      'aria-labelledby',
      'dre-fed-tab-research_items',
    );

    await items.focus();
    await page.keyboard.press('ArrowRight');
    const projects = page.getByRole('tab', { name: /Research projects/ });
    await expect(projects).toBeFocused();
    // Manual activation: focus alone does not switch (or fetch).
    await expect(projects).toHaveAttribute('aria-selected', 'false');

    await page.keyboard.press('Enter');
    await expect(projects).toHaveAttribute('aria-selected', 'true');
    await expect(page.getByRole('tabpanel')).toHaveAttribute(
      'aria-labelledby',
      'dre-fed-tab-research_projects',
    );
    await expect(page.getByText('Lived Religion in West Africa')).toBeVisible();
  });

  test('a search without results in the merged list offers a way on', async ({ page }) => {
    await serve(page, 'federated');
    await page.goto('/search?q=zzz&profile=all');
    const panel = page.getByRole('tabpanel');
    await expect(panel.getByText('No records match that search.', { exact: true })).toBeVisible();
    await expect(panel.getByText('Try a different or broader search term.')).toBeVisible();
    await panel.getByRole('button', { name: 'Clear search' }).click();
    await expect(page.getByRole('article').first()).toBeVisible();
    await expect(page.getByRole('searchbox')).toBeFocused();
    await expect(page.getByRole('searchbox')).toHaveValue('');
  });

  test('has no serious or critical axe violations, in light or dark', async ({ page }) => {
    await serve(page, 'federated');
    await page.goto('/search');
    await expect(page.getByRole('article').first()).toBeVisible();
    expect(await seriousViolations(page)).toEqual([]);
    await setTheme(page, 'dark');
    expect(await seriousViolations(page)).toEqual([]);
  });

  test('does not scroll sideways at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await serve(page, 'federated');
    await page.goto('/search');
    await expect(page.getByRole('article').first()).toBeVisible();
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
  });
});

test.describe('project records (item page)', () => {
  test('searches within the project and keeps its state under its own prefix', async ({ page }) => {
    const stub = await serve(page, 'project-records');
    await page.goto('/?page=3');
    await expect(page.getByRole('article')).toHaveCount(2);
    await expect(
      page.getByRole('heading', { level: 4, name: 'Photograph of the Bayreuth market' }),
    ).toBeVisible();

    await page.getByRole('checkbox', { name: /Audio/ }).check();
    await expect(page.getByRole('article')).toHaveCount(1);
    const sent = stub.searches.at(-1);
    expect(sent).toMatchObject({ profile: 'research_items', scope_item: 1797 });
    expect(sent).not.toHaveProperty('block_id');

    const params = new URL(page.url()).searchParams;
    expect(params.getAll('r1797.f.type_s')).toEqual(['Audio']);
    expect(params.get('page')).toBe('3');
  });

  test('collapses and reopens from its heading bar', async ({ page }) => {
    await serve(page, 'project-records');
    await page.goto('/');
    const head = page.locator('summary', { hasText: 'Records of this project' });
    await expect(page.getByRole('article').first()).toBeVisible();
    await head.click();
    await expect(page.getByRole('article').first()).toBeHidden();
    await head.click();
    await expect(page.getByRole('article').first()).toBeVisible();
  });

  test('has no serious or critical axe violations', async ({ page }) => {
    await serve(page, 'project-records');
    await page.goto('/');
    await expect(page.getByRole('article').first()).toBeVisible();
    expect(await seriousViolations(page)).toEqual([]);
  });
});

test.describe('header search bar', () => {
  /**
   * The theme lays the bar out through the custom properties the README
   * documents, not through internal class names: the defaults keep the
   * dropdown narrow and right-anchored, and the properties re-lay it.
   */
  test('its dropdown follows the documented custom properties', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await serve(page, 'header');
    await page.goto('/');
    const bar = page.locator('header [role="search"]').first();
    const field = bar.getByRole('combobox');
    await field.fill('market');
    const dropdown = bar.getByRole('listbox');
    await expect(dropdown).toBeVisible();

    const fieldBox = (await field.boundingBox())!;
    let box = (await dropdown.boundingBox())!;
    expect(Math.round(box.x + box.width)).toBe(Math.round(fieldBox.x + fieldBox.width));
    // Narrow by default (min(26rem, 92vw)), well short of the 1280px-wide field.
    expect(box.width).toBeLessThan(fieldBox.width / 2);

    await page.addStyleTag({
      content: `header .dre-search-bar {
        --dre-search-bar-suggest-inset-inline-start: 0;
        --dre-search-bar-suggest-width: auto;
        --dre-search-bar-suggest-offset: 10px;
        --dre-search-bar-radius: 4px;
      }`,
    });
    box = (await dropdown.boundingBox())!;
    expect(Math.round(box.x)).toBe(Math.round(fieldBox.x));
    expect(Math.round(box.width)).toBe(Math.round(fieldBox.width));
    expect(Math.round(box.y)).toBe(Math.round(fieldBox.y + fieldBox.height + 10));
    await expect(field).toHaveCSS('border-top-left-radius', '4px');
  });
});

test.describe('the filters toggle', () => {
  test.beforeEach(async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
  });

  test('on a phone it shows and hides the filters, keeps them open while filtering and counts them', async ({
    page,
  }) => {
    await serve(page);
    await page.goto('/');
    await expect(page.getByRole('article').first()).toBeVisible();
    // The label changes with the state ("Filters" / "Hide filters").
    const toggle = page.getByRole('button', { name: /^(Filters|Hide filters)/ });
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    // Collapsed, the panel is out of the accessibility tree: find it by the id
    // the toggle controls, then by role once it shows.
    const controls = await toggle.getAttribute('aria-controls');
    expect(controls).toBeTruthy();
    await expect(page.locator(`[id="${controls}"]`)).toBeHidden();
    const panel = page.getByRole('complementary', { name: 'Filters' });

    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(toggle).toHaveAccessibleName('Hide filters');
    await expect(panel).toBeVisible();
    await expect(panel).toHaveAttribute('id', controls!);
    // Focus moves to the panel's first control.
    await expect(panel.locator(':focus')).toHaveCount(1);

    await panel.getByRole('checkbox', { name: /Audio/ }).check();
    await expect(page.getByRole('article')).toHaveCount(1);
    await expect(panel).toBeVisible();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(toggle).toHaveText(/Hide filters\s*1/);

    await toggle.click();
    await expect(page.locator(`[id="${controls}"]`)).toBeHidden();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(toggle).toHaveText(/Filters\s*1/);
  });

  test('on a wide screen the filters show without a toggle', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await serve(page);
    await page.goto('/');
    await expect(page.getByRole('complementary', { name: 'Filters' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Filters', exact: true })).toBeHidden();
  });
});

test.describe('year slider', () => {
  /** The year window of the latest search, or null before the first. */
  function lastYears(stub: ApiStub): { from: unknown; to: unknown } | null {
    const last = stub.searches.at(-1);
    return last ? { from: last.year_from ?? null, to: last.year_to ?? null } : null;
  }

  test('typed years are at least 16px, so iOS Safari does not zoom on focus', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await serve(page, 'year-block');
    await page.goto('/');
    await page.getByRole('button', { name: 'Filters', expanded: false }).click();
    for (const name of ['From', 'To']) {
      const field = page.getByRole('spinbutton', { name });
      await expect(field).toBeVisible();
      const size = await field.evaluate((el) => parseFloat(getComputedStyle(el).fontSize));
      expect(size, `${name} font size`).toBeGreaterThanOrEqual(16);
    }
  });

  test('the thumbs follow the keyboard and commit the years in order', async ({ page }) => {
    const stub = await serve(page, 'year-block');
    await page.goto('/');
    await expect(page.getByRole('article').first()).toBeVisible();
    const lo = page.getByRole('slider', { name: `From (${YEAR_BOUNDS.min}–${YEAR_BOUNDS.max})` });
    const hi = page.getByRole('slider', { name: `To (${YEAR_BOUNDS.min}–${YEAR_BOUNDS.max})` });

    await lo.focus();
    await lo.press('ArrowRight');
    await lo.press('ArrowRight');
    await lo.press('ArrowRight');
    await expect(lo).toHaveValue('1903');
    await expect(page.getByRole('spinbutton', { name: 'From' })).toHaveValue('1903');
    // The debounce itself is timed in tests/frontend/YearRangeFacet.test.ts;
    // a loaded browser can space key presses past it, so only the outcome here.
    await expect.poll(() => lastYears(stub)).toEqual({ from: 1903, to: null });

    // Home on the high thumb stops at the low one rather than crossing it.
    await hi.focus();
    await hi.press('Home');
    await expect(hi).toHaveValue('1903');
    await expect.poll(() => lastYears(stub)).toEqual({ from: 1903, to: 1903 });
  });

  test('both thumbs can be dragged with a pointer through the overlaid inputs', async ({
    page,
  }) => {
    const stub = await serve(page, 'year-block');
    await page.goto('/');
    await expect(page.getByRole('article').first()).toBeVisible();
    const lo = page.getByRole('slider', { name: /^From/ });
    const hi = page.getByRole('slider', { name: /^To/ });
    const box = (await hi.boundingBox())!;
    const y = box.y + box.height / 2;
    // The 1rem thumbs sit inside the track's ends.
    const thumb = 8;
    const at = (pct: number) => box.x + thumb + (box.width - 2 * thumb) * pct;

    // The high thumb, from the ceiling to the middle.
    await page.mouse.move(at(1), y);
    await page.mouse.down();
    await page.mouse.move(at(0.5), y, { steps: 8 });
    await page.mouse.up();
    const middle = Number(await hi.inputValue());
    expect(middle).toBeGreaterThan(YEAR_BOUNDS.min + 40);
    expect(middle).toBeLessThan(YEAR_BOUNDS.max - 40);
    await expect.poll(() => lastYears(stub)).toEqual({ from: null, to: middle });

    // The low thumb, dragged past the high one, stops on it.
    await page.mouse.move(at(0), y);
    await page.mouse.down();
    await page.mouse.move(at(0.9), y, { steps: 8 });
    await page.mouse.up();
    await expect(lo).toHaveValue(String(middle));
    await expect(hi).toHaveValue(String(middle));
    await expect.poll(() => lastYears(stub)).toEqual({ from: middle, to: middle });
  });
});
