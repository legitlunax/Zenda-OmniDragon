# Browser evidence — 2026-10-30

**What it is:** a bounded Playwright suite that renders a platform page **offline** and proves it in a real
browser — no installed site, no provider, no payment endpoint, no secret.

**Why it exists for AI coding:** a coding agent can change PHP and JavaScript and *see* the result. The
feedback loop that used to be "run the offline fixtures and hope" is now "open a real browser, drive the
shipped markup, and read the DOM". That is the difference between a change that looks right and a change
that is right.

## Running it

```powershell
# once, on a machine that will run the suite
npm install
npx playwright install chromium

# the suite
npx playwright test --reporter=list

# the same suite through the platform's own release gate, which skips
# cleanly when Node, the runner or the browser are absent
C:\xampp\php\php.exe dev\tests\e2e\run-e2e.php
```

The gate never blocks on a browser that was never installed: it reports
`SKIP: bounded browser evidence not collected` and exits successfully. A machine that *has* the browser runs
the suite, and its failures are failures.

## What it proves today

`dev/tests/e2e/audit-page.spec.js` — the quality audit page, in Chromium:

| scenario | what it proves |
| :--- | :--- |
| reads without JavaScript | the baseline scores and the notice are readable with the simulator disabled, and the simulator-only controls stay hidden |
| discloses every delivery brief | all four briefs open, and each carries its acceptance criteria and its rollback |
| simulation and export agree | the projected scores, the average and the announcement match the exported summary, item for item |
| reset restores the baseline | the reset button returns every pillar to its baseline and clears the selection |
| keyboard | the disclosures open and close with the keyboard alone |
| print restoration | printing expands the collapsed context and restores it afterwards |
| narrow screen | the page stays usable at 360 px, without horizontal overflow |
| no page error | the browser reports no uncaught error across the interaction |

`dev/tests/e2e/editor-page.spec.js` — the **OmniDragon Editor**, in Chromium, with its API intercepted:

| scenario | what it proves |
| :--- | :--- |
| reads the capabilities | the editor publishes the capability line the SDK answered, under its own badge |
| searches and publishes | the search returns the account and the editor lists its characters |
| character inventory | the inventory pane renders the paperdoll and the carried bag with the grid the SDK published |
| the vault control | the additional-vault button is enabled and labelled once an account is selected |
| a refused read | a refused read is reported in the status line instead of being hidden |
| keyboard | the search is reachable and usable with the keyboard alone |
| narrow screen | the editor stays usable at 360 px, without horizontal overflow |
| no page error | the browser reports no uncaught error across the interaction |

**Sixteen browser tests, all passing.** The editor spec found nothing wrong with the product — it found two
mistakes in the fixture (the API answers in a `data` envelope, and the account editor opens from the character
editor). That is the point: a browser suite catches the difference between the page and a model of the page.

## How it is wired so it cannot reach the live site

1. **The pages are rendered offline.** `dev/tests/e2e/render-fixtures.php` renders the real
   `admincp/modules/architecture_audit.php` and the real `admincp/inc/player-entry.php` (the guarded editor
   entry) with the access constant and the owner gate stubbed. The markup, the stylesheets and the scripts come
   from the platform's own source, and the pages are told the base URL the fixture server answers on, so their
   own API calls reach the fixture.
2. **The server owns its fixture.** `dev/tests/e2e/serve-fixture.js` creates a temporary directory, renders
   into it, serves it on `127.0.0.1`, and removes it on exit. It answers only what it owns, never proxies,
   and never reaches the installed site.
3. **The editor's API is intercepted, not called.** The editor spec answers every
   `player-visual` request from a fixed fixture, exactly as the audit's brief requires. No request ever leaves
   the browser.
4. **The runner is bounded.** `playwright.config.js` pins one worker, a 30 second timeout and no retries, so a
   failure is a failure rather than a flake.

## Adding a page

1. Render it offline the way `render-audit-fixture.php` does — a stub for the access constant, the owner gate
   and the escaping helpers, then `require` the module.
2. Point the server at the rendered directory (one server per page family, or a directory per page).
3. Write the spec against the **shipped** markup: query the same ids and classes the page ships, never the
   ones the source would ideally have.
4. Assert the *observable* behaviour: what a reader sees, what a keyboard does, what a print does, and what a
   narrow screen does.

## The CI gate

`.github/workflows/browser-evidence.yml` runs the suite on the shared runners with
`npx playwright install --with-deps chromium`. It needs no secret and no deployment: it needs the platform
and a browser. The sanitized report is kept for seven days.

The audit page's own delivery brief is explicit about what is still missing, and the page says so: a *reviewed*
CI run on the shared runners and an artifact privacy review are still required before the suite is a release
gate, and platform-wide E2E coverage is not established by this suite.
