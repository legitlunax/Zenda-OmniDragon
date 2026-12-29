# An unconfigured commerce speaks to the owner, not to the player — 2026-10-30

**Slice:** the "Universal SDK commerce mapping is not configured" refusal, routed into the universal draft.
**Status:** implemented and verified.

## 1. What the message was doing

The refusal came from `CommerceGatewayFactory::settings()` when the **activated** draft carries no commerce
contract:

> Universal SDK commerce mapping is not configured. Review and stage the commerce contract in the universal
> draft; legacy Commerce Core mappings cannot override active autodraft.

It named the universal draft, but it did two things wrong:

1. **It was not actionable.** "Review and stage the commerce contract in the universal draft" does not say
   *which* step. The draft's workflow is *AutoConfigure → import the commerce contract → check the database →
   activate*, and the message named none of it.
2. **It could reach a player.** `CommerceFailure::classify()` maps **every** `\DomainException` to a
   `REJECTED` failure that keeps its message, and `playerMessage()` returns that message. So an operator
   instruction was rendered verbatim on the player surfaces. The webshop and the marketplace already reduced
   failures through that rule — but the **workshop**, the **warehouse** and the **character market** bypassed
   it and showed the raw exception message.

## 2. The fix

### 2.1 A deployment state, not a player refusal

`CommerceNotConfiguredException` (new, in `Database/Universal/Commerce`) extends `DomainException` on purpose:
the administration screens read the message of a domain failure and show it to the owner, which is where the
guidance belongs.

`CommerceFailure::classify()` now maps it to `UNAVAILABLE`:

| | before | now |
| :--- | :--- | :--- |
| Error code | `commerce.rejected` | `commerce.unavailable` |
| Player sentence | the operator instruction, verbatim | **none** — the page's own outage sentence |
| HTTP status | 422 | **503** |

A refusal the service *wrote for the player* — *"Your character is online. Disconnect it first."* — still
reaches the player, exactly as before.

### 2.2 The message names the draft's workflow

No draft at all:

> Commerce is not configured. The universal draft is the only authority that sets up and configures commerce.
> Open Server Modes, Universal website draft: AutoConfigure universal draft, import the commerce contract into
> the draft, check the database, then activate it explicitly. Legacy Commerce Core settings cannot configure
> commerce by themselves.

An activated draft that carries no commerce contract:

> Commerce is not configured. The activated universal draft carries no commerce contract. Open Server Modes,
> Universal website draft: import the commerce contract into the draft, check the database, then activate it
> explicitly. Legacy Commerce Core mappings cannot override the activated draft.

Both now name the place, the steps and the order.

### 2.3 The surfaces that bypassed the rule

The **workshop page**, the **warehouse page** (both its action and its page catch) and the **character market
page** read their failures directly. They now read them through the shared rule, so a refusal the service
wrote for the player keeps its sentence and an unconfigured commerce gives the player only the page's own
outage sentence, with the cause reported for the operator.

## 3. The proof

### New suite — `tests/CommerceCore/Unit/SdkCommerceNotConfiguredTest.php` (14 checks)

- with no draft at all, the refusal names **Server Modes, Universal website draft** and the steps
  *AutoConfigure universal draft*, *import the commerce contract into the draft* and *activate it explicitly*;
- with an activated draft that carries no commerce contract, the refusal names the same workflow and says the
  legacy mappings cannot override the activated draft;
- the refusal is an **outage**: `playerMessage()` is null and the status is **503**;
- a player-actionable refusal keeps its kind and its sentence.

### Updated suites

- `dev/tests/sdk-surface-compatibility.php` — the closed-runtime checks now assert the new wording, the draft
  step, the action to take, and the player/outage split.
- `tests/CommerceCore/Unit/SdkCommerceDraftAuthorityTest.php` — same, for the activated-draft case.

## 4. Validation

- Portable unit baseline: **8,585 checks / 162 isolated suites** (was 8,571 / 161).
- New suite: `SdkCommerceNotConfiguredTest`, **14 checks**.
- All administration and surface fixtures pass unchanged: commerce page errors 6, workshop page 127, market page
  request 4, admin workspace 148, commerce readiness 33, commerce setup 57, server-mode admin 233, admin
  commerce config 106, contract preparation 24, independent composition 488, webshop multi-warehouse 508,
  warehouse container 23, data-access disclosure 429, runner plan 186.
- `dev/fast.php compat`: three SDK gates pass.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,648 files and passes.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What the operator and the player each see now

**Owner** (Server Modes, or the Commerce administration workspace): the full sentence naming the draft, the
steps and the reason the legacy mappings cannot override the draft.

**Player** (webshop, marketplace, workshop, warehouse, character market): *"The webshop is temporarily
unavailable. Your items are safe; please try again."* — the ordinary outage sentence, with a support reference
in the log.

## 6. Still open

1. **The player warehouse page and the editor use two different storage authorities** over one table set.
2. **The editor cannot read `ext_warehouse`.**
3. **The global legacy autoload bridge is still eager.**
4. **Profile/host authority removal.**
5. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
6. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
