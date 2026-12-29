# One table set, one geometry — 2026-10-30

**Slice:** the geometry of a storage container, which the player warehouse page, the OmniDragon Editor and the commerce contract each answered on their own.
**Status:** the authority that measured the deployment is now the only source of that geometry, and a contract that contradicts it is refused by name.

## 1. What was found

The OmniDragon Editor and the SDK read a vault through the universal authority, which **measures** the
deployment: it reads the real column length, divides it by the cell width and publishes the grid it found.
The AdminCP inspector shows exactly that — `slots 240, width 8, height 30, normal_slots 120, column_bytes 3840`
for a 16 byte MuEmu vault.

The commerce contract answered the same question from somewhere else. `Presets::defaults()` describes what a
deployment of that family *usually* holds, and `CommerceCandidate::bind()` copied the profile's numbers into
the contract. For MuEmu the profile says **120 cells in an 8x15 grid**. For a deployment whose vault column
holds 3840 bytes, the column actually holds **240 cells in an 8x30 grid** — one 8x15 vault plus one 8x15
extension area, of which only the first 120 are usable until the extension entitlement says otherwise.

So one table set had two answers:

| | cells | grid | cell width |
| :--- | :--- | :--- | :--- |
| the SDK and the Editor (measured) | 240 | 8x30 | 16 |
| the commerce contract (profile preset) | 120 | 8x15 | 16 |

## 2. Why it matters

The two answers never met, and each consequence was a failure the operator could see:

1. **The reviewed contract could not be accepted.** `CommerceGatewayFactory::inspect()` compares the
   contract's cell count with the live column length and reports *"Universal SDK commerce binary geometry
   mismatch: warehouse"*. Re-importing did not help, because the import copied the profile geometry again —
   the operator was stuck in a loop with no way to satisfy the check.
2. **The player warehouse page and the Editor disagreed.** The commerce container read the blob with the
   contract's layout and refused it — *"The native storage blob does not match its verified layout."* — while
   the Editor read the same row correctly through the measurement. Same column, same row, two answers.
3. **A wrong answer is a transactional-safety hazard, not only a display bug.** One cell width off means an
   item's bytes are placed in a cell the other reader never sees, and the 2D bin-packing grid is computed
   over a different number of cells than the blob holds.

## 3. The change

**The measurement is the only geometry.** A deployment the authority measured has exactly one answer, and the
contract carries it:

- `WebEngine\Backend\Omniversal\Storage\PublishedContainerGeometry` resolves the measured layout of one
  container from the capability registry. It publishes a geometry only when the container was **measured and
  confirmed against a stored row** (`read_ready`), when the column holds a **whole number of cells**, and
  when the grid **fits inside** those cells. A container that was never measured, a padded column and an
  impossible grid all publish **nothing** — absence, not a default.
- `WebEngine\Backend\Omniversal\Items\PublishedItemFormat` resolves the confirmed cell width together with
  its canonical codec identifier. A width that contradicts its codec publishes nothing, because a cell width
  and a codec are one decision.
- `CommerceCandidate::bind()` binds that measurement into the candidate, so an imported contract describes
  the table set that really exists. A deployment the authority never measured keeps the profile geometry —
  the behaviour that deployment already had.
- `MssqlStorageContainer` refuses to open while the contract and the measurement disagree, and the refusal
  names the repair: *"One table set has one geometry: re-import the commerce contract into the universal
  draft so it carries the measured geometry, then activate the draft."* The refusal is a
  `CommerceNotConfiguredException`, so it is an outage the operator owns — never a sentence a player reads.
  The check runs **before** the transaction requirement, so a deployment-state problem is never reported as a
  session problem.

The measurement reaches the runtime without a live scan: `UniversalDatabaseManager::cachedRegistry()` reads
the schema cache **for the authority in force** and returns nothing when the cache is missing or belongs to
another database. The registry is supplied by trusted deployment PHP and is never read from the settings, so
a contract cannot bring its own measurement with it.

## 4. The proof

- `tests/CommerceCore/Unit/SdkStorageGeometryAuthorityTest.php` — **32 checks**: the published measurement
  and its refusals (an inference, a padded column, an impossible grid, an unconfirmed item format, a width
  that contradicts its codec), the candidate carrying the measured geometry and the measured item format, the
  profile geometry surviving for a deployment without a measurement, and the container refusing to open and
  to write while the contract contradicts the measurement.
- The compatibility gate gained a phase, **"One table set, one geometry"** (`dev/fast.php compat`), so the
  operator-facing gate proves it: the authority publishes the measured geometry, the reviewed contract
  carries it, a contradicting container refuses to open and names the draft step that repairs it, and a
  deployment without a measurement is untouched.
- Portable unit baseline: **8,731 checks / 164 isolated suites**.
- `dev/fast.php compat`: three SDK gates pass — independent composition 490, surface compatibility **222**
  (was 214), entry point 4.
- `dev/verify.php` portable baseline: **passed**. PHP 7.4 gate: 1,650 files, passed.
- AdminCP data-access disclosure regenerated and current: 429 checks, 124 files.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What is still open

1. **The offline proof still exists twice** — `MssqlOnlineStatusVerifier::assertOffline` and
   `UniversalMutationGateway::assertOffline` both prove that an account is offline. The rule is one rule and
   it should be implemented once.
2. **The two authorities are still two readers.** They now agree about the geometry of every container, but
   the player warehouse page reads through the commerce container and the Editor reads through the SDK
   engine. Unifying the readers themselves is the next step.
3. **Profile/host authority removal** remains open.
4. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`; browser integration, live SQL
   Server credential login and deployment validation remain separate gates.
