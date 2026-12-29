# Public palette frames

The default template loads `css/components/containers.css` after its route CSS.
`css/palettes.json` remains the palette catalog. The existing
`#mu-palette-stylesheet`, `data-theme-color` and scoped `mu.preferences` storage
remain the only palette mechanism. No new selector or runtime color calculation.

## Ownership

- `dev/tools/template-frame-contract.php`: reviewed frame inventory, tier and
  available pseudo-element slot. Add new reusable components here, not to a broad
  class-name heuristic. Semantic alerts, item rarity, cells and native inputs
  must not join the decorative ring inventory.
- `dev/tools/template-frames.php`: builds the shared frame CSS. Panel, secondary
  card and control intensities; menus keep their original positioning. Explicit
  `.mu-frame-panel`, `.mu-frame-card`, `.mu-frame-control` utilities allow opt-in.
  `data-frame="none"` opts a component out.
- `dev/tools/template-frame-palettes.php`: generates `--theme-frame-*` from each
  existing palette's hue and mode. Silver remains neutral. Functional
  error/success/warning tokens deliberately do not rotate with the palette.
- `dev/tools/template-palettes.php default --frames-only`: updates semantic
  tokens in the combined fallback and all nine split files without recoloring
  any source stylesheets. The normal palette rebuild also emits these tokens.
- The old heuristic `template-container-accent.php` was retired. It must not
  recreate the previous top-stripe decoration.

The ring uses a 1px masked gradient in an explicitly owned pseudo-element.
It inherits the component radius, cannot intercept clicks and never changes the
component background. Unsupported masking retains a solid palette border and
halo. Native fields retain solid borders with focus feedback, rather than
attempting pseudo-elements on replaced elements. Reduced-motion disables frame
transitions; forced-colors removes decorative rings in favor of system borders.
Avoid adding an outer frame to transparent modal wrappers that already contain a
framed modal body. Do not move scrolling boundaries to accommodate a halo.

## Validation

From `C:\xampp\htdocs`, using the installed PHP executable:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\template-frames.php
node C:\xampp\htdocs\dev\tests\template-frames-browser.js
```

The browser runner uses only a synthetic static page, allowlisted CSS/JS and a
fresh temporary Chrome profile. It never requests the installed CMS, executes
PHP over HTTP or connects to SQL. It covers nine palettes at 1440, 390 and 320px,
runtime switching, storage restoration/cross-tab events, pointer clicks, keyboard
focus, dialogs, dropdown links, reduced motion, semantic field states and
horizontal overflow. It also runs the existing preferences browser fixture.
Screenshots go to the OS temporary directory; its owned browser profile/server
are cleaned up. `CHROME_PATH` can override the installed Chrome executable.

Recorded checks: 346 source contracts; 891 browser assertions plus the existing
40 preference assertions. Focused armory/exchange fixtures passed 50/37 checks.
The general offline runner stops at the account-dashboard artwork/sidebar
assertion (line 140), in markup not modified by this feature. Therefore the
general suite is **not** certified green. Actual authenticated pages, production
transactions, a full browser/device matrix, quantitative contrast auditing and
visual approval of every route remain outside the isolated verification.