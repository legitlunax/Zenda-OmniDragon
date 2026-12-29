# Operator runbook — "Missing Universal SDK commerce contract"

**For:** a site owner whose AdminCP shows a commerce contract refusal.
**Status:** the underlying defects are fixed; this is the recovery path for an installation already in that state.

## 1. What the three messages are

| Message | Where it comes from | What it means |
| :--- | :--- | :--- |
| `Universal draft operation completed. Runtime changes apply on the next request.` | `admincp/inc/autodraft.php` | A draft operation (AutoConfigure / Discover / Save / Check / **Activate**) succeeded. |
| `Missing Universal SDK commerce contract. Import the commerce contract into the universal draft and activate it: …` | `CommerceGatewayFactory::fromContract()` | The **activated** universal draft carries no commerce contract, so no commerce surface can resolve one. |
| `Commerce Core data is unavailable. Check the Core setup and database permissions.` | `admincp/modules/commerce_core.php` | The Commerce administration workspace could not read its data, and the real cause was replaced by a generic sentence. **This sentence sent you to the wrong place** — a missing commerce contract lives in Server Modes, not in the Core setup. |
| `The commerce contract describes the warehouse as 120 cells … but the deployment measures 240 cells …` | `MssqlStorageContainer` | The staged contract describes a container that does not exist: it was imported before this deployment was measured, or from a profile that assumed a different column. **One table set has one geometry.** |

All three have the same root cause: **the activated universal draft has no commerce contract.** The commerce
contract is the reviewed SQL/codec mapping for the account, status, character, warehouse and extended-warehouse
tables. One contract feeds the Webshop, the Player Item Market, the Workshop, the player warehouse and
inventory surfaces and the OmniDragon (Zenda) Editor warehouse and inventory — so a missing one takes them all
down together, while the rest of the site keeps working.

## 2. How it happened

The universal draft replaced the server profiles as the sole runtime authority. Two draft writers could drop
the reviewed commerce contract without saying so:

- **Discover standalone draft** (`create`) built a contract from SQL metadata only, which has no commerce
  section by design, and staged it over the draft.
- **AutoConfigure universal draft** copied the contract from the draft only, and copied it without checking
  that it still fitted the new mappings.

Both are fixed: a replacement now keeps the reviewed commerce contract, and a replacement that cannot keep
it is **refused with the reason** instead of silently losing it.

What was *not* caught before was the moment of activation. The draft check ignored a missing commerce
contract, so a draft that could never serve commerce passed the check and became the runtime authority. The
check now reports it, and activation is refused while your deployment expects commerce to work.

## 3. How to get unstuck

Everything happens in one place: **Server Modes → Universal website draft**. The commerce contract is part of
the draft, so the same section imports it, prepares a candidate, stages a reviewed contract, checks the
database and activates the result. The *"Omniversal SDK / Commerce setup & diagnostics"* view below it
reports the readiness of that contract and holds no separate copy of the actions.

### Step 1 — Import the commerce contract into the draft

Press **Import commerce database contract into draft**.

If the import answers `Commerce candidate requires the reviewed item serial evidence`, the deployment has no
reviewed serial evidence and the platform will not invent one. You have two honest choices:

- **Supply the evidence** — the complete reviewed commerce contract, including the item serial allocator
  review, in the *Reviewed commerce contract JSON* box of the draft, and press **Stage reviewed commerce
  contract**. This keeps commerce in **safe mode**: every approval has to be proven.
- **Accept the risk in unsafe mode** — choose *Unsafe mode* with your statement, and the two approvals the
  platform refuses to infer — the verified item format and the reviewed item serial allocator — are accepted on
  your statement instead.

Unsafe mode is what lets the **item serial generator** run: the allocator is found and its procedure text is
read, but its fingerprint is unknown, so items can carry serials without a reviewed contract. It never opens a
*known* mismatch, and a deployment without the procedure stays blocked in every mode.

Both choices are available in the same place the draft is created: the **AutoConfigure universal draft** form
carries the mode, *Enable commerce*, *Storage and economy operations* and *Workshop recipes*, so a draft
created there arrives ready to serve instead of arriving closed. The **OmniDragon SDK page** has the same
controls, and one submission there records the mode and the switches in the staged draft and in the active
contract, so a change is in force immediately and survives the next activation.

The import **binds your saved mappings to the draft's own identifiers**. Your saved table names are not
staged as they were: the draft owns the account, status and character tables, and the import binds the
format approval and the geometry to them. A saved table name that differs from the discovered one is
therefore no longer a conflict — it was the reason the import used to be refused with *"Universal SDK commerce
table conflicts with the universal mapping: character"*.

The import also carries the geometry the deployment **measures**, not the geometry a profile assumes, so the
reviewed contract describes the table set that really exists.

If the import answers `No explicit commerce settings are available` or `Commerce candidate requires the
reviewed item serial evidence`, your installation has no saved commerce settings to import. Use **Prepare
candidate from saved settings** instead, or supply the complete reviewed contract in the *Reviewed commerce
contract JSON* box.

This copies your saved commerce mappings into the **inactive** draft. It changes nothing that is running, and
it grants no new format or serial approvals. It works even while the activated contract has no commerce
contract, because it reads the saved commerce settings rather than the running gateway.

The import **binds your saved mappings to the draft's own identifiers**. Your saved table names are not
staged as they were: the draft owns the account, status and character tables, and the import binds the
format approval and the geometry to them. A saved table name that differs from the discovered one is
therefore no longer a conflict — it was the reason the import used to be refused with *"Universal SDK commerce
table conflicts with the universal mapping: character"*.

The import also **carries the geometry this deployment actually measures**, not the geometry a profile
assumes. A MuEmu vault column that holds 3840 bytes has 240 sixteen byte cells in an 8x30 grid, of which
the first 120 are the usable region; the import now stages exactly that. This is what makes **Check
database** able to pass: it compares the staged cell count with the live column length, and a contract that
described a different number of cells could never be accepted. If you still see *"Universal SDK commerce
binary geometry mismatch"*, the deployment has not been measured yet — run the universal schema re-scan
(**Server Modes → re-scan universal schema cache**) and import again.

If the import answers `No explicit commerce settings are available` or `Commerce candidate requires the
reviewed item serial evidence`, your installation has no saved commerce settings to import. Use **Prepare
candidate from saved settings** instead, or supply the complete reviewed contract in the *Reviewed commerce
contract JSON* box.

The section offers the whole workflow in one place:

| Action | What it does |
| :--- | :--- |
| **Import commerce database contract into draft** | copies the saved commerce contract, bound to this draft's identifiers |
| **Prepare candidate from saved settings** | builds a reviewable candidate from the saved settings and the draft |
| **One-click check and stage** | checks the candidate and stages it as inactive |
| **Run commerce diagnostics** | validates the staged contract against the database |
| **Review item serial allocator** | prepares the serial allocator fingerprint contract for review |
| **Stage reviewed commerce contract** | stages the JSON you edited in the box |
| **Check database** / **Check & activate** | the explicit review and activation |

### Step 2 — Check the database

Press **Check database**.

The report now tells you plainly whether the draft can serve the commerce surfaces. A line reading
`This draft has no commerce contract. Import the commerce contract into the draft and check again before
activating: …` means step 1 did not land — go back to it.

### Step 3 — Activate

Tick **I reviewed the behavior, mappings and target** and press **Check & activate**.

Activation repeats the database check. If your deployment expects commerce to work and the draft still has no
commerce contract, activation is now **refused** with that same message, and the previously active contract is
left exactly as it was.

### If a surface refuses with a geometry message

`The commerce contract describes the warehouse as 120 cells of 16 bytes … but the deployment measures 240
cells …` means the staged contract was imported before this deployment was measured, or from a profile that
assumed a different column. **One table set has one geometry.** The repair is:

1. **Server Modes → re-scan universal schema cache** — measure this deployment.
2. **Import commerce database contract into draft** again — the import now stages the measured geometry.
3. **Check database**, then **Check & activate**.

The refusal is an outage, not a sentence a player ever reads: while it stands, the affected vault refuses to
open rather than serving a grid that does not match the bytes in the column.

### If a commerce button answers "The form is incomplete"

`The form is incomplete. Reload this page before submitting.` is the commerce mutation guard refusing a
submission that did not carry its completeness marker. The marker proves the form was rendered in full before
it was submitted, so a page that was cut short is refused on purpose. If a button answers it, **reload the page
and submit again** — the form was rendered before it gained its marker, or the browser served a cached copy of
the older page. Every commerce button is covered by a permanent check, so this sentence should not appear on a
freshly loaded page.

### If you do not use the commerce surfaces at all

A deployment that never enabled commerce is only **warned**; activation is not blocked. If you want to silence
the warning, the commerce surfaces are switched off in the commerce settings, not in the draft.

### If the commerce surfaces are closed

The Webshop, the Player Item Market and the Workshop close when the **activated universal draft** says so, and
they say it in three ways. The **OmniDragon SDK page** (AdminCP → Backend → OmniDragon) has a **Commerce
mode** card and a **commerce switches** card that show the current state and let you change it:

| what is wrong | what to do |
| :--- | :--- |
| *Enable commerce* is off | tick it, and tick the storage/economy and recipes switches, then **Apply commerce switches** |
| the mode is *safe* and the item format or the allocator was never reviewed | apply **Unsafe mode** with your statement, if you accept that risk |
| the contract describes a vault the deployment does not have | re-run **AutoConfigure universal draft** — it prepares the contract with the geometry the deployment actually measures — then apply the mode and the switches again, then **Check database → Check & activate** |

The switches and the mode are written into the staged draft **and** the active contract, so they are in force
immediately and survive the next activation. Nothing about the offline-account proof, the byte layout, the 2D
packing or the transaction rules changes when you switch them.

### If you want to know what is still missing

Do not read this runbook to find out: the platform tells you. **AdminCP → Backend → OmniDragon** now
carries a **Commerce readiness** card above the commerce mode form, and it lists every line of the
deployment's commerce configuration in the order you meet it:

| line | what it means |
| :--- | :--- |
| *Universal draft* / *Commerce contract* | whether there is an activated draft and whether it carries a commerce contract |
| *Commerce mode* | safe or unsafe, with your own statement |
| *Commerce enabled* / *Commerce subsystems* | the switches that open the Webshop, the Item Market, the Workshop and the warehouse surfaces |
| *Character inventory*, *Account warehouse*, *Additional vaults* | the grid the contract describes against the grid the deployment measures |
| *Item serial generator* | whether items can carry a serial, and on what approval |
| *Offline-account proof* | whether a mapped activity flag has to be looked at |
| *Item catalogue* | that the catalogue has to be confirmed in the deployment database |

Each line carries a state — **Ready**, **Action needed** or **To review** — and the exact place to go
for the ones that are not ready. The card reads the configuration and the published measurement only,
so it never opens a database and never fails because one is down; the two facts that live in the
deployment database (the live allocator and the active catalogue) are reported as the confirmations
they are.

You can print the same list read-only from a shell:

```
C:\xampp\php\php.exe dev\tools\commerce-readiness-report.php
```

### If you need to get back to the previous behaviour

**Roll back to preserved legacy configuration** restores the legacy runtime without touching the draft. It
requires the preserved legacy configuration to still be present.

## 4. What changed in the platform
| Change | Effect |
| :--- | :--- |
| The draft owner carries a reviewed commerce contract across a replacement, and refuses a replacement that cannot keep it | A reviewed contract can no longer be lost by a draft rewrite || The draft check reports a missing commerce contract | You see the gap **before** activating, not after every surface starts refusing |
| Activation is refused while the deployment expects commerce and the draft cannot serve it | A broken draft never becomes the runtime authority |
| The Commerce administration workspace names the real cause of a failed read | The generic "Check the Core setup" sentence no longer hides it |
| The refusal names the remedy and the surfaces it unblocks | The message tells you what to do and what it unblocks |

## 5. Prove it on your machine

```
C:\xampp\php\php.exe dev\fast.php compat
```

The gate refuses the legacy Commerce Core autoload and proves the Webshop, the Player Item Market, the
Workshop and the OmniDragon Editor warehouse and inventory run through the SDK, that a reviewed commerce
contract survives a draft replacement, that a commerce-less draft is refused before activation, that
the commerce readiness checklist answers every deployment state, and that no production file resolves
a legacy Commerce Core class.

The unit suites `SdkCommerceContractContinuityTest` and `SdkCommerceDraftActivationTest` cover the same
properties inside the portable baseline (`C:\xampp\php\php.exe dev\verify.php`).
