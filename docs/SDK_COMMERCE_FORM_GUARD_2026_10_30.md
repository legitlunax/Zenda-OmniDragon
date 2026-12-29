# Every guarded commerce form answers the guard — 2026-10-30

**Slice:** the commerce administration buttons that answered *"The form is incomplete. Reload this page before submitting."*
**Status:** the three forms that never sent the guard's completeness marker now do, and the gap is closed by a permanent check.

## 1. What was broken

The commerce mutation guard (`WebEngine\Backend\Commerce\Security\Guard::mutation()`) refuses a submission
that does not carry the completeness marker, and its sentence is:

> The form is incomplete. Reload this page before submitting.

That sentence is a poor way to learn that a button was never wired to its form. The operator sees a button that
does nothing and no clue why. Three forms in the administration never sent the marker, so every one of their
buttons was refused:

| form | what it refused |
| :--- | :--- |
| the **commerce diagnostics** form (`admincp/modules/backend.php`) | *Run commerce diagnostics* — on the Database diagnostics tab |
| the **universal draft** Easy Setup form (`admincp/inc/autodraft.php`) | *Prepare candidate from saved settings*, *One-click check and stage*, *Review item serial allocator*, *Stage reviewed commerce contract* |
| the commerce **feature** form (`admincp/modules/commerce_core/feature.php`) | every feature action the Commerce family renders through that helper |

The guard is right to ask: the marker proves the form was rendered in full before it was submitted, which is
what tells a truncated page from a tampered one. So the forms have to answer it — they did not.

## 2. What changed

- The **commerce diagnostics** form now carries the marker.
- The **universal draft** Easy Setup form now carries it, so the four commerce actions of that form work.
- The commerce **feature** form helper now carries it, so the feature actions of the Commerce family work.

The other forms of the commerce family already carried it (the workspace helper, the catalogue, the webshop,
the products, the recipes, the currencies and the transactions). The remaining forms that do not carry it are
**GET filters** and one **API-driven** form (the maker workbench), neither of which passes through the
commerce guard — the guard only guards POSTs.

## 3. The permanent check

`dev/tests/commerce-form-guard.php` — **32 checks** — proves both halves:

1. **Statically**: every administration form that posts a guarded action carries the marker. The fixture walks
   the commerce family and the three files that post a guarded action, splits them into forms, and requires the
   marker in each form that posts one of those actions.
2. **Behaviourally**: the guard really does refuse a submission without the marker, with that exact sentence,
   and accepts one with it.

⇒ A form that forgets the marker again fails the fixture instead of failing an operator's afternoon.

The compatibility gate gained a phase, *"Every guarded commerce form answers the guard"*
(`dev/fast.php compat`), which runs the fixture and asserts that the diagnostics form and the draft form
carry the marker.

## 4. The proof

- `dev/tests/commerce-form-guard.php` — **32 checks**; it entered the offline release gate.
- The compatibility gate grew to **304 checks** (was 300).
- Portable unit baseline: **8,791 checks / 166 isolated suites**.
- `dev/fast.php compat`: three SDK gates pass — independent composition **507**, surface compatibility **304**,
  entry point 4.
- `dev/verify.php` portable baseline: **passed**.
- AdminCP data-access disclosure regenerated and current: 429 checks, 124 files.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What an operator can now do

On the **Database diagnostics** tab: *Run commerce diagnostics* ✔
On the **universal draft**: *Prepare candidate from saved settings*, *One-click check and stage*, *Review item
serial allocator* and *Stage reviewed commerce contract* ✔
In the **Commerce family**: the feature actions ✔

## 6. What is still open

1. **Profile/host authority removal** remains open.
2. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`; browser integration, live SQL
   Server credential login and deployment validation remain separate gates.
3. The commerce *setup* screens are **gone on purpose** — the universal draft owns the setup, and the commerce
   family reports readiness. An operator looking for a "Commerce setup" page will not find one; the runbook
   says where the work happens instead.
