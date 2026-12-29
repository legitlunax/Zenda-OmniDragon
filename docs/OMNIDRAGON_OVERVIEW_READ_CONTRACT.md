> **Direction notice — 2026-10-28:** This bounded Overview contract is not the
> platform roadmap. `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md` governs
> independent OmniDragon ownership, profile-to-draft conversion and consolidation.
> Profile parity here preserves behavior during conversion, not permanent runtime
> profile authority. The current queue is delivery plan section 5; old next-step
> paragraphs are historical. Current caller/native parity evidence must be checked
> against code and the current project checkpoint, not an older chat summary.

# Operational Overview — read contract and parity ledger

## Current correction — 2026-10-30

The installed `C:\xampp\htdocs\admincp\modules\home.php` now performs no SQL,
wallet construction, page-owned schema probe or global compatibility lookup.
Only existing SDK `overviewCounts()` and `overviewDirectory()` supply persistence
results, behind OverviewSummary's role guard. VIP availability and GUID ordering
come exclusively from typed directory evidence, even on an unavailable row read.
SDK-owned mapping/probes remain unchanged. Older references below to page probes,
transitional readers or fallback execution are historical, not current behavior.
Environment/configuration presentation still has host dependencies; this is not a
claim of standalone operation. Targeted evidence: 198 UI checks (nine new), 330
Overview unit checks and two PHP lints pass, including rendering without database
globals and non-staff denial before resolving SDK readers. No live actions.

Project: **Incremental OmniDragon Project**. Date: **2026-10-28**.
Architecture authority: `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md`.
Checkpoint: `C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_PROJECT.md`.

## Source audit

`C:\xampp\htdocs\admincp\modules\home.php` remains the installed operational
page and default route. Its prior reads comprise:

| Output | Existing semantics | Migration status |
| --- | --- | --- |
| Accounts | `COUNT(*)` on qualified mapped account table | Aggregate reader migrated |
| Characters | `COUNT(*)` on qualified game character table | Aggregate reader migrated |
| Guilds | `COUNT(*)` on qualified game guild table | Aggregate reader migrated |
| Online | Account status rows where mapped connection column equals 1 | Aggregate reader migrated; no DISTINCT/online-account reinterpretation |
| VIP | Qualified configured VIP table; level > 0 and expiry > SQL `GETDATE()` | Aggregate reader migrated; unavailable optional mapping is not zero |
| Banned | Account rows where mapped block column equals 1 | Aggregate reader migrated; no broadened ban predicate |
| Scheduled tasks | Count configured website cron table; no due-task execution | Aggregate reader migrated |
| Account directory | Up to 12 rows by GUID descending, otherwise account name ascending; email, ban, optional VIP/expiry and last connection | Typed transitional reader behind legacy renderer; native route/facade composition pending |
| Environment/staff | Version, PHP, OS, plugin setting and configured staff names | Legacy configuration/presentation remains |

VIP/GUID/connection-column probes remain existing `SELECT TOP 0` behavior. Their
raw-query wrapper releases cursors where exposed. Single aggregate reads use the
legacy `query_fetch_single()` helper, whose fetch implementation closes cursors
in `finally` in `C:\xampp\htdocs\includes\classes\class.database.php`.

## Implemented bounded contract

- `C:\xampp\htdocs\includes\backend\src\Omniversal\OverviewCountsInterface.php`
  defines only fixed aggregate IDs and state/value results. No account records,
  credentials, SQL strings, capabilities or write operations are returned.
- `C:\xampp\htdocs\includes\backend\src\Omniversal\LegacyOverviewCounts.php`
  is a transitional SDK-owned adapter over host-qualified validated mappings and
  existing account/game/site handles. It does not discover schema, open connections,
  resolve providers, run tasks or create an alternative mapping source. It is
  used directly by the legacy home. Separate mapped facade readers now exist;
  legacy caller replacement remains gated by mapping/profile parity review.
- `C:\xampp\htdocs\includes\backend\src\ControlCenter\OverviewSummary.php`
  applies existing `home` GET role policy before resolving the supplied reader
  factory. The host dispatcher still owns authentication, elevation, bound IP,
  origin, method and CSRF enforcement. Internal reader interfaces do not grant
  authorization. Counts retain legacy availability to all existing staff roles;
  no count is silently changed to owner-only.
- Each result is `{state: available|unsupported|unavailable, value: int|null}`.
  Genuine zero is available. Absent optional VIP/task mapping is unsupported;
  exceptions, null/invalid results and non-integer/negative/overflow values are
  unavailable, never coerced to zero. Failures stay per-count with no driver text
  in returned data. A failed VIP capability probe still collapses to unsupported
  in this transitional adapter; the existing probe does not distinguish missing
  schema from outage. Do not claim finer diagnostic evidence than the host provides.
- Legacy UI labels/order/colors, unavailable text, shortcuts, task display and
  private account rendering remain. Counts are read before account-directory
  rendering, not during card rendering. This is a sequence of reads, **not an
  atomic database snapshot**; the displayed time does not imply transaction-level
  consistency. No transaction, cache, DDL or writes are introduced.

## Directory extraction and remaining parity gates

### M1c native Overview parity & environment reader (2026-10-28)

`OverviewSummary::environment()` now supplies an allowlisted system details projection
(`webengine_version`, `php_version`, `operating_system`, `plugins_enabled`, `install_folder`,
`administrators`, `snapshot`) behind existing `home` GET authorization. No server filesystem
paths, database credentials, or private phpinfo diagnostics are exposed.

`OverviewSummary::compose()` unifies counts, directory, system environment, role-filtered
shortcuts, and account inspection authority into an opt-in presentation model. Collection
time is explicitly documented as a non-atomic read sequence across distinct handles.

`ControlCenter::dispatch()` now supports opt-in view switching via `?module=control_center&view=overview`
alongside the default query-free directory (`view=directory`). The operational overview view
resolves SDK gateways lazily through `Kernel`, while directory access remains 100% DB-free.
`home.php` remains the default route during evaluation.

Parity evidence: `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewParityTest.php`
verifies:
1. Environment and composition denial for non-staff before reader/factory resolution.
2. Lazy SDK resolution for `view=overview` vs zero SDK resolution for `view=directory`.
3. Validation and fail-closed rejection of invalid view parameters (400) and mutations (POST 405).
4. Presentation parity across all 7 metrics, recent accounts table, system details, and shortcuts.

### M1b caller migration & profile parity (2026-10-28)

`admincp/modules/home.php` now delegates through the typed SDK gateways
`backend()->omniversalSdk()->overviewCounts()` and `backend()->omniversalSdk()->overviewDirectory()`,
falling back safely to transitional adapters if `backend()` is not booted or throws.
When `backend()` is available, `$overviewCounts` and `$overviewDirectory` are provided
by `MappedOverviewReads`, and capability flags (`$vipSupported`, `$hasGuid`, `$hasConnection`)
are synchronized directly from the directory's typed evidence (`order === 'guid_desc'`,
`vip === 'available'`).

Parity evidence: `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewProfileParityTest.php`
verifies:
1. **Classic GUID-less profiles (Kayito97k, DarksTeam 97d)**: directory enforces `name_asc`
   ordering, projects `NULL AS memb_guid`, and safely omits VIP join when mapping specifies
   `userid` without crashing or guessing columns; missing native VIP columns fail probe safely
   to `unverified` directory evidence and `unavailable` VIP count without masking genuine zero.
2. **Contemporary GUID profiles (MuDevS21, IGCN, X-Team, SPK)**: directory enforces `guid_desc`
   ordering, projects mapped `memb_guid`, and executes numeric VIP join (`v.id = m.guid`)
   without string collation.
3. **Database helper empty/null semantics**: query returning `[]` is available empty rows;
   `false`, `null`, and driver exceptions fail closed as `unavailable` with empty rows and
   no diagnostic leaks.
4. **VIP configuration precedence**: `vip.json` overrides `vipshop.xml`, which overrides defaults.
5. **Caller & gatekeeper equivalence**: `OverviewSummary` delivers identical output shapes
   and values whether resolved through `omniversalSdk()` or transitional adapters.

### M1b mapped facade composition (2026-10-28)

`OmniversalSdkInterface::overviewCounts()` and `overviewDirectory()` now expose
the existing typed contracts. Optional trailing factories preserve old constructor
calls; unconfigured/invalid factories fail closed. Each gateway is resolved once.
Architecture metadata reports configured/resolved state without invoking factories.

Kernel composes one `MappedOverviewReads` service behind both contracts. Its
constructor resolves no mappings or database handles. Mapping/data resolution,
configuration reads and optional probes occur only when `counts()`/`directory()`
are explicitly invoked. Authorization remains in `OverviewSummary` before gateway
resolution; no route or public API exposure was added.

`UniversalDataAccess::readDescriptor()` reuses its existing domain/table/column
resolution, identifier validation and ConnectionProvider qualification. Explicit
ambiguous/missing domains, required columns or invalid connections fail closed;
legacy constant/default fallback remains only when no discovered domain exists.
There is no new persistent mapping registry. SDK data resolution may still cause
the existing manager to validate/invalidate schema cache; metadata never invokes it.

VIP uses `VipConfiguration` plus repository `vipshop` XML / `vip` JSON, not a
guessed semantic VIP domain. Owner joins use the mapped account username/GUID.
Probe failures are unavailable for the mapped VIP count and unverified for directory
optional evidence. Legacy aggregate adapter's older unsupported collapse remains
unchanged until caller migration. ConnectTM remains the characterized optional
legacy probe; alternative timestamp columns are not inferred. Task count reuses
the existing `ZendaWeb_CRON` mapping key; absent mapping is unsupported and no task
is run. No new task schema domain is invented.

Legacy home still uses transitional host-prepared readers. This is a deliberately
nonactivated mapped path, not completed M1b caller migration or profile parity.
Next review: legacy-empty helper semantics (`query_fetch()` maps successful empty
to null in the real facade), VIP configuration precedence, qualification edge cases,
and profile-specific capability behavior before changing that caller. Existing
legacy null-as-unavailable behavior was preserved, not silently repaired here.

Evidence: `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewCompositionTest.php`
uses synthetic dB subclasses, temporary configuration and actual Kernel factories.
It covers renamed mappings, schemas, separate handles, username/numeric VIP owner,
missing GUID, probe failures, denied-before-resolution, valid zero/invalid counts,
one/two/three database qualification, invalid mappings and lazy gateway metadata.
No installed SQL, HTTP, providers, schema writes or browser interactions are tested.

### M1a typed transitional reader (2026-10-28)

`C:\xampp\htdocs\includes\backend\src\Omniversal\OverviewDirectoryInterface.php`
and `LegacyOverviewDirectory.php` now define and implement the private read.
Construction performs no reads; mappings are supplied by the existing host
qualification/identifier authority, not rediscovered in another registry.
`OverviewSummary::directory()` checks existing home GET policy before factory
resolution. Host authentication/elevation/IP/method guards remain authoritative;
this does not make installed bootstrap or legacy capability probes query-free.

The result contains `state` (available/unavailable), `order` (guid_desc/name_asc),
`vip` and `connection` evidence (available/unverified), and `rows`. Failed probes
provide only unverified evidence, not proof of unsupported schema. Rows allowlist
the seven legacy aliases, preserve scalar/null values, order and duplicates, and
are bounded to 12. Invalid nonarray rows or nonscalar values fail the entire read
closed, without partial private rows or driver diagnostics. Missing keys become
null. No SQL, handles, extra database fields or configuration are returned.

Legacy home consumes the prepared rows and keeps presentation, permission-gated
account links and default routing unchanged. Existing probes/mapping preparation
remain host-owned until M1b; no facade or mapping-isolation completion is claimed.
Rollback for this read-only slice is to restore the prior inline directory query
and remove the new reader call; no stored data reconciliation is needed. Preserve
unrelated workspace changes rather than reverting whole files from git HEAD.

Evidence: `C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewDirectoryTest.php`
checks lazy construction, role denial before resolution, explicit states, mapped
username/numeric VIP owners, projection minimization, bounds and driver failures.
The actual-page fixture additionally checks separate account/game handles. These
are synthetic SQL-shape/render tests, not installed SQL Server or browser proof.

### M1a directory characterization baseline (2026-10-28)

The offline fixture pinned the existing renderer before extraction. This baseline
remains the compatibility authority for the transitional typed reader above.

| Concern | Observed compatibility contract |
| --- | --- |
| Visibility | Existing staff admitted to `home` see ID, account name, email, block status, last connection, VIP level and expiry. Do not silently restrict these fields during extraction. `accountinfo` permission controls the action column/link separately; target controller authorization remains required. |
| Projection | Select only GUID, username, email, block code, `ConnectTM`, VIP level and expiry under existing aliases. No password, inventory, character payload or driver diagnostic belongs in the future projection. |
| Bound/order | `TOP 12` applies after joins. GUID-capable profiles order by mapped GUID descending; fallback orders by mapped username ascending and projects null GUID. No registration timestamp is inferred from GUID. No extra tie-breaker exists. |
| Join cardinality | Status and supported VIP are left joins with existing owner mapping and username collation. No DISTINCT, GROUP BY, filtering, deduplication or application re-sort. Nonunique status/VIP rows can duplicate accounts and consume the 12-row budget. |
| Optional values | Missing connection probe projects null but retains status join. Unsupported VIP omits VIP join and projects null level/expiry; UI says Unavailable. Supported VIP null level casts to Standard. Unknown positive levels display Level N. Expired VIP values remain visible; directory does not reuse the active-VIP count predicate. |
| Status | Directory renders any nonzero block code as Banned; aggregate banned count intentionally retains `= 1`. These are not interchangeable predicates. |
| Time | Positive numeric timestamps cast to Unix seconds; nonempty scalar strings use `strtotime` in the host timezone. Null, empty, invalid and nonpositive values display no connection recorded. Display uses snapshot timezone, machine time is ATOM, future relative ages clamp to Just now. VIP expiry is formatted in host timezone only for positive VIP levels and positive parsed expiry. No claim of atomic snapshot or registration chronology. |
| Read state | Array `[]` is successful empty. Nonarray helper results and exceptions are unavailable, with no driver text. Probe failure still conflates unsupported schema with outage; no stronger evidence is available yet. |
| Output safety | Escape account/email/ID/text; rawurlencode selected account before HTML-escaping the link. Denying the link must not remove existing field access. |

Typed results separate read state, ordering evidence and optional
capability evidence from privacy-limited row fields. Preserve database order and
multiplicity, raw timestamp semantics and null distinctions until a separately
reviewed presentation change. Do not export SQL, handles or host configuration.
Internal reader types do not authorize access. Mapping/connection authority stays
in the SDK; no second registry or host-global dependency is permitted.

Evidence scope: the synthetic fixture asserts generated SQL shape and renders
supplied duplicate rows. It does not execute SQL Server, prove installed schema
uniqueness/collation, or exercise a live role/session dispatcher. The existing
policy and host dispatcher remain the authority for admission. Isolated reader
tests cover distinct account/game handles and mapped owner modes as well as
lazy construction, explicit states and denied-before-resolution service behavior.

The native directory still performs no summary reads and remains query-free at
its service boundary. Legacy `home` stays default. No all-page shell cutover or
merged Overview is enabled by this increment.

Before moving the private directory to native presentation: integrate lazy SDK
composition and retain the privacy-limited projection, selected-account link
permission, GUID-less ordering, optional evidence and empty/failed distinction.
Do not copy legacy SQL into a Control Center view or infer registration chronology.
Review environment/staff visibility independently, then add native render parity
and SDK composition tests before any default-route or shell change. Full offline
gate and explicitly authorized isolated visual checks remain pending.

## Isolated evidence

`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonOverviewCountsTest.php`
checks role denial before resolution, connection/table/predicate parity, lazy
construction, optional absence, outages, valid zero, invalid values and errors.
`C:\xampp\htdocs\dev\tests\overview-downloads-ui.php` renders the actual page
with synthetic handles/configuration and a valid staff identity. It checks six
cards and numeric/unsupported/outage rendering alongside existing GUID-less,
escaped-account and qualified-table checks. No installed bootstrap, HTTP or live
SQL is executed. Current counts are saved in the checkpoint.