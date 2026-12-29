# AdminCP implementation disclosure

Each unlocked AdminCP HTML page has a native expandable text panel above its
content. It works without JavaScript and uses the existing OmniDragon skin tokens.
The shell's existing authorization remains authoritative; the disclosure resolves
no SDK/database services and grants no access. Configuration-wrapper selections
are separately displayed only when their target permission allows them.

The offline inventory covers every PHP file in `admincp/modules/` (recursively,
including configuration and Commerce subpages) and `admincp/inc/`. Every file has
a SHA-256 snapshot and lexical categories/evidence. Literal include candidates are
not claimed as executed dependencies. Shared helpers are inventoried, not promoted
to proof that every caller executes every helper branch. Selected tabs, dynamic
includes, plugin implementations and transitive services remain review work.

Categories: Omniversal SDK (explicit entry point), LegacySDK (recognized inherited
class API, not a separately installed product), DirectSQL (SQL-shaped strings or
database execution calls requiring receiver review), Direct (configuration/file
APIs), Direct service (host backend composition), Hardcoded (explicit illustrative
audit model), NoSDK detected (no recognized local signal, never absence proof).
Multiple categories display Mixed / Review with an explanation. Permission config
reads can produce Direct; this does not imply a persistence bypass. SDK presence
does not imply exclusivity, readiness or host independence. There is deliberately
no fake live scan, fabricated full transitive review or automatic migration score.

Rebuild after source changes, from `C:\xampp\htdocs`:

```powershell
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tools\admin-data-access-inventory.php'
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tools\admin-data-access-inventory.php' --check
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\dev\tests\admin-data-access.php'
```

The panel reads the saved manifest only; it does not hash/read source at request
time. Missing inventory entries explicitly require review. The data directory is
denied direct HTTP access by Apache configuration. Hashes identify the inspected
snapshot, not a live freshness assertion. No configuration/database ownership was
changed. Browser appearance and keyboard interaction still need browser acceptance;
offline rendering tests do not replace that gate.