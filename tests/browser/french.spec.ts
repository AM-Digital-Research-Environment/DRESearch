import { expect, test, type Page } from '@playwright/test';
import { french, serve } from './fixture';

/**
 * The results page in French, whose labels run up to twice as long as the
 * English ones. At 320px (WCAG 1.4.10, a 1280px window at 400%) nothing may
 * scroll sideways or lose its end: the corpus chooser, the facets, the filter
 * chips and the sort.
 */

/** Visible controls and labels that leave the screen or cut their own text. */
async function overflowing(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const width = document.documentElement.clientWidth;
    const problems: string[] = [];
    if (document.documentElement.scrollWidth > width)
      problems.push(`the page is ${document.documentElement.scrollWidth}px wide`);
    for (const element of document.querySelectorAll<HTMLElement>(
      'main button, main select, main label, main summary, main legend, main input, main h2, main h3',
    )) {
      const box = element.getBoundingClientRect();
      const style = getComputedStyle(element);
      if (box.width < 2 || box.height < 2 || style.visibility === 'hidden') continue;
      if (element.closest('.dre-sr-only, .sr-only')) continue;
      const name = `${element.tagName.toLowerCase()} "${(element.textContent || element.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ').slice(0, 50)}"`;
      if (box.left < -0.5 || box.right > width + 0.5)
        problems.push(`${name} runs from ${box.left} to ${box.right}`);
      else if (style.overflowX !== 'visible' && element.scrollWidth > element.clientWidth + 1)
        problems.push(`${name} is cut at ${element.clientWidth} of ${element.scrollWidth}px`);
    }
    return problems;
  });
}

test.describe('French results page', () => {
  test('fits 320px: chooser, facets, filter chips and sort', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 720 });
    await serve(page, 'federated-fr');
    await page.goto('/?profile=research_items');
    await expect(page.getByRole('article').first()).toBeVisible();
    await expect(page.getByRole('combobox', { name: french('Result types') })).toBeVisible();
    expect(await overflowing(page)).toEqual([]);

    await page.getByRole('button', { name: french('Filters'), exact: true }).click();
    for (const label of ['Digitisation method', 'Research section', 'Has research items'])
      await expect(page.getByText(french(label), { exact: true }).first()).toBeVisible();
    expect(await overflowing(page)).toEqual([]);

    await page.getByRole('checkbox', { name: /reformatted digital/ }).check();
    await page.getByRole('checkbox', { name: /Affiliations/ }).check();
    await expect(page.locator('.dre-filter-chip')).toHaveCount(2);
    await expect(page.locator('.dre-filter-chip').first()).toContainText(
      'Méthode de numérisation\u{a0}:',
    );
    expect(await overflowing(page)).toEqual([]);
  });

  test('wraps the corpus tabs where they first appear', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 800 });
    await serve(page, 'federated-fr');
    await page.goto('/?profile=research_items');
    await expect(page.getByRole('tab')).toHaveCount(14);
    await expect(page.getByRole('tab', { name: french('Research items') })).toBeVisible();
    expect(await overflowing(page)).toEqual([]);
  });
});
