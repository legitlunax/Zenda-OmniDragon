# Updates and recovery

Development remains editable. No commercial generation writes any original application/configuration file. Perform future functional refactors as coherent tested slices; preserve the existing Kernel/Container, MU database ownership, UI/session/routes and provider acknowledgment/idempotency behavior.

Recovery baseline: private Git directory `C:\xampp\htdocs\license\private\commercial\recovery.git`, worktree `C:\xampp\htdocs`, tag `commercial-baseline-20261012`. Use the bundled private Git executable. Installed configuration was privately backed up separately under `recovery-config-20261012`; it was not staged. Source changes and owner-tool changes have separate recovery commits. Do not publish either repository wholesale or restore over newer user edits without review.

PowerShell helper: `.\dev\tools\recovery.ps1 status --short` or `.\dev\tools\recovery.ps1 log --oneline`. It forwards to the local private repository; no remote is configured.

To issue a new CMS version, review source/default/rights changes, change the manifest CMS version intentionally, refresh its explicit hashes, then generate a new package. The license format and public key remain compatible across versions; format migrations must retain an explicit version policy. Keep signing.key stable and backed up. Reissue/transfer does not invalidate an already distributed permanent offline license.

For customers, preserve editable configuration, runtime/customer data and license during updates; replace protected source and static assets from the compatible package. Do not blindly replace installed credentials with clean defaults. Build reports identify encoder, PHP target, CMS version, build ID, issue revision and ZIP hashes. Linux, real MSSQL, SMTP and provider checks remain deployment-specific.
