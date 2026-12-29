# ZendaEditor read-only deployment acceptance

## Status and authorization boundary

Prepared October 24, 2026. **Not executed. Deployment acceptance is pending.**
The offline milestone is documented in
`C:\xampp\htdocs\docs\ZENDA_EDITOR.md`; it is not evidence of deployed behavior.
This record does not authorize live requests, cache invalidation, schema discovery,
database changes, or enabling writes. Obtain explicit authorization for the target
environment and each state-changing acceptance action before proceeding.

Use a disposable staging copy with synthetic accounts and isolated caches, sessions,
task state and databases. Disable external payment, SMTP and automatic task effects
before browsing. A GET request can invoke application bootstrap and background work;
read-only ZendaEditor routes do not make the entire installed application side-effect
free. Do not use real player accounts or production databases for this procedure.

## Record before execution

Local staging does not exist yet. Requirements and approval boundaries are in
`C:\xampp\htdocs\docs\ZENDA_EDITOR_STAGING.md`. Defining that environment does
not authorize its creation or any acceptance step.

| Field | Initial value |
| --- | --- |
| Authorized operator and scope | Pending |
| Execution date/time and timezone | Pending |
| Staging identifier and deployed revision/build | Pending |
| Server profile and single/split database topology | Pending |
| Browser/version and desktop/mobile viewport | Pending |
| Synthetic owner, lower-role and account fixtures | Pending |
| External-provider/task isolation confirmation | Pending |
| Cache invalidation authorization and recovery plan | Pending |

Use result values **pending**, **pass**, **fail**, or **blocked**. Record actual
observations and sanitized evidence references, not just expected outcomes. Never
attach passwords, cookies, session tokens, email addresses, raw account rows,
connection strings or unredacted HAR files. Record opaque request references when
available; inspect server diagnostics only in an authorized private channel.

## Acceptance steps

| ID | Action in the authorized staging environment | Expected outcome | Result |
| --- | --- | --- | --- |
| AUTH-1 | Sign in as the synthetic owner, complete the existing AdminCP elevation flow, then open Player Manager. | Read-only preview appears; legacy Player Manager remains available. Save, Inventory and Backup controls stay disabled. | Pending |
| AUTH-2 | In separate sessions, open Player Manager as lower-role administrators and an ordinary synthetic player. | ZendaEditor is absent or the enclosing page is denied. Using the owner's known read-route URLs does not return workspace data. | Pending |
| AUTH-3 | Use the test session tooling to exercise an owner session without current elevation, then an IP-binding mismatch. Do not change global proxy/trust settings to force the case. | API access is denied; no account/character data is returned. Re-elevation restores only authorized reads. If this cannot be safely staged, mark blocked. | Pending |
| MAP-1 | Review the existing mapping diagnostics for the configured staging profile and topology. If discovery is needed, authorize it separately; do not apply migrations or save mappings merely to satisfy this check. | Required character roles are matched on the intended connection; optional fields are omitted when unmapped. Unverified mappings do not fall back to an arbitrary table. | Pending |
| READ-1 | Search synthetic accounts and characters, page results, select an account and then one of its characters. | The selected identities match the responses, only summary/overview fields appear, and foreign-account character selection returns no foreign data. | Pending |
| READ-2 | Use prepared synthetic status fixtures with absent or invalid status evidence. | Status remains unknown, not inferred offline. No observed status or capability metadata enables mutation controls. | Pending |
| NAV-1 | Search, select, refresh, then use browser Back/Forward and leave/return via history cache where supported. | Selection follows the URL; stale detail is cleared; obsolete requests do not replace the current selection; refresh adds no history entry. | Pending |
| NAV-2 | Use browser request blocking/throttling for ZendaEditor reads only; exercise failed capability/navigation reads and the 15-second deadline. Retry repeatedly, then restore transport. | Loading settles; appropriate retry is offered; duplicate clicks do not duplicate reads; recovery shows the current selection without raw SQL or HTML diagnostics. | Pending |
| UI-1 | Check desktop and narrow/mobile layouts; navigate form/results with keyboard and inspect focus/status announcements using browser accessibility tooling. | Labels, controls, result navigation and status messages remain usable without obscured content. Record browser-specific failures rather than relying on synthetic DOM checks. | Pending |
| CACHE-1 | Only with separate invalidation authorization, invalidate generated snapshots through the existing staging Cache Manager; revisit AdminCP. | AdminCP remains accessible, protected content/session/task state survives, and bootstrap does not create empty snapshots. Do not delete required configuration files. | Pending |
| CACHE-2 | Allow authorized staging snapshot generation, then revisit AdminCP and inspect disposable fixture state. | Regenerated snapshots remain intact and the workspace still performs authorized reads. Missing-required-file failure behavior is covered offline; destructive installed-file tests are not required here. | Pending |

Read routes are GET-only under `/api/v1/admin/zenda-editor/`: `capabilities`,
`search`, `account` and `character`. Search uses `kind`, `q` and `page`; account
uses `account`; character uses `account` and `name`. Use the deployed base path
rendered by the preview, not an assumed root install. Do not submit mutation
requests or exercise legacy Player Manager write controls as part of acceptance.

## Stop conditions and recovery

- Stop immediately if any unauthorized session receives workspace data, writes
  become available, account ownership is violated, or sensitive fields appear.
- Stop if cache invalidation alters protected content, sessions or task state, or
  AdminCP becomes inaccessible. Preserve sanitized evidence; do not create empty
  cache files, weaken permission checks, or change installed settings to force pass.
- On failure, record the affected step and use the approved staging recovery or
  rollback plan. Do not reset the whole working tree or overwrite unrelated changes.
- Re-run the relevant offline suites after a fix. Repeat the affected deployment
  steps against the new build; prior evidence belongs to its recorded build only.

## Offline recheck commands

These commands run from `C:\xampp\htdocs` and do not replace the pending steps.

```powershell
& C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php test zenda-editor,cache-manager,admin-cache-bootstrap,runner-plan
& C:\xampp\php\php.exe C:\xampp\htdocs\dev\fast.php all
```

Capture each command's `$LASTEXITCODE` immediately after it completes. A missing
exit status, blank output or incomplete log is inconclusive, not a passing gate.

## Sign-off

| Decision | Initial value |
| --- | --- |
| Offline gate for the accepted build | Pending recheck |
| All required deployment steps passed with evidence | Pending |
| Blocked/failing steps and disposition | Pending |
| Operator/reviewer sign-off | Pending |
| Final release decision | Pending; no deployment approval recorded |

Acceptance of this milestone never authorizes writes, inventory editing,
backup/export, or replacement/removal of the legacy Player Manager.