# Omniversal SDK — OmniDragon

## Current direction — 2026-10-28

The SDK belongs to an independent OmniDragon platform, not a permanent WebEngine
host layer. The reviewed, versioned, activated draft becomes the sole compatibility
authority; server profiles dissolve into draft creation/import, with no runtime
profile fallback. Extend existing draft/mapping contracts, not a rival registry.
Overlapping operations converge on one authority after behavior/caller inventory,
migration and retirement evidence. Multiple adapters and distinct channel guards
remain valid. These are target requirements, not completed SDK migrations.

Architecture: `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md`.
Current queue: section 5 of
`C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md`.
Implementation statements below describe bounded contracts and may predate newer
gateways; use the current checkpoint and inspected code for complete coverage.

## Canonical architecture

See `OMNIDRAGON_ARCHITECTURE.md`: **Omniversal SDK** understands data, databases,
schemas and mappings; **OmniDragon Control Center** replaces AdminCP;
**OmniDragon API** replaces all separate APIs; **OmniDragon Family** replaces all
modules with family members. These are distinct responsibilities and incomplete
replacement targets, not interchangeable SDK branding. `architecture().components`
reports this separation without resolving services. Historical compatibility
identifiers and gateway contracts remain supported.

## The module family

OmniDragon is the family's guardian and coordinator. Modules are distinct family
members with their own responsibilities; dependencies express collaboration,
not ownership of people. Shared contracts, permissions, and transaction rules
apply to every member and to the guardian itself.

```php
$family = backend()->omniversalSdk()->family();
```

The read-only roster comes from the kernel's actual backend module registry.
Each member exposes only `id`, `name`, `role`, `required`, `enabled`, `registered`,
and `depends`. Enabled means the member is registered and therefore active: a
registered backend member is **always active**, because module enable/disable
was removed on 2026-10-29. There is no `active`/`draining`/`disabled` state
machine and no transition API; `Registry::STATES`, `transition()`, `toggle()`
and `lifecycleState()` were deleted. Registered means the registry successfully
registered that module in this kernel. Neither flag means healthy, authorized,
transaction-safe, or fully migrated to SDK persistence. Arbitrary manifest
fields and credentials are not projected.

A member whose dependency is missing still reports `dependencies_ready ===
false`, so an unmet dependency stays visible even though nothing can be
switched off.

Reading the roster never boots modules, registers handlers, resolves database
services, changes settings, or executes commands. The registry is resolved lazily
once; each read returns a fresh value snapshot reflecting current registration
state. Production module/settings reads use existing configuration infrastructure;
the roster is not a public HTTP endpoint or live database readiness check.

The scope is explicitly `registered_backend_modules`: legacy page controllers,
cron files, templates, and external integrations are not invented as roster members.
`grants_authority` is always false. Fantasy family terminology does not create
permissions or a site-wide execution sandbox.

An optional seventh constructor factory supplies the existing `Modules\Registry`.
Missing or invalid factories fail closed when `family()` is requested; previous
six-argument constructors still work for their existing gateways. Custom canonical
SDK implementations must implement `family()`.

### The commerce family members

Commerce administration is four OmniDragon Family members. Commerce Core is no
longer a member of its own: `Workspace::FAMILY` declares Commerce Configuration
(Config Profiles, Item Catalog & Media, Products & Packages, Currencies,
Transactions, Delivery Queue, VIP Store, Community Rewards, Lottery, Gift
Codes), Webshop, Player Item Market and Workshop. Each has its own catalogue
entry, address, policy entry and member-scoped navigation, and a member never
renders a section it does not own.

Setup, warnings and diagnostics are not commerce tabs. They are SDK-owned
sections and render on the SDK compatibility-mappings surface through the
shared context builder `admincp/modules/commerce_core/context.php`.

Offline fixture: `C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php unit OmniDragonFamily`,
and `C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\admin-commerce-family.php`.

## The mechanism gateways

The SDK is the mechanism authority. Each gateway names the operations a
consumer needs and delegates every guard to the mechanism that already owns
it. No gateway re-implements a rule, a check or a transaction, and a gateway
whose mechanism is absent throws rather than answering "nothing to report".

| Area | Gateways |
| --- | --- |
| Data and operations | `data`, `connectionHistory`, `gameData`, `worldData`, `commands`, `tasks`, `apiPolicy`, `schemaCatalog`, `overviewCounts`, `overviewDirectory` |
| Players | `playerDirectory`, `playerModeration`, `playerEditor`, `playerVisual`, `playerStorage`, `playerCurrencyDirectory`, `playerCurrencyAdjustment`, `currencyDefinitions` |
| Website mechanisms | `accounts`, `characters`, `guilds`, `events`, `lottery`, `socialSharing`, `discord`, `commerce`, `vipSettings` |
| Content and settings | `newsSettings`, `downloadSettings`, `rankingSettings`, `emailSettings`, `websiteSettings` |

`dev/tests/omniversal-mechanisms.php` proves the composition and that every
gateway refuses rather than answers when its mechanism is absent.

## Canonical entry point

The canonical site SDK is `WebEngine\Backend\Omniversal\OmniversalSdk`, exposed
through `backend()->omniversalSdk()` and the `omniversal.sdk` container service.
Production API dispatch and the compatibility `tasks` service use this accessor.

```php
$sdk = backend()->omniversalSdk();
$commands = $sdk->commands();
$tasks = $sdk->tasks();
$architecture = $sdk->architecture();
```

Existing typed data APIs remain `data()`, `connectionHistory()`, `gameData()`,
and `worldData()`. Resolution remains lazy. Inspecting `architecture()` does not
invoke a service factory, discover a schema, open a connection, run a command,
or execute a task.

## One identity, not a second runtime

`Database\Universal\UniversalSdk` is a class alias of the canonical implementation.
`OmniversalSdkInterface` extends the historical `UniversalSdkInterface`; existing
type hints and six-argument constructors remain compatible. Both kernel accessors
and container IDs resolve the exact same object, regardless of resolution order.
Gateways and their transaction/session state are not duplicated.

The existing `universal.sdk` factory registration remains the compatibility
composition anchor; the `omniversal.sdk` service resolves it and checks the
canonical contract. Extensions replacing that factory must implement
`OmniversalSdkInterface` to participate in canonical API/task execution. An old-only
custom contract fails closed rather than receiving a second or fallback SDK.
Existing Universal adapters and persistence implementations retain their paths;
this evolution does not perform a risky wholesale namespace rewrite.

## Architecture evidence

`architecture()` returns the name, OmniDragon codename, contract version, and
configured/resolved flags for each gateway. It also publishes the `mechanisms`
map: every working mechanism of the website and the gateways that serve it.
Configured means a factory
was supplied; resolved means a factory returned the required typed contract.
Neither certifies operational readiness, database mapping correctness, live
availability, permissions, or successful mutation. Failed resolutions are not
marked resolved. Reports are value snapshots, not mutable SDK configuration.

The report explicitly states `site_wide_exclusive_control = false` and names
remaining migration categories: legacy page commands, task-body SQL, legacy
completion helpers, payment callbacks, installer flows, and residual direct
persistence. It is architectural metadata for trusted code, not a new public
diagnostic endpoint. No raw mappings, credentials, account data, or SQL are added.

## Safety and scope

OmniDragon is a codename, not unlimited privilege. The existing session, owner,
CSRF, webhook signature, offline-account, idempotency, and transaction safeguards
remain authoritative. Trusted PHP is not sandboxed and not every site operation
has been migrated. Renaming the control plane does not establish total isolation.
Historical adoption and workflow details remain in
`C:\xampp\htdocs\docs\UNIVERSAL_SDK.md`.

## Offline verification

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php unit OmniversalSdk
C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php unit
C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\backend.php
C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\automatic-task-integration.php
```

`OmniversalSdkTest` verifies identity compatibility, accessor order, shared
gateways, lazy composition, honest metadata, immutable snapshots, and fail-closed
missing composition without touching the installed database or HTTP endpoints.

## AdminCP control center

Backend API now prioritizes the **Omniversal** landing (`tab=omniversal`), with
**OmniDragon** control-center evidence at `tab=overview` and API policy at `tab=api`.
Commerce administration is integrated through the canonical `backend_commerce`
route, preserving the guarded legacy implementations. See
`docs/BACKEND_API_MIGRATION.md` for the incremental full-move plan and honest scope.

`admincp/modules/backend.php` contains the OmniDragon Control Center. Its
read-only presenter (`admincp/inc/omnidragon.php`) consumes the canonical
`omniversalSdk()->architecture()` and `family()` contracts, not an invented
module list or health score. Gateway factories remain lazy; configured,
resolved, enabled and registered are separate evidence. The overview explicitly
reports incomplete site-wide isolation and remaining migration boundaries.

Database, API policy, server draft/profile and module controls remain available.
Mutations require the website owner and a valid POST CSRF token. Compatibility
inspection is an explicit protected POST because it can query databases and
refresh discovery cache; it no longer runs while rendering hidden panels.
This control-center rewrite does not migrate the legacy configuration tools
into new SDK persistence operations or grant roster members exclusive control.
Offline checks: `OmniDragonAdminTest`, `dev/tests/admin-extra-config.php`,
`dev/tests/admin-backend-ui.js` and `dev/tests/server-mode-admin.php`.