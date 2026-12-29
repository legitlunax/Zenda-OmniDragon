# The commerce readiness checklist — 2026-10-30

**Slice:** the operator-facing answer to *"what is still missing before my Webshop, Item Market and Workshop serve?"*
**Status:** the SDK owns the list, the AdminCP renders it, and a permanent fixture proves every deployment state it has to answer.

## 1. What was missing

The commerce family had a **setup** path and a **readiness** path, and they were the same two pages:
**Server Modes → Universal website draft** and **AdminCP → OmniDragon SDK → Commerce mode and switches**.
Every fact an operator needs to close a gap lived on one of them, but nowhere did the platform *say*
which gaps were still open. The operator had to know the whole sequence:

1. the draft has to exist and be activated,
2. the contract has to carry the commerce section,
3. commerce has to be enabled,
4. the storage, economy and recipe subsystems have to be on,
5. the contract's geometry has to match what the deployment measures,
6. the item serial allocator has to be proved (or accepted),
7. the offline-activity mapping has to point at flags the deployment fills in,
8. the item catalogue has to hold a version that is active.

A step that fails is a step the operator has to diagnose alone, and the failure modes are quiet: a
switch that is off, a contract that describes a 120-cell vault while the deployment measures 240, a
mapped activity flag that is empty.

## 2. What the checklist is

`WebEngine\Backend\Omniversal\Commerce\CommerceReadiness` — registered as the SDK service
`commerce.readiness` in `includes/backend/src/Commerce/ItemCommerceRuntime.php` and rendered on the
OmniDragon SDK page by `admin_omnidragon_commerce_readiness_card()` in `admincp/inc/omnidragon.php`.

Every line is a fact the platform already owns. Nothing is inferred, and a fact the checklist cannot
see is never reported as ready:

| line | the fact it reports | the authority it reads |
| :--- | :--- | :--- |
| `draft` | whether a universal draft is activated and valid | the activated draft, validated by `AutoDraftRuntime` |
| `contract` | whether the activated draft carries a commerce contract | the activated contract |
| `mode` | the mode the contract carries (safe or unsafe) and the owner statement | `CommerceMode` |
| `enabled` | whether the owner switched commerce on | the contract |
| `subsystems` | storage, economy and workshop recipes | the contract |
| `geometry.character` / `geometry.warehouse` / `geometry.ext_warehouse` | the grid the contract describes against the grid the deployment measures | the contract and `PublishedContainerGeometry` |
| `serial` | whether items can carry a serial | the contract and the effective mode |
| `offline` | whether an activity flag has to be looked at | the contract's `offline_activity` |
| `catalogue` | that the catalogue has to be confirmed | the deployment database (named, not read) |

Each line carries a **state** and the **exact place to go**:

- `ready` — nothing to do.
- `needed` — the operator can close it; the line names the step.
- `review` — a fact the checklist cannot see, so the operator has to confirm it; the line names the
  page that proves it.

### The checklist never opens a database

The administration overview says it opens no database, and it still does. The checklist reads the
configuration and the **published measurement** (the capability registry that the universal schema
cache carries), nothing else. The two facts that live in the deployment database — the live item
serial allocator and the active item catalogue — are reported as the confirmations they are, each
with the page that proves it (*Check database* and *Commerce → Item catalogue*). A checklist that
had to connect to be rendered would fail exactly when the deployment is broken, which is the moment
the operator needs it most.

### The mode is read the way the runtime reads it

The item serial line uses `CommerceMode::apply()`, the same call the commerce gateway makes, so the
checklist and the runtime cannot disagree about what the owner accepted. In unsafe mode the allocator
is a ready line, because the owner accepted it on a statement; in safe mode it stays a review,
because the live procedure has to be proved against the trusted registry — the platform never infers
that approval.

### The geometry is read the way the runtime reads it

`PublishedContainerGeometry::resolve()` publishes the measurement only when it is coherent
(`column_bytes === slots × item_bytes`, `offset + width × height ≤ slots`) and ready to be read. A
container the authority never measured therefore publishes no geometry, and the checklist reports
that as a *review* — *"the deployment published no measured geometry"* — and never as a mismatch.
A contract that contradicts a published measurement is a *need*, and the line names the step that
re-imports the contract.

## 3. The permanent check

`dev/tests/commerce-readiness.php` — **76 checks** — proves the checklist against synthetic
configuration and a synthetic measurement. No database, no HTTP, no activation, no installed
configuration.

It covers:

1. **no draft** → one line, `needed`, the step that creates it;
2. **a draft without a commerce contract** → the contract line names the closed surfaces;
3. **the complete deployment** → every configuration line is `ready`, the mode says *Safe mode*, the
   two confirmations stay `review`, the summary adds up;
4. **the unsafe mode** → the mode line carries the owner statement and the allocator becomes ready;
5. **an unknown mode** → the platform refuses to store it, and the draft that carries it is a
   `needed` line, never a configuration that can be trusted;
6. **a disabled commerce and switched-off subsystems** → the lines name the switches;
7. **a contract that contradicts the measurement** → the line names both the contract and the
   measurement, and the step that re-imports it;
8. **a deployment that was never measured** → a review, not a mismatch;
9. **mapped activity flags** → the line names the flag that has to be filled in;
10. **a contract without a serial procedure** → the line says what the gap costs;
11. **a draft that does not validate** → one line, and the deployment is not complete;
12. **the administration card** → it renders every line, escapes what a line says, and the overview
    still reads the checklist from the SDK service.

The fixture entered the offline release gate and the compatibility gate:

- `dev/run.php` — the offline plan gained `commerce-readiness.php`.
- `dev/tests/runner-plan.php` — the fixture list is asserted against the plan.
- `dev/fast.php compat` — the gate gained a fourth gate, *Commerce readiness*.

## 4. The proof

- `dev/tests/commerce-readiness.php` — **76 checks**.
- `dev/tests/commerce-component-readiness.php` — **36 checks** (see §7).
- `dev/fast.php compat` — six SDK gates pass: independent composition **509**, surface compatibility
  **311**, entry point **4**, commerce readiness **76**, project map **187**, deployment candidate **26**.
- Portable unit baseline: **8,796 checks / 166 isolated suites**.
- `dev/verify.php` portable baseline: **passed**.
- AdminCP data-access disclosure regenerated and current: 429 checks, 124 files.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action **by this
  work**: the checklist reads the configuration and the published measurement, and it writes nothing.

The published measurement itself is a derived cache, and the platform refreshes it when the installed
kernel boots and the cached evidence does not match the configured database. The measurement in force
is bound to the authority of the active contract (`AutoDraftRuntime::cacheAuthority()`), and the
report refuses to compare against a measurement of another authority.

## 5. What the checklist says about the installed deployment

`dev/tools/commerce-readiness-report.php` prints the same list read-only, wherever an engineer
stands. The installed deployment now reads:

| line | state | what is true |
| :--- | :--- | :--- |
| Universal draft | ready | the activated draft owns the commerce configuration |
| Commerce contract | ready | the activated draft carries a reviewed commerce contract |
| Commerce mode | ready | unsafe mode, with the owner's own statement |
| Commerce enabled | ready | the Webshop, the Item Market, the Workshop and the warehouse surfaces are open |
| Commerce subsystems | ready | storage, economy and workshop recipes are on |
| Character inventory | ready | 236 cells of 16 bytes, as the deployment measures it |
| Account warehouse | ready | 240 cells of 16 bytes, as the deployment measures it |
| **Additional vaults** | **needed** | the contract describes 120 cells of 8×15, the deployment measures 240 cells of 8×30, and the contract switches the additional vaults off |
| Item serial generator | ready | the allocator is accepted on the owner statement |
| **Offline-account proof** | **to review** | `CustomAttack.Active` and `CustomStore.Active` are mapped activity flags, and a flag that is empty proves nothing |
| **Item catalogue** | **to review** | the catalogue lives in the deployment database; a version has to be active for the storefront to sell |

So one line is a configuration gap, two are confirmations, and the rest are settled. The vault line
is the interesting one: the contract still describes the smaller grid it was reviewed against, and the
additional vaults are switched off in it, so the second vault cannot be reached until the contract is
re-imported from the measurement.

## 6. What is still open

1. The **catalogue** and the **live allocator** confirmations point at pages that still have to be
   visited; the checklist deliberately does not read the deployment database.
2. The **additional vaults** are still switched off in the installed contract and the contract still
   describes the smaller grid. Re-importing the contract from the measurement (AutoConfigure
   universal draft) closes that line.
3. The **offline-activity flags** have to be looked at in the deployment: `CustomAttack.Active` and
   `CustomStore.Active` must be filled in by the game server, or the write is refused.
4. The **player profile** has an offline proof but still no browser proof — its page needs the site's
   whole service container faked, which is a bigger harness than the Editor's.
5. The four **external-schema suites** still need `OMNIDRAGON_SCHEMA_REVIEW`; browser integration,
   live-credential login and deployment validation remain separate gates.
6. The **OmniDragon SDK page** is not in the browser suite yet: the Editor and the architecture audit
   are, and rendering the SDK page offline needs a booted kernel.

## 7. A fixture that was replaced, and what replaced it

The slice reused the name of an existing workspace fixture, `dev/tests/commerce-readiness.php`, which
proved three things about the retired Commerce Core administration: the **mapping normalisation**
the universal draft uses, the **component readiness** of the seven commerce modules, and the fact
that the **four retired panels** stay retired and that nothing routes them again.

That fixture is replaced by the new checklist fixture, so its coverage would have gone with it. It is
restored, under a name that says what it proves, in `dev/tests/commerce-component-readiness.php`
(**36 checks**):

- the retired panels `setup.php`, `easy-setup.php`, `warnings.php` and `diagnostics.php` are gone, and
  **no production file routes them** — the test tree may name them, because that is where the
  retirement is proved;
- the **mapping** the draft uses is *normalised*, not trusted: a numeric field that an older
  administration form saved as text becomes the integer it meant, a partial nested block keeps the
  defaults it did not mention, and an unknown entity, an impossible geometry, an invalid item format
  and a non-boolean activation flag are all refused;
- the **component readiness** reports `ready` only on positive evidence, `blocked` when commerce or
  a subsystem is off, and `not_verified` when the evidence is absent — an independent native feature
  is not blocked by a disabled commerce.

It entered the offline release gate next to the new fixture.
