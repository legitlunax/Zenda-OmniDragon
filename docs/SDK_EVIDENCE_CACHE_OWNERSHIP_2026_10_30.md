# The evidence cache belongs to its configuration — 2026-10-30

**Slice:** the universal schema measurement was published in a cache that did not belong to it.
**Status:** the cache is resolved from the configuration it was produced under, the activation path cannot publish into another configuration's cache, and a permanent fixture proves it.

## 1. What was wrong

The universal schema evidence is a *measurement of one deployment*: the columns of its game and
account databases, the geometry they imply, the capabilities they allow. It is published in
`includes/cache/universal-schema.cache.json`, next to the configuration it was measured under, and
every reader refuses evidence that was produced under another contract.

The **publication** side did not hold that rule. `ServerModes` published the evidence in
`$this->root . '/includes/cache/universal-schema.cache.json'` — the cache of the *root* the server
modes were constructed with — while the evidence it published was produced under
`$this->config`, the *configuration* they were constructed with.

Those are the same deployment in production. They are not the same deployment in a fixture. Several
fixtures pair the **installed root** with a **temporary configuration**:

- `dev/tests/season21-server-modes.php` — `new ServerModes($root, $repository, $registered)`
- `dev/tests/server-mode-draft-creator.php`
- `dev/tests/autoconfigure-unsafe-mode.php`
- `dev/tests/autodraft-runtime.php`
- `dev/tests/setup-detection.php`
- `tests/CommerceCore/Unit/OmniDragonDraftProjectionParityTest.php`

When such a fixture activated a profile with synthetic schema facts, the activation published that
synthetic measurement into the **installed** cache. The installed deployment was then serving
another database's geometry: a 32-byte SPK layout with 118 inventory cells and no measured
warehouse, while its own contract describes 236 character cells and a 240-cell vault.

The symptom was not a crash. It was a *wrong answer*: the readiness checklist reported "the
deployment published no measured geometry", the published container geometry refused the contract,
and the vault surfaces disagreed with the measurement — all of it caused by a fixture, far away from
the deployment.

## 2. The fix

The cache is now resolved from the configuration, not from a root:

- `WebEngine\Backend\Config\Repository::directory()` and `Repository::cacheFile(string $name)` — the
  cache is the **sibling of the configuration directory**, so evidence produced under one
  configuration never lands in the cache of another one. The installed layout is unchanged:
  `<root>/includes/config` → `<root>/includes/cache`.
- `ServerModes::universalInspect()`, `ServerModes::activate()` and `ServerModes::load()` publish and
  read the evidence in `$this->config->cacheFile('universal-schema.cache.json')`.
- `Kernel` and the administration diagnostics resolve the manager's cache the same way.

A fixture that pairs the installed root with a temporary configuration now writes into the
temporary configuration's own cache, or into none at all when that cache directory does not exist.
The installed evidence is left alone.

The rule is now the one the code already followed on the reading side: **the evidence belongs to
the configuration it was produced under**, and it is bound to the contract in force
(`AutoDraftRuntime::cacheAuthority()`).

## 3. The permanent check

`dev/tests/evidence-cache-ownership.php` — **10 checks**:

1. the installed configuration owns the installed cache, and a configuration in another place owns
   its own;
2. an activation of a temporary configuration leaves the installed evidence **byte-identical**
   (hash and timestamp);
3. the evidence is published in the cache of the configuration it was produced under, and it is
   bound to no contract when there is no activated contract — never to another one;
4. no production path publishes evidence in a cache that belongs to another configuration.

It entered the offline release gate. A full sweep of the 114 offline fixtures — every one of them
run in turn against the installed cache's timestamp — now reports **no writer at all**.

## 4. The proof

- `dev/tests/evidence-cache-ownership.php` — 10 checks.
- The offline fixture sweep: 114 fixtures, 0 writers of the installed cache.
- `dev/fast.php compat` — six SDK gates pass: independent composition 509, surface compatibility
  311, entry point 4, commerce readiness 76, project map 187, deployment candidate 26.
- Portable unit baseline: 8,796 checks / 166 isolated suites.
- `dev/verify.php` portable baseline: passed.
- The installed measurement was restored by the platform's own scan (a read-only catalog read) and
  is bound to the authority of the active contract: 16-byte items, 236 character cells of 8×28,
  240 vault cells of 8×30 for the account warehouse and for the additional vaults.

## 5. What is still open

1. The installed contract still describes the additional vaults as 120 cells of 8×15 and switches
   them off, while the deployment measures 240 cells of 8×30. Re-importing the contract from the
   measurement (AutoConfigure universal draft) closes that line of the checklist.
2. The **offline-activity flags** `CustomAttack.Active` and `CustomStore.Active` have to be filled
   in by the deployment, or the write is refused.
3. The **item catalogue** has to be confirmed in the deployment database.
