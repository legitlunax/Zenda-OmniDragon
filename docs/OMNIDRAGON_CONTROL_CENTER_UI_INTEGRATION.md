> **Direction notice — 2026-10-28:** This integration checkpoint preserves bounded
> findings, not the current platform roadmap. OmniDragon's destination is independent
> operation, draft-only compatibility authority and consolidated responsibilities.
> Read `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md` and delivery plan section 5.
> A shell pilot or UI-kit proposal does not prove native workflow, accessibility,
> host-independence or global-cutover completion. Older next steps are historical.

# Control Center UI-kit integration checkpoint

Project: **Incremental OmniDragon Project**. Date: **2026-10-28**.

Current execution order and evidence/recovery gates are consolidated in
`C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_DELIVERY_PLAN.md`.
This integration checkpoint records findings and bounded implementation history,
not a separate all-page cutover schedule.

## Reference and authority

The supplied visual kit is at `C:\xampp\htdocs\OmniDragon_UI_Kit`.
Its full user-supplied target plan is preserved at
`C:\xampp\htdocs\OmniDragon_UI_Kit\docs\ARCHITECTURE_PLAN.md`;
its integration and rewrite guides are design inputs, not evidence of runtime
parity. The four-part responsibility contract remains
`C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md`.

The kit is a separate PHP 8.2+ demo with fictional metrics, local-storage edits,
its own runtime/permission names, optional SQL adapter and example host bridge.
This increment does not boot it, enable live mode, install Composer packages,
import its data, register its permissions, or create new database access.
Existing host PHP/autoloading conventions and guards remain authoritative.

## Implemented bounded Phase 1 pilot

- Existing `ControlCenter\WorkspaceCatalog::navigation()` declares eight ordered
  task workspaces: Overview, Players, Website, Game Services, Community, Commerce,
  Support and System. It is navigation metadata, not a competing Family registry.
- Canonical page IDs are distinct from workspace IDs and legacy module/query IDs.
  Links target installed existing handlers with fixed module/config/tab metadata.
  Configuration links check both directory and selected editor permissions.
  Non-owner users are not linked to the bare Family directory that rejects them.
- The native `?module=control_center` route uses a sidebar/topbar pilot and grouped
  workspace cards. Styles adapt the kit's visual tokens with scoped `--od-*`
  variables. The original kit files are unchanged. The new stylesheet loads only
  on the pilot route, not across legacy editors.
- The existing shell bootstrap, identity, role/elevation/IP checks, lock/unlock,
  CSRF and command guards remain. Owner extension shortcuts retain validated,
  escaped links. No route adapter redirects or rewrites POST bodies/actions.
- The existing horizontal shell remains on other routes as a staged fallback.
  The legacy operational `home` summary stays linked; no synthetic metrics,
  activity history, notifications or supposedly functional player writes appear.

## Explicitly not complete

- This is not the full all-page sidebar cutover or a merged operational Overview.
  Audit metric read contracts and permissions before composing those summaries.
- Global command search, notifications, theme controls and News extraction remain
  pending. ZendaEditor capabilities and fallback handlers are unchanged.
- This catalog filters installed/permitted destinations, not verified lifecycle
  readiness. Disabled public features may retain administrative configuration
  access. Backend `Registry` and public-module availability are different models;
  do not infer a one-to-one disable mapping or change callback/job behavior.
- Full controller/action/dependency ownership inventory, aliases/detail-route
  selection, unknown extensions and finer capabilities still need source review.
- Existing kit planning counts are snapshots, not authoritative current totals.
- Browser/visual checks are outstanding; no installed HTTP test was authorized.

## Verification and continuation

`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonWorkspaceNavigationTest.php`
tests eight groups, stable IDs, role/selected-editor policy, missing files,
compatibility destinations and write-free inspection with synthetic files.
Existing Control Center tests retain session/elevation/CSRF/adapter checks.
Offline navigation and asset fixtures test pilot markup, protected lock forms,
extension shortcuts, query preservation and route-scoped assets.

### Native directory interaction increment (2026-10-28)

This integration is tracked under the Incremental OmniDragon Project work ledger
at `C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_PROJECT.md`, not a separate kit
rewrite. The landing supports read-only GET workspace selection and literal
administration-page search across the installed/permitted catalog. Workspace
links open the selected group and label the topbar; search returns only prepared
links, escapes input and explains empty results. Unknown/unavailable workspace
IDs, invalid parameter types and oversized/control-character queries are rejected.
No new persistence, JavaScript, API endpoint or runtime dependency is introduced.
The dispatcher accepts an optional explicit query argument; legacy adapters and
their POST actions remain unchanged. This is not global domain/entity search,
legacy detail-route highlighting, lifecycle readiness or an all-page cutover.

### Reviewed route ownership increment (2026-10-28)

`WorkspaceCatalog::active()` now maps exact catalog URLs and reviewed player/News
detail aliases to permitted task pages. The legacy horizontal shell displays a
workspace breadcrumb linking back to the native workspace directory. Incoming
and canonical destination visibility are both checked; unknown/malformed
selectors or missing handlers stay unmapped. Query details never enter breadcrumb
links. This adds no redirect, handler execution, POST rewrite or authorization.
The sidebar remains landing-only. Review scope, source owners and exclusions:
`C:\xampp\htdocs\docs\OMNIDRAGON_CONTROL_CENTER_ROUTE_AUDIT.md`.

### Configuration and Commerce wrapper increment (2026-10-28)

Presentation mapping now covers source-reviewed News/Email/VIP wrappers,
`commerce_core`, `modules_manager&config=commerce_core` and `newrankings_manager`.
Required handler/editor files, selected-handler policy and canonical visibility
are checked without execution. Owner-only settings cannot inherit wider publishing
access. Unknown Account Services selectors stay unmapped; rankings configuration
remains distinct from the rankings manager. No permission policy, handler, POST
destination, persistence or provider integration changed. The source audit and
main project checkpoint record tests and remaining exclusions.

### Operational aggregate read increment (2026-10-28)

Legacy home now consumes a typed SDK-owned aggregate reader via a Control Center
role boundary; six counts and task count retain their mapped predicates and
connection routing. Explicit count states distinguish real zero, unsupported
optional mappings and failed reads. The adapter still takes host-qualified
mappings/handles and is not yet an SDK facade gateway. Native directory remains
query-free, home remains default, and private directory/environment details are
still legacy. Audit and parity gates:
`C:\xampp\htdocs\docs\OMNIDRAGON_OVERVIEW_READ_CONTRACT.md`.

Next: finish the remaining route/action/owner inventory and private/current-data
summary contracts, verify the pilot visually in an explicitly authorized isolated
environment, and extend active-workspace/detail-route navigation before making
the new shell global. Do not change persistence or remove legacy handlers as
part of that presentation cutover.