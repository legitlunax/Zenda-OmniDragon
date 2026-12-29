# Implementation and verification — 2026-10-12

Current protection workflow, 2026-10-13: YAK Pro replaces PHPBolt for new builds while preserving permanent domain licenses and the existing signing key. New ZIPs bundle the complete PHP Ed25519 dependencies and need no native protection/license extension or XAMPP changes. YAK Pro/PHP-Parser remain private build tools. Manifest and extracted-ZIP runtime checks enforce completeness. See YAKPRO.md and COMMERCIAL_BUILDER.md; earlier PHPBolt verification below is historical.

The commercial CMS engagement implements an incremental layer around the existing modular application. It preserves the Kernel/Container and legacy include/route contracts rather than claiming a wholesale MVC rewrite. Current gameplay/SQL/payment behavior is not migrated or enabled by the builder.

| Phase | Delivered result / evidence |
| --- | --- |
| 1 | Architecture/dependency/security discovery, static route inventory, original offline baseline, private Git recovery tag commercial-baseline-20261012 (e7e8176), separate installed configuration recovery copy. |
| 2 | Existing focused services/repositories retained; bootstrap alias and Licensing domain components added. No unnecessary module moves or framework replacement. |
| 3 | Http Url and shared website/module/admin/API/asset helpers; query/clean URLs preserved, subdirectory-aware roots, real-file/directory Apache routing, static catalog of 165 source entries and 13 API registrations. |
| 4 | Existing Config Repository/AdminCP destinations retained; frozen clean customer defaults, including disabled internal Xsolla configuration. Installed Xsolla file/example/lock moved unchanged into includes/config/private; external overrides rejected. |
| 5 | Real official PHPBolt Windows x64 TS VC15 PHP 7.4 loader, EncoderInterface/PHPBoltEncoder, caller/return/HTML/namespace/filename compatibility probes. Official CLI actually executed in an isolated harness and failed with an unavailable Bolt Encryption class; API integration is used. |
| 6 | Permanent Ed25519 canonical signed licenses, full host equality, explicit WWW, product/edition/identity/format checks, local-only validation. No expiration, remote activation or revocation. |
| 7 | Local owner setup/login, independent hardened session, CSRF/origin controls, password hashing/throttling, SQLite customers/license/revision/audit/build history, signed export, transfer/reissue, authenticated hash-checked ZIP downloads. |
| 8 | Frozen explicit hash manifest, isolated real encryption, clean configs, public verifier policy, protected alternate entries, original-source checks, ZIP CRC/content hashes and atomic completed-build publication. Regeneration preserves previous packages. |
| 9 | No original file is encrypted/overwritten by generation. Owner tooling/keys, repositories, installed credentials, dev artifacts and runtime state excluded. Unchanged WebEngine MIT notice renamed to coexist with license directory on Windows. |
| 10 | Generated/private owner/internal config paths deny HTTP, plus owner-restricted Windows ACLs. Real 403 probes for ZIP/lic/PHP/JSON/log and HEAD checks for owner signing key/Xsolla config. Nginx equivalent documented. Later owner direction places all application config/tools inside htdocs. |
| 11 | Reviewed original offline regression: 46 PHP/JS suites pass (2,938 PHP + 237 JS = 3,175 assertions); 33 changed/new PHP syntax checks pass. Separate public HTTP fixture: 77 contracts pass. Xsolla admin/storage: 264 synthetic contracts pass. Commercial tests: 108 contracts pass, including a real complete encrypted ZIP, valid/invalid HTTP domain checks across public/Admin/API/payment/Tebex/installer entries, owner setup/auth/CSRF/transfer and authenticated download/hash tamper rejection. |
| 12 | Version/target/encoder/build/issue-revision/hash metadata, explicit manifest refresh and preserved build history. No unsafe cross-client encryption cache is enabled. |
| 13 | All thirteen requested documents plus third-party/status notes. Original vendor notices retained; full PHPMailer LGPL and Font Awesome notices added. Owner authorization for existing assets recorded. PHPBolt binary is not redistributed. |
| 14 | Isolated full-build and native loopback/security checks passed. Git checkpoints retain reviewable source. No installed player, schema, balance, payment/provider or SMTP operation was tested. |

The last full isolated build encrypted **388 PHP files**, kept **332 editable entries**, and produced a ZIP of approximately **20 MB**. Tests remove their synthetic license records, keys, ZIPs and HTTP fixtures. Generated commercial output remains empty until the owner creates a real customer license and requests a build. The owner signing key/setup token are initialized; the owner chooses the password through the local panel.

The earlier public HTTP fixture failed because its fake configuration did not implement the current footer's guild-visibility read. Only the fixture was corrected; the production template was unchanged. Early encoder probes were archived under denied research/initial-probes; active build workspaces are empty.

Linux execution remains unverified: this Windows host has neither installed WSL nor Docker. Actual customer MSSQL/ODBC, registration/mail, all gameplay writes, SMTP and provider payments/webhooks need a designated isolated deployment. Existing source/contract preservation and passing synthetic tests are not full live certification. Offline licensing cannot establish DNS ownership or prevent an operator from patching/decoding local protection.

Latest internal paths: owner keys/source/defaults/recovery/verification in license/private/commercial; recovery Git executable in dev/private/tools/git; older configuration backups in dev/private/legacy-config-backups; Xsolla in includes/config/private. No active application configuration is read from C:/xampp/private or C:/xampp/zendamu-private.
