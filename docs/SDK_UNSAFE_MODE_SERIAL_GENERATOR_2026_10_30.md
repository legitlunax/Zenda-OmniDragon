# Unsafe mode lets the item serial generator run — 2026-10-30

**Slice:** the item serial generator, the commerce enablement, and making the surfaces usable in one step.
**Status:** proven at the boundary, and the operator's path is now two clicks.

## 1. What was in the way

Every commerce surface that moves an item needs the item to carry a **serial**. The platform refuses to mint one
unless the allocator is *reviewed*: the procedure text must be covered by a reviewed registry entry, so a changed
procedure cannot keep its approval.

That review is a person's job — reading the procedure's SQL against the native callers that share the same
table — and the platform deliberately does not fake it. But it meant a deployment whose allocator was never
reviewed could not move a single item, and there were **three** separate reasons the surfaces stayed closed:

1. the **enable switch** lived in the legacy Commerce Core settings, which the AdminCP can no longer write;
2. the **contract** described a vault the deployment does not have (120 cells against a measured 240);
3. and the **allocator** had no reviewed contract, so the serial generator refused.

## 2. What changed

**Unsafe mode now opens the serial generator, and the boundary is exact.** `CommerceMode::apply()` carries the
owner's acceptances onto the contract, so in unsafe mode the runtime sees:

- the item format accepted as verified (with evidence that never claims a verified round trip), and
- the item serial allocator usable without a reviewed contract.

The override is deliberately narrow. `SchemaDiagnosticService::inspectSerialAllocator()` applies it only when
the procedure **exists** and its fingerprint is **unknown** — that is, the allocator was found and read, but
nobody reviewed it. A reviewed entry that *disagrees* (a known mismatch) stays blocked, and a deployment
without the procedure stays blocked in every mode. The fixture proves all four cases.

**One submission now records the mode and the switches.** The OmniDragon SDK page's two commerce cards became
one form: the mode, *Enable commerce*, *Storage and economy operations* and *Workshop recipes*. One
confirmation, one audit entry (`omniversal.commerce_settings`), and the record lands in the staged draft **and**
the active contract — so it is in force immediately and survives the next activation.

**The easy setup arrives ready.** The AutoConfigure form now carries the same three switches, and the prepared
draft keeps them (applied after the candidate, because the candidate is the reviewed contract). So a draft
created by AutoConfigure no longer arrives closed.

## 3. The operator's path, now two steps

1. **Server Modes → AutoConfigure universal draft** — tick *Unsafe mode* (with your statement), tick *Enable
   commerce*, *Storage and economy operations* and *Workshop recipes*, then **AutoConfigure universal draft**.
2. **Check database → Check & activate.**

The draft arrives with the geometry your deployment measures, the unsafe acceptances that let the serial
generator run, and commerce switched on. The SDK page's commerce card can change any of it later, in one
submission.

## 5. Two more places the contract described a deployment that did not exist

While making the operator's path work, two more copies of "the profile preset instead of the measurement"
turned up, and both would have kept the surfaces closed after the operator's two clicks:

**The reviewed-contract template.** The *Reviewed commerce contract JSON* box — the box the operator stages
their contract from — was rendered **without the measurement**, so it offered 120 cells for a vault the
deployment measures as 240. Staging that contract would have been refused for the same geometry mismatch.
The template now carries the measured geometry, so the contract the operator reviews is one the deployment
can accept.

**The extended vault was permanently opt-in.** A profile declares the extra vault as disabled, so the
candidate kept it disabled — even where the authority had *published* that container as present and readable.
A container the authority published is a container the deployment has, so the candidate now enables it from
the measurement, exactly as it takes the geometry from the measurement.

⇒ The extended vault stops being something only a hand-edited JSON could reach, and the Editor's *Additional
vaults* control becomes reachable once the draft is prepared.

## 6. The proof

- `dev/tests/unsafe-mode-serial-allocator.php` — **10 checks**: safe mode refuses the generator; unsafe mode
  carries the override and the runtime reports the allocation as allowed without ever claiming the allocator
  was reviewed; a reviewed entry that does not cover the procedure keeps it blocked; a deployment without the
  allocator keeps it blocked in every mode.
- `dev/tests/autoconfigure-unsafe-mode.php` — **27 checks**: the prepared draft carries the mode, the owner's
  statement, the enable switch, the subsystems, the unsafe allocator override and the accepted item format.
- `dev/tests/storage-geometry-authority.php` — **10 checks**: a contract that contradicts the measurement is
  refused with the reason and the repair; the candidate and the reviewed template carry the measured geometry;
  and the extended vault follows the measurement.
- The compatibility gate grew to **311 checks** and runs all three fixtures.
- Portable unit baseline: **8,791 checks / 166 isolated suites**; `dev/verify.php` passed.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 7. What is still open

1. The **player profile** has an offline proof but not a browser one: the page needs the site's whole service
   container (the profile reader, the rankings, the commerce core and the game connection) faked, which is a
   bigger harness than the editor's.
2. The **offline proof** now names the column it could not read — if a write is still refused, that sentence
   says which one, and the fix is in the commerce contract or the deployment's tables.
3. Profile/host authority removal, and the four external-schema suites awaiting `OMNIDRAGON_SCHEMA_REVIEW`.
