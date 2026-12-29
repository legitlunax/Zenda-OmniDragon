# AI HANDOVER — OmniDragon CMS

**Read this file first. You are the next model on this project.**
It states where everything is, what is true right now, what is open, and what to do next. Everything
else is a detail; this is the map.

**State at handover:** 2026-10-31 01:00 (UTC-3). Every number below was produced by the commands in
§5 and is reproduced by them.

---

## 1. Load these four things, in this order

| # | File | Why |
| :--- | :--- | :--- |
| 1 | `AGENTS.md` | the non-negotiable rules and the fast command list |
| 2 | `docs/AI_FAST_MAP.md` | every domain, its files, its recipes, its gates |
| 3 | `docs/ai-project-index.json` | the machine-readable index — **load it instead of grepping** 462 backend files |
| 4 | `docs/INCREMENTAL_OMNIDRAGON_PROJECT.md` | the dated history; the last entries are the most recent slices |

Do not explore the tree first. The index already names every entry point, its authority, its views
and its tests. Use `C:\xampp\php\php.exe dev\fast.php map <domain>` for the terminal view.

## 2. The product and the authority

OmniDragon CMS is an independent, configurable, modular **MU Online website platform** (XAMPP,
`C:\xampp\htdocs`). WebEngine and Commerce Core are **migration sources**, not the host authority.

```
browser → index.php → includes/webengine.php → includes/backend/bootstrap.php
        → Kernel (includes/backend/src/Kernel.php)
        → Omniversal SDK (includes/backend/src/Omniversal/, contract OmniversalSdkInterface)
        → domain code → universal database layer → the deployment's SQL Server
```

Three rules break things when they are wrong:

1. **The activated universal draft is the sole compatibility authority.**
   `includes/config/webengine.json` → `game_autodraft.active`. Server profiles (`igcn`, `xteam`,
   `spk`, `custom`, `igcn-s21`, `mudevs-s21`, `kayito97k`) are migration input and mapping presets,
   never a runtime fallback.
2. **`includes/commerce-core/` is retired.** It holds `class_alias` forwarders only. Every behaviour
   lives in `includes/backend/src/`. `dev/tests/sdk-surface-compatibility.php` proves no production
   file resolves a class from it. **Never name it as an authority.**
3. **A write may only touch a game row while the account is provably offline**
   (`Omniversal/Accounts/OfflineProof.php`).

## 3. What is true right now

- **29 domains** indexed; 166 portable unit suites (**8,796 checks**); 95 offline fixtures in the
  release plan; 462 backend source files; 59 public pages; 84 administration modules; 31 API
  endpoints; 138 retired forwarders.
- **Six SDK compatibility gates** pass: independent composition 509 · surface compatibility 311 ·
  entry point 4 · commerce readiness 76 · project map 193 · deployment candidate 33.
- `dev/verify.php` passes; the browser suite passes 16/16; the AdminCP data-access disclosure is
  current (429 checks, 124 files).
- **The deployment is configured and serving.** The operator applied unsafe mode with their own
  statement, enabled commerce and the storage/economy/recipes subsystems. The readiness checklist
  reports **8 ready · 1 needed · 2 to review**.
- The installed measurement is bound to the active contract's authority (16-byte items, 236
  character cells of 8×28, 240 vault cells of 8×30). The evidence cache belongs to the
  configuration it was produced under, and no fixture can overwrite it any more.

## 4. What is open — and who owns it

### 4.1 The operator (you must not do these)

| Open item | Where | What closes it |
| :--- | :--- | :--- |
| **Additional vaults**: the contract still says 120 cells of 8×15, switched off, while the deployment measures 240 of 8×30 | Server Modes → AutoConfigure universal draft → check → activate | the re-import now carries the measurement (the candidate is re-bound), so the line closes by itself |
| **Offline-activity flags**: `CustomAttack.Active` / `CustomStore.Active` are mapped but the game server must fill them in, or every write is refused | Server Modes → review the `offline_activity` mapping | map a column the deployment fills in, or remove that table |
| **Item catalogue**: the storefront has nothing to sell until a version is active | Commerce → Item catalogue | import or activate a version |

**Never write the installed configuration, run a live migration or activate a draft yourself.**
The operator does that through the AdminCP.

### 4.2 The development queue (yours)

1. **Community Rewards redesign** — the queued feature. It still has legacy account-origin
   currency selectors and legacy-reference handling to migrate.
2. **Unify the currency vocabulary** — **COMPLETED** (2026-10-30). Single canonical correspondence
   in `SemanticMapper::canonicalCurrencies()`, bidirectional vocabulary indexing (`currencyVocabulary()`),
   and typed draft derivation (`currenciesFromDraft()`) eliminating seed/profile dependencies.
   Documented in `docs/SDK_CURRENCY_VOCABULARY_UNIFICATION_2026_10_30.md`.
3. **The player profile has no browser proof.** Its page needs the site's whole service container
   (profile reader, rankings, commerce core, game connection) faked — a bigger harness than the
   Editor's.
4. **The four external-schema suites** still need `OMNIDRAGON_SCHEMA_REVIEW`:
   `CrossDatabaseUniversalCompatibilityTest`, `RankingSchemaTest`,
   `UniversalCompatibilityDashboardTest`, `UniversalSdkTest`.
5. **Profile and host authority removal** remains open migration work.

## 5. How to verify (cheapest first)

```powershell
C:\xampp\php\php.exe dev\fast.php lint                    # syntax of the changed files (<0.3s)
C:\xampp\php\php.exe dev\fast.php test <keyword>          # one domain's suites (<0.6s)
C:\xampp\php\php.exe dev\fast.php changed                 # lint + the tests that match the diff (<1s)
C:\xampp\php\php.exe dev\fast.php compat                  # the six SDK gates (~6s)
C:\xampp\php\php.exe tests\CommerceCore\run.php --portable --keep-going   # 8,796 checks / 166 suites (~4s)
C:\xampp\php\php.exe dev\verify.php                       # the whole portable gate (~60s)
npx playwright test --reporter=line                      # 16 browser checks (~15s)
```

Two rules for the harness:

- **A new offline fixture goes into `dev/run.php` *and* `dev/tests/runner-plan.php`** — the runner
  plan asserts that the tail of the plan is exactly that list. Then regenerate the index (below).
- **A new domain, page or suite goes into `dev/tools/ai-project-domains.php`**, then:

```powershell
C:\xampp\php\php.exe dev\tools\ai-project-index.php       # regenerate the index and the map block
C:\xampp\php\php.exe dev\tests\ai-project-index.php       # refuse a map that does not cover the workspace
```

The map guard (193 checks) fails the release gate when the map is stale, when an entry point belongs
to no domain, when a named file does not exist, when a domain names the retired package, when a
quoted number is wrong, when a command selects nothing, or when the handover goes missing.
**Never hand-edit the generated block of `docs/AI_FAST_MAP.md` or `docs/ai-project-index.json`.**

## 6. The invariants you cannot break

1. **Preserve unrelated local changes.** Never `git reset`, `git clean`, destructive checkouts or
   global reformatting. (This workspace is not a git repository.)
2. **Offline account enforcement** — verify `MEMB_STAT` / `ConnectStat = 0` inside the transaction
   before mutating characters, inventories, warehouses or balances.
3. **Byte/hex integrity** — exact varbinary/hex lengths (10/16/32 bytes per profile), item serials,
   the 2D warehouse bin-packing rules.
4. **Multi-profile compatibility** — all seven configured profiles through `ServerModes`,
   `UniversalDataAccess`, `GuildSchemaAdapter`, `AccountSlotAdapter`.
5. **Commerce and payment integrity** — prices, currencies, VIP rules, cooldowns, webhook signature
   verification, idempotency keys, rollback semantics.
6. **No live side effects** — no live HTTP on the installed site, no payment/SMTP providers, no live
   migrations, no installed configuration writes.
7. **Palette compliance** — the semantic CSS variables, and the MU rarity colours (Ancient cyan
   `#38bdf8`, Excellent green `#22c55e`, Harmony gold `#facc15`, 380 purple `#d946ef`) invariant in
   all nine palettes. After a CSS change: `dev/tools/template-frames.php default`,
   `dev/tools/template-palettes.php default`, `dev/tests/template-frames.php`.
8. **PHP 7.4 compatibility** — no `match` expressions (`dev/tests/php-compatibility.php`).
9. **Documentation discipline** — `docs/INCREMENTAL_OMNIDRAGON_PROJECT.md` is **append-only** with
   dated `##` entries; the project docs are CRLF, UTF-8 without BOM. Every slice gets a
   `docs/SDK_<SLICE>_2026_10_30.md` handoff.

## 7. The traps

- **`dev/fast.php map` and `AGENTS.md` used to drift** because the map was written twice. It is now
  generated. If you add a domain, add it to the taxonomy — do not hand-edit the map.
- **The profile is not the deployment.** `Presets::defaults('muemu')` describes a family
  (108 character cells of 8×12, 120 vault cells of 8×15). The measurement describes *this* server
  (236 of 8×28, 240 of 8×30). The candidate now carries the measurement; a measurement that cannot
  be trusted publishes nothing and changes nothing.
- **A candidate never carries an approval.** `format_verified`,
  `allow_unreviewed_serial_allocator` and the subsystems are the owner's, and the mode applies them.
- **`catch` types are not autoloaded**; parameter types, `instanceof` and `new` are. The eager
  `class_alias` bridge in `includes/backend/autoload.php` is permanent, not a retirement step.
- **The installed schema cache** (`includes/cache/universal-schema.cache.json`) belongs to the
  configuration it was produced under. A fixture that pairs the installed root with a temporary
  configuration must never publish into it — that defect existed and is now guarded.
- **The evidence bundle** lives outside the workspace:
  `C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility` (192 files
  hashed, 48 captured). Capture it with
  `powershell -ExecutionPolicy Bypass -File dev\tools\sdk-evidence-capture.ps1`.
- **Deletes**: use `rm "<path>"` (one target, recoverable). `Remove-Item` is blocked by policy.

## 8. If you change something

1. `dev/fast.php lint`, then the domain's `dev/fast.php test <keyword>`.
2. The fixture that proves it goes into the offline plan (`dev/run.php` + `dev/tests/runner-plan.php`).
3. `dev/fast.php compat` — the six gates.
4. `dev/verify.php` — the whole portable gate.
5. Regenerate the index (`dev/tools/ai-project-index.php`) if the taxonomy, the plan or a counted file
   changed; the map guard must pass.
6. Write the slice handoff `docs/SDK_<SLICE>_2026_10_30.md`.
7. Append a dated entry to `docs/INCREMENTAL_OMNIDRAGON_PROJECT.md` (append-only, CRLF).
8. Re-capture the evidence bundle and confirm 0 non-zero exits.
9. Update `AGENTS.md` and `docs/AI_FAST_MAP.md` **only** where the change makes them untrue.
