# URL routing

`documentation/route-inventory.json` inventories current source adapters and API v1 registrations without executing them. Run `php dev/tools/commercial-inventory.php` after adding routes. The static HTTP method labels are conservative; actual dispatchers/module guards remain authoritative. API callbacks keep their original methods, status bodies and signatures.

`Handler::loadModule` continues to accept `index.php?page=register`, clean `/register/`, `page/subpage` and paired request parameters. Rankings, profile/guild paths, MyAccount aliases, public downloads/news/legal pages, VIP/donations, Gift Codes, Lottery and Castle Siege stay on their original adapters. `admincp/?module=...` and both payment endpoint families are preserved. The canonical Tebex webhook is `api/payments/tebex-webhook.php`. The former `tebex/webhook/` and `tebex/vipshop/webhook/` URLs, including their index.php forms, are internal rewrite aliases with no physical root tebex folder and no POST redirect. Absent historical APIs are not invented.

Use `websiteUrl($path, $query)`, `moduleUrl($page, $subpage, $query, $legacy)`, `adminUrl`, `apiUrl` and `assetUrl` after CMS bootstrap. The underlying `Http\Url` can be used independently. Query values use RFC3986 encoding. Existing static paths remain valid. Central `__BASE_URL__` detects HTTP/HTTPS and installation subdirectories using the executing script's path relative to the application root. Forwarded headers still use the existing trusted-proxy normalization. Never use a public URL as a filesystem path.

Apache retains the existing rewrite rules with an early real-file/directory pass and denial of generated output/developer/internal metadata. The newrankings redirect is relative so subdirectories work. DocumentRoot is unchanged. Nginx must install both the routing and private-directory rules in SECURITY.md; Apache .htaccess files have no effect there.

Editable website presentation URLs never change the cryptographically authorized domain. Commercial verification uses the actual normalized request Host, ignores arbitrary forwarded hosts and permits WWW only if signed explicitly.
