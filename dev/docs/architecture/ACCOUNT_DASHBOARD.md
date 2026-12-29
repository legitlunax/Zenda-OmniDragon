# My Account read contract

Separate feature update, 2026-10-10: [Lottery](../LOTTERY.md) is prepared by the MyAccount controller through `account.lottery` and rendered by `inc/account/lottery.php`. The dashboard read contract below is unchanged. The added section hides without eligible open draws or pending awards; protected join/claim POSTs use `usercp/lottery/`.

Lottery presentation follow-up: pending prizes precede available draws, with shared award cards in `inc/account/lottery-award.php` and collapsed claimed/expired history. Draw cards display prize groups, winner counts, participation, deadlines and bounded capacity meters. Styling uses the existing dashboard palette and responsive layout; claim controls, ownership and reward delivery retain their backend contracts.

Phase 2 pilot, 2026-10-09. This is an extraction of read dependencies, not a change to account behavior or a migration of wallet/payment rules.

## Entry and ownership

The maintained entry is [modules/usercp/myaccount.php](../../modules/usercp/myaccount.php). It rejects anonymous access, checks module status, reads display/feature configuration, and invokes the `account.dashboard` service with the authenticated numeric ID and username. The root My Account and usercp aliases retain their existing redirects.

[Dashboard](../../includes/backend/src/Account/Dashboard.php) requires a positive ID/nonempty username, reads the account by ID and compares the returned ID and username (case-insensitive) before invoking optional readers. It projects safe fields into a view array. Repository rows are internal data, not template inputs.

The public `read(int $userId, string $username, array $display, array $features, string $websiteIp=''): array` signature and view fields remain unchanged. The original five-argument constructor accepts legacy account/credit objects and a history callback; its fourth vote factory remains unused. The fifth input also accepts the history repository interface. New Kernel wiring uses the typed `fromRepositories()` factory.

## Read dependencies

| Contract | Adapter / responsibility | Preserved semantics |
| --- | --- | --- |
| [AccountReadRepository](../../includes/backend/src/Account/AccountReadRepository.php) | [LegacyAccountReadRepository](../../includes/backend/src/Account/LegacyAccountReadRepository.php) forwards `common` account information, online state and connection status | Existing mapped rows and legacy null results; Dashboard applies ownership/projection and boolean conversion |
| [CreditReadRepository](../../includes/backend/src/Account/CreditReadRepository.php) | [LegacyCreditReadRepository](../../includes/backend/src/Account/LegacyCreditReadRepository.php) forwards CreditSystem configuration and config-ID/identifier/balance selection | Configuration array/false, numeric/string IDs and owner values, fractional/zero/null balances, existing validation and thrown failures |
| [ConnectionHistoryReadRepository](../../includes/backend/src/Account/ConnectionHistoryReadRepository.php) | [SqlConnectionHistoryReadRepository](../../includes/backend/src/Account/SqlConnectionHistoryReadRepository.php) owns the prior Kernel SQL; [CallableConnectionHistoryReadRepository](../../includes/backend/src/Account/CallableConnectionHistoryReadRepository.php) retains callbacks | Exact `SELECT TOP 10`, mapped fields/table, bound username, descending mapped ID and array/null/false results |

The account adapter is constructed when the dashboard service resolves, preserving the existing `common` construction timing. Shop resolution remains lazy. The credit factory is called once per enabled dashboard read and the resulting adapter is reused for that read's balances; it does not add shared mutable CreditSystem state across reads. Unsupported history returns null before requesting a connection. Supported history obtains the same logical `Me_MuOnline` connection through its injected supplier.

Credit reads intentionally retain CreditSystem; substituting `CreditCurrencies::balance()` would change missing-row, validation, ownership and whole-number behavior. The existing `CreditCurrencies::reference()` helper still supplies wallet keys. No strict database-error-contract migration, connection sharing or timeout change is included in this pilot.

## View model

| Fields | Meaning / protection |
| --- | --- |
| `username`, `id`, `email`, `blocked`, `created` | Whitelisted authenticated account identity; registration date only when recorded |
| `online`, `connection`, `history` | Optional mapped game status/activity; history rows expose date/server/IP/state only |
| `vip` | Existing optional shop VIP status; expiry/active interpretation is unchanged |
| `wallet` | Configured account currency rows: stable key, configured name, icon, numeric value or null |
| `orders` | At most the existing five recent orders, safe display fields and eligible checkout resume token |
| `vote` | Retained compatibility field, always null; no independent balance is appended |
| `unavailable` | Deduplicated section markers for thrown optional failures |
| `display`, `features` | Existing configuration flags used by the template |
| `website_ip` | Validated request IP or null; not browser-local storage |

Passwords, serials, provider transaction identifiers and unselected raw row fields remain outside this model. Current feature links, localization, template files and browser assets were not changed.

## Balance and failure rules

- `show_credits` must be enabled. A configuration must have `config_display` enabled and an account owner identifier (`userid`, `username`, or `email`). Character-owned and hidden configurations remain omitted.
- Repeat references are suppressed by `credit:<id>`; different IDs with equal titles retain separate balances. Configuration IDs and owner values are passed unchanged to the compatibility credit adapter.
- Zero is a visible legitimate balance; null is unavailable. A thrown balance failure records `credit_balance` while other balances continue to render.
- Configuration false/null/empty results retain the legacy empty-wallet result. A thrown configuration-read failure records `credits`. The pilot does not redefine legacy failed-read return values.
- History null/false retains hidden history; an empty array remains recorded empty history; thrown history failures record `history`. Changing these into strict exceptions is separate work.
- Optional display flags control reader invocation. Ownership rejection occurs before private optional reads. The compatibility vote factory is never invoked.
- A resume token is exposed only for a pending, undelivered order with the existing valid 64-character hexadecimal token. Fulfillment is outside the read model.

The [default account template](../../templates/default/inc/account/dashboard.php) hides the entire balance section when `wallet` is empty, and keeps it when an enabled currency has a zero or unavailable value. This is the established user-requested behavior. The separate backup template has a preexisting divergence (empty-wallet/vote handling); it was not changed or certified by this pilot.

## Verification

[account-dashboard.php](../../dev/tests/account-dashboard.php) retains 76 ownership, privacy, controller/admin-form/template and unavailable-state checks. [account-read-repositories.php](../../dev/tests/account-read-repositories.php) adds 33 synthetic contracts for callback/SQL result forwarding, parameter binding, legacy/new data and exact HTML equivalence, state lifetime, string IDs, optional-read suppression, zero/null/fractional balances, hidden/duplicate currencies and history failures.

Before and after extraction, the same existing fixture array and DOM-generated HTML were compared by SHA-256 with VIP expiry/status fixed to remove wall-clock variation; both matched. No template/UI change was made. The new repository suite independently compares legacy and repository constructions within one process without normalizing their output.

Actual SQL Server history queries, active deployment configuration, live account access and provider integrations were not executed. The SQL repository was verified with a fake query facade. See [TESTING](../development/TESTING.md) and [phase results](REFACTOR_PLAN.md) for aggregate checks and limits.

## User-requested presentation update after project closure

On 2026-10-09, the default and backup MyAccount templates received a fantasy VIP card. Its colors use the existing site palette variables, including the medallion's theme filter, rather than a fixed membership-tier palette. The Manage membership button was removed at the user's request; the VIP section, visibility flags and expiry calculation are preserved.

Wallet null values now display `0`; the read model retains null and its existing failure markers, and partial-failure notices remain visible. Numeric balances and enabled-credit selection are unchanged. No CashShop rows or stored balances are created or modified.

Account actions now list only password, email and sign out, respecting the existing password/email feature flags. Support, shop, community rewards and character shortcuts were removed from that list. Recent purchases and Connection activity were removed from both templates. Other modules and optional Connection history remain available. The Dashboard service and its repository contracts retain their existing reads and projections; this update changes presentation only.

Account security was also removed from both templates at the user's request. The remaining Account actions column spans the full grid width, including tablet and desktop layouts.

After this removal, `dev/run.php --offline` passed all selected suites (79 dashboard checks included), and both templates and the dashboard fixture passed PHP syntax checks. Synthetic browser widths of 1120, 900 and 375 pixels confirmed that Account actions spans its grid, VIP remains and Account security is absent.

## Account hub navigation position

The default and backup stylesheet loaders include `js/usercp-navigation.js` on usercp pages. It saves scroll coordinates in tab-scoped session storage when an ordinary account hub link is clicked, then consumes them only on that exact destination within 30 seconds. Restoration runs after layout and after page load, uses immediate scrolling, and stops if the user interacts. The browser clamps coordinates naturally if the destination is shorter. Links still perform their existing full navigation; module scripts and server routes remain unchanged. Modified clicks, new tabs, logout, external destinations and hash links retain normal behavior. Blocked storage falls back to ordinary navigation; browser history restoration remains native.

Verification: `node dev/tests/usercp-navigation-ui.js` passed 30 isolated memory checks, both JS copies passed syntax checks, and both stylesheet loaders passed PHP syntax. The reviewed source was also exercised in a browser with intercepted synthetic pages: MyAccount to Character, VIP Shop, Community Rewards, Guilds and back to MyAccount retained the same scroll coordinate, as did browser Back. `dev/run.php --offline` passed all selected suites. No installed localhost route, player account, SQL connection or provider was used.

Verification uses synthetic account/render fixtures and a file-based browser preview under `dev/artifacts/myaccount-ui-20261009/`. All nine palettes change the VIP accent colors, and the 375px mobile preview has no horizontal overflow. Ordinary localhost pages, installed accounts and database/provider integrations were not used.

The offline aggregate (`dev/run.php --offline --node`) passed all selected suites. After the final membership-button removal, the targeted fixtures passed 79 dashboard checks and 33 account read repository contracts; both dashboard templates passed PHP syntax checks. Helpers and the updated fixture also passed syntax checks.
