'use strict';
/**
 * The quality audit page, in a real browser.
 *
 * The existing fixture proves the simulator's logic against a hand-built DOM.
 * This suite proves the page that ships: the same markup, the same script,
 * rendered offline and served from an owned directory, so a failure can only
 * be the page's own fault.
 *
 * The scenarios are the ones the audit's own delivery brief asks for:
 * no-JavaScript readability, the roadmap disclosures, simulation/export parity,
 * keyboard, reset, print restoration and a narrow screen.
 */
const { test, expect } = require('@playwright/test');

test.describe('quality audit page', () => {
  test('reads without JavaScript', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto('/');
    await expect(page.getByRole('heading', { name: /Architecture/ })).toBeVisible();
    await expect(page.locator('[data-score]').first()).toHaveText('78');
    await expect(page.locator('noscript')).toHaveCount(1);
    // The controls that need the simulator stay out of the way until it runs.
    await expect(page.locator('#audit-reset')).toBeHidden();
    await expect(page.locator('#audit-export')).toBeHidden();
    await context.close();
  });

  test('discloses every delivery brief', async ({ page }) => {
    await page.goto('/');
    const briefs = page.locator('[data-roadmap]');
    await expect(briefs).toHaveCount(4);
    for (let index = 0; index < 4; index += 1) {
      const brief = briefs.nth(index);
      await expect(brief).toContainText('DELIVERY BRIEF');
      await brief.locator('summary').click();
      await expect(brief.locator('.oda-roadmap-body')).toBeVisible();
      await expect(brief.locator('.oda-roadmap-body')).toContainText('Acceptance criteria');
      await expect(brief.locator('.oda-roadmap-body')).toContainText('Rollback / stop condition');
    }
  });

  test('the simulation and the exported summary agree', async ({ page }) => {
    await page.goto('/');
    await page.locator('[data-upgrade]').nth(0).check();
    await page.locator('[data-upgrade]').nth(2).check();
    const scores = await page.locator('[data-score]').allTextContents();
    // 78 + 8 + 7, 88 + 1 + 3, 62 + 2 + 12, 70 + 2 + 5.
    expect(scores).toEqual(['93', '92', '76', '77']);
    await expect(page.locator('#audit-average')).toContainText('84.5');
    await expect(page.locator('#audit-selection-status')).toContainText('2 hypothetical upgrades selected');

    const download = await Promise.all([
      page.waitForEvent('download'),
      page.locator('#audit-export').click(),
    ]).then(([download]) => download);
    expect(download.suggestedFilename()).toBe('omnidragon-audit-summary.txt');
    const stream = await download.createReadStream();
    const chunks = [];
    for await (const chunk of stream) chunks.push(chunk);
    const report = Buffer.concat(chunks).toString('utf8');
    for (const score of scores) expect(report).toContain(': ' + score + '/100');
    expect(report).toContain('Add TypeScript strict mode');
    expect(report).toContain('Expand Playwright E2E coverage');
    expect(report).toContain('ILLUSTRATIVE PLANNING MODEL');
  });

  test('the reset button restores the baseline', async ({ page }) => {
    await page.goto('/');
    await page.locator('[data-upgrade]').nth(1).check();
    await expect(page.locator('[data-score]').nth(1)).toHaveText('95');
    await page.locator('#audit-reset').click();
    await expect(page.locator('[data-score]').nth(1)).toHaveText('88');
    await expect(page.locator('#audit-selection-status')).toContainText('Baseline model');
    await expect(page.locator('[data-upgrade]').nth(1)).not.toBeChecked();
  });

  test('the disclosures open and close with the keyboard', async ({ page }) => {
    await page.goto('/');
    const brief = page.locator('[data-roadmap]').first();
    const summary = brief.locator('summary');
    await summary.focus();
    await expect(summary).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(brief.locator('.oda-roadmap-body')).toBeVisible();
    await page.keyboard.press('Enter');
    await expect(brief.locator('.oda-roadmap-body')).toBeHidden();
  });

  test('printing expands the collapsed context and restores it afterwards', async ({ page }) => {
    await page.goto('/');
    const collapsed = page.locator('.oda-swot-card').first();
    await expect(collapsed).toHaveAttribute('open', '');
    await collapsed.locator('summary').click();
    await expect(collapsed).not.toHaveAttribute('open', '');
    await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
    await expect(collapsed).toHaveAttribute('open', '');
    await page.evaluate(() => window.dispatchEvent(new Event('afterprint')));
    await expect(collapsed).not.toHaveAttribute('open', '');
  });

  test('the page stays usable on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 740 });
    await page.goto('/');
    await expect(page.getByRole('heading', { name: /Architecture/ })).toBeVisible();
    await expect(page.locator('[data-pillar]').first()).toBeVisible();
    await expect(page.locator('[data-upgrade]').first()).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
  });

  test('the browser reports no page error', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/');
    await page.locator('[data-upgrade]').nth(0).check();
    await page.locator('#audit-reset').click();
    expect(errors).toEqual([]);
  });
});
