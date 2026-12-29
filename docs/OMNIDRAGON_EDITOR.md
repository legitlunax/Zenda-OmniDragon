# Current correction — 2026-10-29

The original visual ZendaEditor is the sole player presentation. The five
`admincp/inc/omnidragon-editor-*.php` substitute UI files, `player-manager.js` and
`admin-players.css` have been removed, not renamed. Character-service settings
are separately loaded and are not a player editor. Earlier descriptions below of
those files as the editor destination are superseded. Shared Omniversal gateways
and security remain; Zenda writes/backups are not yet connected. Current evidence:
`C:\xampp\htdocs\docs\ZENDA_VISUAL_EDITOR_RECOVERY.md`.

# Zenda Editor — OmniDragon player workspace

## Panel preservation requirement (2026-10-29)

### Superseding decision: Zenda Editor only

#### WebEngine player-management routes removed (2026-10-29)

Correction after user-supplied rendered HTML: deleting route adapters had NOT
removed the old `admin-player-tools` strip. Its invocation and the entire
`admin_players_tools()` renderer are now deleted, not hidden or relabeled.
Regression tests assert absence of its class, ARIA label and data marker for
every tested role/view. The dashboard is not the recovered original interactive
ZendaEditor; do not claim original-interface restoration. Existing operation
adapters resolve `omniversalSdk()->playerEditor()`, `playerStorage()`,
`playerDirectory()`, `playerModeration()`, `playerCurrencyDirectory()` and
`playerCurrencyAdjustment()`. Gateway presence is not full transitive migration
or live readiness evidence. Player data remains untouched.

Physically deleted ten `admincp/modules/` entries: `searchaccount`, `accountinfo`,
`searchcharacter`, `editcharacter`, `accountsfromip`, `onlineaccounts`, `searchban`,
`banaccount`, `blockedips`, `creditsmanager`. AdminRequest returns 410 for these
module URLs, including POSTs; they do not redirect or execute an alias. Removed
the player-entry alias table, obsolete navigation/sidebar and script routing.
Account/character links and Control Center task destinations now use `players`
and explicit Zenda views. Existing permission identifiers with the same historical
names remain operation-policy keys, not executable pages; removing them would
weaken or break Zenda role boundaries. Shared SDK/backend services remain in use.
No database/schema/player/item/configuration changes were performed.

Archived exact removed source as non-runtime `.txt` with SHA-256 manifest in
`C:\xampp\omnidragon-inspection\webengine-player-routes-2026-10-29`.
This supersedes all earlier statements about retaining old module URL adapters.

The legacy editor interface is removed, not retained as a hidden panel or fallback.
`admincp/inc/zenda-editor.php` owns the sole editor shell and calls
`admin_zenda_editor_content()` for shared operation rendering. The old standalone
`admin_players_render()` and `omnidragon-editor-workspace.php` wrapper are removed;
there is no `#legacy-player-manager` or `view=legacy` mode. Old module URLs remain
permission-checked selectors of Zenda Editor only, preserving POST safety and
existing bookmarks without a second editor. Internal backend/service filenames
are retained, not independent UI products. No player records, items, balances,
schema, mapping or installed configuration were deleted or changed.

Zenda's selected-player interface explicitly links character inventory, equipment,
account warehouse and extended warehouse. Containers retain existing permission,
mapping, offline-account and transaction safeguards. Unsupported containers remain
unavailable, never invented as empty. Pre-change presentation snapshots and hashes
are inspection-only at `C:\xampp\omnidragon-inspection\zenda-only-2026-10-29`.
This decision supersedes historical descriptions of the legacy bookmark/wrapper
in the file map and earlier preservation notes below. Browser/live acceptance is
still outstanding; offline tests are not deployment proof.

Zenda Editor is the primary player-editing panel at `?module=players`. Do not
remove, hide or replace its panel with the legacy Player Manager during SDK
consolidation. Its name, visible dashboard and `#zenda-editor` bookmark are
preserved. The historical duplicate SDK/API implementation is not reactivated:
presentation delegates to the current guarded operations and Omniversal gateways.
`admincp/inc/zenda-editor.php` owns the dashboard presentation; existing internal
`omnidragon-editor-*` filenames/IDs remain stable. Dashboard shortcuts obey existing
permissions and do not add write capabilities. `#legacy-player-manager` remains a
compatibility bookmark only, not the primary panel or a second execution engine.
The earlier retirement tables below describe the old SDK implementation; they
must not be interpreted as permission to retire Zenda Editor's user interface.

The OmniDragon Editor is the single administration surface for players. One
authority reads and writes account, character, economy and storage state. There
is no second editor, no second reader and no second writer behind it.

This document replaces the retired `ZENDA_EDITOR.md` and
`ZENDA_EDITOR_ACCEPTANCE.md`, which are preserved as historical records in
`docs/history/omnidragon-pre-realignment-2026-10-28/`.

## One authority

| Concern | Owner |
| --- | --- |
| Workspace routing, tabs, sections and forms | `admincp/inc/omnidragon-editor-*.php` |
| Account and character fields, password, VIP, rename, class change | `includes/backend/src/Admin/PlayerEditor.php` |
| Directory search (accounts, characters, IP, online, bans) | `includes/backend/src/Admin/PlayerDirectory.php` |
| Timed bans, account blocks, IP blocks | `includes/backend/src/Admin/PlayerModeration.php` |
| Currency adjustment and credit history | `includes/backend/src/Admin/PlayerCurrencyAdjustment.php` |
| Item storage (inventory, equipment, warehouse, extended warehouse) | `includes/backend/src/Omniversal/PlayerStorage.php` over the reviewed storage authority |
| Game container semantics (mapping, codecs, geometry, packing, write gate, offline proof, compare-and-set) | `includes/backend/src/Database/Universal/UniversalStorageEngine.php` |

A consumer of player state names an operation. It never opens a connection,
never names a game table, never encodes an item and never decides whether a
write is allowed.

## File map

| Path | Role |
| --- | --- |
| `admincp/modules/players.php` | The workspace entry. |
| `admincp/modules/{searchaccount,accountinfo,searchcharacter,editcharacter,accountsfromip,onlineaccounts,searchban,banaccount,blockedips,creditsmanager}.php` | Compatibility entries. Each selects a view of the one workspace; none owns a renderer. |
| `admincp/inc/player-entry.php` | The guarded entry point and the alias table. |
| `admincp/inc/omnidragon-editor-workspace.php` | The workspace wrapper. `#legacy-player-manager` is a retained bookmark anchor that delegates to `#omnidragon-editor-operations` and owns nothing. |
| `admincp/inc/omnidragon-editor-controller.php` | Request handling: selection, CSRF, authorization, dispatch, audit. |
| `admincp/inc/omnidragon-editor-operations.php` | Tool registry, directory rendering, moderation tools, workspace routing. |
| `admincp/inc/omnidragon-editor-forms.php` | Account and character sections. |
| `admincp/inc/omnidragon-editor-inventory.php` | Storage containers and their forms. |
| `admincp/inc/omnidragon-editor-balances.php` | Currency adjustment and history. |
| `includes/backend/src/Omniversal/PlayerStorage.php` | The SDK's player storage gateway. The editor asks it; it asks the reviewed authority. |
| `includes/backend/src/Database/Universal/StorageInterface.php` | The storage port the SDK depends on, implemented by the reviewed authority. |
| `admincp/js/player-manager.js` | Unsaved-section protection. |
| `admincp/css/components/admin-players.css` | Workspace presentation. |

## The OmniDragon Family members

Commerce administration is four OmniDragon Family members. Commerce Core is not a member of its own.

| Member | Sections | Address |
| --- | --- | --- |
| **Commerce Configuration** | Config Profiles, Item Catalog & Media, Products & Packages, Currencies, Transactions, Delivery Queue, VIP Store, Community Rewards, Lottery, Gift Codes | `backend_commerce&member=commerceconfig` |
| **Webshop** | Webshop | `backend_commerce&member=webshop` |
| **Player Item Market** | Player Market | `backend_commerce&member=playermarket` |
| **Workshop** | Recipes | `backend_commerce&member=workshop` |

`Workspace::FAMILY` is the single declaration. `Workspace::tab()` refuses a section a member does not own, so a member never renders another member's work, and every registered section belongs to exactly one member. `dev/tests/admin-commerce-family.php` proves both rules.

**Setup, warnings and diagnostics are not commerce tabs.** They are SDK-owned sections: deployment activation and readiness evidence. They render on the Omniversal SDK compatibility-mappings surface through the shared context builder `admincp/modules/commerce_core/context.php`, so the commerce surface and the SDK surface read identical evidence and the same section is never rendered by two authorities.

**Module enable/disable no longer exists.** A registered backend member is always active; the registry is a read-only projection. The administration interface says so rather than offering a control that cannot act.

## Capabilities

| Area | What the editor does |
| --- | --- |
| Directory | Search accounts, characters, connection addresses, online accounts and bans. Every result states the facts of the account it lists. |
| Account | Email address, display name, recovery identifier, active/blocked status, account control code, VIP rank and expiry, password reset, native coins and every configured website currency. |
| Character | Name and class, level, experience, resets, grand resets, Zen, available points and every attribute, master progression, map and position, PK penalties and character access privileges, character-owned currencies. |
| Economy | Add or subtract a configured currency with a recorded history entry. |
| Moderation | Timed ban, unban, account block and unblock, IP block and unblock. |
| Storage | Read a character's inventory and equipment and the account warehouse and extended warehouse. Insert, move and remove an item. |

## The storage chain

The storage capability is the only place where the editor touches game
containers, so it is deliberately the thinnest layer in the codebase.

```
admincp/inc/omnidragon-editor-inventory.php      what the staff member sees
  -> Omniversal SDK  playerStorage()              the SDK owns the container vocabulary
    -> Database\Universal\StorageInterface        the port the SDK depends on
      -> Database\Universal\UniversalStorageEngine   the reviewed authority
        -> published mapping        which table and column a container is
        -> capability registry      whether a write is allowed at all
        -> ItemCodecFramework       which codec and which geometry
        -> CommerceCore GridMapService  the 2D packing rule
```

The SDK owns player storage, so the editor and the player pages cannot
disagree about what a container is. There is no second storage service.

Rules the chain keeps:

- **The editor owns no SQL and no game table.** `dev/tests/admin-player-storage.php`
  asserts this against the source of the SDK gateway and the view.
- **A container the authority cannot answer is absent, never empty.** The editor
  says the deployment does not publish that container; it never shows an
  empty container in its place.
- **A refusal is stated in the authority's own words.** The editor reports the
  authority's status and reason, and names where the container is declared, so
  an owner is never left with a dead end.
- **A write names the item it expects to find.** A removal and a move carry
  the serial of the slot, so a slot that changed underneath the editor is
  refused instead of overwritten.
- **The authority owns the offline proof.** The editor never decides that an
  account is offline.

### When a container is not published

A container is published only when the reviewed mapping names it. When it does
not, the platform now says what it saw instead of saying nothing:

- The **capability registry** carries the container's status, its reason and
  the table the deployment names. The editor shows that sentence.
- The **semantic mapper** keeps the candidate tables it rejected, with the
  role outcome for each one: a table that carries an `Items` column which is
  not a blob is reported as `items: incompatible`, not as silence. Only a
  table that named the container, or that answered at least one of its roles,
  is reported; the rest of the database is not noise.
- The owner declares the container in **Backend → Server Mode → Table & column
  mappings**, then activates the draft. The declaration keys are
  `domain.warehouse.table`, `column.account_id` and `column.items`. The editor
  publishes the container as soon as the mapping names it.

`dev/tests/universal-warehouse-container.php` proves all of this offline, with
a synthetic catalog: an ordinary MU warehouse table is matched, a schema
without one never binds another table, the two warehouse containers never take
each other's table, a declaration publishes a container the catalog cannot
name, and an unpublished container reports what it rejected.

## Invariants

These hold for every write the editor performs and must not be relaxed:

1. The account is proven offline **inside** the transaction, before any row is
   mutated.
2. A write that reaches the database uses a compare-and-set against the
   container bytes that were read, so a concurrent game write is refused
   rather than overwritten.
3. Item bytes are preserved exactly. An item is validated and losslessly
   round-tripped by the codec before it is written.
4. Equipment cells and reserved cells are immutable to a relocation.
5. The exact item multiset, serial included, is conserved across a relocation.
6. Serial, byte width (10, 16, 25 or 32 per profile) and the 2D grid rules come
   from the reviewed mapping and the codec framework. There are no defaults.
7. Every request carries a CSRF token, and every mutation carries an explicit
   confirmation.
8. Every mutation is authorized by `AdminPolicy` for the role and the method.
9. Every applied change writes an audit entry naming the actor, the account
   and the action.
10. A failure never leaves a partial write behind.

## The retired legacy surface

The retired editor was a parallel SDK, not a second view of the same data. It
had its own routes, its own save path, its own moderation path and its own
browser application. It was removed rather than merged, because merging it
would have preserved two authorities for the same fields.

Removed:

| Removed | Replaced by |
| --- | --- |
| `includes/backend/src/Modules/ZendaEditorModule.php` and its 15 routes under `/api/v1/admin/zenda-editor/` | The server-rendered workspace. |
| `includes/backend/src/Admin/ZendaEditor/` (25 classes) | `Admin\PlayerEditor`, `Admin\PlayerDirectory`, `Admin\PlayerModeration`, `Admin\PlayerCurrencyAdjustment` and the SDK's `Omniversal\PlayerStorage`. |
| `admincp/js/zenda-editor.js` (147 KB) and `admincp/css/components/admin-zenda-editor.css` | `admincp/js/player-manager.js` and `admincp/css/components/admin-players.css`. |
| `admincp/inc/zenda-editor.php` and the `player-manager.php`, `player-workspace.php`, `player-editor.php`, `player-balances.php` loaders | `admincp/inc/omnidragon-editor-workspace.php` and the `omnidragon-editor-*.php` files. |
| The SDK fixtures | `dev/tests/admin-player-storage.php` and the retained player fixtures. |

The retired code carried defects that the native path does not share: an
offline guard that fell open on a caught exception, hardcoded table and column
names, a snapshot secret derived from the encryption hash instead of a
server-held random secret, a hardcoded "offline systems reviewed" flag, an
unprovisioned journal table behind a live backup route, an item update that
destroyed the original cell bytes, and a rename that corrupted the class
mapping. Those are the reasons the old code was deleted instead of ported.

The capabilities the retired editor claimed and the native editor does not
provide are only these three:

| Retired capability | State |
| --- | --- |
| Inventory and warehouse item editing | **Provided.** The storage tab of the OmniDragon Editor, over the reviewed storage authority. |
| Character clear-PK | **Not provided.** The character control section covers PK penalties and access privileges, but not a clear-PK reset. |
| Backup history, export and restore | **Not provided.** The retired implementation was non-functional: its journal table was never provisioned in any installer, so the route could only fail. The native safety net is the compare-and-set plus the offline proof, which refuses a stale write rather than offering a rollback. |

## Testing

| Suite | Covers |
| --- | --- |
| `dev/tests/admin-players.php` | Editor transaction, permission, controller and modular UI checks. |
| `dev/tests/admin-player-hub.php` | Workspace rendering, routing, permissions and protected mutations. |
| `dev/tests/admin-player-storage.php` | The storage capability: role gate, CSRF, confirmation, retargeting, the serial compare-and-set, the authority's own refusal wording, the container readiness, and that the SDK gateway and the view own no SQL. |
| `dev/tests/universal-warehouse-container.php` | The account warehouse container: an ordinary MU warehouse table is matched, a schema without one never binds another table, the two warehouse containers never take each other's table, a declaration publishes a container the catalog cannot name, and an unpublished container reports what it rejected. |
| `dev/tests/admin-player-directory.php`, `admin-player-moderation.php`, `admin-player-balances.php`, `admin-player-currency.php` | Directory, moderation and economy. |
| `dev/tests/draft-player-directory.php`, `draft-player-editor.php` | The draft authority in force. |

Run them with `C:\xampp\php\php.exe dev/fast.php test admin-player`. The full
portable baseline is `C:\xampp\php\php.exe dev\verify.php`.

## Operational boundaries

The editor writes game state. Nothing in this document authorizes a live
operation: no request to the installed site, no live schema discovery, no
database migration and no provider call happens without explicit authorization.
The offline suites use synthetic fixtures and connect to no database.

`docs/OMNIDRAGON_STAGING.md` holds the isolation requirements and the
approval boundary for a staging environment. `docs/OMNIDRAGON_STORAGE_CONTRACT.md`
holds the storage contract in full.
