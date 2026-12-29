# SDK item gateway execution transfer — 2026-10-30

## Scope completed

The SDK now owns the fifteen former Commerce Core API gateway types (including
traits and currency contract) and seven item/application contracts. Canonical
implementations are under `C:\xampp\htdocs\includes\backend\src\Commerce\Api`
and `C:\xampp\htdocs\includes\backend\src\Commerce\Contracts`.
Former files expose aliases only. Runtime, module, player-page, administration,
codec and editor-support imports use the canonical types where transferred.
Historical names and database/configuration keys remain compatible.

This extends the prior transfer of 47 domain/application implementations. It does
not introduce duplicate checkout, escrow, recipe, inventory or warehouse writers.
The editor continues through PlayerStorage and the reviewed UniversalStorageEngine.
Their transaction/offline, exact byte/serial, CAS, ownership and packing rules remain.

## Execution ownership correction

Previously Kernel initialized feature bindings only when resolving `commerce.api`.
Calling `omniversalSdk()->itemCommerce()->api()` first could return an unbound API.
Now SDK ItemCommerceRuntime invokes SDK ItemCommerceFeatures before caching the API.
Kernel no longer replaces the API registration or owns a competing initializer.
The historical service ID delegates to the same initialized instance.

Binding remains provider-lazy. A failed initializer propagates refusal and leaves
no partially initialized API cached. It does not save settings, activate drafts,
contact providers or start game-data transactions. Application service override
entries and channel-specific authorization/CSRF boundaries remain unchanged.

Compatibility aliases are initialized by the existing backend autoloader so old
exception catches, instanceof checks and deployment implementations have identical
type identity even when a canonical SDK class loads first. Loading definitions
does not instantiate services or connect to databases.

## Validation

- Added 110 gateway/contract ownership, shared API identity, SDK-first and legacy-
  first binding, provider-laziness, safe refusal, retry/cache and unchanged-config
  checks in `C:\xampp\htdocs\tests\CommerceCore\Unit\SdkItemGatewayOwnershipTest.php`.
- Portable `C:\xampp\htdocs\dev\verify.php`: 7,995 checks / 146 unit suites;
  all selected offline PHP/Node fixtures; 18 UI-kit contracts passed.
- All 86 changed PHP source/test files passed syntax lint.
- Separate editor storage delegation: 9 checks; editor visual response: 19 checks;
  SDK mechanism composition: 162 checks passed.
- Gateway/contract source parity: only namespace/import changes, plus a corrected
  ownership comment in CommerceCoreAPI. Binding ownership is explicitly changed
  in ItemCommerceRuntime, ItemCommerceFeatures and Kernel.

Evidence, before snapshots, ownership map, caller inventory, hashes and logs:
`C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-item-gateways`.

## Remaining work — not a complete retirement claim

Configuration/settings/admin workspaces, profile-seeded setup/discovery/import,
trusted codec/serial registry resources, and persistence compatibility imports
remain. Underlying payment/reward feature services are still injected dependencies;
moving their gateway does not replace their providers or complete Community Rewards.
No independent clean-install or full Commerce Core package removal is claimed.

Four external-catalog suites were NOT RUN. Browser integration, live SQL Server,
and deployment acceptance remain separate gates. No installed configuration,
HTTP, live SQL, migration, provider, activation or global cutover actions occurred.
Continue the user-prioritized mechanism replacement before Community Rewards.