# The commerce surfaces are closed again — 2026-10-30

**Slice:** why the Webshop, the Player Item Market, the Workshop and the Zenda Editor stopped working on the live site.
**Status:** three causes found, all fixed, and the recovery is four clicks in the AdminCP.

## 1. What was actually broken

The installed configuration answered three questions wrongly, and each of them closes a commerce surface.

**a. The enable switch lived where nobody could reach it.** `CommerceGatewayFactory::settings()` took the
commerce `enabled` flag from the *legacy* Commerce Core settings, and the AdminCP screens that used to write
those settings were retired when the draft took the work over. The stored value is `false`, so the runtime
closed the Webshop, the Item Market and the Workshop — and the owner had no control to open them. The draft
owns everything else about commerce; this one switch was left behind, and a switch nobody can reach is a switch
that closes commerce forever.

**b. The contract described a vault the deployment does not have.** The activated contract declares the
extended vault as **120 cells in an 8x15 grid**; the deployment measures **240 cells in an 8x30 grid**
(`column_bytes` 3840). The storage container refuses to open while the contract and the measurement disagree —
which is the correct refusal, because a slot index that means two different cells is how an item gets lost. But
it means *every* commerce surface that opens a vault refused to open.

**c. The reviewed contract could not be re-prepared.** Even after a re-import, the candidate reset the two
approvals the owner had already reviewed, so the writes would have been refused for a different reason.

## 2. What changed

**The draft owns the enable switch.** The runtime takes `enabled` from the activated contract, and the legacy
settings may only fill a gap the draft does not answer. The draft is the only authority that configures
commerce *and* the only place the owner can reach it.

**The owner can now switch it on.** The OmniDragon SDK page gained a **commerce switches** card next to the
commerce mode card: *Enable commerce*, *Storage and economy operations*, *Workshop recipes*. It writes into the
staged draft **and** the active contract, so it is in force immediately and survives the next activation. It is
owner-gated, confirmed and audited.

**A candidate keeps the owner's business switches.** The import and the AutoConfigure no longer force
`enabled` off, so activating a reviewed contract no longer silently closes the commerce the owner turned on.
The *approvals* are unchanged: a candidate never carries them, so the owner still has to review them.

**The refusal explains itself.** The offline proof now names why a write was refused — including the column
it could not read: *"The offline activity flag CustomAttack.Active could not be read, so the offline state is
not proven. Map a column the deployment fills in, or remove that activity table from the commerce contract."*
Before, every reason was one sentence the owner could not act on.

**The editor writes.** The Zenda Editor's item writes, character actions and account writes now reach the SDK
services that own them, and the editor's own draft save applies the account fields and the balances. The
storage engine gained an **atomic replace**, so *Save changes* is one transaction instead of a remove followed
by an insert.

## 3. The recovery, in four clicks

1. **Server Modes → AutoConfigure universal draft** — it prepares the commerce contract with the geometry the
   deployment *measures*, which repairs (b).
2. **OmniDragon SDK page → Apply commerce mode → Unsafe mode** (if the format and the allocator were never
   reviewed) with your statement.
3. **OmniDragon SDK page → Apply commerce switches** — tick *Enable commerce*, the storage/economy switch and
   the recipes switch. This repairs (a) and (c).
4. **Server Modes → Check database → Check & activate.**

## 4. The proof

- `dev/tests/storage-geometry-authority.php` — **5 checks**: a contract that contradicts the measurement is
  refused with the reason and the repair, the published geometry is the measurement, and a contract carrying it
  opens.
- `tests/CommerceCore/Unit/UniversalCommerceGatewayTest.php` and
  `SdkCommerceDraftAuthorityTest.php` now prove the new contract: the draft owns the enable switch, a legacy
  toggle nobody can reach cannot close the commerce, and a candidate keeps the owner's switches but never the
  approvals.
- The compatibility gate: **306 checks**; the portable baseline: **8,794 checks / 166 suites**.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What is still open

1. The additional vault is **off** in the installed contract (`ext_warehouse.enabled = false`). That is the
   deployment's own choice — the extra vault is an opt-in — so the editor's *Additional vaults* button stays
   unavailable until it is turned on in the contract.
2. If a write is still refused after the recovery, the reason is now a sentence that names the column or the
   rule. Read it and the fix is in the commerce contract or the deployment's tables.
3. Profile/host authority removal, and the four external-schema suites that need `OMNIDRAGON_SCHEMA_REVIEW`.
