# One table set, two readers, one answer — 2026-10-30

**Slice:** the player warehouse page and the OmniDragon Editor, reading the same vault.
**Status:** they are two readers on purpose, and they are proven to agree.

## 1. What was found

The player warehouse page reads a container through the **commerce container**
(`MssqlStorageContainer` → the reviewed contract's mapping). The OmniDragon Editor reads the same container
through the **SDK storage engine** (`UniversalStorageEngine` → the published mapping). That was reported as
"two authorities over one table set" — and it was worth taking seriously, because a disagreement between them
would put an item's bytes in a cell the other reader never sees.

It turned out, on inspection, that the two readers are **not** redundant, and merging them would have been
wrong:

- the **player's** reader applies the *extension entitlement* and the *vault lock*. It must not show a player
  the cells their entitlement does not cover;
- the **administrator's** reader shows the *physical* container, because an administrator has to be able to see
  what is really in the column.

So the readers stay two. What has to be true is that they **agree**: the same row, the same bytes, the same
cells, the same items. That was never proven — the compatibility gate drove the warehouse page against an empty
database, and it did not drive the page at all before this slice.

## 2. What changed

**The whole commerce surface set is now in the gate.** The compatibility harness drives every commerce page
through the real SDK container:

| surface | module |
| :--- | :--- |
| Webshop | `modules/usercp/webshop.php` |
| Player Item Market | `modules/usercp/itemmarket.php` |
| Workshop | `modules/usercp/workshop.php` |
| Player warehouse | `modules/usercp/warehouse.php` |
| VIP store | `modules/usercp/vipshop.php` |
| Vote shop | `modules/usercp/voteshop.php` |
| Gift codes | `modules/usercp/giftcode.php` |
| Lottery | `modules/lottery.php` |
| Character market | `modules/character-market.php` |

Each one has to answer without an unhandled failure, and no page may show a driver message to the player.

**That found a real defect.** The gift-code page threw `DomainException('Gift code redemption is disabled.')`
at the top level when the feature is switched off — an unhandled exception on an ordinary page view, where the
lottery page (the sibling surface) reports an unavailable draw and stays open. The page now reads the state the
way the lottery page does: it says that redemption is unavailable, it does not offer a form that cannot work,
and it never shows the player a stack trace. A feature that is switched off is a state of the deployment, not
a failure.

**The agreement is now proven on a populated vault.** `dev/tests/storage-reader-agreement.php` builds a real
warehouse — 120 sixteen byte cells with a Dark Knight sword in cell 5 and a shield in cell 40, encoded by the
SDK codec itself — and reads it through **both** readers:

- the commerce reader (`MssqlStorageContainer::read()`), decoded with the commerce runtime's own codec
  instance;
- the SDK reader (`UniversalStorageEngine::getAccountWarehouse()`), decoded with the SDK codec framework.

The fixture then proves, on the same row:

| what | the proof |
| :--- | :--- |
| the bytes | both readers return the identical blob |
| the row | both address `[Vaults].[Items]` for the same account |
| the grid | 120 slots, 8x15, offset 0, 16 byte cells — declared by the contract, measured by the authority |
| the cells | both find exactly cells 5 and 40 |
| the items | both decode the same group, index, level and serial, and hold the same bytes |

The fixture **refuses the legacy package itself** — it loads the SDK on its own terms and throws on any
historical class — so the agreement it proves cannot lean on a legacy class.

## 3. Why the two readers already agree

Three earlier slices made the agreement structural rather than accidental:

- the **geometry** is the authority's measurement (`PublishedContainerGeometry`), and the commerce container
  refuses to open while the contract contradicts it (`MssqlStorageContainer::assertPublishedGeometry()`);
- the **codec** is the draft's published item format, read by both sides;
- the **offline proof** is one rule (`OfflineProof`), so both sides authorize a write the same way.

What this slice adds is the end-to-end proof that the two readers, given one contract, do in fact return the
same vault.

## 4. The proof

- `dev/tests/storage-reader-agreement.php` — **25 checks**: the legacy package is refused, the vault is built
  with the SDK codec, the commerce reader returns the bytes and the declared layout, the SDK reader returns the
  same bytes and the measured geometry, both find the same occupied cells, both decode the same item with the
  same bytes in each cell, and both address the contracted table and column.
- The compatibility gate gained a phase, **"One table set, two readers, one answer"**
  (`dev/fast.php compat`), which runs the fixture and proves that neither reader carries a mapping of its own.
- The **whole commerce surface set** joined the wiring phase of the gate: the Webshop, the Item Market, the
  Workshop, the player warehouse, the VIP store, the vote shop, the gift codes, the lottery and the character
  market.
- The fixture entered the offline release gate; the runner plan stays explicit.
- Portable unit baseline: **8,791 checks / 166 isolated suites**.
- `dev/fast.php compat`: three SDK gates pass — independent composition **498**, surface compatibility **268**
  (was 253), entry point 4.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What is still open

1. **Profile/host authority removal** remains open.
2. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`; browser integration, live SQL
   Server credential login and deployment validation remain separate gates.
3. The readers agree on the vault; the *money* column, the escrow and the vault lock are still read by the
   commerce reader alone, because the SDK engine does not own the commerce money path.

## 6. A leftover from the retired setup

Driving the whole surface set also surfaced a leftover from the commerce-setup retirement: the fixture
`dev/tests/commerce-easy-setup.php` asserted the *old* behaviour — that the Commerce Core administration
detects, migrates, validates and activates a commerce configuration by itself. That action has refused since
the draft took the work over, so the fixture was proving something that must never happen again. It was
**retired** and replaced by `dev/tests/commerce-setup-retired.php`, which proves the refusal and its guidance:
the four setup actions refuse, name the draft that owns the work, and state that Commerce Core does not
configure commerce by itself. The replacement entered the offline release gate, and `dev/fast.php test commerce`
is green again — 21 targeted suites.

