# Commerce Core Config Profiles

Open **AdminCP → Commerce Core → Config Profiles**. The two forms are independent; there is no combined load action. Existing owner/CSRF checks on the Commerce Core controller protect both forms. Explicit confirmation is required.

## Webshop

Select 97d, 99b, S1, S2, S3, S4 or S6, choose +11/+13/+15, 0–6 Excellent options, additional option in steps of 4, skill/luck/Ancient/Harmony/380 and 0–5 sockets, then load. The adapter must support the selected options and level. Era recommendations are not hard limits: modernized classic files can use higher limits only with a compatible adapter.

This loads the existing Webshop configuration vocabulary: feature switches, pagination, checkout throttling/idempotency, discounts, maker options and relative option pricing weights. Classic/S1 use 150% of default option weights, S2/S3 125%, S4/S6 100%; these are proposed economy defaults, not measured market prices. Currency balances, listing/package base prices, catalog definitions and stock are not changed. Activation, branding and delivery/offline policy are deliberately preserved.

**Maker limits apply only to the custom maker.** Fixed listings and workshop rewards retain their definitions. Profile loading is not a global game-server item cap and does not change server files.

## Workshop

Choose the era and Normal/Low Custom/Mid Custom/High Custom. There are no Workshop limit fields. Curated packs use existing crafting templates plus equipment upgrade recipes, with jewel/Zen costs, bounded chances, explicit failure behavior, exchanges/recycling/fusion at increasing complexity. These are custom web Workshop recipes, not a promise to reproduce vendor Chaos Machine behavior exactly.

An active deployed Item.txt catalog and active ZEN mapping are required. Every recipe is validated against adapter capabilities; required ingredient ranges must contain an item and fixed rewards must exist in the active catalog. Later seasons requiring extended item indexes are rejected on classic adapters. Missing items reject the complete pack, not a partial load. Review compatibility errors rather than guessing an alternative item ID.

Only reserved `cfgp_` codes are managed. Reload updates these IDs, disables obsolete managed recipes without deleting history, and preserves other recipes. A manual recipe using that namespace without the managed marker blocks loading. The repository owns one SQL transaction for the complete pack, including mandatory audit records; any failure rolls it all back. Neither loader changes Core activation, verified binary layouts, mappings or currency definitions. Workshop loading enables its recipe definitions but does not enable subsystems; if subsystems are already enabled, the loaded recipes become available immediately.

## Offline verification

From `C:\xampp\htdocs`:

```powershell
C:\xampp\php\php.exe dev/tests/commerce-config-profiles.php
C:\xampp\php\php.exe dev/tests/commerce-profile-persistence.php
C:\xampp\php\php.exe dev/tests/admin-workspace.php
C:\xampp\php\php.exe dev/fast.php test webshop,workshop,recipes
C:\xampp\php\php.exe dev/fast.php unit
```

New fixtures remain directly runnable; the fixed offline runner allowlist is not modified. They cover all era/complexity combinations and supported capability combinations, strict bounds, independent section writes, reload identity, manual recipe preservation, disabling obsolete managed entries, collision refusal and rollback on injected audit failure. No installed settings, live database or HTTP endpoints are used. Browser/live MSSQL verification requires a separately authorized test environment.