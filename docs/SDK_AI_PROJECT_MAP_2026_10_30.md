# The AI project map — 2026-10-30

**Slice:** the project was hard to know. The map existed, but it was partial, hand-written in two
places, and already wrong.
**Status:** one generated index, one generated inventory, and a gate that refuses a map which does
not cover the workspace.

## 1. What was wrong

`docs/AI_FAST_MAP.md` was a good document that had stopped being true:

- it described **eight** domains, while the workspace has **twenty-nine**; the accounts, the API,
  the payments, the tasks, the installer, the support, the social sharing, the Discord link, the
  licensing, the events, the character services, the news and the downloads were simply not there;
- it pointed the Webshop, the Item Market and the Workshop at
  `includes/commerce-core/Application/…` — the **retired** package that now holds nothing but
  `class_alias` forwarders;
- `AGENTS.md` quoted **37 unit suites (2,651 checks)** and **67 offline suites**; the workspace has
  **166 portable unit suites (8,796 checks)** and **95 fixtures in the release plan**;
- `dev/fast.php map` kept a **second, hand-written copy** of the map, with the same retired paths
  and a file name (`modules/castle-siege.php`) that does not exist;
- nothing refused any of it. A document that is wrong is worse than a document that is missing,
  because a model trusts it.

The root cause is structural: the map was written twice — by hand, in prose — so it drifted.

## 2. What the slice builds

### 2.1 One taxonomy, one index, one map block

- `dev/tools/ai-project-domains.php` — **the** taxonomy: 29 domains, each with its public pages,
  its administration modules, its API endpoints, its backend authority, its views, its tests, its
  fast command and its documents. It is data, not prose.
- `dev/tools/ai-project-index.php` — the generator. It validates that every path in the taxonomy
  exists, expands the directories into their files, matches the unit suites and the offline
  fixtures of each domain, and writes two things:
  - `docs/ai-project-index.json` — the **machine-readable** index: load it instead of grepping.
  - the **generated inventory block** of `docs/AI_FAST_MAP.md`, between two markers.
- `docs/AI_FAST_MAP.md` — rewritten: a 60-second orientation, the authority chain, the three facts
  that break things when they are wrong, the **verification ladder** (cheapest command first), the
  generated inventory, **nine recipes** (add a page, add an administration page, add an SDK
  mechanism, change a commerce surface, change the schema, add a unit suite, add a fixture, change
  a style, retire something), the gates and what each proves, and where the knowledge lives.
- `AGENTS.md` — refreshed: the same rules, the **correct** numbers, the pointers to the map and to
  the index, and a sixth rule: *never hand-edit the generated block or the index*.

### 2.2 One source of truth for the CLI too

`dev/fast.php map` no longer carries a hand-written map. It reads `docs/ai-project-index.json` and
prints the head of each domain with the count of the rest. `php dev/fast.php map workshop` now
answers with the files that exist, not with the files that used to exist.

### 2.3 The gate that refuses a wrong map

`dev/tests/ai-project-index.php` — **187 checks** — proves:

1. the index is exactly what the generator produces today (no manual edit, no stale timestamp);
2. **every entry point belongs to a domain**: every public page, every administration module, every
   API endpoint and every backend namespace — a path that no domain claims fails;
3. **every file the index names exists**;
4. **no domain names the retired `includes/commerce-core/` package as an authority**, and the map
   does not point a domain at the retired application;
5. the **numbers** the map and `AGENTS.md` quote are the numbers of the workspace: every unit suite
   file, the portable suites plus the external-schema suites, every offline fixture, every backend
   source file, the domains;
6. **every command the map offers selects at least one suite**, and a unit command is only offered
   when it selects a unit suite.

The fixture entered the offline release gate and the compatibility gate, which now runs **five**
gates: independent composition 509, surface compatibility 311, entry point 4, commerce readiness 76
and the project map 187.

## 3. What the map covers now

29 domains: accounts and access · webshop · item market · workshop · character market and armory ·
character services · guilds · rankings and Hall of Honor · VIP, votes and gift codes · lottery and
Castle Siege · warehouse and inventory · events · news, downloads and site content · support ·
social sharing and Discord · payments and checkout · the OmniDragon API · the Omniversal SDK · the
universal database layer · server modes and the universal draft · the Control Center · commerce
administration · player administration · content administration · automatic tasks · theme and
palettes · the installer · the legacy classes · commercial licensing.

## 4. The proof

- `dev/tests/ai-project-index.php` — 187 checks, in the offline plan and in the compatibility gate.
- `dev/fast.php compat` — six gates pass (the map guard is the fifth; the deployment-derived commerce candidate is the sixth).
- `dev/fast.php map <domain>` — reads the generated index.
- Portable unit baseline: 8,796 checks / 166 isolated suites.
- `dev/verify.php` portable baseline: passed.
- Browser suite: 16 passed.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action by this
  work.

## 5. What is still open

1. The **player profile** has an offline proof but no browser proof.
2. The four **external-schema suites** still need `OMNIDRAGON_SCHEMA_REVIEW`.
3. The **OmniDragon SDK page** is not in the browser suite yet; rendering it offline needs a booted
   kernel.
4. The taxonomy is a first cut: a domain may still deserve to be split, and the recipes will grow
   as the migration continues. The guard makes every such change cheap and safe.
