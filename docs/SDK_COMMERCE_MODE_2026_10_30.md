# The commerce mode: safe, or unsafe by the owner's choice — 2026-10-30

**Slice:** the two approvals the platform refuses to infer.
**Status:** the owner chooses on the OmniDragon SDK page, and the choice is a policy of the universal draft.

## 1. What was asked for

> Allow commerce in unsafe mode and safe mode optional, in omniversalsdk page.

Two approvals exist in this platform that the platform will never infer on its own:

1. **the item format** — that a binary round trip was verified against a stored row;
2. **the item serial allocator** — that the native procedure was reviewed for
   concurrency safety.

In safe mode the owner has to *prove* both, and the platform refuses until the
evidence is there. That is correct, and it is also the reason a deployment can
sit with a perfectly working schema and no commerce at all: the evidence is
the owner's to supply, and the UI had nowhere to say so.

## 2. What changed

**The mode is a policy of the universal draft**, carried as `commerce_mode` and
nothing else. The draft is the only authority that configures commerce, so the
mode lives there — not in a module setting, not in a second store. It travels
with the contract into the active contract when the draft is activated, so a
deployment never has two modes.

`WebEngine\Backend\Omniversal\Commerce\CommerceMode` owns the vocabulary and the
decision:

| | safe | unsafe |
| :--- | :--- | :--- |
| item format | must be verified against a stored row | accepted on the owner's statement |
| item serial allocator | needs a reviewed concurrency contract | may be used unreviewed, on the owner's statement |
| schema, offline proof, byte layout, 2D packing, transaction rules | apply | **apply, unchanged** |

Unsafe mode is deliberately *not* a bypass of the platform's checks. It changes
exactly the two approvals the platform refuses to infer, and nothing else. The
schema still has to match the contract, the offline-account proof still runs
before every write that touches a game row, the cell width is still the width
the codec declares, the 2D packing still has to fit, and the transaction safety
rules still apply. The card on the page says exactly that, because a mode that
is only a label would be a switch nobody can reason about.

The mode is honoured in three places, and nowhere else:

- `CommerceCandidate` — in unsafe mode a candidate may be prepared **without**
  the reviewed serial evidence (it takes the native facts of the profile), and
  it carries the two acceptances. A reset of the approvals never takes the
  mode away, and the mode never invents one.
- `CommerceGatewayFactory::fromContract()` — the runtime settings carry the
  mode the draft declares, so the running commerce honours it.
- `AutoDraftRuntime` — the draft validates the mode, and `setCommerceMode()`
  records it in the staged draft **and** in the active contract, so the change
  is in force immediately and survives the next activation instead of being
  lost by it. The write is revision-guarded, and every contract it touches is
  validated before it is stored.

A contract that declares no mode is in **safe** mode. The default is always the
strict one, and an unknown mode is refused rather than read as either.

## 3. The page

The OmniDragon SDK page (`AdminCP → Backend → OmniDragon`) gained a **Commerce
mode** card:

- it reports the mode of the **active contract** and of the **staged draft**
  separately;
- it offers both modes, and states what each one allows and what it still
  refuses;
- unsafe mode requires the owner's own statement of why, and an explicit
  confirmation;
- the action is owner-gated, CSRF-protected, revision-guarded and audited
  (`omniversal.commerce_mode`).

Without a universal draft there is no contract to carry a mode, and the card
says so instead of offering a form that could not work.

## 4. The proof

- `tests/CommerceCore/Unit/SdkCommerceModeTest.php` — **36 checks**: the mode is
  never inferred and an unknown mode is refused; safe mode changes nothing;
  unsafe mode accepts exactly the two approvals and states that the round trip
  was *not* verified; the draft validates and records the mode; the candidate
  honours it and a reset never takes it away; the runtime honours the mode the
  draft carries; the write is revision-guarded and needs a draft.
- `dev/tests/commerce-mode-ui.php` — **25 checks**: the card renders both modes,
  preselects the mode of the active contract, asks for the statement and the
  confirmation, carries the CSRF token and the revision, and reports a
  deployment without a draft instead of offering a form; the administration
  module routes the action behind the owner gate and the mutation guard, and
  audits it.
- The compatibility gate gained a phase, **"The commerce mode"**
  (`dev/fast.php compat`): the mode is an SDK class, safe by default, carried
  and validated by the draft, honoured by the candidate and the runtime, and
  offered on the SDK page behind an owner gate, a confirmation and an audit.
- The fixture entered the offline release gate; the runner plan stays explicit
  (**188 checks**).
- Portable unit baseline: **8,791 checks / 166 isolated suites**.
- `dev/fast.php compat`: three SDK gates pass — independent composition **498**,
  surface compatibility **245** (was 232), entry point 4.
- AdminCP data-access disclosure regenerated and current: 429 checks, 124 files.
- No installed configuration write, live SQL, HTTP, provider, migration or
  activation action.

## 5. The operator's order of operations

1. **AutoConfigure universal draft** — create the draft (it needs no commerce
   contract yet).
2. **OmniDragon SDK page → Commerce mode** — choose *unsafe mode*, state why,
   confirm. The mode is recorded in the draft and in the active contract.
3. **Import commerce database contract into draft** — this now succeeds even
   when the reviewed serial evidence was never supplied, because the mode is
   the owner's acceptance.
4. **Check database**, then **Check & activate**.

Returning to safe mode is the same control, and it restores the requirement
that every approval be proven.
