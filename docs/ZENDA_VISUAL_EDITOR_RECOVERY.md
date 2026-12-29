# Original ZendaEditor visual interface recovery

## User requirement — 2026-10-29

Recover the actual interactive ZendaEditor, not a renamed WebEngine player
manager, a replacement dashboard or text-based slot forms. Warehouse and character
inventory/equipment must use visual item grids, Commerce Core catalog dimensions,
item icons, item details/tooltips and item-maker/add/edit controls. Preserve player
data. Omniversal SDK remains the data/persistence authority; OmniDragon owns the
interface, authorization and request adaptation. No legacy player-management UI.

## Recovered evidence (not restored runtime)

Original files found under `C:\xampp\htdocsok8.5`, with matching named copies in
`C:\xampp\htdocsOmniDragonOld` and `C:\xampp\htdocsv8` (cross-copy hash equality
not established). Four recovery files were archived and individually SHA-256
verified in `C:\xampp\omnidragon-inspection\original-zenda-recovery-2026-10-29`.

- `admincp/js/zenda-editor.js`: original item-maker modal (~line 1488), catalog
  reads (~1579/1636), item preview (~1861), item mutation (~1898/1994), image and
  tooltip display (~1942/1961), equipment/inventory grid (~2061), warehouse
  inspection (~2363). Locations refer to the recovered copy, not active code.
- `includes/backend/src/Admin/ZendaEditor/ZendaEditorService.php`: old
  `decodeItems()` (~216) resolves Commerce Core codec and tooltip payloads,
  including title, image, dimensions and tooltip HTML. Existing old implementation
  also owns persistence; do not copy it back as a second authority.
- `includes/backend/src/Modules/ZendaEditorModule.php`: historical channel adapter
  exposes snapshot, catalog, item preview and mutation routes, among other routes.
- `admincp/css/components/admin-zenda-editor.css`: original visual styling.

The recovered PHP view has stale preview/disabled-control text while JavaScript
contains interactive controls. Presence of code is not evidence that every old
operation worked safely or was enabled in deployment. Verify behavior offline.

## Required reconnection work

1. Inventory exact original JS request/response contracts and dependencies; preserve
   the original visual controls rather than substitute current text forms.
2. Adapt reads to `omniversalSdk()->playerStorage()` and existing player gateways;
   reuse Commerce Core catalog/icon/tooltip presentation, with reviewed HTML/URL
   safety and exact item dimensions. Do not create a second codec/catalog.
3. Inventory add/edit/remove/move behavior. Current PlayerStorageInterface exposes
   insert/remove/move, not an explicit atomic item-edit contract. Specify and test
   that missing operation on the owning SDK/storage authority before enabling edit.
   Never approximate editing with separately committed remove-plus-insert calls.
4. Preserve authorization before resolution, owner/admin restrictions, CSRF, exact
   account/character targets, offline checks, item bytes and serials, stale snapshot
   protection, transaction ownership/rollback and 2D geometry/packing.
5. Port original interaction fixtures, test API contracts with synthetic services,
   and validate visual UI on an isolated synthetic deployment. No installed HTTP,
   live database calls, draft activation or provider actions are authorized here.

## Workspace recovery patch — 2026-10-29

The original PHP DOM structure, JavaScript and stylesheet are now in the workspace.
The substitute dashboard renderer is no longer invoked. Legacy-manager links and
unconditional "Active / backups online" claims were removed. The stylesheet loads
after inherited dashboard CSS to preserve the original two-column layout.

`Modules\ZendaEditorModule` registers owner-guarded reads. `VisualWorkspace`
adapts Omniversal player-directory/editor/storage gateways to the original response
shapes and uses Commerce tooltip presentation. Character ownership is checked
before resolving storage; geometry and byte widths come from storage responses.
Character selection opens original equipment/bag grids. Warehouse item clicks open
original item details with Commerce icons/tooltips.

**Incomplete:** item insert/edit/remove/move controls, catalog/preview adaptation,
character/account/balance editing and backups/restores are not connected. They are
not certified by this patch. Item Maker and backup controls remain disabled; writes
must not be revived from the historical persistence implementation. No atomic edit
operation has been added. Extended warehouse selection and nonstandard equipment
paperdolls still require adaptation. No served-browser/visual acceptance has run.

Visible synthetic results: 14 SDK response-contract checks, 120 original-script
DOM/navigation/grid checks and 47 request/cancellation checks pass with exit 0.
`dev/fast.php test zenda-editor` includes these three fixtures. The pre-existing
`admin-player-hub.php` suite originally failed because it required the rejected
dashboard and server-rendered forms. The follow-up removal below replaces that
obsolete UI coverage with Zenda-only entry and retired-route checks.

No installed HTTP, database, provider or activation action was performed. Git
status returned exit 128: this workspace is not a Git repository. Recovery is a
partial source/runtime wiring change, **not a fully restored working editor or
deployment acceptance**.

## Alternate WebEngine-derived player UI removed — 2026-10-29

At the user's explicit request, removed all five `admincp/inc/omnidragon-editor-*.php`
alternate controller/form/storage/directory/balance renderers, `player-manager.js`
and `admin-players.css`. None is retained as a runtime fallback or renamed editor.
`player-entry.php` now loads only common escaping helpers and original ZendaEditor.
Old HTML mutation submissions receive 405; legacy/balance/moderation tool views
receive 410. Removed WebEngine module URLs still receive 410.

Character Services and Character Market settings use their own guarded loader;
they do not load a player editor. Shared Omniversal SDK services, Commerce services,
authorization and historical namespace aliases remain dependencies, not alternate
UI. This removal does not make ZendaEditor host-independent or enable its writes.

Removed UI source and original affected fixtures are hash-verified outside the web
root at `C:\xampp\omnidragon-inspection\retired-player-ui-2026-10-29`, with
`SHA256SUMS.txt`. Obsolete HTML UI fixtures were retired; shared SDK transaction,
ownership/offline/revision/rollback tests remain. New hub checks assert physical
absence of alternate renderers, Zenda-only DOM, owner-only access and retired URLs.
Regenerated the source-derived AdminCP data-access inventory.

Visible exit-0 verification: nine player/Zenda suites; 127 SDK player unit checks;
1,217 asset checks; 761 navigation checks; 165 gift/market checks; 42 Kayito
admin/guild checks; 25 service-settings checks; 423 inventory checks; 176 runner-plan
checks; syntax lint for 20 changed PHP files. No installed HTTP/SQL/configuration
activation, provider calls or served-browser acceptance was performed.