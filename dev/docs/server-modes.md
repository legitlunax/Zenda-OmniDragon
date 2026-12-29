# Server Mode and database mappings

Open **AdminCP → Backend → Server Mode** to choose an adapter, edit its table and column mappings, or prepare a named profile for a different game server. This replaces the Game server files control previously shown in Website Settings.

SPK is now a built-in default based on the selected SPK5.2 schema. Its native short Coin columns, account VIP, five slots and thresholded dense Gens ranking are described in [SPK_PROFILE](../../docs/SPK_PROFILE.md). It is available as a profile and as a base for drafts; adding it does not activate it or install website ledgers.

## Save, check, and activate

### MSPRO v17 Season 6

`MSPRO v17 Season 6` is available as an editable preparation profile with the X-Team / MuEmu behavior base. This is a mapping starting point, not a certification of vendor password, inventory or game rules. Existing saved `mspro` profiles retain their mappings. The vendor's [database object list](https://wiki.muserverpro.com/?id=126) identifies the standard MU account/character/master/warehouse tables, but does not establish all required columns or storage behavior.

For the user's database named `MSPro`, choose that game database in Connection Settings; use the same target for accounts when both live there. Database names stay in connection settings: mapping fields use `Character`, `MEMB_INFO`, `Name`, etc., without `MSPro.dbo.` or brackets. Detect a draft using the compatible base, review the actual choices, save, check and activate separately. Browser, API and payment boot paths use the same committed mapping loader. No installed connection or active profile is changed by adding this preparation profile.

Discovery now skips catalog rows outside supported bare `dbo` identifiers and reports the skipped column count. Unrelated extension objects with spaces, punctuation, qualified names or other schemas no longer abort the entire draft/universal inspection. Names are never stripped, rewritten or turned into SQL. If a required field is skipped, it remains missing and cannot pass normal checks. Malformed metadata, duplicate supported fields and unsafe submitted mapping values still fail. Universal mapping reports retain the same warnings.

Read-only inspection of the user-designated `MSPro` database on 2026-10-16 found 72 tables and 494 columns. All 23 rejected identifiers were numeric column names in `XTR_JewelStore` (for example `7181`); no required website mappings depend on them. The retained sanitized `dev/fixtures/mspro-v17-schema.json` verifies complete automatic X-Team-based discovery, exact saved mapping/type checks and universal inspection. It includes no player rows, credentials, defaults or procedure definitions. No installed settings, game data or SQL schema were changed and no profile was activated. Metadata matching establishes schema compatibility; native game mutations, password encoding and item behavior were not integration-tested.

Verification: 120 draft-discovery, 166 AdminCP, 228 Server Mode/loader and 63 universal-database checks passed. The copied installer fixtures explicitly include the shared catalog filter; their actual request suites passed 104 standard and 45 Kayito wizard checks. `workspace.ps1 check` passed all 37 PHP and 12 JavaScript offline suites plus 14 release version/lock checks. Changed PHP files passed PHP 7.4 syntax checks.

### Custom Draft Creator

In **AdminCP → Backend & API → Server Mode**, the owner can enter a new profile ID and display name, then choose **Detect draft**. Leave the base on automatic detection or choose a reviewed adapter explicitly. The creator reads `dbo` catalog metadata from the currently configured account and game connections once each; it does not read player rows, execute game procedures, install SQL, save configuration or select an active profile.

One detector learns table and column aliases from the trusted mapping catalogs of all registered editable adapters. It prefers the selected adapter's exact names, preserves the database's actual spelling and accepts uniquely identifiable renamed tables with at least three matching fields and 60% field coverage. Unknown column meanings, competing aliases and equally plausible tables require manual correction. The comparison shows scores and mapping coverage, with separate missing and ambiguous field labels. A score expresses mapping evidence, not a percentage or a guarantee of game compatibility. Close adapter scores or insufficient evidence require an explicit base choice.

Every required mapping now includes SQL type/length evidence and compatible choices from its owning database. Known storage families exclude incompatible name matches: text character slots cannot become numeric character indexes, numeric balances cannot become text fields, and inventories/skills require binary storage when the type is known. A unique compatible semantic alias can replace an incompatible default. Choices based only on matching SQL types are labeled for meaning review and are never selected automatically. Unknown or user-defined types remain explicitly unknown. Table choices show matching-field coverage; unresolved fields keep their defaults and show why review is needed.

The preview provides native table/column selectors with incompatible alternatives disabled. Choices save through the existing inactive-draft form; changing a table requires reviewing its column choices. Database checking and fresh activation now reject known storage-family mismatches against the exact saved mapping, without silently choosing another table or column. Password formats and native game behavior still have their own checks.

**Save detected draft** uses the existing revision-locked draft save. Review unresolved defaults in the editor, check the database and activate separately. The base still owns password, inventory, class, ownership and capability behavior; schema metadata cannot invent an implementation for an unknown emulator. Currency and VIP destinations retain their separate configuration. No new vendor profile is needed for compatible table/column variations. Other schemas, split routing beyond the existing logical connections and new game behavior still need a reviewed adapter change. To inspect a different loaded database in the AdminCP creator, select its target in Connection Settings first.

The [reusable installer](../../install/README.md) uses the same detector by default instead of a required server scheme selector. It supports a shared database or separate game/account databases on the configured SQL instance, inspects each distinct handle once and never borrows missing tables from another database. Candidate mappings stay in the setup session until the final reviewed save, with fresh exact-name/type checks before subsequent setup writes. Compatible committed profiles and pending draft edits are retained; changed custom mappings get a separate generated record. Native Kayito's pending website account addon remains an explicit schema step, with full validation after installation.

The developer-only `php dev/tools/server-mode-schema.php` prints help without connecting. Explicit `--inspect` inventories accessible online user databases through system catalogs and writes a schema-only, ignored `dev/artifacts/server-mode-schema-review.json`; optional `--database=NAME` limits the inventory. It never boots the CMS or reads player rows/procedure definitions. The 2026-10-16 read-only inventory covered seven databases, 638 tables, four views and 4,890 columns. Running draft discovery against that snapshot suggested MUDevs-like mappings for `MuOnline`, X-Team-like mappings for `MuOnline31`/`MuOnline97D`, Kayito-like mappings for `MuOnline97`/`MuOnline97k`, and SPK for `SPK`; `BattleCore` had insufficient evidence. These are mapping suggestions, not vendor/season certification. No installed configuration or database schema was changed or activated.

The shipped IGCN, X-Team/MuEmu/Louis, and Custom adapters retain their existing mappings. A saved draft does not change the live website, API, or payment callbacks. Edit the draft, save it, and run the database check to see which configured tables or columns are missing. Activation repeats the check before committing the draft and selecting that profile.

The database check reads SQL Server metadata only. It checks that each configured table and column exists in the `dbo` schema on its expected logical connection. It does not create or alter game tables, credit balances, VIP memberships, or account rows. Table names and column names must be bare SQL identifiers containing letters, digits, or underscores, starting with a letter or underscore. The maximum length is 128 characters. Schema qualifiers, database names, bracket expressions, and SQL fragments are rejected. Different fields within a mapping group must use different physical columns.

Profile names, notes, draft mappings, and committed mappings are stored in `includes/config/webengine.json` under `server_modes.profiles`. The existing `server_files` value identifies the active profile. Writes use the configuration repository's lock and atomic replacement. Revision checks prevent an older AdminCP form from overwriting a newer Server Mode change. There is a limit of 32 saved profile records.

Committed mappings are loaded consistently by the browser, versioned API, and payment callback boot paths through `Game\ServerModes::load()`. PHP constants apply for the lifetime of a request, so activation takes effect on subsequent requests. The loader refuses incompatible mapping changes within the same request.

## Delete custom drafts

Select a saved custom profile that has never been activated to see the red **Delete draft** control. Confirm the checkbox and submit it to remove that profile's saved record. The workspace returns to the active profile, and the deleted draft disappears from the profile list. Deleting a draft also frees one of the 32 saved-profile slots.

Built-in defaults (including SPK and both Season 21 adapters), deployment-registered adapters, preparation templates, the active profile and previously activated custom profiles are protected in the backend. Saved overrides do not make a default profile deletable. Only the website owner can submit deletion, using the existing authenticated POST and CSRF guards. The service checks the submitted revision while holding the configuration lock and removes only the selected record; it preserves other profiles and settings. Stale and repeated deletions are rejected. Successful deletion is audited with the actor and profile ID, without mapping values. This operation does not resolve a database connection or change game data.

## Preparing MUDevs S21 and IGCN S21

MUDevs S21 and IGCN S21 are preparation profiles. Their initial bases are X-Team and IGCN respectively; these are starting points for editing, not verified vendor schemas or claims of complete Season 21 support. Profiles remain drafts until their mappings pass the database check and an owner activates them.

Before using a new vendor or season, verify account identifiers, password storage and hashing, character/account slot behavior, inventory encoding and item formats, character classes, master-level behavior, and the installed modules' queries against that server's documented schema. Metadata presence alone cannot establish these behaviors or validate data types. `server_files_season`, used by legacy item parsing, is separate from the public season label and table mapping profile.

Credit currency and VIP reward mappings are configured separately through the existing currency and VIP settings. Server Mode does not overwrite these configurations or rewrite purchased reward bindings. Verify them explicitly when preparing another game-server deployment.

## Registering a deployed adapter

Trusted deployment adapters remain registered in `includes/config/backend.json` under `game_profiles`:

```json
{
  "game_profiles": {
    "verified-vendor-s21": {
      "name": "Verified vendor Season 21",
      "file": "verified-vendor-s21.tables.php"
    }
  }
}
```

The PHP mapping file must already exist inside `includes/config`. AdminCP does not upload PHP, generate executable adapter code, or accept a path from a submitted form.

To make the adapter editable in Server Mode, use the guarded helper from the shipped mapping files and literal calls in this form:

```php
if (!function_exists('webengine_define_game_mapping')) {
    function webengine_define_game_mapping(string $name, string $value): void {
        if (!defined($name)) define($name, $value);
    }
}

webengine_define_game_mapping('_TBL_CHR_', 'Character');
webengine_define_game_mapping('_CLMN_CHR_NAME_', 'Name');
webengine_define_game_mapping('_CLMN_CHR_ACCID_', 'AccountID');
```

Put each table definition before the columns belonging to it. Keep one literal helper call per line using single-quoted identifier values and a trailing semicolon. The catalog reads these declarations without executing submitted mappings. Every exposed constant must correspond to behavior implemented by its consuming services; defining additional constants does not implement a feature by itself. Continue supplying the adapter's `$custom` character classes, map names, and other presentation data as appropriate.

The current catalog routes accounts, online status, legacy credits, and connection history to `Me_MuOnline`; most game tables use `MuOnline`. Legacy VIP on `MEMB_INFO` also uses `Me_MuOnline`. These routes reflect the existing services and are not independently editable per table. Qualified schemas, cross-database tables, new identifier semantics, or a different routing model require a trusted adapter/service change and regression tests.

Adapters using ordinary `define()` calls remain trusted deployment code but have no editable mapping catalog. Owners may select these already registered adapters through their deployment selection control; that action does not claim a catalog metadata check. Converting their declarations to the helper exposes the supported fields for draft editing and metadata checks. The loader retains the legacy global `$config`, `$webengine`, and `$lang` variables for trusted mapping files and returns their `$custom` data.

Owner authorization, the existing AdminCP password confirmation, and CSRF protection apply to Server Mode changes. Audit records identify actions and actors without logging entire configuration submissions.
