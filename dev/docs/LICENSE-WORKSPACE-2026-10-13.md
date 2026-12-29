# Website source integrated into the license workspace

On 2026-10-13, the user explicitly requested the entire website inside the license system and no website files in the `htdocs` root. Release `2026.10-commercial.9` uses `C:\xampp\htdocs\license\private\commercial\website\` as the editable CMS source. Entry points, `admincp/`, `api/`, `includes/`, `install/`, `modules/`, `templates/`, customer README and all `dev/` tools moved together. Their paths relative to the CMS root remain compatible.

The `htdocs` root retains workspace launchers, editor/Git configuration, concise project instructions and Apache routing. `http://localhost/` redirects to `http://localhost/license/panel/`. The source remains inside the HTTP-denied `license/private/` directory; the standalone workspace dashboard and static synthetic preview use the relocated `dev/workspace/` files.

Builder code, release preparation, frozen-manifest checks, reviewed fixtures and workspace commands use the nested source. Customer ZIPs retain the normal installable website layout without the license-system directory prefix. The editor exposes named source, builder, panel and workspace folders; focused context commands describe the new paths.

Existing owner records, signing material, installed configuration, license/build history and generated packages were preserved. Git recovery history remains under the root `.git` pointer; source moves are recorded as local changes without publishing. Private/runtime files and generated output remain excluded. Historical release reports retain their original facts.

Verification passed after relocation:

- All 34 reviewed PHP + 12 JavaScript offline suites, 208 VIP checks and 14 release/version and build-lock checks.
- The isolated commercial `--build --http` suite passed 7,476 checks, including a real YAK-generated synthetic package with 388 protected PHP files and 586 editable files. Its ZIP was 20,309,481 bytes. Checks covered 8 domain/core/API gates, 16 installer schema checks, 1 AdminCP preflight, 111 runtime dependencies, extracted-ZIP execution, and synthetic owner authentication, license transfers, downloads and CSRF.
- All 7 source/key/generated isolation probes returned HTTP 403. Additional checks covered 15 Apache routes, dashboard health and the actual owner login page returning HTTP 200. No CMS directories or files remain in the `htdocs` root.
- The frozen-manifest and staged-source audit passed for 2,228 exact-byte entries.

Commercial fixtures used isolated owner/license data; no real customer license was created for verification. Ordinary installed CMS requests, SQL, player accounts and provider integrations were not exercised. Existing issued licenses and generated packages were preserved.
