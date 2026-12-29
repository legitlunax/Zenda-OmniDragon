# Player manager presentation

Requested 2026-10-10: compact, modular administration with all account fields on one tab and all character fields on one tab. This is a separately requested UI change after the refactoring engagement closed.

Consolidated 2026-10-29: the parallel SDK editor was retired and the workspace became the single OmniDragon Editor authority. See `docs/OMNIDRAGON_EDITOR.md`.

## Responsibilities

| Source | Responsibility |
| --- | --- |
| `admincp/inc/player-entry.php` | The guarded entry point and the table that maps every old module URL onto a view of this workspace. |
| `admincp/inc/omnidragon-editor-workspace.php` | The workspace wrapper. `#legacy-player-manager` is a retained bookmark anchor that delegates to `#omnidragon-editor-operations` and owns nothing. |
| `admincp/inc/omnidragon-editor-controller.php` | Selection and ownership checks, old-section URL normalization, tab-specific save allowlists, save/audit coordination, and the storage mutations. |
| `admincp/inc/omnidragon-editor-operations.php` | Tool navigation, search, directory results and existing moderation routing. Selected-player search uses native expandable details. |
| `admincp/inc/omnidragon-editor-forms.php` | Section catalog, player heading/picker, tab navigation, module cards, roster and native section forms. Missing section data is localized to its module. |
| `admincp/inc/omnidragon-editor-inventory.php` | Storage containers and their insert, move and remove forms. |
| `admincp/inc/omnidragon-editor-balances.php` | Currency adjustment and its history. |
| `admincp/css/components/admin-players.css` | Compact controls, directory tables, storage tables and responsive one/two/three-column module layout. |
| `admincp/js/player-manager.js` | Per-module unsaved state and discard protection when saving another module, searching or changing characters. No storage or transports. |
| `includes/backend/src/Admin/PlayerEditor.php` | Native-section schema discovery, version snapshots, offline/ownership policies, validation and transaction persistence. Configured currencies delegate to the shared backend wallet. |
| `includes/backend/src/Omniversal/PlayerStorage.php` | The SDK's player storage gateway: the container vocabulary, the refusal wording and the container readiness. The editor asks the SDK, so the editor and the player pages cannot disagree about a container. It owns no SQL, no codec, no geometry and no packing rule. |
| `includes/backend/src/Database/Universal/UniversalStorageEngine.php` | The reviewed storage authority: published mapping, capability registry, codec framework, geometry, 2D packing, the offline proof and the compare-and-set. |
| `includes/backend/src/Commerce/CreditCurrencies.php` | Authoritative configured-currency catalog, owner resolution, balance snapshots and destination metadata. Locked snapshots require the caller's transaction and refresh the definition. |
| `includes/backend/src/Kernel.php` (`admin.player_editor`, `omniversal.sdk`) | Composes the editor and the wallet, and publishes player storage as an SDK gateway. No additional connection is opened for wallet reads. |

Account modules include details, access, password, VIP, native coins and account-owned configured currencies. Character modules include identity, progression, stats, master progression, location, control and character-owned configured currencies. A Character tab without a selected character displays the roster. Legacy account/security/VIP/coins/roster links normalize to Account; legacy identity/progression/stats/master/location/control links normalize to Character. Search view and query remain in navigation/form actions.

The Storage tab is a third tab of the same editor. It is offered only to the roles that `AdminPolicy` allows to write storage, and it presents the character inventory and equipment plus the account warehouse and extended warehouse.

Each module posts only its own values and version. Form actions return to the correct section anchor. Completed saves mark the module; renaming refreshes every form target to the new character. Account groups cannot be submitted through the Character tab and character groups cannot be submitted through Account. The UI does not combine section mutations or change the backend transaction boundaries.

Permissions, confirmations, CSRF, offline checks, class-change restrictions, rename references, exact numeric limits, stale-record rejection, balances and moderation policies remain enforced by the existing backend. JavaScript adds interaction feedback; all fields and native save forms remain visible and functional without it.

Currency integration follow-up, 2026-10-10: website-currency modules now use `CreditCurrencies::catalog`, `balanceSnapshot` and `inspect` instead of an independent catalog/owner/amount implementation. Reads return the backend's current amount; absent wallets display zero and do not offer creation through the editor. Saves refresh and lock the selected definition and owner balance inside the existing editor transaction. The version includes the destination and field limits, so a remapped currency or changed amount requires a reload. Username, numeric ID, unique email and owned-character destinations use the backend's existing checks; duplicate wallet owners and unsupported balance types fail safely. Native coins and other section persistence are unchanged.

## Verification

The currency follow-up passed `admin-players` **262**, the other five targeted player fixtures **423** combined, and `admin-player-editor-ui.js` **14**. Added cases cover backend catalog/balance agreement, fresh reads, locked definition changes, stale forms, ambiguous ownership, missing wallets and exact bigint limits. Gift/market shared-wallet regressions passed **108/108/115** in X-Team/IGCN S21/MUDevs S21 modes. All **34 PHP + 12 JS** reviewed offline suites passed. No installed database or player mutation was used for this follow-up.

The six targeted PHP fixtures passed 665 checks: `admin-players` 242, `admin-player-hub` 170, `admin-player-directory` 43, `admin-player-moderation` 85, `admin-player-balances` 51 and `admin-player-currency` 74. The JS interaction fixture passed 14 checks. All 32 existing offline PHP suites and changed PHP/JS syntax checks passed. Targeted player fixtures remain separate from the runner allowlist.

Browser checks used exported synthetic HTML, actual local CSS/JS, and blocked non-file requests. Both editors were checked at 375, 768, 1280 and 1600 pixels with no horizontal overflow or fields outside the viewport. Mobile rendering with JavaScript disabled retained all six modules and their forms. Actual clicks verified that canceling Save or Open Character retained edits in both modules and cleared the submitting state. Installed HTTP routes, scheduler, production accounts and live database writes were not exercised.
