# HTTP and private storage

Apache blocks all of `license/generated/` both in root routing and its own `.htaccess`. Internal includes/modules/developer/documentation paths and `.lic` files are denied. Unused root bootstrap/routes folders have been removed. The owner panel requires local access independently at both Apache/application layers. DocumentRoot is unchanged. Temporary/source tools/signing material are inside denied `license/private/` and should retain owner-only filesystem permissions. Never add an Alias exposing the owner directory.

Before publication, HttpIsolation creates inert canaries with ZIP, license, PHP, JSON and log names under a random generated directory, requests each over loopback and requires exact 403 with no canary contents. Connection failures, redirects, 404 or unexpected responses disable publication. The checks are repeated immediately before atomic publication. Authenticated downloads read server-recorded paths and verify SHA-256; no submitted path controls filesystem access.

Nginx equivalent, adapted to the deployment root or subdirectory:

```nginx
location ^~ /license/generated/ { deny all; }
location ^~ /license/private/ { deny all; }
location ^~ /includes/ { deny all; }
location ^~ /modules/ { deny all; }
location ^~ /dev/ { deny all; }
location ^~ /documentation/ { deny all; }
location ^~ /templates/default/inc/ { deny all; }
location ~* ^/templates/.*\.php$ { deny all; }
location ~* \.(lic|log|sql|lock|bak|env)$ { deny all; }
location / { try_files $uri $uri/ @website; }
location @website {
    rewrite ^/api/v1(?:/.*)?$ /api/v1/index.php last;
    rewrite ^/newrankings(/.*)?$ /rankings$1 permanent;
    rewrite ^/sitemap\.xml$ /sitemap.php last;
    rewrite ^/robots\.txt$ /robots.php last;
    rewrite ^/tebex/(?:vipshop/)?webhook(?:/index\.php)?/?$ /api/payments/tebex-webhook.php last;
    rewrite ^/([a-zA-Z0-9]+)/([a-zA-Z0-9-]+)/([a-zA-Z0-9/]+)/?$ /index.php?page=$1&subpage=$2&request=$3 last;
    rewrite ^/([a-zA-Z0-9]+)/([a-zA-Z0-9-]+)/?$ /index.php?page=$1&subpage=$2 last;
    rewrite ^/([a-zA-Z0-9]+)/?$ /index.php?page=$1 last;
}
location /license/panel/ {
    allow 127.0.0.1; allow ::1; deny all;
    # Retain these same access rules in the panel's PHP/FastCGI handler.
}
```

Use an explicitly configured PHP FastCGI handler with existing-file validation; do not allow a generic PHP regex location to override private prefix rules. Make the appropriate prefix locations `^~` and supply a nested permitted panel PHP handler. Existing `.php` callback paths must pass their original query/body/method unchanged. Validate this sample on the target Nginx configuration; no Linux/Nginx deployment is claimed here.

Offline licensing cannot defeat an operator controlling the server or guarantee remote revocation. Ed25519 protects authentic signed data; YAK Pro raises the cost of reading and modifying protected PHP. Neither is proof of DNS ownership. Logs/audit retain bounded operation outcomes without passwords, signing keys, raw provider bodies, SQL bindings or customer game data.
