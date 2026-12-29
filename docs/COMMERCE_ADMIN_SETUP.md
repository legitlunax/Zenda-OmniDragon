# Commerce Core administration

## Easy Setup Mode

Open Commerce Core > Setup. The wizard uses the existing CMS database connection;
it does not ask for another password or require SQL to be pasted into the page.
Start with **Check setup without changing anything**. This reads detection,
migration status, item definitions and compatibility without applying migrations
or saving settings. Choose whether to enable Core after readiness checks and
whether to include recipe support, then click **Configure Commerce Core**.

The coordinator detects native mappings and currencies, applies the isolated Core
migrations, checks compatibility, and performs one settings save only after the
checks finish. A new installation receives an enabled configuration when all
activation checks pass, or a disabled draft with next steps when they do not.
An active installation is never overwritten by a blocked candidate. Changing an
active configuration requires the **Update my active configuration** checkbox;
this also protects against accidentally switching an active site to draft mode.
An unchanged rerun does not rewrite settings. Native runtime checks remain in
force even when an old configuration is preserved.

Detection only replaces fields it owns. Media budgets, disconnect grace,
multi-warehouse policies and unrelated custom settings are retained. Associative
mapping key order does not invalidate existing format evidence. Stale setup forms
are rejected before discovery or migrations when their configuration revision no
longer matches the saved state. This is a stale-form check, not a global lock
against all concurrent configuration writers.

The result includes the detected profile/databases, stage checklist, whether
settings were saved or preserved, and remaining requirements. Failure messages
identify the interrupted stage without exposing database driver details. Migrations
and the final settings save are separate transactions: completed Core migrations
can remain after a later stage fails. Reload Setup to inspect saved state before
retrying. Setup does not claim to roll back previously committed migrations.

This is SQL Server setup, using the existing supported profile adapters and
single-/split-database detection. It does not support arbitrary database engines.
Schema metadata cannot establish an unknown GameServer binary format, safely
invent a serial allocation contract, supply missing item definitions, or grant
database permissions. Such cases remain disabled and have actionable results.
Existing exact-layout format evidence is reused; setup does not grant a new
unreviewed serial override. An already configured override is preserved and still
shown prominently. Advanced settings remain available in a collapsed section.

## Warnings & diagnostics

Serial-generator review, compatibility details, write checks and raw diagnostic
reports are in this tab, separate from Setup. Diagnostics do not themselves grant
format or serial approvals.

## Feature activation

Every feature is switched on or off by its own configuration. The Webshop, Player
Market and Workshop answer with their Commerce Core settings; the VIP Store,
Community Rewards, Lottery and Gift codes answer with their own feature settings.
There is no second, coarser list of master switches, so an operator never has to
keep two configurations in step. The retired `includes/config/commerce-modules.json`
is no longer read by anything.

Disabling a feature does not revoke earned lottery rewards or turn off payment
callbacks. Market cancellation still returns escrow through the market's own
storage, offline and compatibility checks.

## Bulk content maintenance

Each content-management tab has an expandable maintenance panel. Owner access,
current AdminCP elevation, CSRF, form-completeness and an explicit confirmation
checkbox protect every request. Bulk actions affect all matching records, not
only the visible page.

| Content | Action |
| --- | --- |
| Products / packages | Delete unused definitions through existing reference checks; report blocked records |
| Webshop offers | Delete offers through the existing deletion contract, retaining order snapshots |
| Other item channels | Disable all offers, retaining references |
| VIP Store packs | Remove configured VIP / coin packs, retaining other settings |
| Community Rewards packs | Remove configured VIP / coin rewards, retaining voting and wallet settings |
| Recipes | Delete through the existing audited recipe service |
| Gift codes | Disable all codes; retain redemption history |
| Lotteries | Soft-delete through the lottery service; retain winners and history |
| Player Market | Cancel all active offers, including private/expired offers, through escrow return checks |

Balances, delivered items, transaction history, delivery queues and purchase
records are not bulk-deletion targets. Referenced product definitions are never
force-deleted. Market returns that fail domain checks remain retained and counted
as blocked. Bulk operations use per-record domain transactions, not one global
transaction: earlier successful operations can remain applied if a subsequent
unexpected failure occurs. Inspect the tab before retrying an interrupted action.
Successful runs record a summary in the Core audit log.

## Offline verification

Use `dev/fast.php test adminmaintenance` for the isolated bulk and module-switch
contract tests. `dev/tests/commerce-easy-setup.php`,
`dev/tests/commerce-warnings.php` and `dev/tests/admin-workspace.php` exercise
synthetic setup services and real admin rendering without live SQL or HTTP.