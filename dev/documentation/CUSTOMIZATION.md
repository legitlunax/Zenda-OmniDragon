# Configure your website

Fresh packages use **MU Online** as a neutral server name. In AdminCP → Website Settings, set the server name, browser title, description, public URL, season and rates. The server name appears in the header, account pages, rankings, support, legal pages and footer. Names are escaped when rendered.

Set the public URL to your actual installation, for example `https://example.com/` or `https://example.com/game/`. Optional community and social links stay hidden until configured. Example URLs are documentation placeholders; replace them before enabling a service.

The header uses `templates/default/img/logo.png` by default. The supplied icy-blue placeholder reads **Your logo**. Replace that file with your own artwork, or set **Website logo URL**, for example `https://example.com/assets/logo.png`. Configure **Sharing preview image** separately for link previews.

Configure SMTP with your own sender, such as `noreply@example.com`, and actual transport credentials. In AdminCP → VIP Store → General, set **Site Base URL** to your real public website address. Leave it empty to use the detected site URL. The PayPal, MercadoPago, Tebex and Paymentwall tabs let you override their return and webhook URLs individually. Empty fields derive URLs from Site Base URL; example.com values saved by older packages are ignored at checkout. A custom webhook URL must route to the website's corresponding webhook adapter (directly or through your reverse proxy). Buyer return URLs never confirm or deliver a purchase. Keep providers disabled until their configuration and sandbox delivery have been verified.

Voting and prepared social campaigns are disabled in fresh packages. Replace sample URLs such as `https://example.com/vote`, choose your account currency and rewards, and enable only the services you intend to operate. Configure Discord's redirect as `https://example.com/api/discord/callback.php` in both the website and the provider console.

The detailed server-information page contains editable gameplay examples (maps, commands, recipes, VIP rates and systems). Review these against your game configuration before launch. Review the editable legal text for your operator and payment policies. Existing customer content, installed settings and historical reward identifiers are not rewritten by these source changes.

License protocol identifiers remain compatible with previously issued licenses. They are not the public server identity. Do not edit a signed license or its verifier to change branding.
