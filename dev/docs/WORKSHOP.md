# CommerceCore Workshop

The administrator recipe builder and the player page at `usercp/workshop/` use the same recipe engine. The Workshop requires the existing verified storage, economy and recipes subsystems, an active item catalog and the normal offline/grace-period checks. This feature adds no tables, installs no gameplay recipes and enables no subsystem. New administrator drafts start disabled.

## Configuring operations

Open **Commerce Core → Recipes → Workshop Recipes**. Define the ingredients, optional currency costs, outputs, chance and failure behavior. The optional `restrictions.workshop_type` is a display category; it never chooses special execution code or supplies prices, item IDs or rewards.

| Category | Recipe configuration |
| --- | --- |
| Upgrade | Copy an identified input and set options or increment level/additional option; add material ingredients and currency costs as desired. |
| Exchange | Match the traded item and define a new item output. |
| Crafting | Combine ingredient quantities, currency costs and weighted item reward pools. |
| Recycling | Match an inclusive item index/level/option range and return configured items or currency. |
| Fusion | Copy the main input and merge selected fields from identified donor inputs. Matching item types can be required. |
| Evolution | Copy an input and set the destination item group/index, preserving its other canonical stats. |

Existing exact-item crafting recipes continue to work. Rates remain basis points (`10000 = 100%`); windows, class/level/usage restrictions, bonuses and failure rules retain their existing meanings. Costs apply to an executed attempt, including a failed attempt. Currency rewards and item rewards are success outputs. Quantities are fixed per attempt; there is no arbitrary formula evaluator or item-value conversion.

## Ingredient rules

Every ingredient requires `group` and either `index` or both `min_index` and `max_index` (inclusive). Exact indexes and ranges cannot be mixed. Keep separate components for different item groups. Existing `quantity`, `min_level`, `max_level`, `skill`, `luck`, `min_additional`, `excellent_mask`, `bonus_bps` and failure overrides remain available; `max_additional` bounds recyclable options. Optional `excellent` matches an exact mask: `0` excludes all excellent items. The existing `excellent_mask` instead requires particular bits; a zero required mask allows any excellent options.

Give a component a unique `id` when an output needs its stats. IDs start with a letter and contain up to 30 letters, numbers, underscores or hyphens. A referenced source or donor must have quantity one. On the player page the player explicitly binds these roles to selected warehouse items; the server verifies the role, item conditions and distinct selections. The input order never overrides a player's main-item selection.

## Output rules

Every `REWARD` component selects exactly one output mode:

- `item`: a configured new item, with the existing optional bounded `generation` ranges.
- `source`: an ingredient ID whose canonical stats are copied. Optional `set`, `increment`, `add_options` and `merge` describe changes.
- `currency`: `{ "code": "YOUR_CURRENCY", "amount": 1 }`, using an active configured currency mapping. `quantity` multiplies this amount; character-owned currencies use the chosen owned character.

All modes retain `pool`, `weight` and `quantity`. Each pool independently selects one weighted alternative. Inherited item outputs require quantity one; the same input cannot produce copies in separate pools. Different alternatives in the same pool can use the same input. Item outputs always receive a fresh server serial. Failure returns and unused optional ingredients retain their original serials. Binary data and serials cannot be supplied as transformations.

For inherited items:

- `set` explicitly replaces canonical properties, such as `luck`, `excellent`, `group` or `index`.
- `increment` adds a positive amount to `level`, `additional` or `durability`. An over-limit result is rejected; values are never silently clamped.
- `add_options` adds excellent-mask bits or boolean skill/luck/380 flags without removing existing options. For example, `"add_options": {"excellent": 4}` combines that bit with the input's existing excellent mask.
- `merge` identifies `sources`, an optional `same_item` boolean (defaults to true), and explicit field policies. Unspecified fields retain the main input's value.

Supported merge policies are `max` for level/durability/additional, `or` for skill/luck/excellent/380 option, and `compatible` for ancient/harmony/sockets. Socket compatibility is checked per position; empty positions can inherit donor values. Different nonempty ancient, harmony or socket values reject the attempt because one item cannot represent both. Choose every relevant field when configuring a fusion intended to preserve the full compatible union of stats. Numeric levels/options use the higher value; they are not added together.

Transforms apply in this order: copy main input, merge donors, apply explicit replacements, apply increments, add option bits/flags. All possible inherited outputs are checked against emulator bounds before the probability roll, including unselected alternatives. The active catalog also validates deliverable item identities. Unsupported opaque vendor layouts remain read-only.

## Player recipe book and workbench

The default `usercp/workshop/` page opens the **Recipes** tab. Its searchable item cards show configured outputs, ingredient requirements, costs and chance. Opening a recipe goes directly to `?tab=workbench&recipe=ID`. The **Workbench** tab retains the last selected recipe and shows the latest recorded result even if that recipe is later disabled. Native links and forms remain usable without JavaScript.

The Workbench shows a coordinate grid of the main warehouse, selected ingredient cards, deliberate source/donor assignments, possible outputs and the mix controls. Recipe, warehouse, selected and result cards use the existing Player Item Market/warehouse MU tooltip appearance: dark cyan-framed panels, centered stat lines, quality-colored names, blue options, green excellent options and gold serials. Hover and keyboard focus show stat tooltips; tapping/clicking pins details for touch and scrolling. These include every canonical option, including ancient, harmony, 380, excellent bits, sockets and serials. Without JavaScript, a separate inline warehouse inspector keeps full item details outside the scrolling grid. Ranged requirements and inherited/random outputs show conditions or ranges instead of invented actual stats.

All Workshop ingredient escrow must come from the main warehouse, and every crafted item and returned ingredient targets that warehouse. The character selection supplies eligibility and configured currency ownership; it never selects an inventory for crafting. The generic legacy recipe API is unchanged for callers outside the Workshop.

## Player execution and recovery

The player selects a recipe, an owned character and warehouse items, assigns any main/donor roles, reviews costs/chance/failure behavior, and submits a CSRF-protected attempt. The warehouse selection, escrow reservation, balance debit, outcome and delivery records commit together on the existing CommerceCore connection. A validation or persistence failure rolls back the staged items and charges. Transactions are serialized by the existing account lock; native CAS and offline gates still apply.

The request key freezes recipe, character, selected slots and role bindings. Repeating the same request reuses its recorded outcome; changing those values under that key is rejected. Session forms, pending attempts and displayed receipts are scoped to the authenticated account. An uncertain submission keeps its original key and frozen payload, including if a subsequent retry is blocked by a domain gate. The separate recovery form remains usable when original items or the recipe are no longer displayed. Replaying an old completed form restores that form's receipt without executing it again.

Before any random roll, warehouse capacity is checked under the owning account transaction. It includes space freed by the selected ingredients, exact original anchors for failure/optional returns and conservative rectangles for every possible reward pool. Fragmented empty cells cannot substitute for a contiguous item rectangle. A space rejection rolls back all escrow and charges, and cannot reveal a favorable or unfavorable roll. Conservative maximum dimensions/quantities may require more free space than a single concrete reward. New mixes wait until existing queued warehouse items have been received.

Output anchors, item bytes and serials are frozen in the existing delivery payload. Delivery occurs through the existing outbox after the outcome commits. If a different item occupies a planned anchor later, delivery waits instead of overwriting or relocating items. Retrying keeps the same outcome and serial and never charges again. Missing or malformed disconnect timing fails the offline gate. Administrator outbox recovery remains available.

The results panel reads the owned transaction and its frozen delivery entries, including already delivered entries. It displays the actual rolled items, currency rewards and returned ingredients once, with full hover stats and individual delivery statuses. Queued items are identified as awaiting delivery; dead-letter entries request administrator review rather than presenting a futile player retry. Results do not come from the current recipe or a later warehouse snapshot.

The page is linked from Player Market; its route also works directly. It uses the default template assets with a default-view fallback for other themes. Installed account-menu configuration is not changed automatically.

## Verification boundary

Use `tests/CommerceCore/run.php --workshop` for the five reviewed adapter/recipe/Workshop suites and the focused page/builder fixtures for controller, form and browser verification. Running without that flag retains the full CommerceCore suite selection. Run `workspace.ps1 check` from `C:\xampp\htdocs` for the offline baseline. These checks do not certify live MSSQL behavior, a deployment codec or a server's serial allocator. SQL integration requires a separately designated non-production environment and synthetic accounts. No live schema migration, recipe activation, player operation or publication is part of this change.

Redesign verification on 2026-10-16: **418** isolated adapter/recipe/Workshop checks across five focused suites, **104** player controller/view checks and **40** player JavaScript checks passed. Existing administrator checks also passed (**98** controller/view and **39** recipe editor interactions). All twenty changed/new PHP files passed PHP 7.4.33 syntax; production JavaScript syntax passed. The offline workspace baseline passed **36 PHP + 12 JavaScript** suites and **14** release checks. New focused fixtures remain separate from that baseline.

The broader CommerceCore run currently stops at the unrelated `AutoConfigurationTest.php` assertion expecting the database name `MuOnline(MuDevsS21)` to infer the `mudevs` profile. Autodetection logic was not changed for this redesign; the focused Workshop selection and offline workspace baseline pass independently. This is not a full CommerceCore aggregate pass.

Browser verification serves only standalone synthetic HTML from an owned temporary directory. Recipe browser, ready workbench, empty, queued, recovery and administrator-review states fit **390 / 768 / 1366** pixel widths with no horizontal overflow, unlabeled controls or duplicate IDs. Native recipe links open the exact workbench; main/donor selection creates one staged card per item. Hover, keyboard focus after automatic scrolling, pinned mobile inspection and the no-JavaScript inline inspector show complete stats within the viewport. Duplicate item roles block submission. The static preview server is stopped after verification.

MU tooltip alignment follow-up: the **104** player view checks, **40** JavaScript checks, PHP 7.4 syntax and offline workspace baseline passed. Browser checks confirmed matching market frame, alignment and option/serial colors, plus viewport fit for recipe, warehouse and result tooltips at all three widths. Touch pinning, Escape and the no-JavaScript inline inspector retained complete stats without horizontal overflow. This follow-up changes presentation only.

From the private website root:

```powershell
& C:\xampp\php\php.exe tests/CommerceCore/run.php --workshop
& C:\xampp\php\php.exe dev/tests/admin-workspace.php
& C:\xampp\php\php.exe dev/tests/workshop-page.php
node dev/tests/recipe-builder.js
node dev/tests/workshop-ui.js
```

The two PHP view fixtures provide `--preview workshop` (administrator) and `--preview browser|ready|empty|queued|recover|review` (player). These print self-contained HTML to stdout, block network access and form submission with CSP, and never execute installed CMS requests. The browser preview contains six synthetic demonstration cards only in that fixture; it does not install recipes.
