# Commerce setup lives in the universal draft; commerce diagnostics live in the diagnostics tab — 2026-10-30

**Slice:** the last routing rule — where commerce setup and where commerce diagnostics belong.
**Status:** implemented and verified.

## 1. The rule

Two rules, one for each kind of work:

| Kind of work | Owner | Why |
| :--- | :--- | :--- |
| Commerce **setup and configuration** | the **universal draft** | the draft is the sole mapping authority; a contract staged anywhere else is not the authority |
| Commerce **diagnostics** | the **diagnostics tab** | the evidence belongs with the rest of the inspection, next to the compatibility matrix |

The distinction is deliberate. A setup action *changes* the contract that will govern the runtime, so it belongs
with the contract — the draft. A diagnostic only *reports*, so it belongs with the other reports.

## 2. What changed

### 2.1 The universal draft keeps setup only

The universal draft section already owned the contract editor, the import, the candidate preparation, the
one-click staging and the explicit activation review. It also carried a **Run commerce diagnostics** button,
which is a diagnostic and therefore did not belong there. That button is gone; the section now points at the
diagnostics tab instead.

The universal draft keeps: **import**, **prepare candidate**, **one-click check and stage**, **review item
serial allocator**, **stage reviewed commerce contract**, **check database** and **check & activate**.

### 2.2 The diagnostics tab gained the commerce diagnostics

The **Database diagnostics** tab of the backend module now carries a *Commerce diagnostics* card that reports
the **Active commerce contract** and **Staged commerce contract**, repeats the readiness honesty line, and
offers **Run commerce diagnostics**. The result is rendered beside it as the diagnostics evidence.

The action button always renders: the guarded handler owns the availability and reports what it could not
reach, so the operator is never left with a silently missing button.

The action posts to the same handler the draft uses (`admin_autodraft_submit()`), so the owner check, the
CSRF guard and the audit are unchanged. The tab now **stays on the diagnostics tab** after the action instead
of jumping back to the server-mode tab.

### 2.3 The commerce setup and diagnostics panels of the Commerce Core workspace

`admincp/modules/commerce_core/setup.php`, `easy-setup.php`, `warnings.php` and `diagnostics.php` are **not
routed from any production surface**. The Commerce Core member tabs are the feature tabs — configuration
profiles, catalogue, products, currencies, transactions, queue and the feature surfaces — and none of them is
a setup or diagnostics section. The Workspace's own contract says so: *"Setup, warnings and modules were not
members: they moved to the SDK surfaces."*

Those files therefore already satisfied the rule: they were unreachable, so nothing could set up or diagnose
commerce outside the draft and the diagnostics tab. They remain in the tree only as the historical panels
covered by the administration fixtures, and **no production file requires them** — a fact the administration
fixtures now assert.

## 3. The proof

### `dev/tests/sdk-commerce-setup.php` — 49 checks

Now records the split:

- the universal draft carries the commerce ownership block, the reviewed contract editor, the import, the
  prepare, the one-click setup, the serial review and the explicit activation review;
- the universal draft carries **no commerce diagnostics action** and points at the diagnostics tab;
- the commerce setup and diagnostics view keeps no form and no staging action.

### `dev/tests/server-mode-admin.php` — 233 checks (was 229)

Renders the backend module on the **compatibility** tab and asserts:

- the *Commerce diagnostics* card is there;
- the **Run commerce diagnostics** action is there;
- the diagnostics tab offers **no commerce setup action** — the setup stays in the draft.

## 4. Validation

- Portable unit baseline: **8,493 checks / 158 isolated suites** — no regression.
- `dev/tests/sdk-commerce-setup.php`: **49 checks**.
- `dev/tests/server-mode-admin.php`: **233 checks** (was 229).
- `dev/tests/admin-workspace.php`: **224 checks** — the Commerce Core administration fixture is unchanged.
- `dev/tests/admin-commerce-config.php`: **106 checks** — unchanged.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate scans 1,643 files and passes.
- All administration and surface fixtures pass: admin players 48, player visual 19, warehouse container 23,
  webshop multi-warehouse 508, workshop page 127, commerce page errors 6, market page 4.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What the operator sees now

**Server Modes → Universal website draft** — the whole commerce setup: import, prepare, one-click setup,
serial review, the reviewed contract JSON, stage, check and activate.

**Database diagnostics** — the commerce diagnostics: the active and staged contract, the readiness honesty, the
*Run commerce diagnostics* action and its evidence.

## 6. Still open

1. **The reviewed commerce contract JSON box is empty for a draft with no commerce contract.** It should show
   a candidate template bound to the draft's identifiers, with the serial evidence explicitly empty.
2. **The player warehouse page and the editor use two different storage authorities** over one table set.
3. **The editor cannot read `ext_warehouse`.**
4. **The global legacy autoload bridge is still eager.**
5. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
6. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
7. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
