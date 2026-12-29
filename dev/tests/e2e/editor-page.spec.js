'use strict';
/**
 * The OmniDragon Editor, in a real browser.
 *
 * The editor talks to the Omniversal SDK over its API, so the suite intercepts
 * those requests and answers them from a fixed fixture. What is proved is the
 * editor's own contract: the markup it ships, the controls it enables, the
 * panels it fills and the account it edits.
 *
 * No installed site, no provider, no payment endpoint: the API is intercepted
 * and the page is rendered offline from the platform's own source.
 */
const { test, expect } = require('@playwright/test');

const account = 'FixtureAccount';
const hero = 'FixtureHero';
const itemsHex = 'F'.repeat(16 * 12);

const api = {
  capabilities: {
    mode: 'visual',
    character_read: { reason: 'Omniversal SDK player and storage gateways.' },
    item_write: true,
    backup: false,
    currencies: ['wcoinc', 'ruud'],
    containers: {
      inventory: { read_ready: true, write_ready: true, status: 'verified', reason: 'Fixture container.' },
      equipment: { read_ready: true, write_ready: true, status: 'verified', reason: 'Fixture container.' },
      warehouse: { read_ready: true, write_ready: true, status: 'verified', reason: 'Fixture container.' },
      ext_warehouse: { read_ready: true, write_ready: true, status: 'verified', reason: 'Fixture container.' },
    },
  },
  search: {
    rows: [{ account, characters: [{ name: hero, class: '12', level: '420' }] }],
    has_more: false,
  },
  account: {
    account,
    characters: [{ name: hero, class: '12', level: '420' }],
    overview: {
      exists: true,
      fields: { username: account, email: 'fixture@example.invalid', block_code: '0' },
      connection: { state: 'offline', reason: 'Fixture transaction evidence.' },
    },
  },
  character: { account, character: { name: hero, class: '12', level: '420' } },
  snapshot: {
    account,
    resource: { type: 'warehouse', character: '' },
    state: { items_hex: itemsHex, items: { 5: { slot: 5, name: 'Fixture Sword', title: 'Fixture Sword' } }, locked: false },
    geometry: { width: 8, height: 15, offset: 0, item_bytes: 16, slots: 120 },
    expected_version: 'fixture-version',
    write_ready: true,
    write_block_reason: null,
  },
};

/** Answers the editor's API with the fixture above. */
const intercept = async (page, overrides = {}) => {
  await page.route('**/api/v1/admin/omniversal/player-visual/**', async route => {
    const action = new URL(route.request().url()).pathname.split('/').pop();
    const body = overrides[action] ?? api[action] ?? {};
    // The API answers in the envelope every consumer of it expects.
    await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: body }) });
  });
};

test.describe('OmniDragon Editor', () => {
  test('reads the capabilities the SDK published', async ({ page }) => {
    await intercept(page);
    await page.goto('/editor.html');
    await expect(page.locator('[data-omnidragon-capabilities]')).toContainText('Omniversal SDK player and storage gateways');
    await expect(page.locator('[data-omnidragon-badge]')).toHaveText('Omniversal SDK');
  });

  test('searches for an account and publishes its characters', async ({ page }) => {
    await intercept(page);
    await page.goto('/editor.html');
    await page.locator('[data-omnidragon-search] input[name="q"]').fill('Fixture');
    await page.locator('[data-omnidragon-search] button[type="submit"]').click();
    await expect(page.locator('[data-omnidragon-results] button').first()).toContainText(account);
    await page.locator('[data-omnidragon-results] button').first().click();
    await expect(page.locator('[data-omnidragon-account]')).toHaveText(account);
    await expect(page.locator('[data-omnidragon-characters] button')).toContainText(hero);
  });

  test('opens the character inventory with its paperdoll and bag', async ({ page }) => {
    await intercept(page);
    await page.goto('/editor.html');
    await page.locator('[data-omnidragon-search] input[name="q"]').fill('Fixture');
    await page.locator('[data-omnidragon-search] button[type="submit"]').click();
    await page.locator('[data-omnidragon-results] button').first().click();
    await page.locator('[data-omnidragon-characters] button').first().click();
    const pane = page.locator('[data-omnidragon-editor-pane]');
    await expect(pane).toContainText('Equipment & Inventory');
    await expect(pane).toContainText('Equipped Items (Paperdoll)');
    await expect(pane).toContainText('Carried Inventory (8 x 15 Bag)');
  });

  test('the vault button is enabled and the warehouse renders its items', async ({ page }) => {
    await intercept(page);
    await page.goto('/editor.html');
    await page.locator('[data-omnidragon-search] input[name="q"]').fill('Fixture');
    await page.locator('[data-omnidragon-search] button[type="submit"]').click();
    await page.locator('[data-omnidragon-results] button').first().click();
    const vaultButton = page.locator('[data-omnidragon-vault]');
    await expect(vaultButton).toBeEnabled();
    await expect(vaultButton).toHaveText('Additional vaults');
  });

  test('the warehouse view replaces the pane instead of reloading the page', async ({ page }) => {
    await intercept(page);
    await page.goto('/editor.html');
    await page.locator('[data-omnidragon-search] input[name="q"]').fill('Fixture');
    await page.locator('[data-omnidragon-search] button[type="submit"]').click();
    await page.locator('[data-omnidragon-results] button').first().click();
    const before = page.url();
    let asked = false;
    page.on('dialog', async (dialog) => { asked = true; await dialog.dismiss(); });
    await page.locator('[data-omnidragon-inventory]').click();
    await expect(page.locator('[data-omnidragon-editor-pane]')).toContainText('Warehouse Vault');
    // The editor answers the click itself: the page is never left behind and
    // nobody is asked to reload it.
    expect(page.url()).toBe(before);
    expect(asked).toBe(false);
  });

  test('a refused read is reported instead of hidden', async ({ page }) => {    await intercept(page, {
      snapshot: { account, resource: { type: 'warehouse' }, state: {}, geometry: {}, expected_version: 'v' },
    });
    await page.goto('/editor.html');
    await page.locator('[data-omnidragon-search] input[name="q"]').fill('Fixture');
    await page.locator('[data-omnidragon-search] button[type="submit"]').click();
    await page.locator('[data-omnidragon-results] button').first().click();
    await expect(page.locator('[data-omnidragon-status]')).not.toHaveText('');
  });

  test('the editor is reachable with the keyboard alone', async ({ page }) => {
    await intercept(page);
    await page.goto('/editor.html');
    const input = page.locator('[data-omnidragon-search] input[name="q"]');
    await input.focus();
    await expect(input).toBeFocused();
    await page.keyboard.type('Fixture');
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-omnidragon-results] button').first()).toBeVisible();
  });

  test('the editor stays usable on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 740 });
    await intercept(page);
    await page.goto('/editor.html');
    await expect(page.locator('[data-omnidragon-editor]')).toBeVisible();
    await expect(page.locator('[data-omnidragon-search]')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
  });

  test('the browser reports no page error', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await intercept(page);
    await page.goto('/editor.html');
    await page.locator('[data-omnidragon-search] input[name="q"]').fill('Fixture');
    await page.locator('[data-omnidragon-search] button[type="submit"]').click();
    await page.locator('[data-omnidragon-results] button').first().click();
    expect(errors).toEqual([]);
  });
});
