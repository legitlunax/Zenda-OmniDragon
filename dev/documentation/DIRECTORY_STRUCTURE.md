# Directory structure

The complete editable website lives at `C:\xampp\htdocs\license\private\commercial\website\`, inside the HTTP-denied license system. Its customer README, entry points, installed configuration and `dev/` tools moved together. The `htdocs` root retains only workspace/Git entry points and Apache routing; `http://localhost/` opens the owner panel. CMS paths below are relative to the private website source and remain identical inside customer ZIPs.

Retain `modules/`, `admincp/`, `api/`, `templates/default/`, `includes/` and `install/`: their include scopes, constants, static paths and AdminCP writers are compatibility contracts. Do not replace this CMS with a framework or move legacy files merely to create empty MVC folders.

`includes/backend/src/` is the existing application core, controller services, repositories, security and module infrastructure. `Licensing/` adds the pure commercial verifier. The composition root is `includes/backend/bootstrap.php`; the unused root `bootstrap/` and `routes/` directories have been removed. `Http/Url.php` centralizes public URL construction. `includes/config/` stays the authoritative editable configuration directory. Runtime cache/log/session paths stay compatible.

The canonical Tebex webhook is `api/payments/tebex-webhook.php`, also shown in AdminCP. The former `tebex/` directory has been removed; the shipped website's Apache rules internally map its former webhook URLs to the API endpoint without redirecting POST bodies. Its private implementation remains under `includes/payments/tebex/`. Source documentation lives under `dev/documentation/`; customer ZIPs ship the consolidated `README.md` without development guides or a `documentation/` directory.

From `htdocs`, `license/panel/` contains only the public controller and stylesheet. `license/generated/` denies HTTP access. Website source, owner source, SQLite records, signing key, manifest, clean defaults, YAK Pro/PHP-Parser build tools and temporary workspaces are in `C:\xampp\htdocs\license\private\commercial\`, inside the HTTP-denied `license/private/` directory. Owner tools, developer files and installed private data are excluded from commercial packages.

Windows cannot have a file named `LICENSE` beside a folder named `license`. The unchanged WebEngine MIT notice was renamed `LICENSE-WebEngine.txt` to permit the requested panel path. Git recovery retains the original filename/content.

First build: `license/generated/ZM-000001/website/` and `ZendaMU-000001.zip`. Subsequent builds are preserved under `ZM-000001/B-<timestamp>-<random>/`. No earlier package is deleted or overwritten. ZIP contents are the installable website root, without an enclosing `website` directory.
