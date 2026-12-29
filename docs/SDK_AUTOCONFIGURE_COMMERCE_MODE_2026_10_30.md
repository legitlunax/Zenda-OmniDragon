# AutoConfigure prepares the commerce contract, and unsafe mode is allowed — 2026-10-30

**Slice:** the easy setup of the universal draft, and the mode it creates the draft in.
**Status:** the step that discovers the mappings now also prepares the commerce contract, and unsafe mode is a choice the operator makes there.

## 1. What was found

The AutoConfigure form on the Server Modes page said: *"The commerce contract of this draft is prepared and
staged in the same step."* It did not do that.

`UniversalDraftCreator::autoConfigure()` discovered the mappings, staged the draft, and **carried** an existing
commerce contract onto the replacement draft when it could. It never *prepared* one. So the operator always had
a second manual step — *Import commerce database contract into draft* — and that step is the one that refuses
when the reviewed serial evidence is missing.

And the mode had nowhere to be chosen. The commerce mode is a policy of the draft (it travels with the contract
into the active contract), but the draft is *created* by AutoConfigure — so the operator could not set a mode on
a draft that did not exist yet, and the one place the mode could be set was unreachable in exactly the
situation that needed it.

Worse, there was a **real defect** underneath. The draft published by the discovery could never carry a commerce
contract at all: the commerce contract needs the account's `personal_id` column, and the discovery marked that
column *incompatible* because the role expected a text column while the MU schema stores `sno__numb` as a
number. The name matched; the family did not. So the auto-configured draft never published the personal id,
the commerce contract could never be bound to it, and AutoConfigure could never prepare one — in any mode.

## 2. What changed

**The discovery publishes the personal number.** The role's family is now `any`: the personal number is text in
some deployments and a number in others, the *name* is what identifies the column, and the commerce contract
compares the value as a string. The family was narrowing a column whose type is not the deployment's decision.

**AutoConfigure states the mode on the draft it creates.** The easy setup now takes the commerce mode, writes it
on the contract as the draft's own policy, and prepares the commerce contract from the saved commerce settings —
so the operator does not need the separate import step. In **safe mode** the preparation is refused when the
reviewed serial evidence is missing, and the reason is reported; in **unsafe mode** the same contract is prepared
and the two approvals the platform refuses to infer are accepted on the owner's statement.

**The mode is chosen where the draft is created.** The AutoConfigure form carries the same safe/unsafe choice as
the OmniDragon SDK page, with the same statement field — so the operator never has to create a draft first to set
a mode on it.

## 3. What the operator now does

1. **Server Modes → AutoConfigure universal draft** — choose *safe* or *unsafe*, state why if unsafe.
2. **Check database** → **Check & activate**.

The draft arrives carrying its commerce contract, bound to the identifiers the discovery found, with the mode the
operator chose.

## 4. The proof

`dev/tests/autoconfigure-unsafe-mode.php` — **24 checks** over a synthetic catalog:

| mode | the saved settings | what it proves |
| :--- | :--- | :--- |
| safe | without the serial evidence | no commerce contract is prepared, and the reason names the reviewed serial evidence |
| safe | with the serial evidence | the contract is prepared, and both approvals stay **off** |
| unsafe | without the serial evidence | the contract **is** prepared, the unreviewed allocator is accepted, the format is accepted, and the evidence never claims a verified round trip |

It also proves that the prepared contract is bound to the draft's own identifiers, that the draft carries the
owner's statement, that an unknown mode is refused rather than resolved, and that a runtime serving the prepared
contract serves the unsafe acceptances.

The compatibility gate gained a phase, *"AutoConfigure prepares the commerce contract, and unsafe mode is
allowed"* (`dev/fast.php compat`), which runs the fixture and asserts that the easy setup states the mode, that
it prepares the contract, and that it reports why a contract could not be prepared.

- Portable unit baseline: **8,791 checks / 166 isolated suites**.
- `dev/fast.php compat`: three SDK gates pass — independent composition **507**, surface compatibility **300**,
  entry point 4.
- `dev/verify.php` portable baseline: **passed**.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What is still open

1. **Profile/host authority removal** remains open.
2. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`; browser integration, live SQL
   Server credential login and deployment validation remain separate gates.
3. The **activation check** still demands a measured deployment before it activates a draft that carries a
   commerce contract. That is correct, but it means the operator's flow is *Check database → activate* — the
   check compares the contract's geometry with the measured columns, and a deployment whose draft was
   auto-configured rather than imported has not been measured yet.
