# OmniDragon isolated local staging requirements

## Current scope

October 24, 2026: `C:\xampp\omnidragon-staging` is the user-selected proposed
staging directory. No environment has been created or verified.
Authorized work is limited to defining requirements and authorization scope.
**Setup, server changes, database operations and deployment checks are not authorized.**
This document is a proposal, not an executable setup script or confirmation of
isolation. No application settings or operational credentials are needed to review it.

## Proposed resource inventory

| Resource | Proposal/status |
| --- | --- |
| Staging directory | `C:\xampp\omnidragon-staging`; selected for planning only; existence and isolation not checked |
| Listener/origin | Undecided; no server changes or startup authorized |
| Initial server profile/topology | Undecided |
| Disposable SQL environment and principals | Undecided; no database access authorized |
| Task/provider isolation and recovery owner | Undecided |

Selecting this directory does not approve creating it, copying source or installed
configuration into it, or serving it through the existing Apache configuration.

## Isolation requirements

| Area | Required boundary before first application request |
| --- | --- |
| Files | A dedicated directory outside `C:\xampp\htdocs`, with an explicitly approved absolute path. No junctions, symbolic links, shared writable folders or aliases back to installed configuration, caches, uploads, sessions or logs. |
| Build | A recorded source snapshot including the intended local changes. The working tree contains uncommitted/untracked work; a Git commit alone is not sufficient provenance. Use a reviewed file manifest and hashes; never reset or clean the source tree to prepare staging. |
| Configuration | New staging-only configuration. Do not blindly copy installed secrets, mappings, license material, provider tokens, backups, database dumps or operational caches. Identify required dependencies and configuration templates from source before setup. |
| Web server | A separately approved loopback-only listener and document root; no LAN/public exposure. Review rewriting, API base path, redirects and PHP settings before starting it. Do not silently modify or restart the existing Apache service. |
| Browser/session | A dedicated staging hostname/origin and fresh browser profile, staging-specific session cookie name and save path, and separate application session/task state. A port change alone does not isolate cookies. Preserve elevation and IP-binding protections. |
| Database | Dedicated disposable synthetic databases and staging-only principals with no access to installed databases. No restored real-player data, linked servers or credentials shared with the installed site. Keep each required logical connection, including website/account/game connections, within the approved staging boundary. |
| Profile/topology | Record one initial server profile and whether account/game data use one or two databases. Do not assume one profile validates all supported profiles. Seed only the schema required for that profile and the acceptance scenarios. |
| Application privileges | Separate fixture-provisioning credentials from application credentials. Grant only reviewed runtime permissions; no broad server administrator role. Determine legitimate login/session writes before choosing permissions. Do not mask application failures by granting unrestricted database access. |
| Background effects | Review bootstrap-triggered tasks and external integrations before serving requests. Disable scheduled/automatic work and external payment, SMTP, Discord, webhook, licensing and other outbound effects through reviewed staging configuration or isolation. If a required dependency cannot be safely isolated, keep startup blocked. |
| Network | Deny application outbound access by default, allowing only explicitly approved staging dependencies. If databases share the local SQL instance, enforce isolation with database principals rather than assuming a network firewall distinguishes databases. Do not alter global host firewall rules without separate approval. |
| Cache and files | Staging-only generated snapshots, protected content, sessions, task locks and logs. Cache acceptance must never operate on `C:\xampp\htdocs\includes\cache` or any shared installed directory. |
| Recovery | Record the exact staging resources owned by this setup and a recovery/teardown procedure. Delete only explicitly identified staging resources after approval; no wildcard cleanup, source-tree cleanup or installed-service rollback. |

These are requirements to verify during a separately approved setup phase, not
claims that the current application already exposes every isolation switch.
If a safe setting does not exist, stop and propose a scoped implementation before
startup. Do not weaken production guards to make staging work.

## Profile-independent source review

Reviewed source only; no application bootstrap was executed, installed credentials
were not read, and no runtime isolation has been verified.

| Concern | Source evidence | Consequence for staging |
| --- | --- | --- |
| Shutdown maintenance | `C:\xampp\htdocs\includes\webengine.php` registers a non-CLI public/AdminCP shutdown callback invoking `tasks->runDue()` after successful processing. | A successful browser GET can cause task work after the response. Do not start a listener before task isolation is approved. |
| Cache-triggered work | `C:\xampp\htdocs\includes\functions.php`: `loadCache()` calls `refreshAutomaticCache()`, which invokes the task service for supported caches in public/AdminCP contexts. | Suppressing only shutdown maintenance is insufficient. Cache invalidation and ordinary rendering can reach producer execution. |
| Task service/catalog | `C:\xampp\htdocs\includes\backend\src\Kernel.php` binds the scheduler to the root-local cron/cache directories and a lazy `ZendaWeb` connection. `C:\xampp\htdocs\includes\backend\src\Tasks\Scheduler.php` reads the task catalog and persists schedule/task state under `automatic-tasks`. | Review both execution entry points and catalog/state access. An empty or disabled synthetic catalog is only a candidate design, not verified suppression; do not copy installed task state. |
| Session separation | `C:\xampp\htdocs\includes\backend\src\Security\Session.php` derives the cookie name from the resolved root, stores sessions under that root's `includes/cache/sessions`, and sets a host-only cookie. | Preserve these protections. Verify the staged runtime uses its own resolved root before login; no shared/junction-backed session folder or inherited active session. A dedicated origin/browser profile remains required. |
| Database fallback | `C:\xampp\htdocs\includes\backend\src\Database\ConnectionProvider.php` maps `Me_MuOnline` to the main database when split mode is off; website aliases can use a third database or fall back to account/game. | Record the effective target of all four logical names: `MuOnline`, `Me_MuOnline`, `ZendaWeb`, `WebEngine`. Do not approve only the game connection while ignoring aliases/fallbacks. |
| Plugin bootstrap | `C:\xampp\htdocs\includes\webengine.php` can load deployed plugins from the plugin cache before rendering. | Do not copy installed plugin cache or assume core task isolation covers plugin effects. Use an explicitly reviewed staging plugin configuration. |

The reviewed call sites do not establish a complete staging kill switch. Provider
egress, direct cron entry points, installed service configuration and effective
runtime settings remain unverified. No claim is made that disabling a single
setting eliminates every side effect. Before setup approval, choose and review a
mechanism covering task execution, plugins and external effects; if source changes
are needed, propose and test them separately rather than patching production
behavior implicitly during staging setup.

## Synthetic fixture requirements

- Distinct owner, lower-role administrator and ordinary-player identities with
  staging-only credentials; no copied production sessions or elevation cookies.
- At least two synthetic accounts with distinct characters for ownership checks,
  enough search rows to exercise pagination, and a known unique selected character.
- Prepared absent/invalid status scenarios, with the expected unknown status
  recorded in advance. Modify synthetic fixtures only under setup authorization.
- Matched required mapping roles on the intended staging connections. Optional
  unmapped fields must remain optional; do not save arbitrary fallback mappings.
- Owned generated snapshots and protected-content sentinels for cache recovery.
  Snapshot generation remains a separately authorized activity because it can
  invoke database work or background tasks.

## Approval checkpoints

| Phase | Scope that needs explicit approval | Current status |
| --- | --- | --- |
| 0: Requirements | Document isolation, proposed resource inventory and approval boundaries. No operational actions. | Requirements documented only |
| 1: Prepare | Approve absolute staging path, source manifest, dependencies, staging databases/principals, synthetic seeding, configuration and isolated server changes. Database creation and schema provisioning require explicit approval; no installed migrations. | Not authorized |
| 2: Preflight | Review staging paths, effective configuration, session isolation, database grants, task suppression, outbound controls and recovery inventory without making application requests. Record evidence; avoid printing secrets. | Not authorized |
| 3: Read acceptance | Start only the approved listener and perform the explicitly approved AUTH/MAP/READ/NAV/UI steps in `C:\xampp\htdocs\docs\OMNIDRAGON_EDITOR.md`. Include login/session writes in the approved scope; do not describe all browser activity as SELECT-only. | Not authorized |
| 4: Cache acceptance | Approve staging-only cache invalidation and regeneration separately. Scope the permitted files and any snapshot-generation tasks before CACHE steps. | Not authorized |
| 5: Teardown | Approve stopping/removing only inventoried staging services, files, databases and principals. Retain sanitized evidence as agreed. | Not authorized |

Mapping discovery or saving diagnostic results requires its own explicit scope
where it creates persistent state. No phase authorizes OmniDragon Editor mutations,
provider calls, production access or globally weakened security settings. A general
instruction to continue does not expand these boundaries.

## Inputs needed before proposing setup commands

1. Setup approval for the proposed `C:\xampp\omnidragon-staging` directory and an
   available isolated listener/origin.
2. Chosen initial server profile and single/split database topology.
3. Available disposable SQL environment and who may provision staging databases
   and restricted principals. Supply no passwords in the acceptance record.
4. Approved mechanism for disabling bootstrap tasks and isolating external effects.
5. Named operator, allowed setup actions, evidence location and recovery owner.

Until these inputs and phase approvals are recorded, keep all eleven deployment
acceptance results pending. Offline test results remain evidence only for the
source snapshot against which they were run.