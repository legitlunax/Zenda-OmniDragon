# Public armory and character exchange deployment

Routes: `/character/NAME/`, `/character-market/`. The existing profile URL also uses the shared armory. Default theme only; custom themes need the new partials/assets integrated before enabling these routes.

The market is a modular, server-rendered workspace: Characters on Sale is the default (`?tab=browse`), with separate Sell & Manage (`sell`), Activity (`history`), and How It Works (`guide`) views. Navigation and character selection work without JavaScript. Mutations redirect back to the appropriate workspace; purchase/inspection dialogs retain their existing progressive enhancement.

Public profile equipment reads use CommerceCore's configured codec and inventory layout, independent of universal capability-registry initialization. Only equipment cells are decoded for public profiles, so padded/unsupported bag areas cannot suppress otherwise valid equipment. Snapshot listings still validate the complete inventory and remain fail-closed. Shared public item presentation uses CommerceCore's item gateway and image fallback metadata; real serials and binary payloads are never rendered. Inventory visibility settings remain respected.

Redesign verification: focused synthetic armory, template, snapshot, market atomicity, shared-image and tooltip checks were run without installed bootstrap or SQL. Isolated Chrome fixture checks at 1440px and 390px confirmed no horizontal overflow, the default sales tab, floating item tooltips, purchase dialog/Escape behavior, and separate mobile seller/history/guide layouts. This does not certify real player inventory, authenticated purchases, native concurrency, or game-server locks. The broader offline runner stops at the account-dashboard artwork assertion; the public-profile suite also fails its ranking-instance assertion, outside this feature's changed sources.

The implementation uses the installed Bootstrap/custom CSS stack, not a new Tailwind dependency. Existing fantasy artwork is reused for the banner; class portraits supply the paperdoll silhouette. Bespoke Lorencia/Devias/Atlans class-banner artwork and unique empty-slot silhouettes have not been commissioned or generated. Public event records use supported ranking positions, rather than inventing unsupported kill counters.

## Database upgrade

Back up the website database. With the game and website market in maintenance, execute `C:\xampp\htdocs\install\sql\13 - WEBENGINE GIFTS AND CHARACTER MARKET.sql` against the configured **ZendaWeb** database. The script is additive/idempotent and retains the existing market ledger. No database migration is run from a GET request. Existing listings without snapshots can be cancelled, but cannot be purchased. Sellers must withdraw and re-list them.

New listings save server-read inventory hex, SHA-256 over the bytes, format/geometry metadata, and display stats in the same transaction as the existing character lock. Purchase checks inventory equality before any wallet adjustment. Hex is not encryption, and a hash does not itself prevent game-side changes.

## Required staging verification

The existing `CtlCode=1` lock is retained. Verify on the actual game server that this prevents character login, including reconnect/cached selection paths. Offline attack/store checks remain enabled. **Do not enable live sales if this lock is not enforced.** This implementation does not detach AccountCharacter slots or advertise a universal escrow guarantee. Test with two accounts and simultaneous attempts: listing, disconnect/reconnect, changed inventory, buy/buy, buy/cancel, failed wallet update and rollback. Confirm linked native character/master indexes remain correct.

Run universal schema detection before listing; unknown codecs/layouts are blocked. Modern equipment offsets remain profile-specific. The bag includes the complete decoded inventory, not the warehouse; 64 bag cells appear only on the corresponding layout. Unsupported event data is not fabricated. MEMB_STAT is labeled account status rather than proof that a particular character is active. Guild-free transfer policy and the existing account-owned currency stay in effect; character-owned Zen is not newly enabled.

## Validation

Profile equipment uses an eight-column MU-style paperdoll: wings/helm/helper above weapons and chest armor, with gloves, pants, boots and rings below. Extended equipment has a separate responsive grid rather than auto-flowing through the classic slots.

The installed market receives snapshot format metadata from CommerceCore's validated settings, not the optional universal discovery cache. Codec size, equipment offset, bag dimensions and physical slot count remain mandatory. Explicitly configured trailing reserved cells (for example the three Season 21 cells) must be empty; the full physical blob is still hashed and compared at purchase. Missing or malformed configured layouts fail closed. Standalone service fixtures without a format provider retain the registry path.

Run PHP lint on changed PHP files, then `dev/tests/character-armory.php`, `dev/tests/character-market-snapshots.php`, `dev/tests/character-exchange-ui.php`, and `dev/tests/character-market-profiles.php` for each supported fixture profile. Run `node dev/tests/item-market-ui.js` and syntax-check `templates/default/js/character-exchange.js`. These fixtures do not establish real SQL Server concurrency or game-server lock enforcement. Browser-check mobile layout, dialog keyboard navigation, tooltip clipping, and the active theme palette. The former `gift-market-ui.php` suite expects the removed embedded marketplace; use the standalone template suite for the new route. Purchase confirmation requires JavaScript, while inspection has an ordinary navigation fallback.