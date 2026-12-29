# OmniDragon architecture — canonical responsibilities

Project: **Incremental OmniDragon Project**. Saved progress and AI continuation
checkpoint: `C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_PROJECT.md`.
This document remains authoritative for architecture responsibilities.

This contract supersedes the earlier “Backend API as umbrella” wording.

| Component | Responsibility | Replacement target |
| --- | --- | --- |
| **Omniversal SDK** | Understand data, databases, schemas, mappings, capabilities and profile-aware persistence contracts | Historical Universal SDK / compatibility infrastructure |
| **OmniDragon Control Center** | The complete administration interface: operations, configuration, diagnostics and member administration | AdminCP |
| **OmniDragon API** | Unified application/API execution boundary, delegating data understanding to Omniversal SDK | All separate APIs |
| **OmniDragon Family** | All feature modules become registered family members with explicit identity, dependencies, lifecycle and guarded operations | All modules |

Commerce is one domain in this architecture, not its central authority. OmniDragon
is not simply another name for the SDK. Control Center is the whole administration
interface, not just its architecture dashboard. Family means the target member
model, not a claim that all legacy pages already implement that model.

## Current implementation versus target

All four replacements are **partial**. Query-free SDK `architecture().components`
reports their target responsibilities and partial migration status. Existing SDK
gateway composition remains compatible. Historical `codename`, service IDs,
accessors, namespaces, `admincp` access sentinel, route names and configuration
keys remain compatibility identifiers, not new ownership definitions.

- Control Center shell and architecture pages use the canonical name. Legacy
  AdminCP controllers and routes still implement most administration workflows.
- Production command dispatch uses the SDK command gateway, but legacy endpoints,
  payment callbacks and page commands are not all unified behind OmniDragon API.
- The actual Family roster covers `registered_backend_modules` only. Website
  configuration editors remain legacy migration candidates, not invented roster
  entries. Reading the roster does not register handlers or grant permissions.
- Omniversal mapping and migrated persistence contracts coexist with remaining
  direct persistence and installer/task-body paths. Full isolation is incomplete.

## Incremental replacement order

### Implemented increment: eight-workspace UI-kit pilot (2026-10-28)

The native Control Center landing now uses a scoped sidebar/topbar visual system
adapted from `C:\xampp\htdocs\OmniDragon_UI_Kit`, with task-oriented metadata
in the existing `ControlCenter\WorkspaceCatalog`. Existing handlers, permissions,
query parameters, operational overview and non-pilot shells remain supported.
The independent demo runtime, sample data, API and SQL adapter are not integrated.
This is a partial Phase 1 pilot, not the full proposed shell/Overview cutover.
See `C:\xampp\htdocs\docs\OMNIDRAGON_CONTROL_CENTER_UI_INTEGRATION.md` for source
findings, implemented boundaries, lifecycle limitations and continuation steps.

### Implemented increment: Control Center foundation (2026-10-28)

- `Kernel::controlCenter()` resolves the lazy `control_center` administration
  service. The existing shell dispatches ordinary pages through it; legacy
  controllers continue through the unchanged `Handler::loadAdminCPModule()`
  adapter with their original IDs, include scope and controller checks.
- Native route `?module=control_center` renders a prepared template and curated,
  installed, role-filtered workspace catalog without invoking the legacy handler,
  opening connections, resolving SDK gateways, running tasks or querying schema.
  The existing `home` overview remains the default and retains its behavior.
- The native route is distinct from the read-only SDK architecture dashboard.
  It is accessible to existing staff roles and participates in shell lock/unlock.
  Landing mutations are rejected. Dispatch reuses request/method/body/origin/CSRF,
  authenticated session, role, elevation and bound-IP checks before any adapter.
- `admincp/modules/control_center.php` remains a compatibility entry for legacy
  loaders. Navigation and assets expose the new native workspace alongside the
  existing overview. No new URL root, auth store, runtime dependency or API
  channel was introduced.
- The catalog is not the Family roster, does not auto-register modules/plugins,
  and grants no authority. Entries explicitly distinguish native implementation
  from legacy adapters. Existing plugin navigation remains intact.
- Scope remains partial: website bootstrap, password confirmation, gallery special
  handling, most page controllers and persistence are still legacy-owned. The
  landing's query-free service does not mean the installed bootstrap is query-free.
  Existing HTML-page header timing remains; no HTTP/visual readiness is claimed.
- `OmniDragonControlCenterTest.php` validates native rendering with connection
  and SDK resolution traps, role-filtered links, rejected requests, adapter
  compatibility, and diagnostic restoration on success/failure. Installed HTTP
  endpoints and live databases were not exercised for this increment.

### Implemented increment: API policy administration (2026-10-28)

- `OmniversalSdkInterface::apiPolicy()` lazily resolves the typed
  `Omniversal\ApiPolicyInterface`. Reading or changing this file-backed policy
  does not resolve database connections, mappings or Family registration.
- Owner-only `GET /admin/api-policy` and `PUT /admin/api-policy` use the existing
  command gateway and administrative session guard. Writes retain owner,
  elevation, bound-IP and CSRF enforcement. These are versioned API routes,
  not public configuration or webhook endpoints.
- The native Control Center API form retains its existing route and field names,
  but delegates saving through the same registered PUT command in-process.
  It therefore remains able to re-enable a disabled HTTP API; it does not make
  a live HTTP call or use the HTTP API availability/rate-limit envelope.
- Policy snapshots expose only availability, traffic limits, shared-connection
  mode, trusted proxies, revision and next-request timing. The form renders the
  values and revision from the same snapshot. A revision of the entire stored
  backend document is checked under its existing update lock, preventing stale
  forms from overwriting concurrent changes. Existing unrelated keys survive.
- The existing `backend.settings` audit label and save-then-audit failure order
  remain. An audit failure may follow a persisted save; these are not atomic
  resources. Revisions are conflict tokens, not authorization credentials.
- Regression evidence: isolated `OmniDragonApiPolicyTest.php` covers guarded
  success/failure, revision conflicts, validation, list replacement, SDK alias
  compatibility and lazy resolution. No installed configuration or database is
  used. Other administration workflows, mapping operations and API channels
  remain partial and must migrate separately.

1. Establish these four names, responsibilities and truthful coverage evidence.
2. Inventory data/mapping sources and migrate them to typed Omniversal contracts,
   preserving profiles, revisions, drafts, explicit activation and rollback.
3. Replace module lifecycle contracts with Family-member contracts and adapters;
   preserve stable IDs, dependency order, required members and disable semantics.
4. Consolidate APIs behind OmniDragon API one channel/workflow at a time. Preserve
   sessions, owner elevation, IP policy, CSRF, webhook signatures, idempotency,
   provider response formats and existing failure semantics. Never route a webhook
   through a session-only guard or expose internal SDK operations automatically.
5. Move remaining administration workflows into Control Center-owned services;
   retire legacy routes only after call-site and compatibility tests.
6. Close remaining persistence bypasses with transaction/offline-account, binary
   item/serial, refund and rollback tests before claiming exclusive control.

The earlier Commerce workspace increment remains valid as a compatibility step;
see `BACKEND_API_MIGRATION.md`. URL moves and labels alone do not complete these
replacements. No live migration, external provider call or installed HTTP test
is authorized by this architecture document.