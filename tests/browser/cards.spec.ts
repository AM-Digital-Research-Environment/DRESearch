import AxeBuilder from '@axe-core/playwright';
import { devices, expect, test, type Page } from '@playwright/test';
import { CARD_KINDS } from '../../src/svelte/lib/types';
import { serve, WORST_KINDS } from './fixture';

/** Every card kind with a record that overfills it (fixture.ts, WORST). */

async function open(page: Page, width: number): Promise<void> {
  await page.setViewportSize({ width, height: 800 });
  await serve(page, 'worst-cards');
  await page.goto('/search?profile=all');
  await expect(page.getByRole('article')).toHaveCount(CARD_KINDS.length);
}

test('the fixture has a record for every card kind', () => {
  expect([...WORST_KINDS].sort()).toEqual([...CARD_KINDS].sort());
});

for (const width of [320, 375, 768, 1280]) {
  test(`no card overflows at ${width}px`, async ({ page }) => {
    await open(page, width);
    const wide = await page.evaluate(() => {
      const edge = document.documentElement.clientWidth;
      return [...document.querySelectorAll('article *')]
        .filter((el) => {
          // A closed Cite menu still has a box, wherever its button put it; it
          // is brought into view when it opens (tested below).
          if (!el.checkVisibility()) return false;
          const box = el.getBoundingClientRect();
          return box.width > 0 && (box.right > edge + 1 || box.left < -1);
        })
        .map((el) => `${el.tagName}.${el.getAttribute('class') ?? ''}`);
    });
    expect(wide).toEqual([]);
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
  });
}

for (const width of [320, 360, 375]) {
  test(`the Cite menu opens inside a ${width}px screen`, async ({ page }) => {
    await open(page, width);
    await page.locator('.dre-cite summary').first().click();
    const button = page.getByRole('button', { name: 'Copy BibTeX' });
    await expect(button).toBeVisible();
    const panel = await page.locator('.dre-cite[open] .dre-cite__actions').boundingBox();
    expect(panel?.x ?? -1).toBeGreaterThanOrEqual(0);
    expect((panel?.x ?? 0) + (panel?.width ?? 0)).toBeLessThanOrEqual(width);
  });
}

test('has no serious or critical axe violations, in light or dark', async ({ page }) => {
  await open(page, 1280);
  for (const mode of ['light', 'dark']) {
    await page.evaluate((value) => {
      document.documentElement.dataset.theme = value;
      document.body.dataset.theme = value;
    }, mode);
    await page.waitForFunction(() =>
      document.getAnimations().every((animation) => animation.playState !== 'running'),
    );
    const { violations } = await new AxeBuilder({ page }).include('main').analyze();
    expect(
      violations
        .filter((v) => v.impact === 'serious' || v.impact === 'critical')
        .map((v) => `${mode} ${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`),
    ).toEqual([]);
  }
});

test('a crowded byline is collapsed until asked for', async ({ page }) => {
  await open(page, 375);
  await page.getByRole('button', { name: 'Show all 120' }).click();
  await expect(page.getByText('Surname-Doublebarrelled 120, Forename')).toBeVisible();
});

test.describe('on a touch screen', () => {
  const phone = devices['Pixel 7'];
  test.use({ viewport: phone.viewport, hasTouch: true, isMobile: true });

  test('the sort menu is at least 16px, so iOS Safari does not zoom on focus', async ({
    page,
    browserName,
  }) => {
    test.skip(browserName === 'firefox', 'isMobile is not supported there');
    await serve(page);
    await page.goto('/');
    const size = await page
      .locator('.dre-sort__select')
      .evaluate((el) => parseFloat(getComputedStyle(el).fontSize));
    expect(size).toBeGreaterThanOrEqual(16);
  });
});

test.describe('without JavaScript', () => {
  test.use({ javaScriptEnabled: false });

  // The <noscript> text itself is not testable here: Chromium's emulation
  // stops scripts but still parses the page as if they could run.
  test('no placeholder is left shimmering', async ({ page }) => {
    await serve(page, 'federated');
    await page.goto('/search');
    await expect(page.getByRole('heading', { name: 'Search' })).toBeVisible();
    await expect(page.locator('.dre-federated__skeleton')).toBeHidden();
  });
});
