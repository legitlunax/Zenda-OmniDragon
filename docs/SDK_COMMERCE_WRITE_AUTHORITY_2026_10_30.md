# The write path serves the draft — 2026-10-30

**Slice:** the commerce write path — checkout, charge, delivery — under the authority that now owns commerce.
**Status:** the whole write-path proof runs under an activated universal draft, and the absence of one closes it.

## 1. What was found

Every commerce proof in this repository was a **read** or a **refusal**. The one that matters most to a
player — the **write** — was proven against the wrong authority.

`dev/tests/webshop-multiwarehouse.php` is the deepest write-path proof in the project: a synthetic MSSQL
connection with multi-warehouse vaults, serial allocation, escrow, currency and the 2D bin-packing grid, driving
**511 checks** of checkout, charge, delivery, refunds, refusals that must cost the buyer nothing, forged level
and Excellent options, and the vault region rules. But it built its configuration from
`Presets::defaults('muemu')` — the **profile preset** — and handed that array straight to the adapter.

Since the universal draft became the only authority that configures commerce, the runtime no longer reads
that preset: `CommerceGatewayFactory::settings()` takes the configuration from the **activated draft** and
refuses without one. So the write path had no proof that it actually serves the draft. The configuration was
right by coincidence, and a deployment whose draft differs from the preset — a different warehouse table, a
different cell width, a different currency — would have been proven against a contract nobody activated.

That is the dangerous kind of gap: a write is where a configuration mistake costs a player an item.

## 2. What changed

**The write path is proven under the draft.** The fixture now:

1. stages its settings as a **reviewed commerce contract inside a universal draft** — a draft whose catalog
   names the same tables the fixture serves, so the contract is bound to the draft's identifiers exactly as the
   operator's import binds it;
2. **activates** that draft in an owned temporary repository;
3. takes its configuration back **from the runtime**, the way production does:
   `CommerceGatewayFactory::settings($repository, ['enabled' => true])`;
4. and proves that **without an activated draft the runtime refuses** — the refusal names the universal draft,
   because commerce never works by itself.

Every checkout, charge, delivery and refusal below that point now runs under the authority production serves.
The proof is the same 511 checks, with a different — and now truthful — configuration source.

## 3. Why it matters

- The **write** path is now covered by the same authority as the **read** path, the **geometry** (the measured
  cell layout), the **codec** (the draft's published item format) and the **offline proof** (one rule for both
  sides). There is no longer a path that is configured one way and proven another.
- The invariant *"commerce never works by itself"* is now proven **inside the write-path proof itself**, not
  only in a separate fixture: the same fixture shows the runtime refusing without a draft and serving the
  draft with one.
- A deployment whose draft differs from the preset is no longer a deployment nobody has proven.

## 4. The proof

- `dev/tests/webshop-multiwarehouse.php` — **513 checks**, now sourced from an activated draft, plus the new
  checks: the runtime refuses without a draft, the runtime serves the mappings the activated draft carries,
  the draft carries the subsystems and the owner toggle the deployment needs, and the statements the deployment
  actually received name the **draft's** vault and extended-vault tables.

⇒ That last check is what closes the Item Market and the Workshop. They were **already** in this fixture — the
  escrow listing (`MarketService::list`) and the escrow purchase (`MarketService::buy`, which delivers the item
  into the buyer's vault) and the Workshop's vault read — so re-sourcing the fixture's configuration from the
  draft moved them onto the draft as well. The new check reads the statements out of the synthetic deployment
  and proves that the escrow and the Workshop touched the container the draft names, so a surface that still
  read a table of its own could not pass.

- `dev/tests/sdk-commerce-independent.php` — **507 checks** (was 498). It now proves the same thing at the
  composition level, where it matters for all three applications at once: the commerce adapter serves the
  vault, character and account tables the **activated draft** carries (`Vaults`, `Heroes`, `SiteAccounts`),
  while the profile preset would have answered `warehouse`, `Character` and `MEMB_INFO` — so the adapter
  demonstrably answers with the draft and not with the preset. The Webshop, the Item Market and the Workshop
  applications are all composed from that one adapter, so all three serve the draft.
- The compatibility gate gained a phase, **"The write path serves the draft, not the profile preset"**
  (`dev/fast.php compat`): the runtime reads the activated draft, states that the legacy settings cannot
  configure commerce by themselves, refuses without a draft, and the write-path proof takes its configuration
  from the draft and drives the Item Market escrow listing, the escrow purchase and the Workshop.
- Portable unit baseline: **8,791 checks / 166 isolated suites**.
- `dev/fast.php compat`: three SDK gates pass — independent composition **507**, surface compatibility **279**,
  entry point 4.
- `dev/verify.php` portable baseline: **passed**.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 5. What is still open

1. **Profile/host authority removal** remains open.
2. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`; browser integration, live SQL
   Server credential login and deployment validation remain separate gates.
3. The **character market** (selling a character rather than an item) is now covered too: its snapshot-safety
   proof runs against an activated draft, and an incomplete character geometry is refused *by the draft* before
   the market is composed — a stronger guarantee than the one it replaced. Its profile-transfer fixture never
   used the preset (it reads the native mapping constants), so there was nothing to move there.

## 6. One helper, so the next fixture does it the same way

`dev/tests/Support/DraftCommerce.php` is the shared staging helper: it binds reviewed settings to a draft's own
identifiers, activates the draft, hands back the configuration the runtime serves, and proves that the runtime
refuses without one. The Webshop write-path proof and the character-market snapshot proof both use it, so a
fixture written against the draft cannot drift into the preset by accident.

