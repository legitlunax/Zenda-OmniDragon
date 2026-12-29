# The player profile, the inventories, the warehouses and the modules — 2026-10-30

**Slice:** the player-facing surfaces: the profile, the inventory it shows, the vaults and the module family.
**Status:** one authority, three doors — and the profile's inventory is now proved to come from the draft.

## 1. What was found

The player profile is the one place where a character, its equipment and its statistics meet. It was the
surface the whole migration started from — *"Your request could not be processed"* on the profile — and it was
still the least proved of the player-facing surfaces:

- the **profile reader** was proved against a draft (`dev/tests/draft-public-profiles.php`, 159 checks across
  six modes), but the **page** that uses it was not driven anywhere;
- the **inventory** the page shows is decoded by `backend()->services()->get('commerce.core')` — and that service
  *is* the SDK runtime the universal draft configures. Nothing proved that the equipment a visitor sees comes
  from the container the draft names;
- the **module family** — the API door to the same containers — was listed as a surface but never composed:
  the `Inventory & Warehouse` module reads through `omniversalSdk()->playerStorage()` and the `Commerce` module
  reads through `omniversalSdk()->itemCommerce()`, but no gate asserted it.

## 2. What changed

**The player profile page is driven end to end, in two modes.** The `dev/tests/player-profile-page.php` fixture
runs the real `modules/profile/player.php` and the real `templates/default/inc/character-profile-armory.php`
against a synthetic deployment. The modes run in separate processes, because one of them declares classes the
other must not:

| mode | the profile reader | what it proves |
| :--- | :--- | :--- |
| `synthetic` | a stub reader | the page, the armory and the inventory the SDK runtime serves |
| `draft` | **the real reader** (`includes/classes/class.profiles.php`) | the reader and the page, together, against the identifiers the activated draft publishes |
| `guild` | **the real reader**, reading a guild | the guild profile page, against the identifiers the activated draft publishes |

The `draft` mode is the one that closes the gap. It activates a draft whose catalog publishes its own
identifiers — `Draft_Heroes`, `DraftHero`, `DraftInventory`, `Draft_Status`, `DraftConnectStat` — and then
proves that the reader really used them:

| what | the proof |
| :--- | :--- |
| the page | it renders the character it was asked for, with its level and statistics |
| the armory | it renders the equipment it read from the character inventory |
| the reader | it read `FROM [Draft_Heroes] WHERE [DraftHero] = ?` — the draft's table and column, not the legacy ones |
| the inventory | it read `CONVERT(varchar(max),[DraftInventory],2)` — the draft's inventory column |
| the bytes | the inventory was read from the character container, not guessed |
| the layout | the inventory was decoded with the cell layout the **activated draft** carries (108 slots, 8x12, offset 12, 16 byte cells) |
| the codec | the inventory was decoded with the SDK codec, not a second implementation |

The mode needed the draft to be *published*, not merely stored: `(new AutoDraftRuntime($repository))->load()`
is what makes `Schema::reviewed()` resolve the draft's identifiers instead of the legacy constants. Without it
the reader would have addressed `[Character]`/`[Name]` — and the fixture proves it does not.

**The guild profile is now proved through its page too.** The `guild` mode drives `modules/profile/guild.php`
with the same real reader against a draft that publishes `Draft_Guilds`, `DraftGuildName`, `DraftGuildMark`,
`DraftGuildScore`, `DraftGuildMaster`, `DraftGuildNotice` and `Draft_GuildMembers`/`DraftMemberCharacter`. It
asserts that the page publishes the guild, its score, its notice and its master, that it read the guild table
and the member table the draft names, and that it reported no failure.

**The module family is now part of the gate.** The compatibility harness gained a phase, *"The player profile,
the inventories, the warehouses and the modules"*, which runs the profile fixture and asserts that:

- the `Inventory & Warehouse` module reads through the SDK storage gateway and serves the character inventory,
  the equipment, the warehouse and the extended warehouse — and stays read-only;
- the `Commerce` module reads through the SDK item commerce and serves the market listing and the purchase;
- the kernel composes the module family (System, Game, Storage, Commerce, Content, Site).

## 3. Why it matters

One authority, three doors:

| door | reads through |
| :--- | :--- |
| the player profile page | the SDK runtime the draft configures |
| the `Inventory & Warehouse` module | `omniversalSdk()->playerStorage()` |
| the `Commerce` module | `omniversalSdk()->itemCommerce()` |

A visitor looking at a profile, an API client reading `/me/warehouse` and a commerce surface moving an item
now have a provably single answer about the bytes, the cells and the codec.

## 4. The proof

- `dev/tests/player-profile-page.php` — **36 checks across three isolated modes** (the synthetic player page
  12, the real reader under a draft 16, the guild page 8); it is in the offline release gate.
- The compatibility gate gained a phase with the profile run and the module assertions: **294 checks**.
- Portable unit baseline: **8,791 checks / 166 isolated suites**.
- `dev/fast.php compat`: three SDK gates pass — independent composition **507**, surface compatibility **294**,
  entry point 4.
- `dev/verify.php` portable baseline: **passed**.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What is still open

1. **Profile/host authority removal** remains open.
2. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`; browser integration, live SQL
   Server credential login and deployment validation remain separate gates.
3. The **guild** profile is now proved through its page, but the *guild joining* action the page offers
   (`usercp/guilds`) is not proved the same way; it is a write path like the market one.
