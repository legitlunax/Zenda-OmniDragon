# VIP Store configuration and recent log fixes

Requested on 2026-10-13; PHP 7.4 compatible. This work does not resume the closed refactoring engagement.

## Catalog editing

AdminCP VIP Store → Products supports adding VIP products and currency packs, removing products, and undoing a removal before saving. Existing codes remain read-only and cannot be reassigned to new products. VIP delivery still supports levels 1–3, with one enabled offer per level. The catalog allows up to 200 saved products.

Inactive drafts do not need valid amounts, prices, names or available currency references. Enabling a product validates those fields and its account currency. Removed products lose their future Tebex mappings. Saved orders, purchased rewards, currency definitions and provider order bindings are not rewritten.

`admincp/inc/vipshop-products.php` prepares the editor and validates the submitted catalog. Every existing product must be explicitly represented or marked for removal; missing rows cannot silently erase products. The final form marker detects incomplete native POSTs. JavaScript serializes product and Tebex rows separately to avoid PHP `max_input_vars` truncation, and restores controls after canceled submissions. Blank rows and templates are not saved as products.

## Saving and defaults

The VIP Store save handler uses the shared configuration repository's atomic `save()` method, which updates the current request's cache. Saved titles, product fields and provider settings appear immediately in the response.

Missing provider toggles default to disabled in both AdminCP and checkout. Fresh customer packages disable PayPal, MercadoPago, Tebex, Paymentwall and test payments; Xsolla already defaults to disabled in its separate private configuration. Sample currency products remain inactive until configured. Existing explicit installed provider settings and credentials are preserved.

Disabled Tebex does not require an API public token merely because a private key is retained. Its old duration/quantity mappings can be kept while pricing rules change; enabling it still requires valid offered variants, mappings and credentials. Paymentwall fallback flags are normalized to form-compatible values.

## Recent logs

At the user's request, the six application `.log`/`.jsonl` files in `includes/logs` were truncated once without deleting their files or changing XAMPP.

Sanitized records written afterwards identified missing request keys in the main template, login, registration and PayPal checkout, credit reads without wallet rows, and SQLSTATE 42000 errors in country enrichment and guild profile admission reads.

Read-only native schema and `TOP 0` compilation checks reproduced SQL Server error 402 for PDO_ODBC string parameters used in comparisons. Explicit varchar/char casts resolved the country parameter and guild name comparison probes. Country lookup limits, duplicate prevention, account binding and guild admission joins remain unchanged. No player rows, provider payments, rewards or schema changes were used for diagnosis.

A successful credit read with no wallet row now returns zero. Failed execution/fetches still raise the existing error and are not converted to a zero balance. Missing route/submit/PayPal-return fields use safe defaults instead of emitting PHP warnings.

## Verification

- 188 isolated AdminCP workspace checks, including actual rendered-form saves, catalog changes, inactive drafts, truncation rejection, code immutability, and real repository cache refresh.
- 66 VIP presentation/controller/administrator checks; the synthetic fixture was updated for current currency services and row-based forms.
- 15 real-browser checks on an isolated static fixture, including add/remove/undo, retry after canceled submission, a 200-row payload, 39 submitted fields, retained provider settings, and usable save controls.
- 15 empty-wallet/error checks, 92 task checks, 22 guild-language/profile checks, 73 typed administration checks, 41 Tebex checks and 27 PayPal checks.
- All 34 PHP and 12 JavaScript suites in the reviewed offline plan passed. PHP 7.4 lint and JavaScript syntax checks passed for changed files.
- Commercial manifest `.4` contains 2018 files, including the protected catalog helper, approved changed source hashes and disabled clean defaults. All 436 commercial checks passed, including two complete builds, packaged runtime dependencies, licensed PHP -n execution, installer/AdminCP probes and isolated HTTP denials. Each build protects 386 PHP files.

The tests use synthetic services, temporary configurations and owned preview files. The preview server and files were removed. Existing log entries from before each fix remain historical; actual new user requests provide deployment validation. Native payment processing and wallet mutations were not executed.
