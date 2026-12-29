# Commerce Core API Gateway

Status: implemented  
Scope: Commerce Core and every commerce module

## 1. The rule

A commerce module never touches the backend. It does not open a connection,
name a table or a column, decode an item cell, write a blob or manage a
transaction. It asks the gateway and receives plain data.

```text
module ──► CommerceCoreAPI ──► gateways ──► domain services ──► MSSQL
             (one door)          (payloads)   (transactions)
```

| Concern | Owner |
|---|---|
| backend communication | `CommerceCoreAPI` and its gateways |
| transaction safety | the gateway; a module never opens one |
| error handling | the gateway; a module sees one exception type |
| payload shape | the gateway; two modules never build two answers |
| business rules | the domain services behind the gateway |

## 2. The surface

```php
$api = backend()->services()->get('commerce.api');   // CommerceCoreAPI

$api->currencies();   // CurrencyGateway  - coins, Zen, Character Zen
$api->inventory();    // InventoryGateway  - inventories and warehouses
$api->items();        // ItemGateway      - item lifecycle, stats and UI
$api->profile();      // the deployment facts, without a secret
$api->account($name); // the state of one account
```

`CommerceCoreAPI` lives in `ZendaMod\CommerceCore\Api` and is registered as
the `commerce.api` service by `CommerceCore\Bootstrap::register()`.

`CurrencyGateway` implements `CurrencyGatewayInterface`, the contract a module
depends on. `InventoryGateway` and `ItemGateway` are concrete and are reached
through the facade.

## 3. Currencies

### Signatures

```php
public function catalog(): array;
public function balance(string $code, string $account, ?string $character = null): int;
public function balances(string $account, ?string $character = null): array;
public function zen(string $account): int;
public function charZen(string $account, string $character): int;
public function coins(string $account, ?string $character = null): array;
public function characters(string $account): array;
public function deduct(string $code, string $account, int $amount, string $reason, ?string $character = null): int;
public function credit(string $code, string $account, int $amount, string $reason, ?string $character = null): int;
public function adjust(string $code, string $account, int $delta, string $reason, ?string $character = null): int;
public function transfer(string $code, string $fromAccount, string $toAccount, int $amount, string $reason,
                         ?string $fromCharacter = null, ?string $toCharacter = null): array;
public function exchange(array $request): array;
public function codeForCreditConfig(int $configId): string;
```

### Payloads

`catalog()` - the enabled currencies, without the physical mapping:

```json
{
  "ZEN":      { "code": "ZEN",      "name": "Zen",           "owner": "account",   "maximum": 2000000000, "default": true,  "is_native": true  },
  "CHAR_ZEN": { "code": "CHAR_ZEN", "name": "Character Zen", "owner": "character", "maximum": 2000000000, "default": false, "is_native": true  },
  "WCOIN":    { "code": "WCOIN",    "name": "WCOIN",         "owner": "account",   "maximum": 2000000000, "default": false, "is_native": false }
}
```

`balances()` and `coins()` - one integer per currency:

```json
{ "ZEN": 91236771, "CHAR_ZEN": 46794927, "WCOIN": 0 }
```

`characters()` - the characters that can hold a balance:

```json
[ { "name": "HolyKnight", "level": 48, "class": 16, "zen": 46794927, "blocked": false } ]
```

`transfer()`:

```json
{ "code": "WCOIN", "amount": 100, "from": "perlagame", "to": "other:hero",
  "from_balance": 900, "to_balance": 250 }
```

`exchange()` - request and answer:

```php
$api->currencies()->exchange([
    'code' => 'WCOIN',        // the currency that is spent
    'account' => 'perlagame',
    'amount' => 10,
    'target' => 'CHAR_ZEN',  // the currency that is received
    'character' => 'HolyKnight',
    'reason' => 'buyzen',
    'ratio' => 1000000,      // received = amount * ratio
    'limit' => 2000000000,   // the maximum the target balance may reach
    'idempotency_key' => 'b1f0…',  // the replay key of the request
]);
```

```json
{ "code": "WCOIN", "amount": 10, "received": 10000000, "target": "CHAR_ZEN",
  "character": "HolyKnight", "transaction": 41, "status": "DEBITED",
  "replayed": false, "balance": 56794927 }
```

The exchange is one audited ledger operation: the debit, the replay key and the
delivery live in the Commerce Core transaction ledger, so a request that is
sent twice can never be applied twice.

## 4. Inventories and warehouses

### Signatures

```php
public function layout(string $kind): array;
public function contents(string $account, string $kind, ?string $character = null, int $number = 0): array;
public function freeSlots(string $account, string $kind, ?string $character = null, int $number = 0): array;
public function place(string $account, string $kind, array $item, ?string $character = null, int $number = 0, ?int $slot = null): array;
public function remove(string $account, string $kind, int $slot, ?string $character = null, int $number = 0, string $module = 'commerce.api'): array;
public function restore(int $reservation, string $account, string $module = 'commerce.api', string $actor = 'commerce.api', string $ip = '127.0.0.1'): array;
public function move(string $account, string $kind, int $from, ?int $to = null, ?string $character = null, int $number = 0, string $module = 'commerce.api'): array;
public function transfer(string $account, string $fromKind, int $fromSlot, string $toKind,
                         ?string $fromCharacter = null, ?string $toCharacter = null,
                         int $fromNumber = 0, int $toNumber = 0): array;
public function vaults(string $account): array;
public function vaultSummary(string $account): array;
public function inspectVault(string $account, int $vault = 0): array;
public function switchVault(string $account, int $vault): array;
```

`$kind` is `inventory`, `warehouse` or `ext_warehouse`.

### Payloads

`layout()`:

```json
{ "kind": "warehouse", "width": 8, "height": 30, "offset": 0, "slots": 240,
  "item_bytes": 16, "model": "split_table" }
```

`contents()` - the items of a container, never a blob:

```json
[ { "slot": 0, "item": { "group": 1, "index": 0, "level": 0, "durability": 18, "serial": "0",
                         "skill": false, "luck": false, "additional": 0, "excellent": 0,
                         "ancient": 0, "harmony": 0, "option380": false,
                         "sockets": [255,255,255,255,255] },
    "width": 1, "height": 3, "x": 0, "y": 0, "equipment": false } ]
```

`freeSlots()`:

```json
{ "kind": "warehouse", "container": "warehouse", "total": 240, "used": 56,
  "free": 184, "cells": 240, "occupancy": [[0,1,null]] }
```

`place()` returns `{"slot": 12, "item": {…}}`, `remove()` returns
`{"reservation": 7, "slot": 12, "item": {…}, "source": "warehouse", "vault_number": 0}`
and `move()` returns `{"from": 12, "to": 20, "item": {…}}`.

`vaultSummary()`:

```json
{ "account": "perlagame", "model": "split_table", "active_vault": 0,
  "vaults": [ { "vault_id": 0, "label": "Primary Warehouse (Vault #0)", "is_primary": true,
                 "is_active": true, "is_available": true, "locked": false,
                 "total_slots": 240, "used_slots": 56, "free_slots": 184, "item_count": 13 } ] }
```

`remove()` never destroys an item: it moves the item into escrow and returns the
reservation that `restore()` uses to put it back.

## 5. Item lifecycle and presentation

### Signatures

```php
public function structure(array $item): array;
public function stats(array $item): array;
public function data(int $group, int $index): array;
public function create(array $spec): array;
public function delete(string $account, string $kind, int $slot, ?string $character = null, int $number = 0, string $module = 'commerce.api'): array;
public function transfer(string $account, string $fromKind, int $fromSlot, string $toKind,
                         ?string $fromCharacter = null, ?string $toCharacter = null,
                         int $fromNumber = 0, int $toNumber = 0): array;
public function tooltip(array $item, ?array $characterStats = null): array;
public function tooltipHtml(array $item, ?array $characterStats = null): string;
public function image(int $group, int $index, int $level = 0): string;
public function dimensions(int $group, int $index): array;
public function cellSize(): int;
```

`structure()` is the canonical item shape, identical for every emulator:

```json
{ "group": 0, "index": 1, "level": 15, "durability": 255, "serial": "0",
  "skill": true, "luck": false, "additional": 0, "excellent": 0, "ancient": 0,
  "harmony": 0, "option380": false, "sockets": [255,255,255,255,255] }
```

`tooltip()` is the serialized tooltip payload (`title`, `rarity`, `requirements`,
`excellent_lines`, `socket_lines`, `image`, …) and `tooltipHtml()` is the same
tooltip as markup. `image()` is the standardized picture of an item.

## 6. Errors

Every gateway method answers with `CommerceCoreException`:

| Code | Meaning | What the module shows |
|---|---|---|
| `commerce.rejected` | a business rule refused the request | the message, it is written for the person who acts on it |
| `commerce.not_found` | the target does not exist | the message |
| `commerce.conflict` | another operation owns the resource | the message |
| `commerce.unavailable` | anything unexpected | "The commerce service is unavailable." |

The driver message, the table name, the column name and the credential never
leave the gateway, whatever the failure was.

## 7. Transaction safety

* A read never opens a transaction.
* A change always runs inside the transaction the gateway owns.
* A module can never join, extend or roll back that transaction, because the
  connection is not part of the surface.
* A change that must survive a crash (a currency exchange, a delivery) is
  written to the Commerce Core ledger first and delivered afterwards.

## 8. Migrating a module

### Before

```php
$Character = new Character();
$AccountCharacters = $Character->AccountCharacter($_SESSION['username']);   // a query
$service->purchase($user, $char, $credits, $requestId);                      // raw SQL and its own transaction
```

### After

```php
$api = backend()->services()->get('commerce.api');
$AccountCharacters = array_column($api->currencies()->characters((string)$_SESSION['username']), 'name');
$service->purchase($user, $char, $credits, $requestId);   // the service describes the exchange, the gateway performs it
```

The migrated `WebEngine\Backend\Commerce\BuyZen` no longer holds a
connection, a table name or a transaction. It describes the exchange and
hands it to the gateway:

```php
$code = $this->currencies->codeForCreditConfig((int)$this->settings['credit_config']);
$result = $this->currencies->exchange([
    'code' => $code, 'account' => $account, 'amount' => $amount,
    'target' => 'CHAR_ZEN', 'character' => $character, 'reason' => 'buyzen',
    'ratio' => (int)$this->settings['exchange_ratio'], 'limit' => $maximum,
    'idempotency_key' => $requestId,
]);
```

The migrated `modules/usercp/warehouse.php` asks the inventory gateway for the
vaults, the inspection and the switch, and the warehouse template asks the item
gateway for the tooltip of every item it renders.

### Checklist for the next module

1. Find every query, blob read and transaction in the module.
2. Name the answer the module actually needs, in the module's own words.
3. Add the method to the matching gateway, with a payload that carries no
   table, column or hex.
4. Replace the query with one gateway call.
5. Keep the module's own validation; the gateway validates the request again.
6. Prove it with the in-plan suite: `dev/tests/webshop-multiwarehouse.php`
   carries the gateway contract checks.

## 9. Verification

* `dev/tests/webshop-multiwarehouse.php` - 154 checks, including the gateway
  contract: the payload shapes, the error boundary, the absence of a hex cell
  and the absence of a connection in a return type.
* `dev/tests/buyzen.php` - 24 checks on the migrated exchange: the request the
  service describes, the replay, the validation and the error boundary.
* `php dev/run.php --offline` - the reviewed suite stays green.
