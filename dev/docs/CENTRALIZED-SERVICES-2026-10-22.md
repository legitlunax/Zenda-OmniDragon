# Centralized services: audit, migration guide and extension recipes

Status: audit complete. One consolidation landed (`community.rewards`). This document records
what is already centralized, what was migrated on 2026-10-22, and the recipe for the remainder.

## 1. Audit result: the hardcoded-module migration is largely already done

Before changing anything, the tree was measured. Most modules that *look* like separate
hardcoded inventories are already thin adapters over one backend. Evidence:

| Surface | Finding |
| --- | --- |
| `api/payments/*.php` and `api/vipshop/*.php` | Byte-identical 2-line shims. Both call `Payments\Endpoint::dispatch()`. Kept deliberately as backward-compatible URL aliases. |
| `modules/webshop.php` | 2-line shim: `require __DIR__.'/usercp/webshop.php'`. |
| `modules/usercp/webshop.php` | Resolves `commerce.core`, `webshop`, `webshopCatalog`, `itemPackages`, `multiWarehouse`, `tooltip` from the container. |
| `modules/usercp/vipshop.php` | Resolves `payments.shop`. |
| `includes/commerce-core/Domain/Items/Hex*ByteCodec.php` | Not duplication. Three distinct byte layouts behind `ItemCodecInterface`; `Hex32ByteCodec` delegates to `Hex16ByteCodec`. |
| `includes/backend/src/Game/InventoryFormats.php` | One catalog-driven decoder parameterized by adapter; data lives in `includes/backend/resources/kayito97k-items.json`. |

`includes/backend/src/Kernel.php` already registers ~35 services in a `Container` with lazy,
memoized factories and circular-dependency detection.

### The one real remaining violation

`VoteShop` (Community Rewards) was the only domain service still constructed ad hoc:

- **5 construction sites** bypassed the container (`modules/usercp/voteshop.php`,
  `admincp/modules/voteshop.php` x2, `admincp/modules/socialshares.php`,
  `admincp/modules/discordlink.php`).
- `VoteShop::_vipShopInstance()` built its **own** `VIPShop` with different arguments than the
  containers `payments.shop`: connection `ZendaWeb` + origin `Me_MuOnline` versus
  `MuOnline` + origin `MuOnline`. That divergence is intentional legacy behaviour, so it was
  preserved verbatim -- but it is now injectable instead of hardcoded.

## 1b. Second sweep: 48 remaining constructions, and why most must stay

A second pass scanned 316 PHP files under `modules/`, `admincp/`, `api/`, `includes/payments/`
and `templates/` for ad-hoc construction of legacy classes. It found 48 sites, concentrated in
a few classes:

| Class | Sites | Mutable per-request state | Verdict |
| --- | --- | --- | --- |
| `Character` | 8 | yes (`$_cName`, character context) | keep per-request |
| `CreditSystem` | 6 | yes (`_configId`, `_configTable`, `_configUserColId`, ...) | keep per-request |
| `Account` | 4 | yes (`userid`, credentials) | keep per-request |
| `News` | 3 | yes (`_id`, `_language`, `_title`, `_content` + setters) | keep per-request |
| `Vote` | 2 | yes (`_userid`, `_username`, `_votesideId`, `_ip`) | keep per-request |
| `NewRankings` | 2 | no (memoized read cache only) | **centralized** |
| others (`CharMarket`, `Email`, `Handler`, `login`, `Plugins`, `Login`) | 1-3 | yes | keep per-request |

**The trap: most of these are record objects, not services.** `CreditSystem` selects the active
currency into instance fields; `News` and `Vote` hold the record being edited or voted for. If
they were registered in the `Container`, the memoizing `get()` would hand the *same* instance to
every call site in a request, so editing one news item would overwrite another's draft and
switching currency in one panel would leak into another.

So the rule is the opposite of "containerize everything":

> Register a service only when the object is **stateless per request or a pure read cache**.
> Mutable record objects must keep a fresh instance per call site.

Centralizing `CreditSystem` because it appears six times would have looked like a textbook DRY
win and shipped a cross-panel currency-contamination bug. Deduplicate the *construction boilerplate*
if it hurts, but do not share the instance.

`NewRankings` qualified on both counts: it only memoizes ranking definitions, and the container
already shared one instance for the public ticker. The two AdminCP sites now resolve
`rankings.reader` instead of building a third and fourth copy.

## 2. What changed

1. `includes/backend/src/Kernel.php` -- registered `community.rewards`:

   ```php
   // Community Rewards owns one shared VoteShop per request instead of each controller building its own.
   $this->container->set('community.rewards', function (): \VoteShop { return new \VoteShop(); });
   ```

   The factory passes **no** arguments, so `VoteShop::__construct()` keeps its existing
   ZendaWeb -> Me_MuOnline connection fallback and its `loadConfig('voteshop')` behaviour.
   Nothing about production behaviour changes; only the instance count drops from one per call
   site to one per request.

2. The 5 call sites now resolve `backend()->services()->get('community.rewards')`.

3. `includes/classes/class.voteshop.php` -- optional third constructor argument
   `?VIPShop $store = null`, stored in the existing `$_vipShop` slot. `_vipShopInstance()` is
   unchanged, so the legacy lazy default still applies when nothing is injected.

4. `dev/tests/admin-module-workspace.php` -- the fake container now answers
   `community.rewards` with the existing `VoteShop` stub.

5. `admincp/modules/newrankings_manager.php` and `admincp/modules/mconfig/newrankings.php` --
   now resolve the already-registered `rankings.reader` instead of constructing `NewRankings`
   again. Same class, same memoized read cache, already shared with the public ticker.

6. `dev/tests/kayito-public-reads.php` and `dev/tests/admin-module-workspace.php` -- their fake
   containers now answer `rankings.reader` (and `community.rewards`) with the stubs each fixture
   already declared. Both fixtures throw on an unknown service id, so this is what keeps the
   controller renders honest.

This is step 4 of the recipe below happening for real: the first `rankings.reader` edit broke
`kayito-support.php` (exit 255, "Unexpected fixture service") until the fixture learned the id.

### Verification

- `php dev/run.php --offline` -- exit 0, all selected checks passed, zero FAIL/Fatal/Warning.
- `php -l` clean on all 7 touched files.

## 3. Migration recipe for the remaining modules

Use this for any legacy class still reached with `new Something()` in a controller.

1. **Register** the service in `Kernel::__construct()`, next to its domain neighbours:

   ```php
   $this->container->set('castle.siege', function (): CastleSiege\Service { /* ... */ });
   ```

   Use a dotted `area.feature` id. Register the factory **without** eager arguments when the
   legacy constructor has fallback logic you want to keep verbatim.

2. **Delete the ad-hoc construction**, replacing every `new Something()` with:

   ```php
   $service = backend()->services()->get('area.feature');
   ```

3. **Expose legacy seams as optional constructor arguments.** Do not reach for the container
   from inside a class; that hides the dependency. Pass it in.

4. **Update test fixtures.** Any fixture that fakes `backend()->services()` must answer the new
   id, otherwise the controller silently degrades into its `catch` block and renders an error
   message instead of data. This is the main way a container migration can pass tests while
   still being broken -- assert on rendered output, not just on exit code.

5. **Run** `php dev/run.php --offline` and the touched module's own fixture.

### Do not delete backward-compatible shims

`api/payments/*` and `api/vipshop/*` are byte-identical on purpose. Payment providers are
configured by absolute URL in merchant dashboards; removing one layout breaks live checkouts.
Keep both, or keep neither -- never keep one and silently drop the other.

## 4. Extension recipes

### 4a. Substitute an implementation at deploy time

Drop a trusted provider in `includes/backend/providers/`. It receives the kernel before any
service is resolved:

```php
<?php
return static function (\WebEngine\Backend\Kernel $kernel): void {
    $kernel->services()->replace('community.rewards', static function () {
        return new MyCommunityRewards(); // Deploy/autoload this implementation.
    });
};
```

`replace()` refuses unknown ids and refuses to swap a service that has already been resolved, so
a single request can never end up holding two instances of the same service.

### 4b. Add a whole new domain service

```php
// includes/backend/src/Lottery/DrawService.php
namespace WebEngine\Backend\Lottery;

final class DrawService
{
    public function __construct(private ConnectionProvider $connections) {}

    public function draw(string $username): array { /* ... */ }
}
```

```php
// Kernel::__construct()
$this->container->set('lottery.draw', fn (): Lottery\DrawService
    => new Lottery\DrawService($this->connections()));
```

Autoloading is name-based: `WebEngine\Backend\X\Y` maps to `includes/backend/src/X/Y.php`, and
`ZendaMod\CommerceCore\X\Y` maps to `includes/commerce-core/X/Y.php`. No Composer step.

### 4c. Parameterize an inventory instead of forking it

The existing codecs are the pattern to copy. Add a layout as a variant behind the same contract
rather than writing a new class that copies a decode routine:

```php
final class Hex20ByteCodec implements ItemCodecInterface
{
    private ?array $layout;

    public function __construct(?array $layout = null)
    {
        if ($layout !== null) {
            // Authored deployment contract, never a user-supplied verification flag.
            $valid = ['vendor20-serial64-tailff-v1'];
            if (!in_array((string)($layout['id'] ?? ''), $valid, true)
                || ($layout['verified_by_deployment'] ?? false) !== true) {
                throw new \DomainException('An evidenced deployment layout is required.');
            }
        }
        $this->layout = $layout;
    }

    public function byteSize(): int { return 20; }

    public function encode(array $item): string
    {
        if ($this->layout === null) {
            throw new \DomainException('The extended vendor layout is unverified and read-only.');
        }
        // Reuse the shared base layout; only the extension differs.
        $base = $item; unset($base['raw']);
        return (new Hex16ByteCodec())->encode($base) . $this->tail($item);
    }

    public function decode(string $binary): ?array { /* mirror of encode */ }
}
```

Register the id in `includes/commerce-core/Resources/codec-layouts.php`. Unverified vendor
layouts stay read-only: `writable()` returns false and `encode()` throws, so a deployment can
read an unknown format without ever writing a corrupt item back to the game database.

## 5. Known pre-existing failure (not caused by this migration)

`php dev/tests/admin-module-workspace.php` fails at the directory-card assertion
(`//a[@data-module-card]` expected to be 17). Cause: `adminmodules_available()` globs the real
`admincp/modules/mconfig/*.php`; this machine has 24 installed extension modules and 11 are
excluded, so the directory legitimately renders more than 17 cards. The assertion is
environment-sensitive and fails identically on a pristine checkout. It is not part of the
offline regression plan. Fix by asserting against the fixture's own module list rather than a
hard-coded integer.
