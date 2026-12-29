# Backend API incremental rewrite

> Superseded naming: `OMNIDRAGON_ARCHITECTURE.md` defines the canonical four-part
> architecture. “Backend API” below records the earlier workspace integration,
> not the umbrella product. AdminCP becomes OmniDragon Control Center; APIs become
> OmniDragon API; modules become OmniDragon Family; Omniversal SDK understands data,
> databases and mappings. Existing route identifiers remain compatible.

## Target ownership

- **Backend API**: umbrella administration workspace and eventual central command/persistence boundary.
- **Omniversal**: canonical SDK (formerly Universal SDK), compatibility mappings,
  capability evidence, universal drafts and profile adapters.
- **OmniDragon**: control center, registry family, guarded API dispatch and scheduling coordination.
- **Commerce**: a Backend API domain, not a parallel website-wide control plane.

Historical SDK names/accessors, namespaces, service IDs, schema names and config
keys remain compatible. Renaming storage or domain classes is not a migration strategy.

## Increment 1 — implemented: workspace integration

Backend API opens an Omniversal-first landing page. Stable tab IDs still support
old links: `overview` (OmniDragon), `api`, `server-mode`, `compatibility`, `database`,
and `modules`; the new landing ID is `omniversal`.

Commerce administration has a canonical `backend_commerce` AdminCP route within
the Backend API navigation. It reuses the existing guarded Commerce workspace,
all section implementations, facade and lazy service resolver. It does not clone
transactional logic. Catalog/recipe scripts load on the new route. Webshop links
and maker-to-catalog navigation retain the new route and proper nested tab.

`commerce_core` and `modules_manager&config=commerce_core` still execute. The
AdminCP URL builder generates the new route while preserving query parameters;
POSTs are not redirected or replayed. Legacy module-directory access remains as
a compatibility entry. Gallery streaming retains the existing owner/elevation guard.

New route restrictions remain owner-only in AdminPolicy; the controller also
checks owner, current elevation, CSRF and complete-form markers before services.
Changing the navigation does not grant any SDK authority.

## Increment 2 — pending: Omniversal mapping/configuration contracts

Inventory every Commerce mapping/profile/config operation and its current data
source. Introduce typed SDK operations one workflow at a time. Preserve revision
checks, inactive drafts, explicit activation, rollback and all server profiles.
Retain existing config representations until compatibility and failure tests prove
equivalence; do not combine discovery, save and activation as an implicit action.

## Increment 3 — pending: OmniDragon administration commands

Move Commerce administration dispatch behind SDK operations with explicit
AdminCP identity/elevation/CSRF enforcement. API and AdminCP channel guards must
remain distinct. Migrate catalogs, currencies, recipes, transactions and delivery
recovery independently; keep one service instance per request and old callers as
delegating adapters until removed safely.

## Increment 4 — pending: persistence closure

Move remaining repositories, direct SQL, task-body persistence, completion
helpers and callbacks into typed SDK contracts. Preserve offline-account checks
inside transactions, lock ownership, exact binary item geometry/serials,
payment signatures, idempotency, refunds and rollback semantics. Installers remain
a separate explicit execution channel. Retire a compatibility path only after
call-site audit plus isolated success/failure and cross-profile tests.

## Completion criteria

Each increment needs focused offline tests, full unit regression, PHP lint and
diff review. Full site-wide isolation remains **incomplete**. No progress score,
roster membership or renamed UI proves exclusive persistence control. Installed
configuration, live database migrations, providers and HTTP checks require
separate explicit authorization.

Offline route fixture: `C:\xampp\php\php.exe dev/tests/backend-api-commerce.php`.
Related fixtures: `admin-navigation.php`, `admin-assets.php`, `admin-extra-config.php`,
`commerce-warnings.php`, `admin-backend-ui.js`, and the SDK unit suites.