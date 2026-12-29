# Local workspace setup — 13 October 2026

The authoritative website remains at the existing root. Moving application,
builder or historical output paths would break include contracts and stored ZIP
downloads. The reorganization adds one local command entry point and a separate
synthetic dashboard while preserving those paths.

`workspace.ps1` manages dashboard start/stop, focused context, offline checks,
curated checkpoints and release-manifest preparation. `Workspace.cmd` starts
the dashboard and opens its browser URL. `Website.code-workspace` configures
bundled Git/PHP and reduces search/editor clutter. `AGENTS.md` and `PROJECT.md`
provide short task context; detailed feature guides remain available on demand.

The root Git pointer uses the existing private recovery repository. The local
baseline preserves current website edits and adds current owner source, clean
defaults and the frozen manifest. Stores, keys, installed configuration, native
tools and generated outputs remain excluded. Earlier recovery and owner-source
history and the separate publication checkout are preserved. No remote is
configured for this local workflow.

`VERSION` supplies the commercial release label. Manifest refresh uses the
existing nonblocking build lock; the launcher also serializes release commands
and restores version/manifest data after failed refreshes. `.gitattributes`
preserves exact file bytes for distribution hashes. Generation remains in the
authenticated Apache owner panel; release preparation itself creates no license
or customer ZIP.

Executed verification:

- The reviewed 34 PHP and 12 JavaScript offline suites passed.
- All 14 isolated release-version/build-lock checks passed.
- The commercial licensing/package/encoder fixture passed 4,802 checks.
- 17 standalone workspace HTTP cases passed, including method/Host rejection,
  private/generated paths and encoded traversal. Independent dashboard review
  also passed 18 HTTP cases and desktop/mobile layout inspection.
- Dashboard start, repeat-start and stop/restart passed. Apache denied the Git
  pointer, workspace source and private/generated probe paths.
- All 2,228 frozen package entries matched source hashes and exact staged Git
  bytes; the manifest release label matched VERSION.
- Changed PHP, PowerShell and editor JSON passed syntax checks. Whitespace
  checks cover workspace changes; bundled upstream files retain original bytes.

The dashboard preview is an inert fictional sample, not the installed CMS.
No installed game database, player account, provider or SMTP operation was used.
No real license or customer package was issued. Live deployment behavior remains
outside this verification.
