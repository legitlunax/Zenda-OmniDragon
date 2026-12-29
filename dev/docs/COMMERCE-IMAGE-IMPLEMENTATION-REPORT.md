# Commerce image implementation report

## Files changed by this task

All paths are absolute. Several files already contained unrelated changes; those
were not reverted. No installed images, database rows or configuration were changed.

### Shared services

- `C:\xampp\htdocs\includes\commerce-core\Domain\Items\ItemImageResolver.php`
- `C:\xampp\htdocs\includes\commerce-core\Domain\Items\ItemTooltipService.php`
- `C:\xampp\htdocs\includes\commerce-core\Domain\Catalog\CatalogDraftPreview.php`
- `C:\xampp\htdocs\includes\commerce-core\Domain\Market\MarketService.php`
- `C:\xampp\htdocs\includes\commerce-core\Domain\Storage\MultiWarehouseService.php`
- `C:\xampp\htdocs\includes\commerce-core\Domain\Webshop\ItemPackageService.php`
- `C:\xampp\htdocs\includes\commerce-core\Domain\Webshop\WebshopCatalogService.php`
- `C:\xampp\htdocs\includes\commerce-core\Admin\GlobalCatalogWorkspace.php`
- `C:\xampp\htdocs\includes\commerce-core\Admin\ItemImagePublisher.php`
- `C:\xampp\htdocs\includes\commerce-core\Api\ItemGateway.php`
- `C:\xampp\htdocs\includes\backend\src\Commerce\WorkshopPresenter.php`

### Admin/player rendering

- `C:\xampp\htdocs\admincp\modules\commerce_core\workspace.php`
- `C:\xampp\htdocs\admincp\modules\commerce_core\webshop.php`
- `C:\xampp\htdocs\admincp\modules\commerce_core\feature\products.php`
- `C:\xampp\htdocs\admincp\js\commerce-recipes.js`
- `C:\xampp\htdocs\admincp\js\commerce-catalog.js`
- `C:\xampp\htdocs\templates\default\inc\webshop.php`
- `C:\xampp\htdocs\templates\default\inc\workshop.php`
- `C:\xampp\htdocs\templates\default\inc\workshop\item-card.php`
- `C:\xampp\htdocs\templates\default\inc\workshop\workbench.php`
- `C:\xampp\htdocs\templates\default\inc\item-market.php`
- `C:\xampp\htdocs\templates\default\js\item-market.js`
- `C:\xampp\htdocs\templates\default\js\commerce-images.js` (new)
- `C:\xampp\htdocs\templates\default\css\commerce-images.css` (new)

### Tests/documentation

- `C:\xampp\htdocs\dev\tests\admin-workspace.php`
- `C:\xampp\htdocs\dev\tests\webshop-catalog-images.php`
- `C:\xampp\htdocs\dev\tests\webshop-package-modules.php`
- `C:\xampp\htdocs\dev\tests\recipe-builder.js`
- `C:\xampp\htdocs\dev\tests\commerce-images.js` (new)
- `C:\xampp\htdocs\dev\tests\commerce-image-themes.php` (new)
- `C:\xampp\htdocs\tests\CommerceCore\Unit\ImageAssetsTest.php` (new)
- `C:\xampp\htdocs\dev\docs\COMMERCE-IMAGE-ASSETS.md` (new)
- `C:\xampp\htdocs\dev\docs\COMMERCE-IMAGE-IMPLEMENTATION-REPORT.md` (new)

## Observed passing verification

- Commerce Core runner: 2,226 checks, 27 isolated suites, including 16 new asset checks.
- WebShop catalog images: 54 checks.
- Workshop page: 119 checks.
- Workshop UI: 40 checks.
- Recipe builder: 42 checks.
- Package modules: 18 checks.
- Product form: 10 checks.
- Synthetic theme/subdirectory/publication: 7 checks.
- Shared image browser-handler fake DOM: passed.
- Catalog editor and gallery JavaScript fixtures: passed.
- Item Market UI: 14 checks.
- PHP lint: all 24 edited/new PHP files passed.
- JS syntax: all six edited/new standalone JavaScript files passed.

## Failures and limits

- Admin workspace reproduces the known failure at line 621: “Seeding the default
  catalogue goes through the catalogue service.” Earlier inline-script assertions
  now allow external `src` scripts but still reject executable inline scripts.
- Gallery-resolution fixture fails at line 40, “Gallery asset resolves from
  website runtime path.” It hardcodes `C:/xampp/htdocs/website/...`, unlike this
  workspace. No fixture-path or reference-gallery behavior was changed.
- Scoped `git diff --check` is not clean against HEAD: existing work in touched
  files includes whitespace/CRLF issues, including WebShop admin/catalog/package
  sources. Broad checks also find unrelated files. No unrelated commerce code
  was normalized merely to clear the check.
- Only the default theme is installed. Synthetic tests cover alternate-theme
  policy; there is no installed GlobalMu Workshop coverage.
- No authenticated browser session was exercised. Responsive rendering,
  real network failures, CSP behavior, keyboard/tooltips and live upload refresh
  still need authenticated admin/player browser verification.
- The recipe asset map covers the existing active catalog payload and exact
  addresses in the loaded draft. A manually typed address outside that map
  displays category representation until a server-rendered reload; it does not
  guess a filename or issue a request per card. Very large catalog payload size
  has not been benchmarked.
- Explicit HTTP(S) artwork is preserved syntactically, not fetched server-side;
  browser failures use the shared fallbacks. Custom resolver constructor string
  compatibility remains unversioned; deployment resolvers are versioned.
- No new symlink-creation fixture was exercised on Windows. Resolver checks
  reject symlink files/parents and mapped-content corruption is regression-tested.
- The commercial package audit is an include-only fixture, not a standalone
  executable; it was not reported as an executed package audit. Package rendering
  and Commerce Core package suites were run instead.

No purchase, crafting, item-support or feature-toggle rules were intentionally
changed. Category 9 artwork and existing publication storage locations remain
untouched. See `C:\xampp\htdocs\dev\docs\COMMERCE-IMAGE-ASSETS.md` for the contract.