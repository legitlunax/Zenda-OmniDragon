<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Domain\Market\ItemVocabulary;
use ZendaMod\CommerceCore\Domain\Market\MarketService;
use ZendaMod\CommerceCore\Contracts\DatabaseAdapterInterface;
use ZendaMod\CommerceCore\Contracts\ItemCodecInterface;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Contracts\CurrencyProviderInterface;
use ZendaMod\CommerceCore\Contracts\AccountRepositoryInterface;
use ZendaMod\CommerceCore\Contracts\OnlineStatusVerifierInterface;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Storage\StorageService;
use ZendaMod\CommerceCore\Domain\Economy\TransactionCoordinator;

return static function(callable $check, callable $throws): void {
    // 1. Config boundaries and defaults
    $db = new class implements SqlConnectionInterface {
        public array $queries = [];
        public array $tables = [];
        public function driver(): string { return 'synthetic'; }
        public function inTransaction(): bool { return false; }
        public function fetchAll(string $sql, array $params = []): array { return []; }
        public function fetchOne(string $sql, array $params = []): ?array { return null; }
        public function execute(string $sql, array $params = []): int { return 1; }
        public function transaction(callable $op) { return $op($this); }
    };

    $codec = new class implements ItemCodecInterface {
        public function byteSize(): int { return 10; }
        public function encode(array $properties): string { return hex2bin('00000000000100000000'); }
        public function decode(string $binary): ?array {
            return ['group'=>0,'index'=>0,'level'=>0,'durability'=>255,'serial'=>'1','skill'=>false,'luck'=>false,'additional'=>0,'excellent'=>0,'ancient'=>0];
        }
    };

    $catalog = new class {
        public function active(): ?array { return ['id'=>1,'tag'=>'test']; }
        public function item(int $group, int $index): ?array {
            return ['name'=>'Kris','width'=>1,'height'=>2,'slot'=>0,'group'=>$group,'index'=>$index];
        }
    };

    $currencies = new class implements CurrencyProviderInterface {
        public array $balances = ['CcBuyer' => ['ZEN' => 1000000, 'CREDITS' => 500], 'CcSeller' => ['ZEN' => 0, 'CREDITS' => 0]];
        public function balance(string $code, string $account, ?string $character = null, bool $forUpdate = false): int {
            return $this->balances[$account][$code] ?? 0;
        }
        public function adjust(string $code, string $account, int $amount, ?string $character = null): int {
            $this->balances[$account][$code] = ($this->balances[$account][$code] ?? 0) + $amount;
            return $this->balances[$account][$code];
        }
        public function definitions(): array {
            return [
                'ZEN' => ['active'=>true, 'maximum'=>2000000000],
                'CREDITS' => ['active'=>true, 'maximum'=>2000000000],
                'WCOINC' => ['active'=>true, 'maximum'=>2000000000],
            ];
        }
    };

    $accounts = new class implements AccountRepositoryInterface {
        public function find(string $id, bool $forUpdate = false): ?array { return ['memb___id'=>$id,'bloc_code'=>0]; }
        public function assertUsable(string $id, bool $forUpdate = false): array { return ['memb___id'=>$id,'bloc_code'=>0]; }
    };

    $online = new class implements OnlineStatusVerifierInterface {
        public function isAccountOnline(string $id, bool $lock = false): bool { return false; }
        public function assertOffline(string $id, bool $lock = true): void {}
    };

    $adapter = new class($db, $currencies, $accounts, $online) implements DatabaseAdapterInterface {
        private $db; private $cur; private $acc; private $onl;
        public function __construct($db, $cur, $acc, $onl) { $this->db = $db; $this->cur = $cur; $this->acc = $acc; $this->onl = $onl; }
        public function profile(): string { return 'kayito97k'; }
        public function connection(): SqlConnectionInterface { return $this->db; }
        public function accounts(): AccountRepositoryInterface { return $this->acc; }
        public function characters(): \ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface {
            return new class implements \ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface {
                public function list(string $acc): array { return []; }
                public function find(string $acc, string $char, bool $up = false): ?array { return ['Name'=>$char,'AccountID'=>$acc,'Class'=>0,'cLevel'=>100]; }
                public function assertEligible(string $acc, string $char, array $rules): void {}
            };
        }
        public function storage(string $kind): \ZendaMod\CommerceCore\Contracts\StorageContainerInterface {
            return new class implements \ZendaMod\CommerceCore\Contracts\StorageContainerInterface {
                public function kind(): string { return 'warehouse'; }
                public function layout(): array { return ['width'=>8,'height'=>15,'offset'=>0,'item_bytes'=>10]; }
                public function read(string $acc, ?string $char=null, int $num=0, bool $up=false): array {
                    return ['binary'=>str_repeat('FF', 1200), 'locked'=>false];
                }
                public function compareAndSwap(string $acc, string $old, string $next, ?string $char=null, int $num=0): void {}
            };
        }
        public function currencies(): CurrencyProviderInterface { return $this->cur; }
        public function online(): OnlineStatusVerifierInterface { return $this->onl; }
        public function serials(): \ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface {
            return new class implements \ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface {
                public function next(): string { return '100001'; }
                public function maxSerial(): string { return '4294967295'; }
            };
        }
        public function capabilities(): array {
            return ['max_item_level'=>11,'max_item_index'=>31,'serial_bytes'=>4,'supported_options'=>['skill','luck','additional','excellent']];
        }
        public function mapping(): array { return []; }
        public function diagnostics(): array { return ['ok'=>true,'read_only'=>false]; }
        public function assertWritable(): void {}
    };

    // Synthetic StorageService and TransactionCoordinator
    $catService = new ItemCatalogService(new class {
        public function active(): ?array { return ['id'=>1,'tag'=>'test']; }
        public function item(int $g, int $i): ?array { return ['name'=>'Kris','width'=>1,'height'=>2,'slot'=>0,'group'=>$g,'index'=>$i]; }
        public function exists(int $g, int $i): bool { return true; }
        public function list(): array { return []; }
        public function versions(): array { return []; }
    });

    $storage = new class {
        public array $reservations = [];
        public array $restored = [];
        public array $delivered = [];
        public int $nextId = 1;
        public function assertEnabled(): void {}
        public function lockAccount(string $acc): void {}
        public function reserve(string $acc, string $kind, int $slot, string $mod, ?string $char=null, int $num=0, int $ttl=600): array {
            $id = $this->nextId++;
            $item = ['group'=>0,'index'=>0,'level'=>11,'durability'=>255,'serial'=>'123456','skill'=>true,'luck'=>true,'additional'=>4,'excellent'=>1,'ancient'=>0];
            $this->reservations[$id] = ['id'=>$id,'account'=>$acc,'kind'=>$kind,'slot'=>$slot,'item'=>$item,'module'=>$mod,'ttl'=>$ttl];
            return ['id'=>$id,'item'=>$item,'source'=>$kind,'slot'=>$slot];
        }
        public function restore(int $id, string $acc, string $mod, string $actor, string $ip): array {
            $this->restored[] = ['id'=>$id,'account'=>$acc,'module'=>$mod];
            return ['slot'=>0];
        }
        public function deliverInTransaction(string $acc, string $kind, string $bin, ?string $char=null, int $num=0): int {
            $this->delivered[] = ['account'=>$acc,'kind'=>$kind,'character'=>$char];
            return 5;
        }
    };

    $coordinator = new class {
        public function assertEnabled(): void {}
    };

    // Test Harness with in-memory DB tables
    $memDb = new class implements SqlConnectionInterface {
        public array $listings = [];
        public array $transactions = [];
        public array $locks = [];
        public int $autoInc = 1;
        public bool $active = false;
        public function driver(): string { return 'synthetic'; }
        public function inTransaction(): bool { return $this->active; }
        public function fetchAll(string $sql, array $params = []): array {
            if (strpos($sql, 'ZendaWeb_market_listings') !== false) {
                $rows = array_values($this->listings);
                if (isset($params['account'])) {
                    if (strpos($sql, 'buyer_account = :account') !== false) {
                        $rows = array_filter($rows, static function($r) use ($params) {
                            return $r['buyer_account'] === $params['account'] && $r['status'] === 'SOLD';
                        });
                    } elseif (strpos($sql, 'seller_account = :account') !== false) {
                        $rows = array_filter($rows, static function($r) use ($params) {
                            return $r['seller_account'] === $params['account'];
                        });
                    }
                }
                return array_values($rows);
            }
            return [];
        }
        public function fetchOne(string $sql, array $params = []): ?array {
            if (strpos($sql, 'ZendaWeb_market_listings') !== false) {
                if (isset($params['id'])) {
                    return $this->listings[$params['id']] ?? null;
                }
                if (strpos($sql, 'INSERT INTO') !== false) {
                    $id = $this->autoInc++;
                    $row = [
                        'id' => $id,
                        'listing_uuid' => $params['uuid'],
                        'seller_account' => $params['seller'],
                        'seller_character' => $params['char'],
                        'item_lock_id' => $params['lock_id'],
                        'item_serial' => $params['serial'],
                        'binary_hex' => $params['binary'],
                        'item_group' => $params['group'],
                        'item_index' => $params['index'],
                        'item_level' => $params['level'],
                        'item_properties' => $params['props'],
                        'currency_code' => $params['currency'],
                        'price' => $params['price'],
                        'fee_percent' => $params['fee'],
                        'seller_payout' => $params['payout'],
                        'status' => 'ACTIVE',
                        'pin_hash' => $params['pin'],
                        'buyer_account' => null,
                        'buyer_character' => null,
                        'sold_at' => null,
                        'expires_at' => gmdate('Y-m-d H:i:s', time() + ($params['ttl'] ?? 604800)),
                        'created_at' => gmdate('Y-m-d H:i:s'),
                    ];
                    $this->listings[$id] = $row;
                    return ['id' => $id, 'created_at' => $row['created_at'], 'expires_at' => $row['expires_at']];
                }
                if (strpos($sql, 'COUNT_BIG') !== false) {
                    return ['total' => count($this->listings)];
                }
            }
            if (strpos($sql, 'ZendaWeb_transactions') !== false) {
                if (strpos($sql, 'INSERT INTO') !== false) {
                    $id = count($this->transactions) + 1;
                    $this->transactions[$id] = ['id' => $id, 'status' => 'INITIATED'];
                    return ['id' => $id];
                }
            }
            if (strpos($sql, 'ZendaWeb_core_migrations') !== false) {
                return ['object_id' => 1];
            }
            return null;
        }
        public function execute(string $sql, array $params = []): int {
            if (strpos($sql, 'UPDATE') !== false && strpos($sql, 'ZendaWeb_market_listings') !== false) {
                if (isset($params['id']) && isset($this->listings[$params['id']])) {
                    if (strpos($sql, "status = 'CANCELLED'") !== false) {
                        $this->listings[$params['id']]['status'] = 'CANCELLED';
                        $this->listings[$params['id']]['item_lock_id'] = null;
                    } elseif (strpos($sql, "status = 'SOLD'") !== false) {
                        $this->listings[$params['id']]['status'] = 'SOLD';
                        $this->listings[$params['id']]['buyer_account'] = $params['buyer'] ?? null;
                        $this->listings[$params['id']]['sold_at'] = date('Y-m-d H:i:s');
                        $this->listings[$params['id']]['item_lock_id'] = null;
                    } elseif (strpos($sql, "status = 'EXPIRED'") !== false) {
                        $this->listings[$params['id']]['status'] = 'EXPIRED';
                        $this->listings[$params['id']]['item_lock_id'] = null;
                    }
                    return 1;
                }
            }
            if (strpos($sql, 'DELETE FROM') !== false && strpos($sql, 'ZendaWeb_item_locks') !== false) {
                return 1;
            }
            return 1;
        }
        public function transaction(callable $op) {
            $this->active = true;
            try { return $op($this); }
            finally { $this->active = false; }
        }
    };

    $memAdapter = new class($memDb, $currencies, $accounts, $online) implements DatabaseAdapterInterface {
        private $db; private $cur; private $acc; private $onl;
        public function __construct($db, $cur, $acc, $onl) { $this->db = $db; $this->cur = $cur; $this->acc = $acc; $this->onl = $onl; }
        public function profile(): string { return 'kayito97k'; }
        public function connection(): SqlConnectionInterface { return $this->db; }
        public function accounts(): AccountRepositoryInterface { return $this->acc; }
        public function characters(): \ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface {
            return new class implements \ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface {
                public function list(string $acc): array { return []; }
                public function find(string $acc, string $char, bool $up = false): ?array { return ['Name'=>$char,'AccountID'=>$acc,'Class'=>0,'cLevel'=>100]; }
                public function assertEligible(string $acc, string $char, array $rules): void {}
            };
        }
        public function storage(string $kind): \ZendaMod\CommerceCore\Contracts\StorageContainerInterface {
            return new class implements \ZendaMod\CommerceCore\Contracts\StorageContainerInterface {
                public function kind(): string { return 'warehouse'; }
                public function layout(): array { return ['width'=>8,'height'=>15,'offset'=>0,'item_bytes'=>10]; }
                public function read(string $acc, ?string $char=null, int $num=0, bool $up=false): array {
                    return ['binary'=>str_repeat('FF', 1200), 'locked'=>false];
                }
                public function compareAndSwap(string $acc, string $old, string $next, ?string $char=null, int $num=0): void {}
            };
        }
        public function currencies(): CurrencyProviderInterface { return $this->cur; }
        public function online(): OnlineStatusVerifierInterface { return $this->onl; }
        public function serials(): \ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface {
            return new class implements \ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface {
                public function next(): string { return '100001'; }
                public function maxSerial(): string { return '4294967295'; }
            };
        }
        public function capabilities(): array {
            return ['max_item_level'=>11,'max_item_index'=>31,'serial_bytes'=>4,'supported_options'=>['skill','luck','additional','excellent']];
        }
        public function mapping(): array { return []; }
        public function diagnostics(): array { return ['ok'=>true,'read_only'=>false]; }
        public function assertWritable(): void {}
    };

    // Instantiate MarketService with in-memory DB and fake storage
    $market = new MarketService(
        $memAdapter,
        $codec,
        $catService,
        $storage,
        $coordinator,
        'dbo',
        [
            'enabled' => true,
            'check_schema' => false,
            'fee_percent' => 5,
            'min_price' => 10,
            'max_price' => 1000000000,
            'min_duration_days' => 1,
            'max_duration_days' => 14,
            'allowed_currencies' => ['ZEN', 'CREDITS', 'WCOINC'],
            'pin_enabled' => true,
        ]
    );

    // 2. Listing validation tests
    $check($market->config()['fee_percent'] === 5, 'Default fee percentage is initialized.');

    // Below minimum price
    $throws(static function() use ($market) {
        $market->list('CcSeller', 'warehouse', 0, 'CREDITS', 5, 7);
    }, 'Price below min_price is rejected.');

    // Above maximum price
    $throws(static function() use ($market) {
        $market->list('CcSeller', 'warehouse', 0, 'CREDITS', 2000000000, 7);
    }, 'Price above max_price is rejected.');

    // Unauthorized currency
    $throws(static function() use ($market) {
        $market->list('CcSeller', 'warehouse', 0, 'UNAUTHORIZED', 100, 7);
    }, 'Unauthorized currency is rejected.');

    // Invalid duration
    $throws(static function() use ($market) {
        $market->list('CcSeller', 'warehouse', 0, 'CREDITS', 100, 0);
    }, 'Duration below min_duration_days is rejected.');
    $throws(static function() use ($market) {
        $market->list('CcSeller', 'warehouse', 0, 'CREDITS', 100, 15);
    }, 'Duration above max_duration_days is rejected.');

    // PIN too short
    $throws(static function() use ($market) {
        $market->list('CcSeller', 'warehouse', 0, 'CREDITS', 100, 7, null, '12');
    }, 'PIN shorter than 4 characters is rejected.');

    // Successful public listing
    $listing = $market->list('CcSeller', 'warehouse', 0, 'CREDITS', 100, 7);
    $check($listing['id'] === 1, 'Public listing returns integer ID 1.');
    $check($listing['fee_percent'] === 5, 'Listing records 5% fee.');
    $check($listing['seller_payout'] === 95, 'Seller payout is price minus fee (100 - 5 = 95).');
    $check(!$listing['is_private'], 'Public listing has is_private = false.');
    $check($listing['item']['serial'] === '123456', 'Decoded item serial is captured.');

    // Successful private listing with PIN
    $privateListing = $market->list('CcSeller', 'warehouse', 1, 'ZEN', 50000, 3, null, 'secret123');
    $check($privateListing['id'] === 2, 'Private listing returns integer ID 2.');
    $check($privateListing['is_private'], 'Listing with valid PIN is flagged private.');
    $check($privateListing['fee_percent'] === 5, 'Private listing records 5% fee.');
    $check($privateListing['seller_payout'] === 47500, 'Seller payout is 50000 - 2500 = 47500.');

    // 3. Purchase validation tests
    // Self-purchase rejection
    $throws(static function() use ($market) {
        $market->buy('market-buy-1', 'CcSeller', 1);
    }, 'Seller cannot purchase their own listing.');

    // Non-existent listing
    $throws(static function() use ($market) {
        $market->buy('market-buy-2', 'CcBuyer', 999);
    }, 'Non-existent listing is rejected.');

    // Private listing requires correct PIN
    $throws(static function() use ($market) {
        $market->buy('market-buy-3', 'CcBuyer', 2, null);
    }, 'Private listing rejects purchase without PIN.');
    $throws(static function() use ($market) {
        $market->buy('market-buy-4', 'CcBuyer', 2, 'wrongpin');
    }, 'Private listing rejects purchase with incorrect PIN.');

    // Insufficient balance rejection
    $currencies->balances['CcPoor'] = ['CREDITS' => 10, 'ZEN' => 0];
    $throws(static function() use ($market) {
        $market->buy('market-buy-poor', 'CcPoor', 1);
    }, 'Insufficient buyer balance is rejected.');

    // Successful purchase of public listing
    $initialBuyerCredits = $currencies->balance('CREDITS', 'CcBuyer');
    $initialSellerCredits = $currencies->balance('CREDITS', 'CcSeller');
    $receipt = $market->buy('market-buy-success-1', 'CcBuyer', 1);

    // The receipt reports the listing state in `status` and the ledger
    // state in `transaction_status`, the same contract the gated
    // webshop-multiwarehouse suite asserts.
    $check($receipt['status'] === 'SOLD' && $receipt['transaction_status'] === 'COMPLETED', 'Purchase completes with COMPLETED status.');
    $check($receipt['price'] === 100, 'Receipt price is 100.');
    $check($receipt['seller_payout'] === 95, 'Receipt seller payout is 95.');
    $check($receipt['delivered_slot'] === 5, 'Item delivered into buyer storage slot 5.');
    $check($currencies->balance('CREDITS', 'CcBuyer') === $initialBuyerCredits - 100, 'Buyer debited 100 CREDITS.');
    $check($currencies->balance('CREDITS', 'CcSeller') === $initialSellerCredits + 95, 'Seller credited 95 CREDITS payout.');

    // Cannot buy already SOLD listing
    $throws(static function() use ($market) {
        $market->buy('market-buy-again', 'CcBuyer', 1);
    }, 'Already sold listing cannot be purchased again.');

    // Successful purchase of private listing with correct PIN
    $initialBuyerZen = $currencies->balance('ZEN', 'CcBuyer');
    $initialSellerZen = $currencies->balance('ZEN', 'CcSeller');
    $privateReceipt = $market->buy('market-buy-pin-ok', 'CcBuyer', 2, 'secret123');

    $check($privateReceipt['status'] === 'SOLD' && $privateReceipt['transaction_status'] === 'COMPLETED', 'Private purchase with PIN succeeds.');
    $check($currencies->balance('ZEN', 'CcBuyer') === $initialBuyerZen - 50000, 'Buyer debited 50,000 ZEN.');
    $check($currencies->balance('ZEN', 'CcSeller') === $initialSellerZen + 47500, 'Seller credited 47,500 ZEN.');

    // 4. Cancellation & item restoration tests
    // Create new listing to cancel
    $cancelListing = $market->list('CcSeller', 'warehouse', 2, 'CREDITS', 200, 5);
    $check($cancelListing['id'] === 3, 'Listing to cancel created with ID 3.');

    // Non-owner cannot cancel
    $throws(static function() use ($market) {
        $market->cancel('CcStranger', 3, 'CcStranger', '127.0.0.1');
    }, 'Non-owner cannot cancel listing.');

    // Owner cancels listing
    $cancelResult = $market->cancel('CcSeller', 3, 'CcSeller', '127.0.0.1');
    $check($cancelResult['status'] === 'CANCELLED', 'Listing status changed to CANCELLED.');
    $check(count($storage->restored) === 1, 'StorageService restored item from escrow.');
    $check($storage->restored[0]['id'] === $cancelListing['item']['serial'] || $storage->restored[0]['account'] === 'CcSeller', 'Restored to seller account.');

    // Cannot cancel already cancelled listing
    $throws(static function() use ($market) {
        $market->cancel('CcSeller', 3, 'CcSeller', '127.0.0.1');
    }, 'Already cancelled listing cannot be cancelled again.');

    // 5. Expired listing & reclaim tests
    // Create listing and simulate expiration
    $expiredListing = $market->list('CcSeller', 'warehouse', 3, 'CREDITS', 300, 1);
    $expId = $expiredListing['id'];
    // Force expiration timestamp in past
    $memDb->listings[$expId]['expires_at'] = gmdate('Y-m-d H:i:s', time() - 3600);

    // Reclaim expired listing
    $reclaimResult = $market->reclaimExpired('CcSeller', $expId, 'CcSeller', '127.0.0.1');
    $check($reclaimResult['status'] === 'RECLAIMED', 'Expired listing reclaimed successfully.');
    $check(count($storage->restored) === 2, 'StorageService restored expired item from escrow.');

    // 6. Listings query & browsing
    $sellerListings = $market->sellerListings('CcSeller');
    $check(count($sellerListings) === 4, 'Seller has 4 recorded listings (sold, cancelled, expired).');

    $buyerHistory = $market->buyerHistory('CcBuyer');
    $check(count($buyerHistory) === 2, 'Buyer has 2 recorded purchases in history.');

    // 7. Advanced Search Engine & Filter Tests
    $defs = (new ItemVocabulary())->excellentOptions();
    $check(isset($defs['weapons'], $defs['armors'], $defs['wings']), 'Canonical excellent option definitions exposed.');
    $check(isset($defs['weapons']['options'][1]) && $defs['weapons']['options'][1]['id'] === 'wpn_edr', 'Weapon EDR option mapped.');
    $check(isset($defs['armors']['options'][8]) && $defs['armors']['options'][8]['id'] === 'arm_dd', 'Armor DD option mapped.');

    // Create candidate items to test search engine filters
    $sampleItemSword = [
        'group' => 0,
        'index' => 1,
        'level' => 11,
        'durability' => 255,
        'serial' => '10001',
        'skill' => true,
        'luck' => true,
        'additional' => 7,
        'excellent' => 5, // EDR(1) + Dmg2%(4)
        'ancient' => 0,
        'name' => 'Dragon Slayer Blade',
    ];
    $sampleRowSword = [
        'id' => 101,
        'status' => 'ACTIVE',
        'item_group' => 0,
        'item_level' => 11,
        'currency_code' => 'ZEN',
        'seller_account' => 'CcTrader',
        'item' => $sampleItemSword,
        'pin_hash' => null,
        'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
    ];

    $sampleItemHelm = [
        'group' => 7,
        'index' => 1,
        'level' => 15,
        'durability' => 255,
        'serial' => '10002',
        'skill' => false,
        'luck' => true,
        'additional' => 7,
        'excellent' => 12, // Ref(4) + DD(8)
        'ancient' => 1,
        'name' => 'Dragon Helm',
    ];
    $sampleRowHelm = [
        'id' => 102,
        'status' => 'ACTIVE',
        'item_group' => 7,
        'item_level' => 15,
        'currency_code' => 'CREDITS',
        'seller_account' => 'CcTrader',
        'item' => $sampleItemHelm,
        'pin_hash' => null,
        'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
    ];

    // Filter by name
    $check(MarketService::matchesFilters($sampleRowSword, ['name' => 'Dragon']), 'Matches sword with partial name "Dragon".');
    $check(MarketService::matchesFilters($sampleRowSword, ['name' => 'Slayer']), 'Matches sword with partial name "Slayer".');
    $check(!MarketService::matchesFilters($sampleRowHelm, ['name' => 'Slayer']), 'Rejects helm when searching for "Slayer".');

    // Filter by skill
    $check(MarketService::matchesFilters($sampleRowSword, ['skill' => '1']), 'Matches sword with skill.');
    $check(!MarketService::matchesFilters($sampleRowHelm, ['skill' => '1']), 'Rejects helm without skill.');
    $check(MarketService::matchesFilters($sampleRowHelm, ['skill' => '0']), 'Matches helm with skill=0.');

    // Filter by luck
    $check(MarketService::matchesFilters($sampleRowSword, ['luck' => '1']), 'Matches sword with luck.');
    $check(MarketService::matchesFilters($sampleRowHelm, ['luck' => '1']), 'Matches helm with luck.');

    // Filter by level range
    $check(MarketService::matchesFilters($sampleRowSword, ['level_min' => 10, 'level_max' => 13]), 'Matches sword within level 10-13.');
    $check(!MarketService::matchesFilters($sampleRowSword, ['level_min' => 12]), 'Rejects sword below level 12.');
    $check(MarketService::matchesFilters($sampleRowHelm, ['level' => 15]), 'Matches helm with exact level 15.');

    // Filter by ancient
    $check(!MarketService::matchesFilters($sampleRowSword, ['ancient' => '1']), 'Rejects non-ancient sword when ancient=1 requested.');
    $check(MarketService::matchesFilters($sampleRowHelm, ['ancient' => '1']), 'Matches ancient helm when ancient=1 requested.');
    $check(MarketService::matchesFilters($sampleRowSword, ['ancient' => '0']), 'Matches non-ancient sword when ancient=0 requested.');

    // Filter by general excellent
    $check(MarketService::matchesFilters($sampleRowSword, ['is_excellent' => '1']), 'Matches excellent sword.');
    $check(MarketService::matchesFilters($sampleRowHelm, ['is_excellent' => '1']), 'Matches excellent helm.');

    // Filter by specific excellent options
    $check(MarketService::matchesFilters($sampleRowSword, ['exc_opts' => ['wpn_edr']]), 'Matches sword having wpn_edr.');
    $check(MarketService::matchesFilters($sampleRowSword, ['exc_opts' => ['wpn_edr', 'wpn_dmg'], 'exc_match' => 'all']), 'Matches sword having both wpn_edr and wpn_dmg.');
    $check(!MarketService::matchesFilters($sampleRowSword, ['exc_opts' => ['wpn_spd']]), 'Rejects sword without wpn_spd.');
    $check(MarketService::matchesFilters($sampleRowHelm, ['exc_opts' => ['arm_dd', 'arm_ref'], 'exc_match' => 'all']), 'Matches helm having both DD and Reflect.');
    $check(!MarketService::matchesFilters($sampleRowHelm, ['exc_opts' => ['arm_hp']]), 'Rejects helm without Max HP.');

    // Filter by minimum options count
    $check(MarketService::matchesFilters($sampleRowSword, ['exc_min' => 2]), 'Matches sword with 2 exc options.');
    $check(!MarketService::matchesFilters($sampleRowSword, ['exc_min' => 3]), 'Rejects sword when min 3 exc options required.');

    // Browse with synthetic listings in in-memory DB
    $memDb->listings[101] = $sampleRowSword;
    $memDb->listings[102] = $sampleRowHelm;
    $browseResName = $market->browse(['name' => 'Helm']);
    $check($browseResName['total'] === 1 && $browseResName['items'][0]['id'] === 102, 'Browse filters by item name.');

    $browseResAncient = $market->browse(['ancient' => '1']);
    $check($browseResAncient['total'] === 1 && $browseResAncient['items'][0]['id'] === 102, 'Browse filters by ancient flag.');

    $browseResExcOpts = $market->browse(['exc_opts' => ['wpn_edr']]);
    $check($browseResExcOpts['total'] === 1 && $browseResExcOpts['items'][0]['id'] === 101, 'Browse filters by specific excellent option.');
};
