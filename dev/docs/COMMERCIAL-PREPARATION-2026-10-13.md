# Commercial preparation

The commercial `.5` release uses neutral configuration and configurable public identity. Installed account data, credentials, provider settings, campaign identifiers, issued licenses and existing downloads remain unchanged.

## Public identity

`includes/classes/class.sitebranding.php` supplies the configured server name with a neutral MU Online fallback, escaped HTML output, and validated optional HTTP/HTTPS asset/community URLs. Login, registration, rankings, profiles, support, legal pages, homepage cards and AdminCP use the configured name. Ranking labels only read identity for the two strings that need it. The footer no longer injects an unrelated Discord invitation when the setting is empty and escapes the configured identity.

The header uses `templates/default/img/logo.png`, as requested. Its default artwork now reads **Your logo** in the supplied icy-blue style. The commercial manifest maps the same image from the owner's clean defaults. The image's actual dimensions reserve layout space, and the modification timestamp invalidates cached logos after replacement. An optional Website Settings logo URL overrides the template asset. Login no longer promises encryption independently of the configured account storage format. Public season/experience/drop summaries use settings.

## Release defaults and packaging

New packages remove installation-specific names, email domains, callbacks and voting destinations. Example destinations use example.com; canonical public URL stays empty until configured. Social and vote campaigns start disabled, with neutral community-currency labels. Existing deployed configuration is not rewritten. Detailed gameplay tables remain editable template examples and require operator review; see the customer customization guide.

The builder excludes installation-specific wordmarks, emits Website-prefixed ZIP names and returns a generic license error. WEBSITE_LICENSE_HOST is the documented CLI setting; the older environment variable and signed protocol identifiers remain accepted internally to preserve compatibility. Customer documentation uses generic examples. The frozen manifest is refreshed with source hashes, a neutral logo override and the new branding helper. Source/default/manifest backups are retained privately.

## Verification

- All 34 reviewed offline PHP suites and 12 JavaScript suites passed.
- 72 focused branding checks cover missing/invalid configuration, escaped custom identity (including the ranking heading), unsafe logo URLs, template-logo selection, three-language legal/footer rendering and explicitly configured branding.
- 104 AdminCP configuration checks passed.
- 95 currency, 519 schema and 79 actual installer-request checks passed with synthetic persistence and temporary files.
- Ranking snapshot updates preserve all 42 database-read fingerprints. Registration snapshots changed only for the new identity/season output; the remaining form snapshots remain unchanged.
- A complete isolated obfuscated build passed 2,425 checks, including actual packaged logo dimensions and the generic CLI license context. Build output is recorded in `../artifacts/commercial-branding-build.txt`. The subsequent ranking-heading escape fix passed all 191 ranking rendering checks and a separate execution of its actual obfuscated renderer; the manifest was then refreshed and audited again.
- Changed PHP source passes PHP 7.4 syntax checks. The commercial suite exercises packaged PHP, license rejection, dependencies, ZIP integrity, isolated HTTP and execution without native license extensions.

No live MSSQL/player write, real payment, SMTP delivery, production deployment or Linux certification was performed. No customer license was issued for this work. Synthetic build outputs are cleaned by their fixture; use the owner panel to generate a customer package from the updated manifest.
