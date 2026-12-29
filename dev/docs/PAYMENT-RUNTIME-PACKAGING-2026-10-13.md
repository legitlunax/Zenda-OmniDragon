# Missing payment runtime in commercial packages

The reported PayPal response came from the shared dispatcher catching a PHP `Error`. The local deployed package's matching diagnostic identified `endpoint.php`, line 11 (the compressed YAK Pro body). Filesystem inspection confirmed that `includes/backend/src/Payments/Runtime.php` was absent even though the PayPal adapter calls `Runtime::boot()` before loading payment settings or creating a checkout. The omitted class explains the local class-loading failure and affects other adapters using the same runtime.

## Cause and correction

The manifest builder applied its case-insensitive runtime-directory exclusion to complete relative file paths. Its final slash-or-end match also treated `Runtime.php` as an excluded runtime directory. It now requires a directory separator after an excluded component, preserving source files with that basename. Regenerating the frozen manifest added exactly the missing protected class; all existing file entries and hashes were preserved. New packages identify as `2026.10-commercial.3`.

PackageRequirements now requires all backend application PHP source files, plus the autoloader/bootstrap, so a missing autoloaded class blocks publication. Each full build explicitly autoloads the shipped payment runtime and checks its static boot method/file location without running a CMS request, SQL connection or checkout. Reports include `payment_runtime_tests`.

The existing local `website` package was repaired by exclusively creating its missing YAK Pro protected class. Its own autoloader successfully loaded that class in a fresh PHP -n process using the existing signed license. No order, account, credential, configuration, license or XAMPP setting was changed, and no payment request was executed.

## Live repair artifact

`dev/artifacts/payment-runtime-fix.zip` contains only:

- `includes/backend/src/Payments/Runtime.php`, protected with YAK Pro and the existing package's portable license gate;
- `PAYMENT-RUNTIME-FIX.txt`, with installation instructions and the file checksum.

Extract the ZIP into the existing live CMS root (`website` on the reported installation), preserving the `includes` folder structure. The patch uses the existing license verifier/policy and contains no signing key, installed settings, credentials or customer data. Its ZIP CRC and exact restored-file bytes were verified. A future full package generated through the corrected owner builder includes the class automatically. The remote server was not accessed or changed by this repair.

`dev/tools/repair-payment-runtime.php` is the retained CLI repair helper. It restricts targets to an existing nested YAK Pro package inside htdocs, refuses existing class/artifact overwrites, stages and compile-checks the class, verifies the ZIP and installed file, then checks autoloading without booting payment processing. Its temporary workspace is removed.

## Verification

Initial commercial dependency/license/encoder contracts passed **273 checks**, including missing Runtime.php and PayPal gateway rejection cases and package-level runtime-file omission. PayPal provider contracts passed **27 checks**, and entry diagnostics passed **155**. The existing **34 PHP/12 JavaScript offline suites passed**. Changed/new source and fixture files passed PHP 7.4.33 syntax; the repair class passed the encoder's compile check. No live account/provider/SQL operation was exercised.

Final full verification: `commercial-licensing.php --build --localhost-build --http` passed **436 checks**. Both complete packages now protect **385 PHP files** and explicitly load the included payment Runtime.php through their own autoloaders. Domain/localhost gates, extracted-ZIP runtime, installer/AdminCP checks, owner panel and isolated HTTP flows passed. Synthetic packages/workspaces were removed. The separate live repair ZIP remains at dev/artifacts/payment-runtime-fix.zip.
