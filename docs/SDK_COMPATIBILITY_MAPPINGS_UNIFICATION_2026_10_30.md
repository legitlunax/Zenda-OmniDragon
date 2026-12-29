# SDK Compatibility Mappings & Commerce Unification (2026-10-30)

## Summary
Unified and streamlined the Compatibility Mappings workspace (`admincp/inc/autodraft.php`, `admincp/modules/backend.php`, `admincp/inc/server-mode.php`).
The previous compatibility mappings interface was cluttered with numerous separate commerce actions, buttons, mode selectors, statement inputs, checkboxes, active/staged readiness displays, and a raw JSON textarea editor, plus duplicate diagnostics cards below the draft.

All commerce setup, candidate preparation, storage geometry binding, and subsystem enablement have been fused into a single unified primary action on the Compatibility Mappings page:
- **AutoConfigure universal draft & commerce**: Performs full database discovery (game and account schemas), prepares and stages the complete universal draft along with the full commerce candidate and storage container geometry in a single click.
- Removed the separate legacy commerce buttons (`commerce`, `commerce_prepare`, `commerce_setup`, `commerce_serial`, `commerce_review`), the JSON textarea, and duplicate cards from the compatibility mappings workspace.
- Preserves existing operator commerce mode (such as unsafe mode and statement) and enabled subsystems without requiring repetitive manual input.
- Dedicated database and commerce diagnostics remain cleanly hosted in the Database Diagnostics tab (`tab=compatibility`).

## Verification
- `dev/fast.php compat` (6 SDK compatibility gates: 509 composition, 311 surface, 4 entry point, 76 readiness, 193 project map, 33 candidate): **PASS**
- Portable CommerceCore suite (8,796 checks across 166 isolated suites): **PASS**
- `dev/tests/server-mode-admin.php` (232 checks): **PASS**
- `dev/tests/sdk-commerce-setup.php` (43 checks): **PASS**
- `dev/verify.php` portable baseline: **PASS**
