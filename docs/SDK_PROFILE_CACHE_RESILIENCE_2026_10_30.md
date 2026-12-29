# The profile cache is an optimisation, never a requirement — 2026-10-30

**Slice:** every player profile and guild profile refused with *"Your request could not be processed, please
contact the support team."*
**Status:** implemented and verified.

## 1. The symptom

Every public player profile — and every guild profile — answered with `error_21`:

> Your request could not be processed, please contact the support team.

## 2. The cause

`weProfiles::__construct()` checked its two cache directories and **refused to construct** when they were
missing:

```php
$this->_guildsCachePath = __PATH_CACHE__ . 'profiles/guilds/';
$this->_playersCachePath = __PATH_CACHE__ . 'profiles/players/';
$this->checkCacheDir($this->_guildsCachePath);
$this->checkCacheDir($this->_playersCachePath);
```

and `checkCacheDir()` threw `lang('error_21')` when the directory did not exist or was not writable.

**Nothing creates those two directories.** `includes/cache/` has `admin-security`, `automatic-tasks`,
`backend-rate-limits`, `sessions` and `setup-sessions` — every one of them provisioned by the code that
uses it — but `profiles/players/` and `profiles/guilds/` were provisioned by nobody. A deployment that had
never opened a profile page could never open one.

### Why the SDK triggered it

`Schema::fingerprint()` binds the cache identity to the **activated draft**:

```php
if (PublishedAuthority::isDraft()) {
    unset($identity['server_files']);
    $identity['capabilities'] = $capabilities;
    $identity['item_format'] = $format;
}
```

The profile cache file is named after that fingerprint. So **activating a universal draft renames every
profile cache file** — every profile became a cache miss at once, and the missing directory turned that miss
into a dead page. That is why the profile broke right after the draft was activated.

### Why it was never caught

`dev/tests/draft-public-profiles.php` **pre-created** the two directories in its fixture, so the fixture
passed while the deployment failed. The fixture was covering a path the deployment never had.

## 3. The fix

**The cache is an optimisation, so it can never fail the page.**

1. **The directory is created on demand.** `checkCacheDir()` creates it when it is missing.
2. **An unusable cache is not an error.** If the directory still cannot be used, the cause is *reported*
   (`PROFILE_CACHE_UNAVAILABLE`) and the profile is **read live** instead.
3. **The cache writers tolerate it.** Both writers keep the data in memory for the request and only write
   when the cache is usable.
4. **`checkCache()` reads live** when there is no usable cache, instead of refusing.

The page now renders on a deployment whose cache directories were never created, whose cache was purged, or
whose cache volume is read-only.

## 4. The proof

### New mode — `dev/tests/draft-public-profiles.php`

A new `no_cache` mode **never creates** the two cache directories, and proves that:

- the player profile raises **no** error and still publishes the character;
- the guild profile raises **no** error and still publishes the guild;
- both directories are **created on demand**.

The fixture now runs six isolated modes: `legacy`, `premaster`, `draft`, `incomplete`, `incomplete_guild`
and `no_cache` — **159 checks** (was 153).

### The armory on the same page

The profile's equipped-armory panel reads the commerce runtime:

```php
try{
    $core=backend()->services()->get('commerce.core');
    $armory=new \WebEngine\Backend\Character\Armory($core->tooltip(),null,$core->api()->items());
    $armoryView=$armory->decodeEquipment(...,$core->codec(),...);
}catch(Throwable $error){$armoryError='Equipment is unavailable for this inventory configuration.';}
```

It is already inside its own `catch`, so a commerce runtime that refuses — because no universal draft is
activated — degrades to *"Equipment is unavailable for this inventory configuration."* instead of taking the
page down. The profile, the armory, the market, the guild and the ranking fixtures all pass unchanged.

## 5. Validation

- Portable unit baseline: **8,585 checks / 162 isolated suites** — no regression.
- `dev/tests/draft-public-profiles.php`: **159 checks across six modes**.
- Profile, armory, market, guild and ranking fixtures all pass: character armory, character market
  profiles, character market snapshots, guilds, guilds language, ranking public links, kayito public reads.
- `dev/fast.php compat`: three SDK gates pass.
- `dev/verify.php` portable baseline: **passed**.
- The PHP 7.4 compatibility gate passes.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 6. What the operator sees now

The player profile and the guild profile render. The equipped armory renders when commerce is configured by
an activated draft, and says *"Equipment is unavailable for this inventory configuration."* when it is not —
which is the honest answer for a deployment whose commerce contract is not configured yet.

## 7. Still open

1. **The player warehouse page and the editor use two different storage authorities** over one table set.
2. **The global legacy autoload bridge is still eager** — ~33 legacy alias classes resolved on every
   production bootstrap.
3. **Profile/host authority removal** — the profile mapping files are still a runtime-adjacent layer.
4. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`.
5. Browser integration, live SQL Server credential login and deployment validation remain separate gates.
