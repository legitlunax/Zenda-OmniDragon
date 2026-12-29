# OmniDragon CMS — complete platform vision

Revision 2.0 — 2026-10-28. **Target requirements, not a completion certificate.**

## 1. Purpose and identity

OmniDragon CMS is an independent, configurable, modular MU Online website platform.
It is not a WebEngine skin, an AdminCP dashboard, a Commerce-only framework, or a
permanent layer on top of WebEngine. The existing installation is migration input.
Incremental replacement is the delivery method, not a permanent host dependency.

The platform owns its public website, player portal, administration, execution,
module lifecycle, compatibility contracts, persistence boundaries, installation,
configuration and operations. Existing useful behavior is retained or deliberately
changed through reviewed contracts; inherited architecture is not automatically
retained. Historical namespaces and routes may survive temporarily as adapters.

## 2. One responsibility, one authority

Overlapping implementations must converge on one authoritative contract for each
responsibility, supporting all legitimate behaviors found in the old systems.
Inventory differences and consumers before designing the union. Migrate callers,
prove parity and safety, then retire duplicate ownership and obsolete adapters.
Do not discard unusual behavior merely because one implementation lacks it.

Multiple HTTP, HTML, CLI, job and callback entry points may invoke the same
operation. This does not justify multiple writers. Channel-specific security,
distinct business responsibilities and separate persistence implementations remain
separate where warranted. Consolidation is not one giant class or generic handler.

## 3. Four collaborating responsibilities

| Component | Destination |
| --- | --- |
| Omniversal SDK | Typed data, schema, mapping, relationship, codec and persistence contracts consuming the activated compatibility draft |
| OmniDragon API | Unified execution contracts and channel-aware adapters, not automatic HTTP exposure of SDK internals |
| OmniDragon Family | Feature identity, dependencies, lifecycle and capability requirements with explicit execution enforcement |
| OmniDragon Control Center | Complete native administration, not a renamed legacy page directory |

OmniDragon is the platform containing these responsibilities. Commerce is a domain,
not the authority over the whole platform. Presentation metadata grants no access.

## 4. Draft compatibility replaces server profiles

Server profiles dissolve into custom draft creation. They are not a second runtime
compatibility authority, a permanent preset system, or a hidden fallback.

The reviewed, versioned, explicitly activated draft becomes the single authority
for server compatibility: mappings, logical connections, ownership relationships,
behavior integrations, item/password codecs, content definitions, limits and
capability evidence. Secrets remain separately protected operational configuration;
the draft declares dependencies and references, not copies of credentials.

Existing profile knowledge may be converted as migration input. The resulting
activated draft must contain the information necessary to run without consulting
that profile. Executable codec/adapter implementations can remain modular code,
but selection and required semantics must be explicit, validated and versioned.

Schema evidence cannot prove password algorithms, item encoding, serial allocation,
transaction safety or unsupported gameplay behavior. Missing evidence disables the
affected operation with an explicit reason; it never selects a familiar emulator.
Custom servers must not need a named vendor profile to express valid behavior.

Extend the existing UniversalDraftCreator / AutoDraftRuntime foundation. Do not
create a competing compatibility registry. Existing constant-shaped mapping keys,
fixed connection aliases and vendor-shaped behavior values are migration debt to
assess, not an already neutral final contract.

## 5. Complete product scope

### Public website and community

Native pages provide news, downloads, rankings, server information, character and
guild discovery, armory, events, Hall of Honor, Castle Siege and applicable support
and community features. Public projections expose only intended fields. Themes,
localization, navigation, caching, pagination and accessibility are platform
contracts, not dependencies on the old renderer or fictional demo content.

### Player portal

Account access, recovery, character services, inventories, warehouses, guild
operations, balances, history and support use explicit identity and object policy.
Sensitive actions preserve offline-account and concurrency rules. Features are
available only when their required contract evidence and configuration permit it.

### Commerce and economy

Webshop, item and character markets, VIP, votes, gifts, lottery, donations and
payment fulfillment retain their legitimate prices, currencies, refunds, cooldowns,
reservations and settlement semantics. Shared economic operations have one writer.
Provider signatures, raw-body checks, durable idempotency and reconciliation are
not replaced by ordinary browser session checks.

### Native administration

Control Center owns operational Overview, player management, website configuration,
game services, community, commerce, support and system administration. Navigation
is task-oriented and role-filtered; workspace organization is not a new registry
or authority. Native workflows include meaningful validation, revisions, conflict
handling, audit and recovery. A new shell alone is not workflow migration.

### API, jobs and integrations

Public web/API, admin HTML/API, provider callbacks and jobs share domain operations
where appropriate but retain their own authentication, authorization, replay,
rate, response and retry contracts. No duplicate callback/job execution, implicit
API exposure, or global permission derived from a Family roster entry is allowed.

### Family and extensibility

Members have stable identity, dependency and version contracts. Selected, registered,
capable, enabled, available, authorized and healthy are different dimensions.
Lifecycle changes must account for pending economic obligations; drain behavior is
explicit per operation, not a blanket claim that every callback is safe to run.
Module boundaries support replacement and extension without parallel ownership.

## 6. Independence and operations

A clean installation must initialize and operate without WebEngine bootstrap,
configuration globals, constants, class maps, AdminCP, installer or scheduled-task
runtime. OmniDragon must own installation, configuration validation, upgrades,
asset/localization loading, authentication/session composition, error handling,
logging, maintenance, jobs, backups and recovery procedures.

External game databases and approved integrations are dependencies; WebEngine is
not a required host. Existing PHP tooling is the starting implementation stack,
not authorization to introduce a new framework or dependency. Supported runtime
versions and packaging require explicit evidence and a reviewed support policy.

## 7. Non-negotiable invariants

- Deny unauthorized work before resolving sensitive readers or side effects where
  possible. Preserve session, owner elevation, bound-IP, CSRF and object checks.
- Check account offline status inside the owning transaction for sensitive writes.
- Preserve exact item byte/hex lengths, serials and two-dimensional placement.
- Preserve transaction ownership, rollback, idempotency and retry/conflict semantics.
- Preserve legitimate behavior across all existing server variants while converting
  profile knowledge; removing profile authority must not mean removing support.
- Keep secrets and private diagnostics out of public data, search, caches and logs.
- Use semantic theme variables; preserve MU item rarity colors across palettes.
- No installed HTTP, live database migration, provider call, draft activation or
  global cutover is authorized merely by this vision.

## 8. Definition of completion

Completion requires independent clean-install evidence; a self-contained activated
compatibility contract with no profile fallback; complete scoped caller/channel
migration; retired duplicate authorities; native public/player/admin workflows;
Family enforcement; operational recovery; security and accessibility review; and
passing applicable offline and explicitly authorized integration/release gates.

A passing unit suite, a migrated settings form, a pilot shell or an architecture
metadata flag is not proof of platform completion. Historical M0–M5 records describe
bounded work, not completion of these requirements.

## 9. Document ownership

All paths below are under C:\xampp\htdocs\docs\:

- OMNIDRAGON_ARCHITECTURE.md: binding ownership and compatibility decisions.
- INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md: ordered work and acceptance gates.
- INCREMENTAL_OMNIDRAGON_PROJECT.md: present evidence and AI continuation.
- OMNIDRAGON_COMPATIBILITY_CONSOLIDATION.md: authority/caller inventory seed.
- history\omnidragon-pre-realignment-2026-10-28\: exact prior documents, historical only.
