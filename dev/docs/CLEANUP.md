# Removed legacy components

The October 2, 2026 cleanup removes the superseded Grand Reset plugin and the original Rankings / Rankings Liga system. Grand reset remains available through the character panel; rankings remain available through NewRankings.

Removed components include the plugin loader, class, configuration, language file, user route and admin settings; original ranking routes, class, configuration and admin editors; original ranking cron scripts and caches; and the old event-score submodules that are no longer loaded by the event calendar. Alternative template sidebars now link to NewRankings instead of displaying original ranking caches. The character market no longer instantiates the old Rankings class for its optional filter.

Also removed unreferenced copies: `modules/userc`, `modules/usercp/supporttickets` (the working `.php` module stays), `templates/premium/index2.php`, `templates/premium/inc/modules/sidebar-d - Copy.php`, and `templates/default/default.zip`. Unused original ranking menu and rendering helpers were removed; the row class helper used by NewRankings stays.

The database had no installed Grand Reset plugin row and no original ranking cron registrations. Its four registered jobs (account country, character country, online characters and server information) stay. Only the stale Grand Reset entry in the plugin cache needed removal. No accounts, character data or ranking definitions were deleted.

Other disabled modules, game downloads/update archives, translations, alternative templates, shared game mappings and third-party dependencies were retained because disabled navigation alone does not establish that code is unused.

Original files and modified-file originals are backed up outside the webroot at `C:\Users\gonza\.codex\backups\webengine-cleanup-20261002`. See `files/`, `modified/` and `removed-paths.json` there. Restore removed components together with their configuration and autoload registrations, rather than restoring a route alone.

Validation: 250 regression checks, PHP syntax checks for modified PHP files, backend configuration validation, HTTP 200 for NewRankings, and read-only MSSQL connection probes passed. Tests and diagnostic tools were subsequently consolidated under `dev/`.
