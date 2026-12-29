# Unified OmniDragon AdminCP — 2026-10-29

## Requested integration

The separate Control Center tab and pilot shell presentation have been dissolved
into the existing AdminCP. This is presentation consolidation, not global native
runtime replacement or completion of the platform independence gates.

- Existing horizontal task navigation and module subnavigation remain.
- A native expandable "Explore administration" directory in the header consumes
  the existing role-filtered WorkspaceCatalog, not the UI Kit catalog/demo data.
- Client-side search filters only already-authorized links. Editor authorization
  remains mandatory. Breadcrumbs open/focus the corresponding directory group.
- One `admincp-compact od-admin` shell applies to all installed routes. Old shell
  query/session selectors no longer switch the installed presentation.
- Existing `control_center` bookmarks and read-only directory/overview selectors
  remain supported through the same guarded dispatcher. The service, namespace,
  policy, SDK summary and compatibility route are retained, not renamed or forked.
- No change to login, Owner policy, elevation, bound-IP, CSRF, lock submissions,
  transactions, configuration writers, game access or provider behavior.

## UI Kit integration boundary

`C:\xampp\htdocs\admincp\css\components\admin-omnidragon.css` adapts UI Kit
spacing, radii, responsive grids, cards and focus primitives with Quality Audit's
obsidian/crimson/cyan palette. It loads last after existing component styles and
is scoped to the host body. The original dragon SVG is reused for branding.
The standalone kit remains a reference/demo; its app.js, local-storage examples,
fictional counts, API, identity bridge and SQL adapter are not loaded into AdminCP.
No library/dependency, runtime theme persistence or deployment setting is added.
MU rarity styles are not intentionally overridden.

The previous pilot-only navigation template and stylesheet were removed after
their callers migrated. ShellPilot remains a compatibility helper with retained
unit contracts; the installed shell no longer calls it. The shared dispatcher
still owns its security responsibility, separate from presentation.

## Evidence and limits

- 754 role/navigation checks and 1,469 route/asset checks pass.
- 143 unit checks across audit, shell-compatibility and dispatcher suites pass.
- 23 isolated Chromium host-shell checks: role filtering, search/empty state,
  keyboard access, lock markup, breadcrumb focus, widths 390/768/1440.
- Existing 21-check audit Chromium suite passes.
- Portable baseline and 18 UI Kit contracts pass; four external-catalog suites
  remain unrun. Changed PHP syntax and shared JavaScript syntax pass.

Fixtures render production navigation and representative controls without installed
bootstrap or requests. They do not certify every module's final visual layout,
contrast, custom widgets, modal interactions, live SQL or deployed browser behavior.
Continue page-specific visual refinement in bounded slices using existing owners.