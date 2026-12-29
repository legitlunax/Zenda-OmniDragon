<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Market;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Commerce\Contracts\ItemVocabularyInterface;
use WebEngine\Backend\Commerce\Config\MarketSettings;
use WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Commerce\Domain\Storage\StorageService;
use WebEngine\Backend\Commerce\Domain\Economy\TransactionCoordinator;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\CoreSchema;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/**
 * Player Item Market Service (MSSQL Edition).
 * Orchestrates player-to-player item listings with atomic escrow locks,
 * T-SQL optimistic CAS placement, anti-dupe controls, and multi-currency payouts.
 */
final class MarketService
{
    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private ItemCatalogService $catalog;
    /** @var StorageService|object */
    private $storage;
    /** @var TransactionCoordinator|object */
    private $coordinator;
    private ?MultiWarehouseService $multiWarehouse;
    private ItemVocabularyInterface $vocabulary;
    private string $schema;
    private array $config;
    private bool $enabled;
    /** Why the market cannot price, or null when it can. */
    private ?string $currencyFailure = null;
    /** Declared price currencies the currency registry did not allow. */
    private array $refusedCurrencies = [];

    public function __construct(
        DatabaseAdapterInterface $adapter,
        ItemCodecInterface $codec,
        ItemCatalogService $catalog,
        $storage = null,
        $coordinator = null,
        string $schema = 'dbo',
        array $config = [],
        ?MultiWarehouseService $multiWarehouse = null,
        ?ItemVocabularyInterface $vocabulary = null
    ) {
        Sql::identifier($schema);
        $this->adapter = $adapter;
        $this->codec = $codec;
        $this->catalog = $catalog;
        $this->schema = $schema;
        $this->multiWarehouse = $multiWarehouse;
        // The item vocabulary is structural, so it is built once and shared.
        $this->vocabulary = $vocabulary ?? new ItemVocabulary();
        $this->config = MarketSettings::validate($config);
        // The market prices in the same currency registry the Commerce Core
        // Currencies page maintains, so both subsystems always agree.
        //
        // The registry is the ceiling. A deployment may name its own price
        // currencies, and that list narrows the registry - it never widens
        // it. The currency provider reads and moves a currency only through
        // the registry, so a currency the registry does not declare active
        // cannot be settled: a market that priced in one would accept the
        // listing, escrow the item, and then be unable to complete the sale.
        // That is the harm the old ZEN fallback caused, and a declaration
        // naming an inactive currency would cause it again.
        //
        // A registry that cannot be read, a registry with no active
        // currency, and a declaration that names no active currency each
        // leave the market explicitly unavailable, with the reason.
        $declared = $this->config['allowed_currencies'];
        try {
            $narrowed = (new CurrencyCatalog($this->adapter->currencies()->definitions()))->narrow($declared);
            $this->config['allowed_currencies'] = $narrowed['allowed'];
            $this->refusedCurrencies = $narrowed['refused'];
        } catch (\Throwable $error) {
            $this->currencyFailure = 'the commerce currency registry could not be read';
            $this->config['allowed_currencies'] = [];
        }
        if ($this->currencyFailure === null && $this->config['allowed_currencies'] === []) {
            $this->currencyFailure = $this->refusedCurrencies === []
                ? 'no commerce currency is available'
                : 'the declared price currencies are not active in the commerce currency registry: '.implode(', ', $this->refusedCurrencies);
        }
        $this->enabled = !empty($this->config['enabled']);
        $this->storage = $storage ?? new StorageService($adapter, $codec, $catalog, $schema, $this->enabled);
        $this->coordinator = $coordinator ?? new TransactionCoordinator($adapter, $codec, $catalog, $schema, ['storage' => $this->enabled, 'economy' => $this->enabled]);
    }

    public function multiWarehouse(): MultiWarehouseService
    {
        if ($this->multiWarehouse === null) {
            $this->multiWarehouse = new MultiWarehouseService($this->db(), $this->adapter, $this->codec, $this->catalog, $this->schema);
        }
        return $this->multiWarehouse;
    }

    private function db()
    {
        return $this->adapter->connection();
    }

    private function table(string $table): string
    {
        return Sql::table($this->schema, $table);
    }

    /**
     * The market's own activation setting governs every operation.
     *
     * @param bool $returningEscrow Retained for the escrow-return contract:
     *   a return is refused by the same activation rule as any other write.
     */
    public function assertEnabled(bool $returningEscrow = false): void
    {
        if (!$this->enabled) {
            throw new \DomainException('Player Item Market is currently disabled.');
        }
        if (!empty($this->config['check_schema'])) {
            CoreSchema::assertReady($this->db(), $this->schema);
        }
        $this->adapter->assertWritable();
        $this->storage->assertEnabled();
    }

    /**
     * The market needs a currency it may price in.
     *
     * A registry that could not be read, or one with no active currency,
     * leaves the market without one. The market then refuses to price a
     * listing and says why, instead of pricing in a currency nobody
     * declared. The reads keep working: a seller must still be able to see
     * what they have listed and reclaim it.
     */
    private function assertPricable(): void
    {
        if ($this->currencyFailure !== null) {
            throw new \DomainException('Player Item Market is unavailable: '.$this->currencyFailure.'.');
        }
    }

    public function config(): array
    {
        return array_merge($this->config, [
            'available' => $this->currencyFailure === null,
            'unavailable_reason' => $this->currencyFailure,
            // The codes a deployment declared that the registry refused. A
            // declaration that is partly refused is still usable, so the
            // refusal is reported instead of being silent.
            'refused_currencies' => $this->refusedCurrencies,
        ]);
    }

    /**
     * List an item for sale from storage (warehouse, ext_warehouse, or character inventory).
     * Atomically extracts the item into Core escrow lock and inserts the listing.
     */
    public function list(
        string $sellerAccount,
        string $sourceKind,
        int $slot,
        string $currencyCode,
        int $price,
        int $durationDays = 7,
        ?string $character = null,
        ?string $pin = null,
        int $vaultNumber = 0
    ): array {
        $this->assertEnabled();
        $this->assertPricable();
        Sql::account($sellerAccount);
        $currencyCode = strtoupper(trim($currencyCode));

        if (!in_array($currencyCode, $this->config['allowed_currencies'], true)) {
            throw new \DomainException('Currency is not authorized for marketplace listings.');
        }

        $minPrice = (int)$this->config['min_price'];
        $maxPrice = (int)$this->config['max_price'];
        if ($price < $minPrice || $price > $maxPrice) {
            throw new \DomainException("Price must be between {$minPrice} and " . number_format($maxPrice) . ".");
        }

        $minDuration = (int)$this->config['min_duration_days'];
        $maxDuration = (int)$this->config['max_duration_days'];
        if ($durationDays < $minDuration || $durationDays > $maxDuration) {
            throw new \DomainException("Listing duration must be between {$minDuration} and {$maxDuration} days.");
        }

        $pinHash = null;
        if ($pin !== null && trim($pin) !== '') {
            if (empty($this->config['pin_enabled'])) {
                throw new \DomainException('Private PIN-protected listings are disabled.');
            }
            $cleanPin = trim($pin);
            if (strlen($cleanPin) < 4 || strlen($cleanPin) > 32) {
                throw new \DomainException('PIN must be between 4 and 32 characters.');
            }
            $pinHash = hash('sha256', $cleanPin);
        }

        $feePercent = min(100, max(0, (int)$this->config['fee_percent']));
        $feeAmount = (int)floor($price * ($feePercent / 100));
        $sellerPayout = max(0, $price - $feeAmount);
        $ttlSeconds = $durationDays * 86400;

        $effectiveKind = $sourceKind;
        $effectiveVault = max(0, $vaultNumber);
        if ($effectiveKind === 'warehouse' && $effectiveVault > 0) {
            $effectiveKind = 'ext_warehouse';
        }

        // Atomic escrow reservation: validates offline status, acquires CAS row lock on storage,
        // verifies item serial, clears storage slot with 0xFF..., and records into ZendaWeb_item_locks.
        $reserve = $this->storage->reserve(
            $sellerAccount,
            $effectiveKind,
            $slot,
            'market',
            $character,
            $effectiveVault,
            $ttlSeconds
        );

        $item = $reserve['item'];
        unset($item['raw']);
        $itemGroup = (int)($item['group'] ?? -1);
        $itemIndex = (int)($item['index'] ?? -1);
        $itemLevel = (int)($item['level'] ?? 0);
        $serial = (string)($item['serial'] ?? '0');
        $itemBinary = $this->codec->encode($item);
        $item['hex'] = bin2hex($itemBinary);

        // Fetch canonical item definition from catalog to enrich metadata
        $definition = $this->catalog->item($itemGroup, $itemIndex);
        if ($definition !== null) {
            $item['name'] = $definition['name'];
            $item['width'] = $definition['width'];
            $item['height'] = $definition['height'];
            $item['slot'] = $definition['slot'];
        }

        $uuid = bin2hex(random_bytes(16));

        return $this->db()->transaction(function () use (
            $uuid,
            $sellerAccount,
            $character,
            $reserve,
            $serial,
            $itemBinary,
            $itemGroup,
            $itemIndex,
            $itemLevel,
            $item,
            $currencyCode,
            $price,
            $feePercent,
            $sellerPayout,
            $pinHash,
            $ttlSeconds,
            $effectiveVault
        ): array {
            $listing = $this->db()->fetchOne(
                'INSERT INTO ' . $this->table('ZendaWeb_market_listings') . '
                (listing_uuid, seller_account, seller_character, item_lock_id, item_serial, item_binary,
                 item_group, item_index, item_level, item_properties, currency_code, price, fee_percent,
                 seller_payout, status, pin_hash, expires_at)
                OUTPUT INSERTED.id, INSERTED.created_at, INSERTED.expires_at
                VALUES (:uuid, :seller, :char, :lock_id, :serial, CONVERT(varbinary(64), :binary, 2),
                        :group, :index, :level, :props, :currency, :price, :fee, :payout, \'ACTIVE\',
                        :pin, DATEADD(SECOND, :ttl, SYSUTCDATETIME()))',
                [
                    'uuid' => $uuid,
                    'seller' => $sellerAccount,
                    'char' => $character,
                    'lock_id' => $reserve['id'],
                    'serial' => $serial,
                    'binary' => bin2hex($itemBinary),
                    'group' => $itemGroup,
                    'index' => $itemIndex,
                    'level' => $itemLevel,
                    'props' => Sql::json($item),
                    'currency' => $currencyCode,
                    'price' => $price,
                    'fee' => $feePercent,
                    'payout' => $sellerPayout,
                    'pin' => $pinHash,
                    'ttl' => $ttlSeconds,
                ]
            );

            if (!$listing) {
                throw new \RuntimeException('Failed to register the marketplace listing.');
            }

            Audit::record(
                $this->db(),
                $this->schema,
                $sellerAccount,
                '',
                'MARKET_LIST',
                'listing:' . $listing['id'],
                [],
                [
                    'item_group' => $itemGroup,
                    'item_index' => $itemIndex,
                    'price' => $price,
                    'currency' => $currencyCode,
                    'lock_id' => $reserve['id'],
                    'uuid' => $uuid,
                ]
            );

            return [
                'id' => (int)$listing['id'],
                'listing_id' => (int)$listing['id'],
                'uuid' => $uuid,
                'status' => 'ACTIVE',
                'vault_number' => $effectiveVault,
                'item' => $item,
                'price' => $price,
                'currency' => $currencyCode,
                'fee_percent' => $feePercent,
                'seller_payout' => $sellerPayout,
                'is_private' => $pinHash !== null,
                'expires_at' => $listing['expires_at'],
            ];
        });
    }

    /**
     * Cancel an active listing and restore the item back into the seller's storage.
     */
    public function cancel(string $sellerAccount, int $listingId, string $actorId, string $actorIp): array
    {
        $this->assertEnabled(true);
        Sql::account($sellerAccount);

        $listing = $this->db()->fetchOne(
            'SELECT id, item_lock_id, seller_account, status
             FROM ' . $this->table('ZendaWeb_market_listings') . '
             WHERE id = :id',
            ['id' => $listingId]
        );

        if (!$listing) {
            throw new \DomainException('Listing not found.');
        }
        if ($listing['seller_account'] !== $sellerAccount) {
            throw new \DomainException('You do not own this listing.');
        }
        if ($listing['status'] !== 'ACTIVE') {
            throw new \DomainException('Only active listings can be cancelled.');
        }
        if (empty($listing['item_lock_id'])) {
            throw new \DomainException('The item escrow record is missing.');
        }

        // Restore the item from escrow back to the seller's storage (self-contained transaction)
        $restore = $this->storage->restore(
            (int)$listing['item_lock_id'],
            $sellerAccount,
            'market',
            $actorId,
            $actorIp
        );

        $this->db()->transaction(function () use ($listingId, $restore, $actorId, $actorIp): void {
            $this->db()->execute(
                'UPDATE ' . $this->table('ZendaWeb_market_listings') . '
                 SET status = \'CANCELLED\', item_lock_id = NULL, updated_at = SYSUTCDATETIME()
                 WHERE id = :id',
                ['id' => $listingId]
            );

            Audit::record(
                $this->db(),
                $this->schema,
                $actorId,
                $actorIp,
                'MARKET_CANCEL',
                'listing:' . $listingId,
                ['status' => 'ACTIVE'],
                ['status' => 'CANCELLED', 'slot' => $restore['slot']]
            );
        });

        return [
            'status' => 'CANCELLED',
            'listing_id' => $listingId,
            'restored_slot' => $restore['slot'],
        ];
    }

    /**
     * Purchase a market listing.
     * Atomically debits buyer currency, credits seller payout, delivers item to buyer storage,
     * releases the escrow lock, and records ledger completion.
     */
    public function buy(
        string $idempotencyKey,
        string $buyerAccount,
        int $listingId,
        ?string $pin = null,
        string $targetContainer = 'warehouse',
        ?string $targetCharacter = null,
        int $vaultNumber = 0
    ): array {
        $this->assertEnabled();
        $this->assertPricable();
        Sql::account($buyerAccount);
        if (!preg_match('/\A[A-Za-z0-9_.:-]{8,64}\z/D', $idempotencyKey)) {
            throw new \DomainException('Use an 8–64 character idempotency key.');
        }

        $targetContainer = strtolower(trim($targetContainer));
        if (!in_array($targetContainer, ['warehouse', 'inventory', 'ext_warehouse'], true)) {
            throw new \DomainException('Invalid target storage container.');
        }
        $effectiveVault = max(0, $vaultNumber);
        if ($targetContainer === 'warehouse' && $effectiveVault > 0) {
            $targetContainer = 'ext_warehouse';
        }

        return $this->db()->transaction(function () use (
            $idempotencyKey,
            $buyerAccount,
            $listingId,
            $pin,
            $targetContainer,
            $targetCharacter,
            $effectiveVault
        ): array {
            // Check for previous execution with same idempotency key
            $replay = $this->db()->fetchOne(
                'SELECT id, account_id, module, status, payload = CAST(payload AS VARCHAR(MAX))
                 FROM ' . $this->table('ZendaWeb_transactions') . ' WITH (UPDLOCK, HOLDLOCK)
                 WHERE idempotency_key = :key',
                ['key' => $idempotencyKey]
            );

            if ($replay) {
                if ($replay['account_id'] !== $buyerAccount || $replay['module'] !== 'market') {
                    throw new \DomainException('The idempotency key belongs to another request.');
                }
                $payload = Sql::decode($replay['payload']);
                $replayStatus = strtoupper(trim((string)($replay['status'] ?? '')));
                $completed = $replayStatus === 'COMPLETED';
                return [
                    // A replay answers with the same receipt shape as the
                    // original execution: `status` is the listing state and
                    // `transaction_status` is the ledger state.
                    'status' => $completed ? 'SOLD' : $replayStatus,
                    'transaction_status' => $replayStatus,
                    'listing_status' => $completed ? 'SOLD' : '',
                    'transaction_id' => (int)$replay['id'],
                    'listing_id' => $listingId,
                    'vault_number' => (int)($payload['vault_number'] ?? 0),
                    'delivered_slot' => (int)($payload['delivered_slot'] ?? 0),
                    'price' => (int)($payload['price'] ?? 0),
                    'currency' => (string)($payload['currency'] ?? ''),
                    'seller_payout' => (int)($payload['seller_payout'] ?? 0),
                ];
            }

            // Lock buyer account and verify offline status
            $this->storage->lockAccount($buyerAccount);

            // Fetch and lock the active listing
            $listing = $this->db()->fetchOne(
                'SELECT id, listing_uuid, seller_account, seller_character, item_lock_id,
                        currency_code, price, fee_percent, seller_payout, status, pin_hash,
                        expires_at, CONVERT(varchar(128), item_binary, 2) AS binary_hex,
                        item_properties = CAST(item_properties AS VARCHAR(MAX))
                 FROM ' . $this->table('ZendaWeb_market_listings') . ' WITH (UPDLOCK, HOLDLOCK)
                 WHERE id = :id',
                ['id' => $listingId]
            );

            if (!$listing) {
                throw new \DomainException('The requested listing does not exist.');
            }
            if ($listing['status'] !== 'ACTIVE') {
                throw new \DomainException('This item is no longer available for purchase.');
            }

            // Check expiration
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $expiresAt = new \DateTimeImmutable($listing['expires_at'], new \DateTimeZone('UTC'));
            if ($now >= $expiresAt) {
                $this->db()->execute(
                    'UPDATE ' . $this->table('ZendaWeb_market_listings') . '
                     SET status = \'EXPIRED\', updated_at = SYSUTCDATETIME()
                     WHERE id = :id',
                    ['id' => $listingId]
                );
                throw new \DomainException('This listing has expired.');
            }

            if (strcasecmp($buyerAccount, $listing['seller_account']) === 0) {
                throw new \DomainException('You cannot purchase your own listing. Use cancel instead.');
            }

            // Verify PIN if listing is private
            if ($listing['pin_hash'] !== null) {
                if ($pin === null || !hash_equals((string)$listing['pin_hash'], hash('sha256', trim($pin)))) {
                    throw new \DomainException('Invalid PIN for this private listing.');
                }
            }

            $currency = $listing['currency_code'];
            $price = (int)$listing['price'];
            $sellerPayout = (int)$listing['seller_payout'];

            // Balance check on buyer
            $balance = $this->adapter->currencies()->balance($currency, $buyerAccount, $targetCharacter, true);
            if ($balance < $price) {
                throw new \DomainException('Insufficient ' . $currency . ' balance.');
            }

            // Binary decoding & verification
            $itemBinary = hex2bin((string)$listing['binary_hex']);
            if ($itemBinary === false) {
                throw new \RuntimeException('Corrupted item binary in marketplace record.');
            }

            // Record transaction in ledger (INITIATED)
            $requestHash = hash('sha256', Sql::json([$buyerAccount, $listingId, $price, $currency]));
            $payload = [
                'listing_id' => $listingId,
                'seller' => $listing['seller_account'],
                'buyer' => $buyerAccount,
                'price' => $price,
                'fee' => (int)$listing['fee_percent'],
                'seller_payout' => $sellerPayout,
                'currency' => $currency,
                'target_container' => $targetContainer,
                'character' => $targetCharacter,
                'vault_number' => $effectiveVault,
            ];

            $tx = $this->db()->fetchOne(
                'INSERT INTO ' . $this->table('ZendaWeb_transactions') . '
                 (idempotency_key, request_hash, account_id, module, status, payload)
                 OUTPUT INSERTED.id
                 VALUES (:key, :hash, :account, \'market\', \'INITIATED\', :payload)',
                [
                    'key' => $idempotencyKey,
                    'hash' => $requestHash,
                    'account' => $buyerAccount,
                    'payload' => Sql::json($payload),
                ]
            );
            $txId = (int)($tx['id'] ?? 0);
            if (!$txId) {
                throw new \RuntimeException('Failed to initialize market transaction ledger.');
            }

            // Debit buyer currency
            $this->adapter->currencies()->adjust($currency, $buyerAccount, -$price, $targetCharacter);

            // Credit seller payout currency
            if ($sellerPayout > 0) {
                $this->adapter->currencies()->adjust($currency, $listing['seller_account'], $sellerPayout, null);
            }

            // Deliver item into buyer storage using CAS lock and 2D grid allocation
            $deliveredSlot = $this->storage->deliverInTransaction(
                $buyerAccount,
                $targetContainer,
                $itemBinary,
                $targetCharacter,
                $effectiveVault
            );

            // Update listing state to SOLD and clear item_lock_id first to maintain relational integrity
            $this->db()->execute(
                'UPDATE ' . $this->table('ZendaWeb_market_listings') . '
                 SET status = \'SOLD\', buyer_account = :buyer, buyer_character = :char,
                     sold_at = SYSUTCDATETIME(), item_lock_id = NULL, updated_at = SYSUTCDATETIME()
                 WHERE id = :id',
                [
                    'id' => $listingId,
                    'buyer' => $buyerAccount,
                    'char' => $targetCharacter,
                ]
            );

            // Release the escrow lock from ZendaWeb_item_locks
            if (!empty($listing['item_lock_id'])) {
                $deleted = $this->db()->execute(
                    'DELETE FROM ' . $this->table('ZendaWeb_item_locks') . ' WHERE id = :id',
                    ['id' => $listing['item_lock_id']]
                );
                if ($deleted !== 1) {
                    throw new \RuntimeException('Failed to release escrow lock.');
                }
            }

            // Finalize transaction ledger to COMPLETED
            // The delivery slot is only known once the item landed, so the
            // ledger payload is finalised with it. A replayed purchase then
            // returns the very same receipt as the original execution.
            $payload['delivered_slot'] = $deliveredSlot;
            $this->db()->execute(
                'UPDATE ' . $this->table('ZendaWeb_transactions') . '
                 SET status = \'COMPLETED\', payload = :payload, updated_at = SYSUTCDATETIME()
                 WHERE id = :id',
                ['id' => $txId, 'payload' => Sql::json($payload)]
            );

            Audit::record(
                $this->db(),
                $this->schema,
                $buyerAccount,
                '',
                'MARKET_BUY',
                'listing:' . $listingId,
                ['status' => 'ACTIVE'],
                [
                    'status' => 'SOLD',
                    'buyer' => $buyerAccount,
                    'seller' => $listing['seller_account'],
                    'price' => $price,
                    'payout' => $sellerPayout,
                    'currency' => $currency,
                    'slot' => $deliveredSlot,
                    'tx_id' => $txId,
                ]
            );

            return [
                // `status` is the state the listing ended in;
                // `transaction_status` reports the ledger state.
                'status' => 'SOLD',
                'transaction_status' => 'COMPLETED',
                'listing_status' => 'SOLD',
                'transaction_id' => $txId,
                'listing_id' => $listingId,
                'vault_number' => $effectiveVault,
                'delivered_slot' => $deliveredSlot,
                'price' => $price,
                'currency' => $currency,
                'seller_payout' => $sellerPayout,
            ];
        });
    }

    /**
     * Reclaim an expired listing back into seller storage.
     */
    public function reclaimExpired(string $sellerAccount, int $listingId, string $actorId, string $actorIp): array
    {
        $this->assertEnabled();
        Sql::account($sellerAccount);

        $listing = $this->db()->fetchOne(
            'SELECT id, item_lock_id, seller_account, status, expires_at
             FROM ' . $this->table('ZendaWeb_market_listings') . '
             WHERE id = :id',
            ['id' => $listingId]
        );

        if (!$listing) {
            throw new \DomainException('Listing not found.');
        }
        if ($listing['seller_account'] !== $sellerAccount) {
            throw new \DomainException('You do not own this listing.');
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $expiresAt = new \DateTimeImmutable($listing['expires_at'], new \DateTimeZone('UTC'));
        $isExpired = $listing['status'] === 'EXPIRED' || ($listing['status'] === 'ACTIVE' && $now >= $expiresAt);

        if (!$isExpired) {
            throw new \DomainException('This listing has not expired yet. Use cancel to delist active items.');
        }
        if (empty($listing['item_lock_id'])) {
            throw new \DomainException('The item escrow record is missing or has already been reclaimed.');
        }

        // Restore the item from escrow back to seller storage (self-contained transaction)
        $restore = $this->storage->restore(
            (int)$listing['item_lock_id'],
            $sellerAccount,
            'market',
            $actorId,
            $actorIp
        );

        $this->db()->transaction(function () use ($listingId, $restore, $actorId, $actorIp): void {
            $this->db()->execute(
                'UPDATE ' . $this->table('ZendaWeb_market_listings') . '
                 SET status = \'EXPIRED\', item_lock_id = NULL, updated_at = SYSUTCDATETIME()
                 WHERE id = :id',
                ['id' => $listingId]
            );

            Audit::record(
                $this->db(),
                $this->schema,
                $actorId,
                $actorIp,
                'MARKET_RECLAIM',
                'listing:' . $listingId,
                [],
                ['slot' => $restore['slot']]
            );
        });

        return [
            'status' => 'RECLAIMED',
            'listing_id' => $listingId,
            'restored_slot' => $restore['slot'],
        ];
    }

    private function tableExists(string $name): bool
    {
        if ($this->db()->driver() === 'synthetic') {
            return true;
        }
        $row = $this->db()->fetchOne("SELECT OBJECT_ID(:name, 'U') AS object_id", ['name' => $this->schema . '.' . $name]);
        return !empty($row['object_id']);
    }

    /**
     * In-memory filter evaluator for a market listing row against search criteria.
     */
    public static function matchesFilters(array $row, array $filters, ?ItemVocabularyInterface $vocabulary = null): bool
    {
        $status = $row['status'] ?? 'ACTIVE';
        if ($status !== 'ACTIVE') {
            return false;
        }

        if (empty($filters['include_private']) && !empty($row['pin_hash'])) {
            return false;
        }

        $props = [];
        if (isset($row['item']) && is_array($row['item'])) {
            $props = $row['item'];
        } elseif (isset($row['item_properties'])) {
            $props = is_array($row['item_properties']) ? $row['item_properties'] : (Sql::decode((string)$row['item_properties']) ?? []);
        }

        $group = (int)($row['item_group'] ?? ($row['group'] ?? ($props['group'] ?? -1)));
        $level = (int)($row['item_level'] ?? ($row['level'] ?? ($props['level'] ?? 0)));
        $currency = strtoupper(trim((string)($row['currency_code'] ?? ($row['currency'] ?? ''))));
        $seller = (string)($row['seller_account'] ?? ($row['seller'] ?? ''));

        if (isset($filters['group']) && is_numeric($filters['group']) && (int)$filters['group'] >= 0) {
            if ($group !== (int)$filters['group']) {
                return false;
            }
        }

        if (!empty($filters['currency']) && is_string($filters['currency'])) {
            if ($currency !== strtoupper(trim($filters['currency']))) {
                return false;
            }
        }

        if (!empty($filters['seller']) && is_string($filters['seller'])) {
            if ($seller !== trim($filters['seller'])) {
                return false;
            }
        }

        if (isset($filters['level']) && $filters['level'] !== '' && is_numeric($filters['level']) && (int)$filters['level'] >= 0) {
            if ($level !== (int)$filters['level']) {
                return false;
            }
        }
        if (isset($filters['level_min']) && $filters['level_min'] !== '' && is_numeric($filters['level_min']) && (int)$filters['level_min'] >= 0) {
            if ($level < (int)$filters['level_min']) {
                return false;
            }
        }
        if (isset($filters['level_max']) && $filters['level_max'] !== '' && is_numeric($filters['level_max']) && (int)$filters['level_max'] >= 0) {
            if ($level > (int)$filters['level_max']) {
                return false;
            }
        }

        $skill = !empty($props['skill']);
        if (isset($filters['skill']) && $filters['skill'] !== '') {
            $wantSkill = ($filters['skill'] === '1' || $filters['skill'] === 1 || $filters['skill'] === true || $filters['skill'] === 'yes');
            if ($skill !== $wantSkill) {
                return false;
            }
        }

        $luck = !empty($props['luck']);
        if (isset($filters['luck']) && $filters['luck'] !== '') {
            $wantLuck = ($filters['luck'] === '1' || $filters['luck'] === 1 || $filters['luck'] === true || $filters['luck'] === 'yes');
            if ($luck !== $wantLuck) {
                return false;
            }
        }

        $ancient = (int)($props['ancient'] ?? 0);
        if (isset($filters['ancient']) && $filters['ancient'] !== '') {
            $wantAncient = ($filters['ancient'] === '1' || $filters['ancient'] === 1 || $filters['ancient'] === true || $filters['ancient'] === 'yes');
            if ($wantAncient && $ancient <= 0) {
                return false;
            }
            if (!$wantAncient && $ancient > 0) {
                return false;
            }
        }

        $excByte = (int)($props['excellent'] ?? 0);
        if (isset($filters['is_excellent']) && $filters['is_excellent'] !== '') {
            $wantExc = ($filters['is_excellent'] === '1' || $filters['is_excellent'] === 1 || $filters['is_excellent'] === true || $filters['is_excellent'] === 'yes');
            if ($wantExc && $excByte <= 0) {
                return false;
            }
            if (!$wantExc && $excByte > 0) {
                return false;
            }
        }

        if (!empty($filters['exc_min']) && is_numeric($filters['exc_min']) && (int)$filters['exc_min'] > 0) {
            $excCount = 0;
            for ($b = 1; $b <= 32; $b <<= 1) {
                if (($excByte & $b) !== 0) {
                    $excCount++;
                }
            }
            if ($excCount < (int)$filters['exc_min']) {
                return false;
            }
        }

        if (!empty($filters['exc_opts']) && is_array($filters['exc_opts'])) {
            $selectedOpts = array_values(array_filter($filters['exc_opts'], 'is_string'));
            if (!empty($selectedOpts)) {
        $optMap = ($vocabulary ?? new ItemVocabulary())->excellentOptionMap();
                $matchMode = ($filters['exc_match'] ?? 'all') === 'any' ? 'any' : 'all';

                $wpnBits = 0;
                $armBits = 0;
                $wngBits = 0;

                foreach ($selectedOpts as $optKey) {
                    if (isset($optMap[$optKey])) {
                        $def = $optMap[$optKey];
                        if ($def['type'] === 'weapons') {
                            $wpnBits |= $def['bit'];
                        } elseif ($def['type'] === 'armors') {
                            $armBits |= $def['bit'];
                        } elseif ($def['type'] === 'wings') {
                            $wngBits |= $def['bit'];
                        }
                    }
                }

                $isWeapon = ($group <= 5);
                $isArmor = ($group >= 6 && $group <= 11) || ($group === 13);
                $isWings = ($group === 12);

                if ($isWeapon) {
                    if ($wpnBits === 0) {
                        return false;
                    }
                    if ($matchMode === 'any') {
                        if (($excByte & $wpnBits) === 0) return false;
                    } else {
                        if (($excByte & $wpnBits) !== $wpnBits) return false;
                    }
                } elseif ($isArmor) {
                    if ($armBits === 0) {
                        return false;
                    }
                    if ($matchMode === 'any') {
                        if (($excByte & $armBits) === 0) return false;
                    } else {
                        if (($excByte & $armBits) !== $armBits) return false;
                    }
                } elseif ($isWings) {
                    if ($wngBits === 0) {
                        return false;
                    }
                    if ($matchMode === 'any') {
                        if (($excByte & $wngBits) === 0) return false;
                    } else {
                        if (($excByte & $wngBits) !== $wngBits) return false;
                    }
                } else {
                    return false;
                }
            }
        }

        if (!empty($filters['name']) && is_string($filters['name'])) {
            $term = mb_strtolower(trim($filters['name']));
            if ($term !== '') {
                $baseName = mb_strtolower((string)($props['name'] ?? ''));
                $fullName = mb_strtolower(($excByte > 0 ? 'excellent ' : '') . $baseName);
                if (strpos($baseName, $term) === false && strpos($fullName, $term) === false) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Browse active listings with pagination, category filtering, level range, excellent options, and sorting.
     */
    public function browse(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        if (!$this->enabled) {
            throw new \DomainException('Player Item Market is currently disabled.');
        }
        $page = max(1, $page);
        $perPage = min(100, max(1, $perPage));
        if (!$this->tableExists('ZendaWeb_market_listings')) {
            return [
                'total' => 0,
                'page' => $page,
                'per_page' => $perPage,
                'pages' => 1,
                'items' => [],
            ];
        }
        $offset = ($page - 1) * $perPage;

        $where = ["status = 'ACTIVE'", 'expires_at > SYSUTCDATETIME()'];
        $params = [];

        if (isset($filters['group']) && is_numeric($filters['group']) && (int)$filters['group'] >= 0) {
            $where[] = 'item_group = :group';
            $params['group'] = (int)$filters['group'];
        }

        if (isset($filters['level']) && $filters['level'] !== '' && is_numeric($filters['level']) && (int)$filters['level'] >= 0) {
            $where[] = 'item_level = :level_exact';
            $params['level_exact'] = (int)$filters['level'];
        }

        if (isset($filters['level_min']) && $filters['level_min'] !== '' && is_numeric($filters['level_min']) && (int)$filters['level_min'] >= 0) {
            $where[] = 'item_level >= :level_min';
            $params['level_min'] = (int)$filters['level_min'];
        }

        if (isset($filters['level_max']) && $filters['level_max'] !== '' && is_numeric($filters['level_max']) && (int)$filters['level_max'] >= 0) {
            $where[] = 'item_level <= :level_max';
            $params['level_max'] = (int)$filters['level_max'];
        }

        if (!empty($filters['currency']) && is_string($filters['currency'])) {
            $where[] = 'currency_code = :currency';
            $params['currency'] = strtoupper(trim($filters['currency']));
        }

        if (!empty($filters['seller']) && is_string($filters['seller'])) {
            $where[] = 'seller_account = :seller';
            $params['seller'] = trim($filters['seller']);
        }

        if (empty($filters['include_private'])) {
            $where[] = 'pin_hash IS NULL';
        }

        // Search Engine Filter: Item Name
        if (!empty($filters['name']) && is_string($filters['name'])) {
            $nameTerm = trim($filters['name']);
            if ($nameTerm !== '') {
                $where[] = "(JSON_VALUE(item_properties, '$.name') LIKE :item_name OR ('Excellent ' + JSON_VALUE(item_properties, '$.name')) LIKE :item_name)";
                $params['item_name'] = '%' . $nameTerm . '%';
            }
        }

        // Search Engine Filter: Special Skill
        if (isset($filters['skill']) && $filters['skill'] !== '') {
            $val = ($filters['skill'] === '1' || $filters['skill'] === 1 || $filters['skill'] === true || $filters['skill'] === 'yes');
            $where[] = "JSON_VALUE(item_properties, '$.skill') = '" . ($val ? 'true' : 'false') . "'";
        }

        // Search Engine Filter: Luck
        if (isset($filters['luck']) && $filters['luck'] !== '') {
            $val = ($filters['luck'] === '1' || $filters['luck'] === 1 || $filters['luck'] === true || $filters['luck'] === 'yes');
            $where[] = "JSON_VALUE(item_properties, '$.luck') = '" . ($val ? 'true' : 'false') . "'";
        }

        // Search Engine Filter: Ancient / Set Item
        if (isset($filters['ancient']) && $filters['ancient'] !== '') {
            $isAnc = ($filters['ancient'] === '1' || $filters['ancient'] === 1 || $filters['ancient'] === true || $filters['ancient'] === 'yes');
            if ($isAnc) {
                $where[] = "CAST(JSON_VALUE(item_properties, '$.ancient') AS INT) > 0";
            } else {
                $where[] = "(JSON_VALUE(item_properties, '$.ancient') IS NULL OR CAST(JSON_VALUE(item_properties, '$.ancient') AS INT) = 0)";
            }
        }

        // Search Engine Filter: General Excellent Quality
        if (isset($filters['is_excellent']) && $filters['is_excellent'] !== '') {
            $isExc = ($filters['is_excellent'] === '1' || $filters['is_excellent'] === 1 || $filters['is_excellent'] === true || $filters['is_excellent'] === 'yes');
            if ($isExc) {
                $where[] = "CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) > 0";
            } else {
                $where[] = "(JSON_VALUE(item_properties, '$.excellent') IS NULL OR CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) = 0)";
            }
        }

        // Search Engine Filter: Minimum Excellent Options Count
        if (!empty($filters['exc_min']) && is_numeric($filters['exc_min']) && (int)$filters['exc_min'] > 0) {
            $minCount = (int)$filters['exc_min'];
            $where[] = "(
                (CASE WHEN (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & 1) > 0 THEN 1 ELSE 0 END) +
                (CASE WHEN (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & 2) > 0 THEN 1 ELSE 0 END) +
                (CASE WHEN (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & 4) > 0 THEN 1 ELSE 0 END) +
                (CASE WHEN (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & 8) > 0 THEN 1 ELSE 0 END) +
                (CASE WHEN (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & 16) > 0 THEN 1 ELSE 0 END) +
                (CASE WHEN (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & 32) > 0 THEN 1 ELSE 0 END)
            ) >= :exc_min_count";
            $params['exc_min_count'] = $minCount;
        }

        // Search Engine Filter: Specific Excellent Options Selection
        if (!empty($filters['exc_opts']) && is_array($filters['exc_opts'])) {
            $selectedOpts = array_values(array_filter($filters['exc_opts'], 'is_string'));
            if (!empty($selectedOpts)) {
        $optMap = $this->vocabulary->excellentOptionMap();
                $matchMode = ($filters['exc_match'] ?? 'all') === 'any' ? 'any' : 'all';

                $wpnBits = 0;
                $armBits = 0;
                $wngBits = 0;
                foreach ($selectedOpts as $optKey) {
                    if (isset($optMap[$optKey])) {
                        $def = $optMap[$optKey];
                        if ($def['type'] === 'weapons') $wpnBits |= $def['bit'];
                        elseif ($def['type'] === 'armors') $armBits |= $def['bit'];
                        elseif ($def['type'] === 'wings') $wngBits |= $def['bit'];
                    }
                }

                $excBranches = [];
                if ($wpnBits > 0) {
                    $cond = ($matchMode === 'any') ? '> 0' : '= ' . $wpnBits;
                    $excBranches[] = "(item_group <= 5 AND (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & {$wpnBits}) {$cond})";
                }
                if ($armBits > 0) {
                    $cond = ($matchMode === 'any') ? '> 0' : '= ' . $armBits;
                    $excBranches[] = "(((item_group BETWEEN 6 AND 11) OR item_group = 13) AND (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & {$armBits}) {$cond})";
                }
                if ($wngBits > 0) {
                    $cond = ($matchMode === 'any') ? '> 0' : '= ' . $wngBits;
                    $excBranches[] = "(item_group = 12 AND (CAST(JSON_VALUE(item_properties, '$.excellent') AS INT) & {$wngBits}) {$cond})";
                }

                if (!empty($excBranches)) {
                    $where[] = '(' . implode(' OR ', $excBranches) . ')';
                }
            }
        }

        $whereClause = implode(' AND ', $where);

        $sort = $filters['sort'] ?? 'date_desc';
        $orderClause = 'id DESC';
        if ($sort === 'price_asc') {
            $orderClause = 'price ASC, id DESC';
        } elseif ($sort === 'price_desc') {
            $orderClause = 'price DESC, id DESC';
        } elseif ($sort === 'level_desc') {
            $orderClause = 'item_level DESC, price ASC';
        }

        $totalRow = $this->db()->fetchOne(
            'SELECT COUNT_BIG(*) AS total FROM ' . $this->table('ZendaWeb_market_listings') . ' WHERE ' . $whereClause,
            $params
        );
        $total = (int)($totalRow['total'] ?? 0);

        $sql = 'SELECT id, listing_uuid, seller_account, seller_character, item_serial,
                       item_group, item_index, item_level, item_properties = CAST(item_properties AS VARCHAR(MAX)), currency_code,
                       price, fee_percent, seller_payout, pin_hash, expires_at, created_at,
                       CONVERT(varchar(128), item_binary, 2) AS binary_hex
                FROM ' . $this->table('ZendaWeb_market_listings') . '
                WHERE ' . $whereClause . '
                ORDER BY ' . $orderClause . '
                OFFSET ' . $offset . ' ROWS FETCH NEXT ' . $perPage . ' ROWS ONLY';

        $rows = $this->db()->fetchAll($sql, $params);

        // Synthetic driver support: accurately filter listings in memory
        if ($this->db()->driver() === 'synthetic') {
            $filtered = [];
            foreach ($rows as $candidateRow) {
        if (self::matchesFilters($candidateRow, $filters, $this->vocabulary)) {
                    $filtered[] = $candidateRow;
                }
            }
            $total = count($filtered);
            $rows = array_slice($filtered, $offset, $perPage);
        }

        foreach ($rows as $row) {
            $props = [];
            if (isset($row['item']) && is_array($row['item'])) {
                $props = $row['item'];
            } elseif (isset($row['item_properties'])) {
                $props = is_array($row['item_properties']) ? $row['item_properties'] : (Sql::decode((string)$row['item_properties']) ?? []);
            }
            $isPrivate = !empty($row['pin_hash']);
            $items[] = [
                'id' => (int)$row['id'],
                'uuid' => (string)($row['listing_uuid'] ?? ''),
                'seller' => (string)($row['seller_account'] ?? ''),
                'character' => $row['seller_character'] ?? null,
                'serial' => (string)($row['item_serial'] ?? ($props['serial'] ?? '0')),
                'group' => (int)($row['item_group'] ?? ($props['group'] ?? 0)),
                'category' => (int)($row['item_group'] ?? ($props['group'] ?? 0)),
                'index' => (int)($row['item_index'] ?? ($props['index'] ?? 0)),
                'level' => (int)($row['item_level'] ?? ($props['level'] ?? 0)),
                'currency' => (string)($row['currency_code'] ?? ($row['currency'] ?? 'ZEN')),
                'price' => (int)($row['price'] ?? 0),
                'seller_payout' => (int)($row['seller_payout'] ?? 0),
                'status' => 'ACTIVE',
                'is_private' => $isPrivate,
                'expires_at' => $row['expires_at'] ?? '',
                'created_at' => $row['created_at'] ?? '',
                'item' => $props,
            ];
        }

        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => $total > 0 ? (int)ceil($total / $perPage) : 1,
            'items' => $items,
        ];
    }

    /**
     * Retrieve all listings for an account (active, sold, cancelled, expired).
     */
    public function sellerListings(string $account, ?string $status = null): array
    {
        if (!$this->enabled) {
            throw new \DomainException('Player Item Market is currently disabled.');
        }
        Sql::account($account);
        if (!$this->tableExists('ZendaWeb_market_listings')) {
            return [];
        }

        $params = ['account' => $account];
        $where = 'seller_account = :account';

        if ($status !== null && in_array(strtoupper($status), ['ACTIVE', 'SOLD', 'CANCELLED', 'EXPIRED'], true)) {
            $where .= ' AND status = :status';
            $params['status'] = strtoupper($status);
        }

        $rows = $this->db()->fetchAll(
            'SELECT id, listing_uuid, seller_character, item_serial, item_group, item_index,
                    item_level, item_properties = CAST(item_properties AS VARCHAR(MAX)), currency_code, price, fee_percent,
                    seller_payout, status, buyer_account, pin_hash, sold_at, expires_at, created_at
             FROM ' . $this->table('ZendaWeb_market_listings') . '
             WHERE ' . $where . '
             ORDER BY id DESC',
            $params
        );

        $results = [];
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        foreach ($rows as $row) {
            $effectiveStatus = $row['status'];
            if ($effectiveStatus === 'ACTIVE') {
                $expiresAt = new \DateTimeImmutable($row['expires_at'], new \DateTimeZone('UTC'));
                if ($now >= $expiresAt) {
                    $effectiveStatus = 'EXPIRED';
                }
            }

            $results[] = [
                'id' => (int)$row['id'],
                'uuid' => $row['listing_uuid'],
                'character' => $row['seller_character'],
                'serial' => (string)$row['item_serial'],
                'group' => (int)$row['item_group'],
                'index' => (int)$row['item_index'],
                'level' => (int)$row['item_level'],
                'currency' => $row['currency_code'],
                'price' => (int)$row['price'],
                'seller_payout' => (int)$row['seller_payout'],
                'fee_percent' => (int)$row['fee_percent'],
                'status' => $effectiveStatus,
                'buyer' => $row['buyer_account'],
                'is_private' => $row['pin_hash'] !== null,
                'sold_at' => $row['sold_at'],
                'expires_at' => $row['expires_at'],
                'created_at' => $row['created_at'],
                'item' => Sql::decode($row['item_properties']),
            ];
        }

        return $results;
    }

    /**
     * Retrieve purchase history for a buyer account.
     */
    public function buyerHistory(string $account): array
    {
        if (!$this->enabled) {
            throw new \DomainException('Player Item Market is currently disabled.');
        }
        Sql::account($account);
        if (!$this->tableExists('ZendaWeb_market_listings')) {
            return [];
        }

        $rows = $this->db()->fetchAll(
            'SELECT id, listing_uuid, seller_account, seller_character, buyer_character,
                    item_serial, item_group, item_index, item_level, item_properties = CAST(item_properties AS VARCHAR(MAX)),
                    currency_code, price, sold_at
             FROM ' . $this->table('ZendaWeb_market_listings') . '
             WHERE buyer_account = :account AND status = \'SOLD\'
             ORDER BY sold_at DESC',
            ['account' => $account]
        );

        $results = [];
        foreach ($rows as $row) {
            $results[] = [
                'id' => (int)$row['id'],
                'uuid' => $row['listing_uuid'],
                'seller' => $row['seller_account'],
                'seller_character' => $row['seller_character'],
                'buyer_character' => $row['buyer_character'],
                'serial' => (string)$row['item_serial'],
                'group' => (int)$row['item_group'],
                'index' => (int)$row['item_index'],
                'level' => (int)$row['item_level'],
                'currency' => $row['currency_code'],
                'price' => (int)$row['price'],
                'sold_at' => $row['sold_at'],
                'item' => Sql::decode($row['item_properties']),
            ];
        }

        return $results;
    }

    /**
     * Fetch a single listing by its primary ID.
     */
    public function getListing(int $listingId): ?array
    {
        if (!$this->tableExists('ZendaWeb_market_listings')) {
            return null;
        }
        $row = $this->db()->fetchOne(
            'SELECT id, listing_uuid, seller_account, seller_character, item_lock_id,
                    item_serial, item_group, item_index, item_level, item_properties = CAST(item_properties AS VARCHAR(MAX)),
                    currency_code, price, fee_percent, seller_payout, status, buyer_account,
                    buyer_character, pin_hash, sold_at, expires_at, created_at
             FROM ' . $this->table('ZendaWeb_market_listings') . '
             WHERE id = :id',
            ['id' => $listingId]
        );

        if (!$row) {
            return null;
        }

        $effectiveStatus = $row['status'];
        if ($effectiveStatus === 'ACTIVE') {
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $expiresAt = new \DateTimeImmutable($row['expires_at'], new \DateTimeZone('UTC'));
            if ($now >= $expiresAt) {
                $effectiveStatus = 'EXPIRED';
            }
        }

        return [
            'id' => (int)$row['id'],
            'uuid' => $row['listing_uuid'],
            'seller' => $row['seller_account'],
            'character' => $row['seller_character'],
            'lock_id' => $row['item_lock_id'] !== null ? (int)$row['item_lock_id'] : null,
            'serial' => (string)$row['item_serial'],
            'group' => (int)$row['item_group'],
            'index' => (int)$row['item_index'],
            'level' => (int)$row['item_level'],
            'currency' => $row['currency_code'],
            'price' => (int)$row['price'],
            'fee_percent' => (int)$row['fee_percent'],
            'seller_payout' => (int)$row['seller_payout'],
            'status' => $effectiveStatus,
            'buyer' => $row['buyer_account'],
            'buyer_character' => $row['buyer_character'],
            'is_private' => $row['pin_hash'] !== null,
            'sold_at' => $row['sold_at'],
            'expires_at' => $row['expires_at'],
            'created_at' => $row['created_at'],
            'item' => Sql::decode($row['item_properties']),
        ];
    }

    /**
     * Check if an account is currently online in the game server.
     */
    public function isAccountOnline(string $account): bool
    {
        return $this->adapter->online()->isAccountOnline($account, false);
    }

    /**
     * Format item properties into rich presentation metadata for tooltips and cards.
     */
    public static function formatItemDetails(array $item, ?array $catalogItem = null, ?ItemVocabularyInterface $vocabulary = null): array
    {
        $group = (int)($item['group'] ?? 0);
        $index = (int)($item['index'] ?? 0);
        $level = (int)($item['level'] ?? 0);
        $skill = !empty($item['skill']);
        $luck = !empty($item['luck']);
        $additional = (int)($item['additional'] ?? 0);
        $excByte = (int)($item['excellent'] ?? 0);
        $ancient = (int)($item['ancient'] ?? 0);
        $serial = isset($item['serial']) ? (string)$item['serial'] : '0';

        $baseName = $catalogItem['name'] ?? ($item['name'] ?? ('Item ' . $group . ':' . $index));
        $isExcellent = ($excByte > 0);
        $isAncient = ($ancient > 0);

        $fullName = ($isExcellent ? 'Excellent ' : '') . $baseName;
        if ($level > 0) {
            $fullName .= ' +' . $level;
        }

        $quality = 'normal';
        if ($isAncient) {
            $quality = 'ancient';
        } elseif ($isExcellent) {
            $quality = 'excellent';
        }

        $options = [];
        if ($skill) {
            $options[] = 'This item has a special skill';
        }
        if ($luck) {
            $options[] = 'Luck (success rate of jewel of soul +25%)';
            $options[] = 'Luck (critical damage rate +5%)';
        }
        if ($additional > 0) {
            $optVal = $additional * 4;
            if ($group <= 5 || $group === 12) {
                $options[] = 'Additional Damage +' . $optVal;
            } else {
                $options[] = 'Additional Defense +' . $optVal;
            }
        }

        $excOptions = [];
        if ($excByte > 0) {
            if ($group <= 5) {
                if ($excByte & 1) $excOptions[] = 'Excellent Damage rate +10%';
                if ($excByte & 2) $excOptions[] = 'Increase Damage +level/20';
                if ($excByte & 4) $excOptions[] = 'Increase Damage +2%';
                if ($excByte & 8) $excOptions[] = 'Increase Attacking speed +7';
                if ($excByte & 16) $excOptions[] = 'Monster Die: Life recovery +Life/8';
                if ($excByte & 32) $excOptions[] = 'Monster Die: Mana recovery +Mana/8';
            } elseif ($group >= 6 && $group <= 11) {
                if ($excByte & 1) $excOptions[] = 'Increase Zen After Hunt +40%';
                if ($excByte & 2) $excOptions[] = 'Defense success rate +10%';
                if ($excByte & 4) $excOptions[] = 'Reflect damage +5%';
                if ($excByte & 8) $excOptions[] = 'Damage decrease +4%';
                if ($excByte & 16) $excOptions[] = 'Increase Mana +4%';
                if ($excByte & 32) $excOptions[] = 'Increase HP +4%';
            } elseif ($group === 12) {
                if ($excByte & 1) $excOptions[] = 'Ignore Defense 3%';
                if ($excByte & 2) $excOptions[] = 'Max HP +50';
                if ($excByte & 4) $excOptions[] = 'Max Mana +50';
            } elseif ($group === 13) {
                if ($excByte & 1) $excOptions[] = 'Increase Zen After Hunt +40%';
                if ($excByte & 2) $excOptions[] = 'Defense success rate +10%';
                if ($excByte & 4) $excOptions[] = 'Reflect damage +5%';
                if ($excByte & 8) $excOptions[] = 'Damage decrease +4%';
                if ($excByte & 16) $excOptions[] = 'Increase Mana +4%';
                if ($excByte & 32) $excOptions[] = 'Increase HP +4%';
            }
        }

        $harmony = (int)($item['harmony'] ?? 0);
        $harmonyData = self::decodeHarmony($group, $harmony);
        $option380 = !empty($item['option380']);
        $option380Data = $option380 ? self::decode380($group) : [];
        $sockets = is_array($item['sockets'] ?? null) ? $item['sockets'] : [];
        $socketData = self::decodeSockets($sockets);

        return [
            'name' => $baseName,
            'full_name' => $fullName,
            'group' => $group,
            'index' => $index,
            'level' => $level,
            'quality' => $quality,
            'durability' => (int)($item['durability'] ?? 0),
            'serial' => $serial,
            'serial_hex' => ($serial !== '0' && $serial !== '') ? sprintf('%08X', (int)$serial) : 'N/A',
            'skill' => $skill,
            'luck' => $luck,
            'additional' => $additional,
            'options' => $options,
            'exc_options' => $excOptions,
            'harmony' => $harmony,
            'harmony_data' => $harmonyData,
            'option380' => $option380,
            'option380_data' => $option380Data,
            'sockets' => $sockets,
            'socket_data' => $socketData,
            'is_excellent' => $isExcellent,
            'is_ancient' => $isAncient,
            'width' => (int)($catalogItem['width'] ?? ($item['width'] ?? 1)),
            'height' => (int)($catalogItem['height'] ?? ($item['height'] ?? 1)),
            'image' => self::resolveItemImage($group, $index, $level),
            'image_asset' => ItemImageResolver::deploymentDefault()->asset($group, $index),
            'category_icon' => self::categoryIcon($group),
            'category_name' => ($vocabulary ?? new ItemVocabulary())->groups()[$group] ?? 'Other',
        ];
    }

    public static function decodeHarmony(int $group, int $harmonyByte): ?array
    {
        if ($harmonyByte <= 0) {
            return null;
        }
        $optType = ($harmonyByte > 15) ? (($harmonyByte >> 4) & 0x0F) : $harmonyByte;
        $optLevel = ($harmonyByte > 15) ? ($harmonyByte & 0x0F) : 0;

        if ($group <= 4) {
            $table = [
                1 => ['Min attack increase', [2,3,4,5,6,7,9,11,12,14,15,16,17,20]],
                2 => ['Max attack increase', [3,4,5,6,7,8,10,12,14,17,20,23,26,29]],
                3 => ['Required strength decrease', [-6,-8,-10,-12,-14,-16,-20,-23,-26,-29,-32,-35,-37,-40]],
                4 => ['Required agility decrease', [-6,-8,-10,-12,-14,-16,-20,-23,-26,-29,-32,-35,-37,-40]],
                5 => ['Attack (Max, Min) increase', [7,8,9,11,12,14,16,19]],
                6 => ['Critical Damage increase', [6,14,16,18,20,22,24,30]],
                7 => ['Skill Damage increase', [12,14,16,18,22]],
                8 => ['Attack Success Rate (PvP) increase', ['5%','7%','9%','11%','14%']],
                9 => ['SD Reduction', ['3%','5%','7%','9%','10%']],
                10 => ['SD Ignore Rate', ['10%']],
            ];
        } elseif ($group === 5) {
            $table = [
                1 => ['Wizardry attack increase', [6,8,10,12,14,16,17,18,19,21,23,25,27,31]],
                2 => ['Required strength decrease', [-6,-8,-10,-12,-14,-16,-20,-23,-26,-29,-32,-35,-37,-40]],
                3 => ['Required agility decrease', [-6,-8,-10,-12,-14,-16,-20,-23,-26,-29,-32,-35,-37,-40]],
                4 => ['Skill Damage increase', [7,10,13,16,19,22,25,30]],
                5 => ['Critical Damage increase', [10,12,14,16,18,20,22,28]],
                6 => ['SD Reduction', ['4%','6%','8%','10%','13%']],
                7 => ['Attack Success Rate (PvP) increase', ['5%','7%','9%','11%','14%']],
                8 => ['SD Ignore Rate', ['15%']],
            ];
        } else {
            $table = [
                1 => ['Defense increase', [3,4,5,6,7,8,10,12,14,16,18,20,22,25]],
                2 => ['Max. AG increase', [4,6,8,10,12,14,16,18,20,22,25]],
                3 => ['Max. HP increase', [7,9,11,13,15,17,19,21,23,25,30]],
                4 => ['Life auto recovery increase', [1,2,3,4,5,6,7,8]],
                5 => ['Mana auto recovery increase', [1,2,3,4,5]],
                6 => ['Defense success rate increase (PvP)', [3,4,5,6,8]],
                7 => ['Damage decrement increase', ['3%','4%','5%','6%','7%']],
                8 => ['SD Ratio Rate increase', ['5%']],
            ];
        }

        if (isset($table[$optType])) {
            $name = $table[$optType][0];
            $values = $table[$optType][1];
            $val = $values[min($optLevel, count($values) - 1)] ?? $values[0];
            $sign = (is_int($val) && $val > 0) ? '+' : '';
            $desc = $name . ' ' . $sign . $val;
            return [
                'type' => $optType,
                'level' => $optLevel,
                'name' => $name,
                'value' => $val,
                'text' => $desc,
            ];
        }

        return [
            'type' => $optType,
            'level' => $optLevel,
            'name' => 'Jewel of Harmony Option',
            'value' => $harmonyByte,
            'text' => 'Harmony Option #' . $harmonyByte,
        ];
    }

    public static function decode380(int $group): array
    {
        if ($group <= 5) {
            return [
                'Additional Damage +200',
                'Attack Success Rate (PvP) +10',
            ];
        }
        if ($group >= 6 && $group <= 11) {
            return [
                'SD Auto Recovery',
                'Defense Success Rate (PvP) +10',
            ];
        }
        return ['PvP Option (Level 380)'];
    }

    public static function decodeSockets(array $sockets): array
    {
        $options = [];
        $seedOptions = [
            0 => ['element' => 'Fire', 'icon' => '🔥', 'color' => '#f87171', 'name' => 'Increase Damage/SkillPower (*lvl)', 'values' => [20, 19, 18, 17, 14]],
            1 => ['element' => 'Fire', 'icon' => '🔥', 'color' => '#f87171', 'name' => 'Increase Attack Speed', 'values' => [7, 8, 9, 10, 11]],
            2 => ['element' => 'Fire', 'icon' => '🔥', 'color' => '#f87171', 'name' => 'Increase Maximum Damage/Skill Power', 'values' => [30, 32, 35, 40, 50]],
            3 => ['element' => 'Fire', 'icon' => '🔥', 'color' => '#f87171', 'name' => 'Increase Minimum Damage/Skill Power', 'values' => [20, 22, 25, 30, 35]],
            4 => ['element' => 'Fire', 'icon' => '🔥', 'color' => '#f87171', 'name' => 'Attack/Wizardry Increase', 'values' => [20, 22, 25, 30, 35]],
            5 => ['element' => 'Fire', 'icon' => '🔥', 'color' => '#f87171', 'name' => 'AG Cost Decrease', 'values' => ['40%', '41%', '42%', '43%', '44%']],
            10 => ['element' => 'Water', 'icon' => '💧', 'color' => '#60a5fa', 'name' => 'Block Rating Increase', 'values' => ['10%', '11%', '12%', '13%', '14%']],
            11 => ['element' => 'Water', 'icon' => '💧', 'color' => '#60a5fa', 'name' => 'Defense Increase', 'values' => [30, 33, 36, 39, 42]],
            12 => ['element' => 'Water', 'icon' => '💧', 'color' => '#60a5fa', 'name' => 'Shield Protection Increase', 'values' => ['7%', '10%', '15%', '20%', '30%']],
            13 => ['element' => 'Water', 'icon' => '💧', 'color' => '#60a5fa', 'name' => 'Damage Reduction', 'values' => ['4%', '5%', '6%', '7%', '8%']],
            14 => ['element' => 'Water', 'icon' => '💧', 'color' => '#60a5fa', 'name' => 'Damage Reflection', 'values' => ['5%', '6%', '7%', '8%', '9%']],
            16 => ['element' => 'Ice', 'icon' => '❄️', 'color' => '#67e8f9', 'name' => 'Monster Die: Life Recovery', 'values' => [1000, 1000, 1000, 1000, 1000]],
            17 => ['element' => 'Ice', 'icon' => '❄️', 'color' => '#67e8f9', 'name' => 'Monster Die: Mana Recovery', 'values' => [1000, 1000, 1000, 1000, 1000]],
            18 => ['element' => 'Ice', 'icon' => '❄️', 'color' => '#67e8f9', 'name' => 'Skill Attack Increase', 'values' => [37, 40, 45, 50, 60]],
            19 => ['element' => 'Ice', 'icon' => '❄️', 'color' => '#67e8f9', 'name' => 'Attack Rating Increase', 'values' => [25, 27, 30, 35, 40]],
            20 => ['element' => 'Ice', 'icon' => '❄️', 'color' => '#67e8f9', 'name' => 'Item Durability Increase', 'values' => ['30%', '32%', '34%', '36%', '38%']],
            21 => ['element' => 'Wind', 'icon' => '🍃', 'color' => '#4ade80', 'name' => 'Automatic Life Recovery Increase', 'values' => [8, 10, 13, 16, 20]],
            22 => ['element' => 'Wind', 'icon' => '🍃', 'color' => '#4ade80', 'name' => 'Maximum Life Increase', 'values' => ['4%', '5%', '6%', '7%', '8%']],
            23 => ['element' => 'Wind', 'icon' => '🍃', 'color' => '#4ade80', 'name' => 'Maximum Mana Increase', 'values' => ['4%', '5%', '6%', '7%', '8%']],
            24 => ['element' => 'Wind', 'icon' => '🍃', 'color' => '#4ade80', 'name' => 'Automatic Mana Recovery Increase', 'values' => [7, 14, 21, 28, 35]],
            25 => ['element' => 'Wind', 'icon' => '🍃', 'color' => '#4ade80', 'name' => 'Maximum AG Increase', 'values' => [25, 30, 35, 40, 50]],
            26 => ['element' => 'Wind', 'icon' => '🍃', 'color' => '#4ade80', 'name' => 'AG Value Increase', 'values' => [3, 5, 7, 10, 15]],
            29 => ['element' => 'Lightning', 'icon' => '⚡', 'color' => '#facc15', 'name' => 'Excellent Damage Increase', 'values' => [15, 20, 25, 30, 40]],
            30 => ['element' => 'Lightning', 'icon' => '⚡', 'color' => '#facc15', 'name' => 'Excellent Damage Rate Increase', 'values' => ['10%', '11%', '12%', '13%', '14%']],
            31 => ['element' => 'Lightning', 'icon' => '⚡', 'color' => '#facc15', 'name' => 'Critical Damage Increase', 'values' => [30, 32, 35, 40, 50]],
            32 => ['element' => 'Lightning', 'icon' => '⚡', 'color' => '#facc15', 'name' => 'Critical Damage Rate Increase', 'values' => ['8%', '9%', '10%', '11%', '12%']],
            36 => ['element' => 'Ground', 'icon' => '🌍', 'color' => '#fb923c', 'name' => 'Health / Stamina Increase', 'values' => [30, 32, 34, 36, 38]],
        ];

        foreach ($sockets as $idx => $byte) {
            $slotNum = $idx + 1;
            if ($byte === 255) {
                continue;
            }
            if ($byte === 254) {
                $options[] = [
                    'slot' => $slotNum,
                    'element' => 'Empty',
                    'icon' => '🔘',
                    'color' => '#94a3b8',
                    'empty' => true,
                    'text' => 'Socket ' . $slotNum . ': Empty Socket',
                ];
                continue;
            }

            $seedLevel = intdiv($byte, 50) + 1;
            $baseId = $byte % 50;
            if (isset($seedOptions[$baseId])) {
                $def = $seedOptions[$baseId];
                $vals = $def['values'];
                $val = $vals[min($seedLevel - 1, count($vals) - 1)] ?? $vals[0];
                $sign = (is_int($val) && $val > 0) ? '+' : '';
                $text = 'Socket ' . $slotNum . ': ' . $def['element'] . ' (' . $def['name'] . ') ' . $sign . $val;
                $options[] = [
                    'slot' => $slotNum,
                    'element' => $def['element'],
                    'icon' => $def['icon'],
                    'color' => $def['color'],
                    'empty' => false,
                    'level' => $seedLevel,
                    'name' => $def['name'],
                    'value' => $val,
                    'text' => $text,
                ];
            } else {
                $options[] = [
                    'slot' => $slotNum,
                    'element' => 'Socket',
                    'icon' => '💠',
                    'color' => '#c084fc',
                    'empty' => false,
                    'level' => $seedLevel,
                    'name' => 'Seed Option',
                    'value' => $byte,
                    'text' => 'Socket ' . $slotNum . ': Seed Option #' . $byte,
                ];
            }
        }

        return $options;
    }

    /**
     * Resolve item image URL, falling back to the category default image if no specific item image exists.
     *
     * The artwork has one owner. This used to be a second copy of the
     * resolver's lookup, and the two copies did not agree: they looked for
     * different category files, they treated a symlinked picture
     * differently and they fell back to different files. A card, a
     * tooltip, a warehouse row, the webshop catalogue and the API could
     * therefore show different pictures for the same item.
     */
    public static function resolveItemImage(int $group, int $index, int $level = 0): string
    {
        return ItemImageResolver::deploymentDefault()->resolve($group, $index);
    }

    /**
     * Category FontAwesome icon fallback.
     */
    public static function categoryIcon(int $group): string
    {
        $icons = [
            0 => 'fa-khanda',
            1 => 'fa-hammer',
            2 => 'fa-gavel',
            3 => 'fa-location-arrow',
            4 => 'fa-bullseye',
            5 => 'fa-wand-magic-sparkles',
            6 => 'fa-shield-halved',
            7 => 'fa-hard-hat',
            8 => 'fa-vest',
            9 => 'fa-shoe-prints',
            10 => 'fa-hand',
            11 => 'fa-socks',
            12 => 'fa-feather-pointed',
            13 => 'fa-ring',
            14 => 'fa-gem',
            15 => 'fa-scroll',
        ];
        return $icons[$group] ?? 'fa-cube';
    }

    /**
     * Inspect and retrieve items in a player's storage container (e.g. warehouse)
     * structured for visual inventory grid rendering and item selection.
     */
    public function getStorageItems(
        string $account,
        string $kind = 'warehouse',
        ?string $character = null,
        int $vaultNumber = 0
    ): array {
        $this->assertEnabled();
        Sql::account($account);
        try {
            if ($kind === 'warehouse' && $character === null) {
                $snapshot = $this->multiWarehouse()->readVault($account, $vaultNumber, false);
                // The grid covers the accessible region of the vault, so the
                // cells the account may not use are neither decoded nor
                // presented as free space.
                $grid = $this->multiWarehouse()->grid($vaultNumber, $account);
            } else {
                $container = $this->adapter->storage($kind);
                $snapshot = $container->read($account, $character, $vaultNumber, false);
                $grid = $this->storage->grid($kind);
            }
        } catch (\DomainException $e) {
            return ['width' => 8, 'height' => 15, 'items' => [], 'occupancy' => [], 'vault_number' => $vaultNumber, 'error' => $e->getMessage()];
        }

        $inspection = $grid->inspect($snapshot['binary']);

        $items = [];
        foreach ($inspection['anchors'] as $slot => $anchor) {
            $rawItem = $anchor['item'];
            unset($rawItem['raw']);
            $group = (int)($rawItem['group'] ?? -1);
            $index = (int)($rawItem['index'] ?? -1);
            $def = $this->catalog->item($group, $index);

        $formatted = self::formatItemDetails($rawItem, $def, $this->vocabulary);
            $serial = isset($rawItem['serial']) ? (string)$rawItem['serial'] : '0';
            $isEligible = ($serial !== '0' && $serial !== '');

            $items[$slot] = array_merge($formatted, [
                'slot' => (int)$slot,
                'x' => (int)$anchor['x'],
                'y' => (int)$anchor['y'],
                'width' => (int)$anchor['width'],
                'height' => (int)$anchor['height'],
                'is_eligible' => $isEligible,
                'ineligible_reason' => $isEligible ? '' : 'Items without a verified server serial cannot be listed.',
                'raw_item' => $rawItem,
            ]);
        }

        return [
            'width' => (int)$inspection['width'],
            'height' => (int)$inspection['height'],
            'items' => $items,
            'occupancy' => $inspection['occupancy'],
            'error' => null,
        ];
    }
}
