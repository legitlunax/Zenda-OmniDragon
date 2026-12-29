# VIP Store payment URLs and default logo

Commercial release `.6` removes `example.com` return and webhook destinations from the clean VIP Store defaults. The active checkout resolver also ignores example.com values left by older packages and falls back to the detected website URL. An operator may set the public Site Base URL in AdminCP → VIP Store → General; custom provider URLs override it. Existing installed settings, credentials, orders and issued licenses were not rewritten.

PayPal retains its webhook, return and cancel fields. MercadoPago adds success, pending and failure return fields alongside its webhook; the failure URL may contain `{order_token}`. Tebex and Paymentwall add success, cancel and webhook fields. Empty values use the site URL and existing adapter routes. Paymentwall's signed widget parameters include the resolved success/failure URLs. Return navigation does not deliver rewards; verified webhooks retain their existing delivery rules. A custom webhook URL must route to the actual website adapter, directly or through a proxy.

The template's `img/logo.png` now reads **Your logo** in an icy-blue crystalline style derived from the supplied reference. The commercial clean default has the same image. The previous local image was copied into private developer artifacts. Configured server names and optional external logo URLs remain supported.

Verification: 46 reviewed offline PHP/JS suites passed; Paymentwall checkout/signature/fulfillment fixture passed 71 checks; the real VIP Store AdminCP form passed 208 synthetic checks including callback saves and invalid-URL rejection; Tebex passed 41 checks; storefront rendering passed 49 checks. Nine edited/new PHP application files passed PHP 7.4 syntax. The frozen commercial manifest lists 2,020 files and 449 required dependencies. The full isolated commercial build passed 2,437 checks, including 388 obfuscated files, ZIP integrity, neutral packaged artwork, license gates and HTTP denial. Its result is in `../artifacts/commercial-payment-build.txt`.

No live provider charge, public callback, real player order, SMTP, MSSQL write or production deployment was performed.
