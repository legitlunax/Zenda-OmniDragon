<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Config\MarketSettings;
use ZendaMod\CommerceCore\Contracts\AccountRepositoryInterface;
use ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface;
use ZendaMod\CommerceCore\Contracts\CurrencyProviderInterface;
use ZendaMod\CommerceCore\Contracts\DatabaseAdapterInterface;
use ZendaMod\CommerceCore\Contracts\ItemCodecInterface;
use ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface;
use ZendaMod\CommerceCore\Contracts\OnlineStatusVerifierInterface;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Contracts\StorageContainerInterface;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Market\MarketService;

/**
 * The market's price currencies, and what happens when it has none.
 *
 * The market used to fall back to ZEN when the currency registry could not
 * answer, and to price in ZEN when the registry had no active currency. A
 * listing priced that way can never be settled - the currency provider
 * refuses an inactive currency - so the seller escrows the item for a sale
 * that cannot happen. These checks pin the rule: the registry decides, a
 * registry that cannot answer leaves the market explicitly unavailable, and
 * nothing is priced in a currency nobody declared.
 *
 * The registry is also the ceiling. A deployment may narrow the set of
 * currencies its market prices in, but it may never widen it, so a
 * deployment that declares a currency the operator deactivated cannot
 * recreate the same unsellable listing.
 */
return static function (callable $check, callable $throws): void {
    $db = new class implements SqlConnectionInterface {
        public function driver(): string { return 'synthetic'; }
        public function inTransaction(): bool { return false; }
        public function fetchAll(string $sql, array $params = []): array { return []; }
        public function fetchOne(string $sql, array $params = []): ?array { return null; }
        public function execute(string $sql, array $params = []): int { return 0; }
        public function transaction(callable $operation) { return $operation($this); }
    };
    $codec = new class implements ItemCodecInterface {
        public function byteSize(): int { return 16; }
        public function encode(array $item): string { return str_repeat("\x00", 16); }
        public function decode(string $binary): ?array {
            return ['group' => 0, 'index' => 0, 'level' => 0, 'durability' => 255, 'serial' => '1',
                'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0];
        }
    };
    $catalog = new ItemCatalogService(new class {
        public function active(): ?array { return ['id' => 1, 'tag' => 'test']; }
        public function item(int $group, int $index): ?array {
            return ['name' => 'Kris', 'width' => 1, 'height' => 2, 'slot' => 0, 'group' => $group, 'index' => $index];
        }
        public function exists(int $group, int $index): bool { return true; }
        public function list(): array { return []; }
    });
    $accounts = new class implements AccountRepositoryInterface {
        public function find(string $id, bool $forUpdate = false): ?array { return ['memb___id' => $id, 'bloc_code' => 0]; }
        public function assertUsable(string $id, bool $forUpdate = false): array { return ['memb___id' => $id, 'bloc_code' => 0]; }
    };
    $online = new class implements OnlineStatusVerifierInterface {
        public function isAccountOnline(string $id, bool $lock = false): bool { return false; }
        public function assertOffline(string $id, bool $lock = true): void {}
    };
    $serials = new class implements ItemSerialProviderInterface {
        public function next(): string { return '100001'; }
        public function maxSerial(): string { return '4294967295'; }
    };
    // The storage is a double here. The real one asks the database whether
    // the Core migrations are applied, which is a different question from
    // the one this suite asks.
    $storage = new class {
        public function assertEnabled(): void {}
    };

    $adapter = static function (CurrencyProviderInterface $currencies) use ($db, $accounts, $online, $serials): DatabaseAdapterInterface {
        return new class($db, $currencies, $accounts, $online, $serials) implements DatabaseAdapterInterface {
            private $db; private $cur; private $acc; private $onl; private $ser;
            public function __construct($db, $cur, $acc, $onl, $ser) { $this->db = $db; $this->cur = $cur; $this->acc = $acc; $this->onl = $onl; $this->ser = $ser; }
            public function connection(): SqlConnectionInterface { return $this->db; }
            public function profile(): string { return 'kayito97k'; }
            public function capabilities(): array { return ['max_item_level' => 11, 'max_item_index' => 31]; }
            public function mapping(): array { return []; }
            public function diagnostics(): array { return ['ok' => true, 'read_only' => false]; }
            public function assertWritable(): void {}
            public function accounts(): AccountRepositoryInterface { return $this->acc; }
            public function characters(): CharacterRepositoryInterface {
                return new class implements CharacterRepositoryInterface {
                    public function find(string $account, string $character, bool $lock = false): ?array { return null; }
                    public function listForAccount(string $account): array { return []; }
                };
            }
            public function storage(string $kind): StorageContainerInterface {
                return new class implements StorageContainerInterface {
                    public function read(string $account, ?string $character = null, int $number = 0, bool $lock = false): array { return ['binary' => '', 'locked' => false]; }
                    public function compareAndSwap(string $account, string $expected, string $replacement, ?string $character = null, int $number = 0): void {}
                    public function layout(): array { return ['width' => 8, 'height' => 15, 'offset' => 0, 'item_bytes' => 10]; }
                };
            }
            public function currencies(): CurrencyProviderInterface { return $this->cur; }
            public function serials(): ItemSerialProviderInterface { return $this->ser; }
            public function online(): OnlineStatusVerifierInterface { return $this->onl; }
        };
    };

    /** A currency registry, or a registry that cannot be read. */
    $registry = static function (array $definitions): CurrencyProviderInterface {
        return new class($definitions) implements CurrencyProviderInterface {
            private array $definitions;
            public function __construct(array $definitions) { $this->definitions = $definitions; }
            public function balance(string $code, string $account, ?string $character = null, bool $lock = false): int { return 0; }
            public function adjust(string $code, string $account, int $delta, ?string $character = null): int { return 0; }
            public function definitions(): array { return $this->definitions; }
        };
    };
    $unreadable = new class implements CurrencyProviderInterface {
        public function balance(string $code, string $account, ?string $character = null, bool $lock = false): int { return 0; }
        public function adjust(string $code, string $account, int $delta, ?string $character = null): int { return 0; }
        public function definitions(): array { throw new \RuntimeException('the registry is unreachable'); }
    };

    $market = static function (CurrencyProviderInterface $currencies, array $config = []) use ($adapter, $codec, $catalog, $storage): MarketService {
        $settings = array_replace(['enabled' => true, 'check_schema' => false], $config);
        return new MarketService($adapter($currencies), $codec, $catalog, $storage, null, 'dbo', $settings);
    };

    // --------------------------------------------------------------
    // A registry with an active currency prices the market in it.
    // --------------------------------------------------------------

    $priced = $market($registry(['WCOIN' => ['active' => true, 'maximum' => 2000000000]]));
    $check($priced->config()['available'] === true, 'A registry with an active currency leaves the market available.');
    $check($priced->config()['allowed_currencies'] === ['WCOIN'], 'The market prices in the currencies the registry declares active.');
    $check($priced->config()['unavailable_reason'] === null, 'An available market carries no unavailability reason.');

    // --------------------------------------------------------------
    // A registry with no active currency leaves the market unavailable.
    // --------------------------------------------------------------

    $inactive = $market($registry(['ZEN' => ['active' => false, 'maximum' => 2000000000]]));
    $check($inactive->config()['available'] === false, 'A registry with no active currency leaves the market unavailable.');
    $check($inactive->config()['unavailable_reason'] !== null && $inactive->config()['unavailable_reason'] !== '',
        'An unavailable market says why it is unavailable.');
    $check($inactive->config()['allowed_currencies'] === [],
        'A market with no active currency prices in nothing. It used to price in ZEN, which nothing had declared active.');
    $check($inactive->config()['allowed_currencies'] !== ['ZEN'],
        'The market does not fall back to ZEN when the registry has no active currency.');

    // --------------------------------------------------------------
    // A registry that cannot be read leaves the market unavailable too.
    // --------------------------------------------------------------

    $broken = $market($unreadable);
    $check($broken->config()['available'] === false, 'A registry that cannot be read leaves the market unavailable.');
    $check(strpos((string)$broken->config()['unavailable_reason'], 'registry') !== false,
        'The unavailability reason names the registry that could not be read.');
    $check($broken->config()['allowed_currencies'] === [],
        'A market that could not read the registry prices in nothing.');

    // --------------------------------------------------------------
    // An unavailable market refuses to price, and says why.
    // --------------------------------------------------------------

    $refused = '';
    try {
        $inactive->list('Seller', 'warehouse', 0, 'ZEN', 100, 7);
    } catch (\DomainException $error) {
        $refused = $error->getMessage();
    }
    $check($refused !== '', 'An unavailable market refuses to accept a listing.');
    $check(strpos($refused, 'unavailable') !== false,
        'The refusal says the market is unavailable, and not that the currency is unauthorized.');

    // --------------------------------------------------------------
    // The currency registry is the ceiling on what the market prices in.
    // --------------------------------------------------------------

    // A deployment may name its own price currencies, and the list it
    // names narrows the registry.
    $declared = $market($registry(['WCOIN' => ['active' => true, 'maximum' => 2000000000], 'CREDITS' => ['active' => true, 'maximum' => 2000000000]]), ['allowed_currencies' => ['CREDITS']]);
    $check($declared->config()['available'] === true, 'A deployment that named an active currency has a price currency.');
    $check($declared->config()['allowed_currencies'] === ['CREDITS'],
        'A declaration narrows the registry to the currency it names.');
    $check($declared->config()['refused_currencies'] === [],
        'A declaration the registry allows is not partly refused.');

    // The declaration cannot widen the registry. The currency provider
    // reads and moves a currency only through the registry, so a currency
    // the registry does not declare active cannot be settled.
    $partly = $market($registry(['WCOIN' => ['active' => true, 'maximum' => 2000000000], 'CREDITS' => ['active' => false, 'maximum' => 2000000000]]), ['allowed_currencies' => ['CREDITS', 'WCOIN']]);
    $check($partly->config()['available'] === true, 'A declaration that also names an active currency keeps the market available.');
    $check($partly->config()['allowed_currencies'] === ['WCOIN'],
        'A declaration never widens the registry: the currency the registry deactivated is dropped.');
    $check($partly->config()['refused_currencies'] === ['CREDITS'],
        'A refused declared currency is reported, not silently dropped.');

    // A listing priced in a currency the registry refused is refused.
    $refusedListing = '';
    try {
        $partly->list('Seller', 'warehouse', 0, 'CREDITS', 100, 7);
    } catch (\DomainException $error) {
        $refusedListing = $error->getMessage();
    }
    $check($refusedListing !== '', 'A listing priced in a currency the registry refused is refused.');
    $check(strpos($refusedListing, 'not authorized') !== false,
        'The refusal says the currency is not authorized for listings.');

    // A declaration that names no active currency leaves the market
    // unavailable, and says which currency was refused.
    $refused = $market($registry(['CREDITS' => ['active' => false, 'maximum' => 2000000000]]), ['allowed_currencies' => ['CREDITS']]);
    $check($refused->config()['available'] === false, 'A declaration naming only an inactive currency leaves the market unavailable.');
    $check($refused->config()['allowed_currencies'] === [], 'A refused declaration leaves the market pricing in nothing.');
    $check(strpos((string)$refused->config()['unavailable_reason'], 'CREDITS') !== false,
        'The refusal names the declared currency the registry did not allow.');
    $check(strpos((string)$refused->config()['unavailable_reason'], 'registry') !== false,
        'The refusal says the currency registry refused it.');

    // A currency the registry does not know at all is refused the same way.
    $unknown = $market($registry(['WCOIN' => ['active' => true, 'maximum' => 2000000000]]), ['allowed_currencies' => ['GHOST']]);
    $check($unknown->config()['available'] === false, 'A declaration naming an unknown currency leaves the market unavailable.');
    $check($unknown->config()['refused_currencies'] === ['GHOST'], 'An unknown currency is refused by name.');

    // A registry that cannot be read is a ceiling that cannot be applied,
    // so a declaration cannot prove anything on its own.
    $unreadableDeclaration = $market($unreadable, ['allowed_currencies' => ['CREDITS']]);
    $check($unreadableDeclaration->config()['available'] === false,
        'A declaration cannot price a market whose registry could not be read.');
    $check($unreadableDeclaration->config()['allowed_currencies'] === [],
        'A market that could not read the registry prices in nothing.');

    // The surviving list keeps the order the deployment declared.
    $ordered = $market($registry(['WCOIN' => ['active' => true, 'maximum' => 2000000000], 'CREDITS' => ['active' => true, 'maximum' => 2000000000]]), ['allowed_currencies' => ['CREDITS', 'WCOIN']]);
    $check($ordered->config()['allowed_currencies'] === ['CREDITS', 'WCOIN'],
        'The surviving price currencies keep the order the deployment declared.');

    // --------------------------------------------------------------
    // The market's configuration has one owner, and it is checked.
    // --------------------------------------------------------------

    $check($priced->config()['fee_percent'] === MarketSettings::defaults()['fee_percent'],
        'The market takes its fee from the configuration owner, not from a copy in the constructor.');
    $check($priced->config()['min_price'] === MarketSettings::defaults()['min_price'],
        'The market takes its minimum price from the configuration owner.');

    $throws(static function (): void { MarketSettings::validate(['fee_percent' => 'five']); },
        'A fee that is not a number is refused', \DomainException::class);
    $throws(static function (): void { MarketSettings::validate(['fee_percent' => 101]); },
        'A fee above one hundred percent is refused', \DomainException::class);
    $throws(static function (): void { MarketSettings::validate(['min_price' => 100, 'max_price' => 10]); },
        'A minimum price above the maximum price is refused', \DomainException::class);
    $throws(static function (): void { MarketSettings::validate(['min_duration_days' => 5, 'max_duration_days' => 2]); },
        'A minimum duration above the maximum duration is refused', \DomainException::class);
    $throws(static function (): void { MarketSettings::validate(['default_duration_days' => 99]); },
        'A default duration outside the window is refused', \DomainException::class);
    $throws(static function (): void { MarketSettings::validate(['enabled' => '1']); },
        'A switch that is not a boolean is refused', \DomainException::class);
    $throws(static function (): void { MarketSettings::validate(['typo_setting' => 1]); },
        'An unknown market setting is refused instead of being ignored', \DomainException::class);
    $throws(static function (): void { MarketSettings::validate(['allowed_currencies' => ['lower case']]); },
        'A currency code that is not a currency code is refused', \DomainException::class);
    $throws(static function (): void { MarketSettings::validate(['allowed_currencies' => 'ZEN']); },
        'A currency list that is not a list is refused', \DomainException::class);

    $check(MarketSettings::validate(['allowed_currencies' => ['wcoin', 'wcoin']])['allowed_currencies'] === ['WCOIN'],
        'The currency list is normalised, so the same code is not written two ways.');
    $check(MarketSettings::validate([])['allowed_currencies'] === null,
        'A deployment that named no currencies leaves the decision to the registry.');
    $throws(static function () use ($market, $registry): void {
        $market($registry(['WCOIN' => ['active' => true, 'maximum' => 2000000000]]), ['typo_setting' => 1]);
    }, 'The market refuses a configuration it does not understand', \DomainException::class);
};
