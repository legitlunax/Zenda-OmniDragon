> **Direction notice — 2026-10-28:** This is a bounded audit, not a competing
> architecture or queue. Current authority is
> `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md`; current work order is delivery
> plan section 5. Legacy route support is transitional. Native independent operation
> and duplicate-authority retirement require caller and release evidence; route
> ownership labels do not establish completion.

# Control Center route ownership — bounded source audit

Project: **Incremental OmniDragon Project**. Date: **2026-10-28**.
Architecture authority: `C:\xampp\htdocs\docs\OMNIDRAGON_ARCHITECTURE.md`.
Project ledger: `C:\xampp\htdocs\docs\INCREMENTAL_OMNIDRAGON_PROJECT.md`.

## Scope and implemented boundary

`C:\xampp\htdocs\includes\backend\src\ControlCenter\WorkspaceCatalog.php`
now exposes `active()` as presentation metadata, not an executable router or
authorization replacement. It checks incoming module GET permission and installed
handler presence, then resolves only a permitted canonical catalog page. Missing
canonical destinations, denied routes, unknown selectors and unknown extensions
return no context. Native directory selection retains its existing validation.

`C:\xampp\htdocs\admincp\inc\navigation.php` renders a workspace breadcrumb
for mapped legacy pages. The workspace link includes only its fixed catalog ID;
account names, character names, article IDs, searches and arbitrary query fields
are never copied into it. No handler, action, POST body or request globals are
rewritten. Native landing sidebar behavior remains unchanged. The wider sidebar
cutover is deliberately not enabled by this increment.

## Reviewed routes / source owners

All paths below are absolute. GET visibility is checked for both the incoming
route and its prepared destination. Action permissions remain in the existing
dispatcher/controller; a breadcrumb does not establish write permission.

| Incoming routes | Canonical page | Source owner / action boundary |
| --- | --- | --- |
| `searchaccount`, `accountsfromip`, `searchcharacter`, `accountinfo`, `editcharacter`, `creditsmanager` | `players.accounts` | Thin handlers under `C:\xampp\htdocs\admincp\modules\` delegate to `C:\xampp\htdocs\admincp\inc\player-manager.php`; common rendering uses `admin_players_render()`. Detail reads and guarded `player_save` handling remain with the player editor/services. Incoming detail permission still applies, e.g. moderators cannot inherit `editcharacter` access from `players`. |
| `banaccount` | `players.bans` | `C:\xampp\htdocs\admincp\modules\banaccount.php` uses the shared player manager ban view. No ban command is moved or broadened. |
| `onlineaccounts`, `searchban`, `blockedips`, other exact catalog modules | Their exact existing catalog pages | Existing direct destinations remain distinct; aliases do not override them. |
| `addnews`, `editnews`, `addnewstranslation`, `editnewstranslation` | `website.news` | Controllers under `C:\xampp\htdocs\admincp\modules\` use `C:\xampp\htdocs\admincp\inc\news-ui.php` and legacy News services. Article/translation selection, sanitization, cache updates, POST guards and redirects remain unchanged. |
| `modules_manager&config=<catalog editor>` | Exact page with that config | `C:\xampp\htdocs\admincp\modules\modules_manager.php` and `C:\xampp\htdocs\admincp\inc\module-workspace.php` retain selected-editor checks. Bare directory ownership must not swallow unknown or hidden configs. |
| `backend&tab=<catalog tab>` | Exact catalog tab | `C:\xampp\htdocs\admincp\modules\backend.php` retains SDK inspection, configuration and command handling. Missing tab defaults to `omniversal`, matching the controller; invalid or non-catalog tabs remain unmapped rather than guessing the controller fallback. POST-driven pane overrides are not interpreted as navigation ownership. |
| `control_center` with optional `workspace` | Native directory or selected workspace | Existing read-only selection/validation; unavailable workspace IDs are rejected. |

## Configuration and Commerce ownership review

### Reviewed wrapper increment (2026-10-28)

Additional source-confirmed presentation mappings:

| Incoming routes/selectors | Canonical page | Preserved boundary |
| --- | --- | --- |
| `newssettings`, `modules_manager&config=news`, `accountservices&config=news` | `website.news` | Owner-only configuration maps to the publishing workspace, not a new settings capability. Required `newssettings.php` and `mconfig/news.php` are checked. Moderator publishing access never grants configuration access. |
| `modules_manager&config=email`, `accountservices&config=email` | `system.email` | Owner-only wrappers require `emaildelivery.php` and `mconfig/email.php`. Sender/SMTP saves remain with the existing guarded editor; no mail is sent by navigation. |
| `modules_manager&config=vipshop`, `accountservices&config=vipshop` | `commerce.vip-store` | Incoming route and explicit `vipshop` permission/handler checks remain. Payment rules, provider secrets and callback handling are untouched. |
| `commerce_core`, `modules_manager&config=commerce_core` | `commerce.operations` | Canonical `backend_commerce.php` delegates to the same owner/elevation/CSRF-guarded `commerce_core.php`. Presentation checks the original handler and canonical destination. Tabs/versions are not copied to breadcrumb links or rewritten. `accountservices&config=commerce_core` does not take that wrapper branch and stays unmapped. |
| `newrankings_manager` | `website.rankings` | Canonical `rankings_manager.php` directly requires `newrankings_manager.php`; administrator access remains. Ranking task setup/run requires its separate `cronmanager` POST permission, not breadcrumb visibility. |

Sources: `C:\xampp\htdocs\admincp\modules\modules_manager.php`,
`C:\xampp\htdocs\admincp\modules\accountservices.php`,
`C:\xampp\htdocs\admincp\modules\newssettings.php`,
`C:\xampp\htdocs\admincp\modules\emaildelivery.php`,
`C:\xampp\htdocs\admincp\modules\backend_commerce.php`,
`C:\xampp\htdocs\admincp\modules\commerce_core.php`,
`C:\xampp\htdocs\admincp\modules\rankings_manager.php`,
`C:\xampp\htdocs\admincp\modules\newrankings_manager.php`,
`C:\xampp\htdocs\admincp\inc\module-workspace.php`, and
`C:\xampp\htdocs\admincp\inc\account-services-workspace.php`.

`modules_manager&config=newrankings` normalizes to `rankings`, which loads the
rankings **configuration editor**, not the rankings manager. Neither selector is
mapped to `website.rankings`. Unknown, malformed and not-yet-reviewed Account
Services config selectors now stay unmapped instead of inheriting generic
`players.policies` context. Their legacy handling/permissions remain unchanged.

### Remaining exclusions

- This is not the complete controller/action/dependency inventory of the 521-entry
  saved source snapshot. It establishes presentation ownership for reviewed
  families and exact catalog routes only.
- Rankings configuration and account policy detail pages, player service
  compatibility views, additional Commerce detail actions and unknown plugins
  need further source/action review before adding alias rules. They are not inferred from
  names, public feature disablement or backend Registry membership.
- `players` still hosts ZendaEditor with a legacy fallback; this resolver neither
  replaces it nor asserts parity between the editors.
- SDK/data ownership, API execution migration and Family lifecycle/dependency
  contracts remain separate work. No live account/database/provider operations
  were exercised by the route audit.
- Operational Overview summary contracts/parity, all-page shell rollout, full
  offline gate and explicitly authorized isolated browser checks remain pending.

## Regression evidence

`C:\xampp\htdocs\tests\CommerceCore\Unit\OmniDragonWorkspaceNavigationTest.php`
uses synthetic installed handlers that throw if included. It verifies exact
catalog round-trips across roles, reviewed aliases, incoming and destination
permissions, missing files, malformed selectors and non-mutation of query input.
`C:\xampp\htdocs\dev\tests\admin-navigation.php` renders the navigation in an
isolated fixture and verifies breadcrumbs without executing page controllers or
the installed bootstrap. Current run counts are saved in the project ledger.