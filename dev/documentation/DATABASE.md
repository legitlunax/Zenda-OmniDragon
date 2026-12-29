# Database compatibility

The development CMS retains named `MuOnline`/`Me_MuOnline` connections, PDO/ODBC and the legacy dB facade. Active transactions, cursor cleanup, stored procedures, server table constants and profile capabilities are unchanged. No player account, reward, wallet, SQL schema, driver or database setting is modified by commercial generation.

Clean distribution database credentials are empty. Configure them using the existing reusable installer/AdminCP; preserve the selected server mapping. Additive installer SQL files are included from `install/sql` and retain the existing explicit setup gate. Never run installer/maintenance tests on a production database. See `install/README.md`, `docs/architecture/DATABASE_RELIABILITY.md` and `docs/development/TESTING.md` for established boundaries.

Owner licenses/builds use a separate SQLite file inside the HTTP-denied owner directory. It has no connection to game databases. Emission serial allocation and revision history use SQLite BEGIN IMMEDIATE transactions; no CMS schema changes are required.
