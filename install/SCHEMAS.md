# Reusable website schema setup

The setup form applies only the selected schemas and automatically includes their dependencies. Fresh installation selects the complete catalog; reconfiguration and administrator recovery can continue with no schema selected. Loading the form never executes schema SQL. Schema installation is separate from the final configuration/password save.

The named `ZendaWeb` connection owns website ledgers (or `Me_MuOnline` in 2-DB mode, or `MuOnline` in single-database mode). `MuOnline` owns game databases and native requirements (like Guild / GuildMember). `Me_MuOnline` owns account databases. With a single database all names can refer to the same handle. SQL never switches databases using a hardcoded `USE` statement.

The preceding connection step auto-detects native compatibility across those selected catalogs and stages exact table/column mappings. It does not apply any website SQL. Missing or incompatible mappings block progression, except Kayito's explicitly pending website identity view, which is verified against native metadata and must be installed through its existing addon choice. Native mappings are rechecked before selected schema writes and fully checked after the account addon; final review rechecks them again. Other loaded databases are never used as fallback targets.

| Selection | Owning connection | Dependency | Website scope |
| --- | --- | --- | --- |
| Core | ZendaWeb | None | Eighteen historical WebEngine tables, including credits, news, tasks, bans and votes |
| Store orders | ZendaWeb | Core | Purchase ledger and token/user indexes |
| Community Points | ZendaWeb | Core | Vote clicks, website points balances and redemptions |
| Support tickets | ZendaWeb | Core | Tickets and replies |
| Custom rankings | ZendaWeb | Core | Current ranking definitions |
| Guilds | ZendaWeb | Core | Website settings, requests, chat and audit |
| Tebex | ZendaWeb | Store orders | Missing checkout fields |
| Character actions | ZendaWeb | Core | Website action history |
| Social shares | ZendaWeb | Community Points | Claim history and documented legacy check upgrades |
| Discord links | ZendaWeb | Community Points | Permanent link ledger and identity-protection trigger |
| Community currency fields | ZendaWeb | Community Points | Saved currency fields on existing community history |
| Currency log identifiers | ZendaWeb | Core | Widen short log identifiers to support email owners |
| Xsolla | ZendaWeb | Store orders | Signed-payment evidence and delivery idempotency ledgers |
| Gifts / character market | ZendaWeb | Core | Current versioned website gift and market ledgers |
| Lottery | ZendaWeb | Core | Draws, entries, awards and audit |
| Castle Siege | ZendaWeb | Core | Website evidence, account claims, registration requests and audit |
| Commerce Core & Player Market | ZendaWeb | Core | Universal commerce outbox, escrow locks, catalog versions, recipes, and player item marketplace |

Every selected script uses its owning handle and one strict database transaction. All selected SQL files are checked before the first schema write; a missing bundled file stops the operation. `GO` separators are split outside SQL quotes/comments, and the standalone Guilds/Xsolla transaction wrappers are adapted to the website transaction helper. SQL Server ANSI settings required by filtered indexes are applied on the setup connections. Successful independent scripts are retained after another script fails; failed dependencies block their dependents. Rerun the selected schemas after fixing the error.

Core and custom table/column metadata is verified before reporting success. Setup does not invent changes to an incompatible existing table: review a migration when a required column is missing. Metadata visibility requires appropriate SQL permissions. Actual SQL Server driver behavior, DDL permissions and concurrency still require a separately designated test database; synthetic fixtures do not certify them.

Existing tables, records, balances, purchases, cooldowns, claims and saved reward destinations are preserved. The historical destructive reset option is absent. Native currency storage is never created or altered: the bundled Store SQL excludes the original `CashShopData.Ruud` addition. Guilds requires the native Guild/GuildMember tables in the selected game database and honors committed `_TBL_GUILD_` / `_TBL_GUILDMEMB_` mappings. Website table constants are honored wherever the current runtime supports them; NewRankings and newer literal-name ledgers keep their existing runtime names. Schema-scoped constraints are renamed consistently for prefixed installations.

Two existing migrations intentionally alter website metadata: Social Shares replaces only the historical fixed-two-point and original platform allowlist checks; Commerce Currencies widens short `varchar`/`nvarchar` owner identifiers. Setup does not run the developer PHP installers, migrate purchase/reward references, rewrite historical rows, configure payment gateways or enable feature rewards.

The separate currency step reviews existing future Store and Community Rewards references against the selected catalog and destination metadata **before** registering new definitions. Bare `credit:N` values have no original destination evidence and may collide with unrelated IDs in another database. Explicit setup bindings may replace selected future package references and the community earning/spending reference; package prices, amounts, labels and enabled flags stay intact. Historical orders, rewards, claims and balances remain unchanged. Database/profile changes also require reviewing numeric currency IDs retained by Character Services, Character Market, Castle Siege and custom modules in AdminCP.

Optional task registration adds the absent current generic/module tasks enabled, with deployed file checksums. Current tasks are account/character country, online characters, server statistics, temporary bans, selected custom rankings, lottery and Castle Siege. Existing rows keep their name, interval, last-run value and checksum and are enabled as well, so a task an earlier setup left paused starts running; duplicate task rows are reported for review. Task rows the installer does not own are never touched, and every task stays manageable in AdminCP. Specialized Hunt, Golden, market-list and Top-3 event caches depend on installation-specific native views/columns and remain separately managed.

The sixteen reviewed `dev/sql` snapshots and core scripts are bundled in `install/sql/*.sql`; developer tools are not a deployment dependency. When an original schema changes, review and update the bundled copy, its manifest requirements, and the synthetic fixture together. Preserve the Store copy's database-selection/native-column exclusions. Maintainer CLI utilities include `install/commerce.php` for DDL plan generation and migration verification.

Verification source: `dev/tests/reusable-setup-schema.php` uses in-memory database doubles, owned temporary SQL fixtures, and the actual setup helper. It covers dependency order, separate/same database routing, native/table mappings, prefixed constraints, reruns, atomic failure/blocked dependencies, metadata-only inspection, malformed identifiers/batches, incomplete bundles and disabled/preserved task registration. It never boots the website, connects to SQL Server or runs maintenance tasks.
