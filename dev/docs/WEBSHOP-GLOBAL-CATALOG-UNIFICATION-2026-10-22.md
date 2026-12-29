# Webshop / global catalog unification

## Ownership and behavior

* Global Commerce Core products own game identity, option bounds, additional-step
  limits and stack sizes. Global packages own membership and quantities.
* `ZendaWeb_core_listings`, channel `webshop`, owns price, stock, category,
  featured status and option-pricing overrides. The storefront, legacy service
  adapters, AdminCP channel editor, previews and checkout use these same rows.
* Existing storefront URLs, templates, delivery pipeline, serial capability
  checks and transaction ownership remain in place. `item_id` and `package_id`
  now identify a **Webshop listing**, not a global definition or legacy row.
* Webshop Catalog Items and Packages tabs link to the existing global editor.
  Definition writes through the retired Webshop methods/POST actions are rejected.
  Categories, settings, maker workbench and orders remain Webshop concerns.
* Remove a listing by disabling it. Re-enable/re-list the same target to retain
  its listing ID and lifetime sold count. Never delete/recreate to reset stock.
* New receipts carry `catalog_listing_id`; old immutable receipts remain untouched
  and retain their original legacy `reference_id` meaning.
* Maker purchases must resolve to a real enabled Webshop listing. Arbitrary draft
  previews are not authorization to purchase an unlisted item.

## Required rollout — NOT performed by this code change

1. Back up the website Commerce database and rehearse on an isolated copy. Stop
   all checkout, legacy catalog writers, global catalog writers and scheduled
   commerce jobs. Discard open pre-upgrade forms: legacy numeric IDs can collide
   with listing IDs, so do not accept stale checkout requests during cutover.
2. Apply the reviewed migrations using the existing Commerce Core Setup workflow.
   `006_webshop_catalog_unification.sql` is schema-only: product constraints,
   listing metadata, receipt marker and durable adoption mapping table. It never
   writes game tables or copies installed definitions.
3. On a deployment that has not applied the older migration 004 yet, review that
   migration separately before executing it: it contains historical automatic
   adoption, including ambiguous group/index package matching. Its checksum and
   source were deliberately not rewritten by this change. This new migration
   does not repair historical package members silently.
4. Produce the read-only inventory after schema installation:

   ```powershell
   & 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tools\webshop-catalog-adoption.php' --inventory
   ```

   Keep the output outside the web root. Review every `IMPORT`, `REVIEW_EXISTING`,
   `SOURCE_CHANGED` and `MAPPED` entry. The hash covers global and legacy catalog
   state, listings, counters and mappings; any change requires fresh review.
5. Resolve collisions explicitly. Example resolution JSON:

   ```json
   {
     "product:12": {"target_id": 27, "listing_id": 41},
     "package:8": 16
   }
   ```

   The first entry reuses the reviewed existing definition **and listing unchanged**:
   no legacy price, constraints, category or stock is silently copied over it.
   Compare and reconcile those differences deliberately before approving it.
   The second entry reuses the reviewed package and creates its missing listing.
   A legacy row with an existing listing requires explicit `listing_id`, even if
   migration 004 originally created it. Raw imported package vectors remain raw
   members; group/index equality never invents a canonical product reference.
6. Only after review, run the CLI with `--apply=THE_REVIEWED_HASH`,
   `--actor=ADMIN_ACCOUNT`, `--maintenance-confirmed` and optionally
   `--resolutions=ABSOLUTE_PATH_TO_REVIEWED_JSON`. The apply operation owns one
   transaction, takes locks, rechecks the hash, preserves source tables, records
   durable mappings and writes a mandatory audit entry. A repeated mapped import
   creates no new definition or listing. Changed mapped legacy sources are refused.
7. Dynamic-sum legacy package prices freeze at their currently calculated final
   amount in the global channel listing; future pricing is edited there. Review
   this intentional change before approving adoption. Newly imported listings
   retain sold counts, stock limits and release dates. Existing listings retain
   their own commercial terms when explicitly reused.
8. Rehearse browse, filters, categories, global edits, single/custom/package
   previews and checkout, disabled targets, sold-out stock, simultaneous checkout,
   idempotent replay, warehouse-fit failure and rollback on the isolated SQL copy.
   Verify both the AdminCP and public UI in a browser before resuming traffic.

## Verification boundary

Isolated PHP/JavaScript tests do not establish live SQL Server syntax/locking,
GameServer serial compatibility, payment-provider behavior or production safety.
No installed migration, adoption, charge or delivery was executed during this task.
The broader offline runner currently stops at the account-dashboard artwork
assertion in `C:\xampp\htdocs\dev\tests\account-dashboard.php`, outside this change.

## Final isolated results

* Commerce Core: 2,175 checks across 26 suites, including 49 unification checks.
* Webshop/multiwarehouse: 417; storefront rendering: 49; admin security: 86.
* VIP workspace: 208; runner safety: 156; backend fixtures: 106.
* Catalog editor/gallery JavaScript and all 16 checkout interaction checks passed.
* All 17 edited/created PHP files passed syntax lint; CLI help runs without
  booting installed configuration. No full offline-suite pass is claimed.