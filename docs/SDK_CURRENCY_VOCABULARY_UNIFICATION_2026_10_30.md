# SDK Currency Vocabulary Unification (2026-10-30)

## Summary
Unifies the currency vocabulary between deployment detection (`SemanticMapper`, `SchemaAutoDetector`) and commerce business identifiers (`WCOIN`, `WCOIN_P`, `GOBLIN`, `RUUD`, `AT`, `ZEN`, `CHAR_ZEN`, `CREDITS`), eliminating profile and seed dependencies in `CommerceCandidate`.

Prior to this change:
- `SemanticMapper::currencyVocabulary()` was keyed by legacy names (`wcoinc`, `character_zen`, etc.) and lacked canonical mappings to commerce business codes.
- `SchemaAutoDetector` maintained separate hardcoded registrations for CashShop currencies.
- `CommerceCandidate` fell back to `$preset['currencies']` (often empty), requiring legacy seed inputs to define commerce currencies.

## Architecture & Changes
1. **Canonical Currency Definitions (`SemanticMapper::canonicalCurrencies()`)**:
   - Single canonical authority defining 8 currencies with their business codes (`WCOIN`, `WCOIN_P`, `GOBLIN`, `RUUD`, `AT`, `ZEN`, `CHAR_ZEN`, `CREDITS`), legacy codes, schema roles, table constants (`_TBL_CASHSHOP_`, `_TBL_VAULT_`, `_TBL_CHR_`, `_TBL_MC_`), column constants, id constants, owner types (`account` vs `character`), default column aliases, and default active status.
2. **Comprehensive Vocabulary Indexing (`SemanticMapper::currencyVocabulary()`)**:
   - Indexed by canonical business codes, lowercase business codes, and legacy codes (`wcoinc`, `warehouse_zen`, `character_zen`, etc.) so lookups from any subsystem (`CurrencyMap`, `UniversalMutationGateway`, `AutoDraftRuntime`) always resolve to the exact reviewed mapping.
3. **Direct Draft Currency Derivation (`SemanticMapper::currenciesFromDraft()`)**:
   - Generates typed commerce currency contracts directly from draft mappings and catalog definitions.
4. **Candidate Derivation (`CommerceCandidate::bind()`)**:
   - Automatically derives commerce candidate currencies from the active/draft contract via `SemanticMapper::currenciesFromDraft($contract, $site)`, eliminating reliance on legacy profile seeds.
5. **Auto-Detection Convergence (`SchemaAutoDetector`)**:
   - Iterates over `SemanticMapper::canonicalCurrencies()` for CashShop discovery instead of maintaining duplicate registration logic.
6. **New Test Suite (`dev/tests/currency-vocabulary-unification.php`)**:
   - Validates vocabulary completeness, bidirectional alias lookup, contract derivation from synthetic drafts, and `CommerceCandidate` binding across both unified single-database and dual-database server layouts.

## Verification
- `dev/tests/currency-vocabulary-unification.php` (96 checks): **PASS**
- `dev/fast.php compat` (6 SDK compatibility gates: 509 composition, 311 surface, 4 entry point, 76 readiness, 193 project map, 33 candidate): **PASS**
- Portable CommerceCore suite (8,796 checks across 166 isolated suites): **PASS**
- `dev/verify.php` release gate: **PASS**
