# YAK Pro commercial build migration

User-authorized scope: retain permanent domain licenses, replace PHPBolt with YAK Pro, keep tools/dependencies inside htdocs and include every dependency required by generated ZIPs. Existing owner credentials, signing key, issued licenses, historical build records and old downloads were preserved. XAMPP configuration and installed game/provider configuration were not modified.

## Implementation

- `YakProEncoder` runs the official pinned YAK Pro 3.0.0 CLI with PHP-Parser 5.6.2. Both tools live under the HTTP-denied owner tools directory. PHP-only temporary copies preserve inline HTML output, declarations, namespaces, include scope, return values and file-relative paths. Strings and if/loop flow are obfuscated; name changes and statement shuffling are disabled for legacy compatibility.
- Every protected output is compiled with PHP `-n -l`; a failed transformation or invalid generated label blocks publication. Public domain gates remain in protected PHP. The obsolete PHPBolt adapter was removed and the worker uses the existing PHP CLI without extension overrides.
- `Licensing/Crypto.php` loads the bundled sodium_compat fallback when native Sodium is unavailable. Signature format, domain/WWW/edition/identity checks and existing Ed25519 keys stay compatible. Source development retains its unlicensed behavior. Signer cleanup uses native secure erasure when available and releases PHP strings otherwise.
- ZIPs include sodium_compat 1.23.0 and random_compat 9.99.100 in original source form with their full licenses. The frozen runtime catalog lists all 115 library files, versions, commits and SHA-256 hashes. YAK Pro/PHP-Parser are build-only tools and are not required or copied into customer packages.
- `PackageRequirements` rejects missing, modified or misclassified transitive library files. The builder hashes all ZIP entries, extracts the actual ZIP's signed license/guard/verifier/library files and executes that extracted subset in a fresh `php -n` process before marking a build ready. Native DLL/configuration/download kits are excluded. A standalone CLI checker ships at `includes/config/private/check-runtime.php`.
- The panel shows YAK Pro and **Generate Obfuscated Website**. New history uses obfuscated counts; historical PHPBolt reports retain their original encrypted labels/counts. Installation/dependency/third-party guides were updated. Old PHPBolt installation guidance is explicitly historical.

## Executed verification

- `php dev/tests/commercial-licensing.php --build --localhost-build --http`: **430 checks passed**, with synthetic domain and localhost licenses, private SQLite/workspaces, two complete builds, real isolated HTTP routes/setup uploads and an authenticated owner-panel fixture. Each build protected **384 PHP files** and bundled all **115 runtime library files**. The standalone package checker and extracted-ZIP license verification passed without native license/protection extensions.
- Independent RFC 8032 Ed25519 signing and verification vectors passed through the PHP fallback. Missing/modified documents, unauthorized hosts, malformed fields and omitted/tampered runtime dependencies were rejected.
- `php dev/run.php --offline --node`: all selected **34 PHP and 12 JavaScript suites passed**.
- PHP 7.4.33 syntax checks passed for all 16 changed/new PHP source/test files. Every protected output in both full builds also passed compilation.
- Manifest comparison against the private pre-migration backup confirmed 118 new runtime/catalog/verifier/checker files, exclusion of the 12 historical native-kit files, and only the expected existing application changes (`LicenseVerifier.php` and installer documentation). Owner/development paths, native DLLs, signing keys and databases remain excluded.

Synthetic packages/workspaces and initial adapter fixtures were removed after verification. Source/recovery backups remain private under `license/private/commercial/backups/yakpro-20261013-010701`. No real customer license was issued/reissued and no installed MSSQL/account/provider operation was tested. Linux and live deployment behavior remain separate checks. Previously generated PHPBolt ZIPs must be regenerated through the panel to acquire the new runtime.
