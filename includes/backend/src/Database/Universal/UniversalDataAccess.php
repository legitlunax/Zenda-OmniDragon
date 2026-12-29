<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\Features;
use WebEngine\Backend\Game\Schema;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\GensReadApproval;
use WebEngine\Backend\Game\PublishedAuthority;
use WebEngine\Backend\Config\Repository;

/**
 * Universal Schema-Agnostic Data Access Layer.
 *
 * Translates high-level CMS and Commerce operations into parameterized,
 * identifier-validated SQL Server queries using the discovered semantic
 * mapping and capability registry (with transparent fallback to active
 * runtime _TBL_* / _CLMN_* constants).
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class UniversalDataAccess implements UniversalDataAccessInterface, ConnectionHistoryReaderInterface
{
    private ConnectionProvider $connections;
    private array $mapping;
    private CapabilityRegistry $capabilities;
    private AdapterRegistry $adapters;
    private ?UniversalStorageEngine $storageEngine = null;
    private ?TwoTierConcurrencyEngine $concurrencyEngine = null;
    private array $mutationPolicy;
    private ?GensReadApproval $gensApproval = null;

    /**
     * @param ConnectionProvider $connections
     * @param array<string, mixed>|null $mapping Result from SemanticMapper::map()
     * @param CapabilityRegistry|null $capabilities
     * @param AdapterRegistry|null $adapters
     * @param array<string, mixed> $mutationPolicy
     * @param GensReadApproval|null $gensApproval Approved Gens relationship evidence of the active draft.
     */
    public function __construct(
        ConnectionProvider $connections,
        ?array $mapping = null,
        ?CapabilityRegistry $capabilities = null,
        ?AdapterRegistry $adapters = null,
        array $mutationPolicy = [],
        ?GensReadApproval $gensApproval = null
    ) {
        $this->connections = $connections;
        $this->mapping = $mapping ?? [];
        $this->capabilities = $capabilities ?? (CapabilityRegistry::active() ?? new CapabilityRegistry());
        $this->adapters = $adapters ?? new AdapterRegistry();
        $this->mutationPolicy = $mutationPolicy;
        $this->gensApproval = $gensApproval;
    }

    /**
     * Explicit read-only Gens composition, never registered as a general SDK.
     * Capability evidence is not caller authorization; channel guards remain required.
     * @return callable(string): ?array
     */
    public static function activeDraftGensReader(ConnectionProvider $connections, AutoDraftRuntime $runtime): callable
    {
        $initial = $runtime->readSnapshot($connections);
        AutoDraftRuntime::gensReadContract($initial['contract']);
        $revision = Repository::revisionOf($initial['contract']);
        return static function(string $character) use ($connections, $runtime, $revision): ?array {
            $snapshot = $runtime->readSnapshot($connections);
            $contract = $snapshot['contract'];
            if (!hash_equals($revision, Repository::revisionOf($contract))) {
                throw new \DomainException('Active draft changed. Rebuild the Gens reader before reading.');
            }
            // Explicit operation approval, separate from the broader feature switch.
            // Never inherit an ambient registry or evaluate global Features.
            if (($contract['capabilities']['gens'] ?? false) !== true
                || ($contract['capabilities']['gens_read'] ?? false) !== true) return null;
            $plan = Schema::gensReadPlan(AutoDraftRuntime::gensReadContract($contract));
            $row = $snapshot['connections']->get($plan['connection'])->fetchOneOrFail($plan['sql'], [$character]);
            if (!is_array($row)) return null;
            return ['family'=>(int)($row['Family'] ?? 0), 'rank'=>(int)($row['Rank'] ?? 0),
                'contribution'=>(int)($row['Contribution'] ?? 0)];
        };
    }

    public function withMapping(array $mapping, CapabilityRegistry $capabilities): self
    {
        return new self($this->connections, $mapping, $capabilities, $this->adapters, $this->mutationPolicy, $this->gensApproval);
    }

    /**
     * Attach the approved Gens relationship evidence of the active draft.
     *
     * The approval is supplied explicitly. The read path never collects
     * evidence, never approves a read and never inherits an ambient
     * authorization, and a legacy installation never uses it.
     */
    public function withGensReadApproval(GensReadApproval $approval): self
    {
        return new self($this->connections, $this->mapping, $this->capabilities, $this->adapters, $this->mutationPolicy, $approval);
    }

    /**
     * The single capability decision point for this SDK.
     *
     * An explicit registry statement always wins. An authoritative registry — the
     * activated draft — is the sole authority: a capability it does not declare
     * is not supported, and no ambient constant or global registry is consulted.
     * Every other caller keeps the legacy global default unchanged.
     *
     * An activated draft narrows this once more for a caller that still holds
     * a discovery registry: the draft's published decision wins, so discovery
     * evidence can never grant what the draft denies.
     */
    private function capability(string $name, bool $globalDefault = true): bool
    {
        // An activated draft is the sole capability authority. A discovery
        // registry is evidence about the schema, not a second answer, so it
        // must not grant a capability the draft denies. It may still deny one
        // the draft grants, because the runtime mapping is not yet the draft's
        // own mapping; that direction fails closed instead of querying a
        // mapping the draft did not declare.
        //
        // The marker is read as a published constant first, so a caller that
        // already holds an explicit registry decision never loads the global
        // capability authority. That is the same invariant the operation
        // fixtures protect, and it keeps a legacy installation unchanged.
        if (!$this->capabilities->isAuthoritative()
            && \WebEngine\Backend\Game\PublishedAuthority::isDraft()
            && Features::supports($name, $globalDefault) !== true) {
            return false;
        }
        if ($this->capabilities->hasFlag($name) || $this->capabilities->hasOperation($name)) {
            return $this->capabilities->supports($name, false);
        }
        if ($this->capabilities->isAuthoritative()) return false;
        return $this->capabilities->supports($name, Features::supports($name, $globalDefault));
    }

    /** Preflight only; safe SDK writes repeat authorization within their transaction. */
    public function assertAccountOffline(string $account): void
    {
        (new UniversalMutationGateway($this->connections, $this->mapping, $this->mutationPolicy))->assertOffline($account);
    }

    public function adjustCurrencyOffline(string $account, string $currency, int $delta, ?string $character = null): int
    {
        return (new UniversalMutationGateway($this->connections, $this->mapping, $this->mutationPolicy))->adjustCurrency($account, $currency, $delta, $character);
    }

    public function capabilities(): CapabilityRegistry
    {
        return $this->capabilities;
    }

    /**
     * Status of the mapping's server family.
     *
     * An unmapped family is reported as 'unverified' rather than being served
     * by another emulator's adapter, so diagnostics and AdminCP can surface it.
     *
     * @return array{family: string, verified: bool, adapter: string, known: array<int, string>}
     */
    public function adapterFamilyStatus(): array
    {
        $family = trim((string)($this->mapping['adapter_family'] ?? ''));
        $adapter = $this->adapters->resolve($family);
        $adapterId = $adapter !== null ? $adapter->id() : null;
        return [
            'family' => $family,
            'verified' => $adapter !== null,
            'adapter' => $adapterId ?? '',
            'known' => $this->adapters->ids(),
        ];
    }

    /**
     * Coerce a character row using the mapped adapter when the family is reviewed,
     * and the shared transport coercion when it is not.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeCharacterRow(array $row): array
    {
        $adapter = $this->adapters->resolve((string)($this->mapping['adapter_family'] ?? ''));
        return $adapter !== null
            ? $adapter->normalizeCharacterRow($row)
            : CharacterRowNormalizer::normalize($row);
    }

    /**
     * @return array<string, mixed>
     */
    public function mapping(): array
    {
        return $this->mapping;
    }

    /** Internal descriptor using the same authority as SDK reads, not a second registry.
     * Required explicit discovery gaps fail closed; legacy fallback remains here only.
     * No connections, discovery, constants export or writes occur in this method.
     */
    public function readDescriptor(string $domain, string $tableConstant, string $fallbackTable, string $fallbackConnection, array $required, array $optional = []): array
    {
        $this->requireReadMapping($domain, array_keys($required), ['table'=>$tableConstant,'columns'=>array_column($required,0)]);
        $explicit = isset($this->mapping['domains'][$domain]);
        $descriptor = $this->mapping['domains'][$domain] ?? [];
        $draftConnection = $this->draftConnection($tableConstant);
        if ($draftConnection === null && $explicit && !in_array($descriptor['connection'] ?? null, ['MuOnline','Me_MuOnline','ZendaWeb','WebEngine'], true)) {
            throw new \DomainException('SDK read connection is not mapped.');
        }
        $table = $this->domainTable($domain, $tableConstant, $fallbackTable);
        // The draft maps an unqualified identifier, so the schema of a drafted
        // read is the default one the rest of the draft readers use.
        $schema = $draftConnection !== null ? 'dbo' : ($descriptor['schema'] ?? 'dbo');
        $this->quote($table);$this->quote($schema);
        $columns = [];
        foreach ($required as $role => [$constant,$fallback]) {
            $columns[$role] = $this->quote($this->domainColumn($domain,$role,$constant,$fallback));
        }
        foreach ($optional as $role => [$constant,$fallback]) {
            $column = $this->tryDomainColumn($domain,$role,$constant);
            if ($column === null && !$explicit) $column = $fallback;
            if ($column !== null) $columns[$role] = $this->quote($column);
        }
        return ['connection'=>$this->domainConnection($domain,$fallbackConnection,$tableConstant),
            'table'=>$this->connections->qualifiedTable($this->domainConnection($domain,$fallbackConnection,$tableConstant),$table,$schema),
            'columns'=>$columns];
    }

    public function storage(): UniversalStorageEngine
    {
        if ($this->storageEngine === null) {
            $this->storageEngine = new UniversalStorageEngine($this->connections, $this, null, $this->mutationPolicy);
        }
        return $this->storageEngine;
    }

    public function concurrency(): TwoTierConcurrencyEngine
    {
        if ($this->concurrencyEngine === null) {
            $this->concurrencyEngine = new TwoTierConcurrencyEngine(
                $this->connections,
                $this,
                $this->mapping,
                $this->mutationPolicy
            );
        }
        return $this->concurrencyEngine;
    }

    public function codecs(): ItemCodecFramework
    {
        return $this->storage()->codecs();
    }

    /**
     * Retrieve account record by username.
     *
     * @return array<string, mixed>|null
     */
    public function getAccount(string $account): ?array
    {
        $conn = $this->domainConnection('account', 'Me_MuOnline', '_TBL_MI_');
        $table = $this->quote($this->domainTable('account', '_TBL_MI_', 'MEMB_INFO'));
        $userCol = $this->quote($this->domainColumn('account', 'username', '_CLMN_USERNM_', 'memb___id'));

        $select = [$userCol . ' AS [username]'];
        $optionalCols = [
            'member_guid' => ['_CLMN_MEMBID_', 'memb_guid', 'guid'],
            'email' => ['_CLMN_EMAIL_', 'mail_addr', 'email'],
            'block_code' => ['_CLMN_BLOCCODE_', 'bloc_code', 'block_code'],
            'member_name' => ['_CLMN_MEMBNAME_', 'memb_name', 'member_name'],
            'ctl_code' => ['_CLMN_CTLCODE_', 'ctl1_code', 'ctl_code'],
        ];
        foreach ($optionalCols as $role => [$const, $fallback, $alias]) {
            $col = $this->tryDomainColumn('account', $role, $const);
            if ($col !== null) {
                $select[] = $this->quote($col) . ' AS [' . $alias . ']';
            }
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' WHERE ' . $userCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$account]);
        if (!is_array($row)) {
            return null;
        }

        // Kayito 0.97k GUID compatibility: if native MEMB_INFO has no numeric GUID column,
        // resolve or allocate the website member identity via KayitoAccountIdentity or ZendaWeb_KAYITO_ACCOUNT_IDS.
        if (!isset($row['guid']) || $row['guid'] === null) {
            try {
                $db = $this->connections->get($conn);
                if (class_exists(\WebEngine\Backend\Game\KayitoAccountIdentity::class) && \WebEngine\Backend\Game\KayitoAccountIdentity::enabled()) {
                    $row['guid'] = \WebEngine\Backend\Game\KayitoAccountIdentity::ensure($db, $account);
                } else {
                    $idRow = $db->fetchOneOrFail('SELECT [MemberID] AS [guid] FROM dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS] WHERE [AccountID] = ?', [$account]);
                    if (is_array($idRow) && isset($idRow['guid'])) {
                        $row['guid'] = (int)$idRow['guid'];
                    }
                }
            } catch (\Throwable $ignored) {}
        }

        return $row;
    }

    /**
     * Retrieve account record by email address.
     *
     * @return array<string, mixed>|null
     */
    public function getAccountByEmail(string $email): ?array
    {
        $emailColName = $this->tryDomainColumn('account', 'email', '_CLMN_EMAIL_');
        if ($emailColName === null) {
            return null;
        }
        $conn = $this->domainConnection('account', 'Me_MuOnline', '_TBL_MI_');
        $table = $this->quote($this->domainTable('account', '_TBL_MI_', 'MEMB_INFO'));
        $userCol = $this->quote($this->domainColumn('account', 'username', '_CLMN_USERNM_', 'memb___id'));
        $emailCol = $this->quote($emailColName);

        $sql = 'SELECT ' . $userCol . ' AS [username], ' . $emailCol . ' AS [email] FROM ' . $table . ' WHERE ' . $emailCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$email]);
        return is_array($row) ? $row : null;
    }

    /**
     * Retrieve online status for an account.
     *
     * @return array{online: bool, server: ?string, ip: ?string, online_hours: int}
     */
    public function getOnlineStatus(string $account): array
    {
        $conn = $this->domainConnection('online_status', 'Me_MuOnline', '_TBL_MS_');
        $table = $this->quote($this->domainTable('online_status', '_TBL_MS_', 'MEMB_STAT'));
        $accCol = $this->quote($this->domainColumn('online_status', 'account_id', '_CLMN_MS_MEMBID_', 'memb___id'));
        $statCol = $this->quote($this->domainColumn('online_status', 'connect_stat', '_CLMN_CONNSTAT_', 'ConnectStat'));

        $select = [$statCol . ' AS [connect_stat]'];
        $srvCol = $this->tryDomainColumn('online_status', 'server_name', '_CLMN_MS_GS_');
        if ($srvCol !== null) {
            $select[] = $this->quote($srvCol) . ' AS [server]';
        }
        $ipCol = $this->tryDomainColumn('online_status', 'ip', '_CLMN_MS_IP_');
        if ($ipCol !== null) {
            $select[] = $this->quote($ipCol) . ' AS [ip]';
        }
        $hrsCol = $this->tryDomainColumn('online_status', 'online_hours', '_CLMN_MS_ONLINEHRS_');
        if ($hrsCol !== null) {
            $select[] = $this->quote($hrsCol) . ' AS [online_hours]';
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' WHERE ' . $accCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$account]);
        if (!is_array($row)) {
            return ['online' => false, 'server' => null, 'ip' => null, 'online_hours' => 0];
        }

        return [
            'online' => ((int)($row['connect_stat'] ?? 0)) === 1,
            'server' => isset($row['server']) ? trim((string)$row['server']) : null,
            'ip' => isset($row['ip']) ? trim((string)$row['ip']) : null,
            'online_hours' => (int)($row['online_hours'] ?? 0),
        ];
    }

    /**
     * Count total currently online accounts.
     */
    public function getOnlineCount(): int
    {
        $this->requireReadMapping('online_status', ['connect_stat'], ['table'=>'_TBL_MS_','columns'=>['_CLMN_CONNSTAT_']]);
        $conn = $this->domainConnection('online_status', 'Me_MuOnline', '_TBL_MS_');
        $table = $this->quote($this->domainTable('online_status', '_TBL_MS_', 'MEMB_STAT'));
        $statCol = $this->quote($this->domainColumn('online_status', 'connect_stat', '_CLMN_CONNSTAT_', 'ConnectStat'));

        $row = $this->connections->get($conn)->fetchOneOrFail('SELECT COUNT(*) AS [online] FROM ' . $table . ' WHERE ' . $statCol . ' = 1');
        if (!is_array($row) || !array_key_exists('online', $row)) {
            throw new \RuntimeException('Online count was not returned.');
        }
        return (int)$row['online'];
    }

    /**
     * Retrieve a single character belonging to an account (or by character name when $account is empty).
     *
     * @return array<string, mixed>|null
     */
    public function getCharacter(string $account, string $name): ?array
    {
        $conn = $this->domainConnection('character', 'MuOnline', '_TBL_CHR_');
        $table = $this->quote($this->domainTable('character', '_TBL_CHR_', 'Character'));
        $nameCol = $this->quote($this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name'));
        $accCol = $this->quote($this->domainColumn('character', 'account_id', '_CLMN_CHR_ACCID_', 'AccountID'));

        $select = $this->buildCharacterSelectList();
        $params = [$name];
        $where = $nameCol . ' = ?';
        if ($account !== '') {
            $where .= ' AND ' . $accCol . ' = ?';
            $params[] = $account;
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' WHERE ' . $where;
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, $params);
        if (!is_array($row)) {
            return null;
        }

        return $this->normalizeCharacterRow($row);
    }

    /**
     * Retrieve a character by name only.
     *
     * @return array<string, mixed>|null
     */
    public function getCharacterByName(string $name): ?array
    {
        return $this->getCharacter('', $name);
    }

    /**
     * Retrieve all characters belonging to an account.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAccountCharacters(string $account): array
    {
        $conn = $this->domainConnection('character', 'MuOnline', '_TBL_CHR_');
        $table = $this->quote($this->domainTable('character', '_TBL_CHR_', 'Character'));
        $nameCol = $this->quote($this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name'));
        $accCol = $this->quote($this->domainColumn('character', 'account_id', '_CLMN_CHR_ACCID_', 'AccountID'));

        $select = $this->buildCharacterSelectList();
        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' WHERE ' . $accCol . ' = ? ORDER BY ' . $nameCol . ' ASC';
        $rows = $this->connections->get($conn)->fetchAllOrFail($sql, [$account]);
        if (!is_array($rows)) {
            return [];
        }

        return array_map([$this, 'normalizeCharacterRow'], $rows);
    }

    /** Minimal account-scoped API projection; optional resets never invent a column. */
    public function getAccountCharacterSummaries(string $account): array
    {
        if (trim($account) === '') throw new \InvalidArgumentException('An account is required for character summaries.');
        $this->requireReadMapping('character', ['name', 'account_id', 'class', 'level'], ['table'=>'_TBL_CHR_','columns'=>['_CLMN_CHR_NAME_','_CLMN_CHR_ACCID_','_CLMN_CHR_CLASS_','_CLMN_CHR_LVL_']]);
        $conn = $this->domainConnection('character', 'MuOnline', '_TBL_CHR_');
        $table = $this->quote($this->domainTable('character', '_TBL_CHR_', 'Character'));
        $name = $this->quote($this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name'));
        $owner = $this->quote($this->domainColumn('character', 'account_id', '_CLMN_CHR_ACCID_', 'AccountID'));
        $class = $this->quote($this->domainColumn('character', 'class', '_CLMN_CHR_CLASS_', 'Class'));
        $level = $this->quote($this->domainColumn('character', 'level', '_CLMN_CHR_LVL_', 'cLevel'));
        // An explicit instance flag owns this decision; do not even evaluate
        // global/profile defaults when the caller supplied a reviewed flag.
        $resets = $this->capability('resets')
            ? $this->tryDomainColumn('character', 'resets', '_CLMN_CHR_RSTS_') : null;
        $select = $name . ' AS [name], ' . $class . ' AS [class], ' . $level . ' AS [level], '
            . ($resets !== null ? $this->quote($resets) : '0') . ' AS [resets]';
        $rows = $this->connections->get($conn)->fetchAllOrFail('SELECT ' . $select . ' FROM ' . $table
            . ' WHERE ' . $owner . ' = ? ORDER BY ' . $name . ' ASC', [$account]);
        return array_map(static function(array $row): array {
            return ['name' => (string)$row['name'], 'class' => (int)$row['class'],
                'level' => (int)$row['level'], 'resets' => (int)$row['resets']];
        }, $rows);
    }

    /**
     * Retrieve ordered character names from AccountCharacter slots for an account.
     *
     * @return array<int, string>
     */
    public function getAccountCharacterSlots(string $account): array
    {
        if (!$this->isDomainAvailable('account_character', '_TBL_AC_')) {
            return array_values(array_filter(array_map(static function (array $c): string {
                return (string)($c['name'] ?? '');
            }, $this->getAccountCharacters($account))));
        }

        $conn = $this->domainConnection('account_character', 'MuOnline', '_TBL_AC_');
        $table = $this->quote($this->domainTable('account_character', '_TBL_AC_', 'AccountCharacter'));
        $idCol = $this->quote($this->domainColumn('account_character', 'account_id', '_CLMN_AC_ID_', 'Id'));

        $sql = 'SELECT * FROM ' . $table . ' WHERE ' . $idCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$account]);
        if (!is_array($row)) {
            return [];
        }

        $names = AccountSlotAdapter::extractCharacterNames($row);
        return !empty($names) ? $names : array_values(array_filter(array_map(static function (array $c): string {
            return (string)($c['name'] ?? '');
        }, $this->getAccountCharacters($account))));
    }

    /**
     * Retrieve raw and decoded binary inventory and format metadata for a character.
     *
     * @return array<string, mixed>|null
     */
    public function getCharacterInventory(string $character, ?string $account = null): ?array
    {
        return $this->storage()->getCharacterInventory($character, $account);
    }

    /**
     * Retrieve decoded equipped items (slots 0..offset-1) and slot labels for a character.
     *
     * @return array<string, mixed>|null
     */
    public function getCharacterEquipment(string $character, ?string $account = null): ?array
    {
        return $this->storage()->getCharacterEquipment($character, $account);
    }

    /**
     * Retrieve decoded primary account warehouse.
     *
     * @return array<string, mixed>|null
     */
    public function getAccountWarehouse(string $account): ?array
    {
        return $this->storage()->getAccountWarehouse($account);
    }

    /**
     * Retrieve decoded extended warehouse page.
     *
     * @return array<string, mixed>|null
     */
    public function getExtendedWarehouse(string $account, int $vaultId = 1): ?array
    {
        return $this->storage()->getExtendedWarehouse($account, $vaultId);
    }

    /**
     * Retrieve warehouse or extended warehouse binary items and Zen balance.
     *
     * @return array<string, mixed>|null
     */
    public function getWarehouse(string $account, ?int $vaultId = null): ?array
    {
        if ($vaultId !== null && $vaultId > 0) {
            return $this->storage()->getExtendedWarehouse($account, $vaultId);
        }
        return $this->storage()->getAccountWarehouse($account);
    }

    /**
     * Compute available 2D grid coordinates for an item inside a loaded storage container.
     *
     * @param array<string, mixed> $container
     * @param array{w?: int, h?: int, width?: int, height?: int}|int $dimensions
     * @return array<int, array{slot: int, x: int, y: int}>
     */
    public function getAvailableSlots(array $container, $dimensions = ['w' => 1, 'h' => 1], ?callable $dimensionResolver = null): array
    {
        return $this->storage()->getAvailableSlots($container, $dimensions, $dimensionResolver);
    }

    /**
     * Read and decode a single item slot from a storage container.
     *
     * @param array<string, mixed> $containerSpec
     * @return array<string, mixed>|null
     */
    public function readItem(array $containerSpec, int $slotIndex): ?array
    {
        return $this->storage()->readItem($containerSpec, $slotIndex);
    }

    /**
     * Decode a single item binary or hex payload using the active or specified codec.
     *
     * @return array<string, mixed>|null
     */
    public function decodeItem(string $raw, ?string $codecId = null, ?string $layoutId = null): ?array
    {
        return $this->storage()->decodeItem($raw, $codecId, $layoutId);
    }

    /**
     * Encode a normalized item array into raw binary bytes using the active or specified codec.
     *
     * @param array<string, mixed> $item
     */
    public function encodeItem(array $item, ?string $codecId = null, ?string $layoutId = null): string
    {
        return $this->storage()->encodeItem($item, $codecId, $layoutId);
    }

    /**
     * Validate a normalized item array against codec and operation rules.
     *
     * @param array<string, mixed> $item
     * @return array{valid: bool, errors: array<int, string>}
     */
    public function validateItem(array $item, ?string $codecId = null, string $operation = 'write'): array
    {
        return $this->storage()->validateItem($item, $codecId, $operation);
    }

    /**
     * Atomically move an item within a storage container or across two containers.
     *
     * @param array<string, mixed> $sourceSpec
     * @param array<string, mixed> $targetSpec
     * @param array{w?: int, h?: int} $dimensions
     * @return array<string, mixed>
     */
    public function moveItem(
        string $account,
        array $sourceSpec,
        int $sourceSlot,
        array $targetSpec,
        ?int $targetSlot = null,
        array $dimensions = ['w' => 1, 'h' => 1],
        ?callable $dimensionResolver = null
    ): array {
        return $this->storage()->moveItem($account, $sourceSpec, $sourceSlot, $targetSpec, $targetSlot, $dimensions, $dimensionResolver);
    }

    /**
     * Atomically insert an item into a target storage container.
     *
     * @param array<string, mixed> $targetSpec
     * @param array<string, mixed>|string $itemOrRaw
     * @param array{w?: int, h?: int} $dimensions
     * @return array<string, mixed>
     */
    public function insertItem(
        string $account,
        array $targetSpec,
        $itemOrRaw,
        ?int $targetSlot = null,
        array $dimensions = ['w' => 1, 'h' => 1],
        ?callable $dimensionResolver = null
    ): array {
        return $this->storage()->insertItem($account, $targetSpec, $itemOrRaw, $targetSlot, $dimensions, $dimensionResolver);
    }

    /**
     * Atomically remove an item from a storage container slot.
     *
     * @param array<string, mixed> $sourceSpec
     * @return array<string, mixed>
     */
    public function removeItem(
        string $account,
        array $sourceSpec,
        int $sourceSlot,
        ?string $expectedSerial = null
    ): array {
        return $this->storage()->removeItem($account, $sourceSpec, $sourceSlot, $expectedSerial);
    }

    /**
     * Retrieve balance of a specific currency (wcoinc, wcoinp, goblin, ruud, at, credits, character_zen, warehouse_zen).
     */
    public function getCurrencyBalance(string $account, string $currency, ?string $character = null): int
    {
        $descriptor = $this->resolveCurrencyDescriptor($currency);
        if ($descriptor === null) {
            return 0;
        }

        $targetId = ($descriptor['scope'] === 'character') ? (string)$character : $account;
        if ($targetId === '') {
            return 0;
        }

        $conn = $descriptor['connection'];
        $table = $this->quote($descriptor['table']);
        $idCol = $this->quote($descriptor['identifier_column']);
        $valCol = $this->quote($descriptor['value_column']);

        $sql = 'SELECT ' . $valCol . ' AS [balance] FROM ' . $table . ' WHERE ' . $idCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$targetId]);
        return is_array($row) ? (int)($row['balance'] ?? 0) : 0;
    }

    /**
     * Retrieve all discovered currency balances for an account (and optional character).
     *
     * @return array<string, int>
     */
    public function getAllCurrencyBalances(string $account, ?string $character = null): array
    {
        $balances = [];
        $currencies = $this->mapping['currencies'] ?? [];
        if (empty($currencies)) {
            foreach (['wcoinc', 'wcoinp', 'goblin', 'credits'] as $code) {
                $desc = $this->resolveCurrencyDescriptor($code);
                if ($desc !== null) {
                    $currencies[$code] = $desc;
                }
            }
        }

        foreach ($currencies as $code => $descriptor) {
            if (($descriptor['scope'] ?? 'account') === 'character' && ($character === null || $character === '')) {
                continue;
            }
            try {
                $balances[$code] = $this->getCurrencyBalance($account, (string)$code, $character);
            } catch (\Throwable $ignored) {
                $balances[$code] = 0;
            }
        }
        return $balances;
    }

    /**
     * Atomically adjust a currency balance (positive to credit, negative to debit with non-negative guard).
     */
    public function adjustCurrencyBalance(string $account, string $currency, int $delta, ?string $character = null): int
    {
        $descriptor = $this->resolveCurrencyDescriptor($currency);
        if ($descriptor === null) {
            throw new \DomainException('Currency "' . $currency . '" is not supported by the current database schema.');
        }

        $targetId = ($descriptor['scope'] === 'character') ? (string)$character : $account;
        if ($targetId === '') {
            throw new \InvalidArgumentException('Target identifier is required for currency adjustment.');
        }

        if ($delta === 0) {
            return $this->getCurrencyBalance($account, $currency, $character);
        }

        $conn = $descriptor['connection'];
        $table = $this->quote($descriptor['table']);
        $idCol = $this->quote($descriptor['identifier_column']);
        $valCol = $this->quote($descriptor['value_column']);
        $db = $this->connections->get($conn);

        if ($delta < 0) {
            $abs = abs($delta);
            $sql = 'UPDATE ' . $table . ' SET ' . $valCol . ' = ' . $valCol . ' - ? WHERE ' . $idCol . ' = ? AND ' . $valCol . ' >= ?';
            $affected = $db->executeOrFail($sql, [$abs, $targetId, $abs]);
            if ($affected < 1) {
                throw new \DomainException('Insufficient ' . ($descriptor['label'] ?? $currency) . ' balance.');
            }
        } else {
            $sql = 'UPDATE ' . $table . ' SET ' . $valCol . ' = ' . $valCol . ' + ? WHERE ' . $idCol . ' = ?';
            $affected = $db->executeOrFail($sql, [$delta, $targetId]);
            if ($affected < 1) {
                throw new \DomainException('Currency record not found for ' . $targetId . '.');
            }
        }

        return $this->getCurrencyBalance($account, $currency, $character);
    }

    /**
     * Safely update character statistics or progression fields using parameterized SQL.
     *
     * @param string $character
     * @param array<string, int> $values Allowed keys: strength, agility, vitality, energy, leadership, levelup_points, zen, level, resets, grand_resets, pk_kills, pk_level, pk_time, map_number, map_x, map_y
     * @param string|null $account Required owning account; null retained only for signature compatibility
     * @param bool $requireOffline Must be true; bypass requests are rejected
     */
    public function updateCharacterStats(string $character, array $values, ?string $account = null, bool $requireOffline = true): bool
    {
        if (empty($values)) {
            throw new \InvalidArgumentException('No character stat values provided for update.');
        }

        if ($account === null || $account === '' || !$requireOffline) {
            throw new \InvalidArgumentException('Character stat writes require an explicit owner and offline enforcement.');
        }

        $allowedRoles = [
            'strength' => '_CLMN_CHR_STAT_STR_',
            'agility' => '_CLMN_CHR_STAT_AGI_',
            'vitality' => '_CLMN_CHR_STAT_VIT_',
            'energy' => '_CLMN_CHR_STAT_ENE_',
            'leadership' => '_CLMN_CHR_STAT_CMD_',
            'levelup_points' => '_CLMN_CHR_LVLUP_POINT_',
            'zen' => '_CLMN_CHR_ZEN_',
            'level' => '_CLMN_CHR_LVL_',
            'resets' => '_CLMN_CHR_RSTS_',
            'grand_resets' => '_CLMN_CHR_GRSTS_',
            'pk_kills' => '_CLMN_CHR_PK_KILLS_',
            'pk_level' => '_CLMN_CHR_PK_LEVEL_',
            'pk_time' => '_CLMN_CHR_PK_TIME_',
            'map_number' => '_CLMN_CHR_MAP_',
            'map_x' => '_CLMN_CHR_MAP_X_',
            'map_y' => '_CLMN_CHR_MAP_Y_',
        ];

        foreach ($values as $role => $val) {
            if (!isset($allowedRoles[$role])) {
                throw new \InvalidArgumentException('Unsupported character stat field: ' . $role);
            }
            if (!is_int($val) || $val < 0) {
                throw new \InvalidArgumentException('Character stat "' . $role . '" must be a non-negative integer.');
            }
            if ($role === 'leadership' && !$this->capability('leadership')) {
                throw new \DomainException('Leadership stat is not supported on this server.');
            }
            if ($role === 'resets' && !$this->capability('resets')) {
                throw new \DomainException('Resets are not supported on this server.');
            }
            if ($role === 'grand_resets' && !$this->capability('grand_resets')) {
                throw new \DomainException('Grand resets are not supported on this server.');
            }

            $colName = $this->tryDomainColumn('character', $role, $allowedRoles[$role]);
            if ($colName === null) {
                throw new \DomainException('Column for "' . $role . '" is not mapped in the current database schema.');
            }
        }
        return (new UniversalMutationGateway($this->connections, $this->mapping, $this->mutationPolicy))->updateCharacterStats($account, $character, $values);
    }

    /**
     * Retrieve Master Level progression for a character (returns null if unsupported or absent).
     *
     * @return array<string, mixed>|null
     */
    public function getMasterProgression(string $character): ?array
    {
        if (!$this->capability('master_progression')) {
            return null;
        }
        if (!$this->isDomainAvailable('master_level', '_TBL_MASTERLVL_')) {
            return null;
        }

        $this->requireReadMapping('master_level', ['name', 'master_level'], ['table'=>'_TBL_MASTERLVL_','columns'=>['_CLMN_ML_NAME_','_CLMN_ML_LVL_']]);
        if (isset($this->mapping['domains']['master_level']) && !in_array($this->mapping['domains']['master_level']['connection'] ?? null, ['MuOnline','Me_MuOnline','ZendaWeb','WebEngine'], true)) {
            throw new \DomainException('Master progression read connection is not mapped.');
        }

        $conn = $this->domainConnection('master_level', 'MuOnline', '_TBL_MASTERLVL_');
        $table = $this->quote($this->domainTable('master_level', '_TBL_MASTERLVL_', 'MasterSkillTree'));
        $nameCol = $this->quote($this->domainColumn('master_level', 'name', '_CLMN_ML_NAME_', 'Name'));
        $lvlCol = $this->quote($this->domainColumn('master_level', 'master_level', '_CLMN_ML_LVL_', 'MasterLevel'));

        $select = [$nameCol . ' AS [name]', $lvlCol . ' AS [master_level]'];
        $expCol = $this->tryDomainColumn('master_level', 'master_exp', '_CLMN_ML_EXP_');
        if ($expCol !== null) {
            $select[] = $this->quote($expCol) . ' AS [master_exp]';
        }
        $nexpCol = $this->tryDomainColumn('master_level', 'master_next_exp', '_CLMN_ML_NEXP_');
        if ($nexpCol !== null) {
            $select[] = $this->quote($nexpCol) . ' AS [master_next_exp]';
        }
        $ptCol = $this->tryDomainColumn('master_level', 'master_point', '_CLMN_ML_POINT_');
        if ($ptCol !== null) {
            $select[] = $this->quote($ptCol) . ' AS [master_point]';
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' WHERE ' . $nameCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$character]);
        if (!is_array($row)) {
            return null;
        }

        return [
            'name' => (string)($row['name'] ?? $character),
            'master_level' => (int)($row['master_level'] ?? 0),
            'master_exp' => (int)($row['master_exp'] ?? 0),
            'master_next_exp' => (int)($row['master_next_exp'] ?? 0),
            'master_point' => (int)($row['master_point'] ?? 0),
        ];
    }

    /**
     * Retrieve Gens family, rank, and contribution for a character (returns null if unsupported).
     *
     * @return array<string, mixed>|null
     */
    public function getGensInfo(string $character): ?array
    {
        if (!$this->capability('gens')) {
            return null;
        }
        // An activated draft that declares the Gens relationship owns the whole
        // read: its connection, its identifiers, its relationship and its rank
        // semantics. One operation, one authority, and no mix of a reviewed
        // table with an inferred column.
        $reviewed = PublishedAuthority::gensRead();
        if ($reviewed !== null) {
            // The draft's own capability decisions approve the operation, and
            // a draft that does not approve it never serves the read.
            if (($reviewed['capabilities']['gens'] ?? false) !== true
                || ($reviewed['capabilities']['gens_read'] ?? false) !== true) {
                return null;
            }
            // A declaration is not evidence. Without approved relationship
            // evidence the reviewed read stays closed instead of running an
            // unreviewed query, and it never falls back to the legacy query.
            $approval = $this->gensApproval;
            if ($approval === null) {
                return null;
            }
            $approval->assertAppliesTo($reviewed);
            $plan = Schema::gensReadPlan($reviewed['plan']);
            $row = $this->connections->get($plan['connection'])->fetchOneOrFail($plan['sql'], [$character]);
            if (!is_array($row)) {
                return null;
            }
            return [
                'family' => (int)($row['Family'] ?? 0),
                'rank' => (int)($row['Rank'] ?? 0),
                'contribution' => (int)($row['Contribution'] ?? 0),
            ];
        }
        if (!$this->isDomainAvailable('gens', '_TBL_GENS_')) {
            return null;
        }

        $conn = $this->domainConnection('gens', 'MuOnline', '_TBL_GENS_');
        $constants = PublishedAuthority::isDraft() ? [] : ($this->mapping['constants'] ?? []);
        $sql = Schema::gensQuery($constants);
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$character]);
        if (!is_array($row)) {
            return null;
        }

        return [
            'family' => (int)($row['Family'] ?? 0),
            'rank' => (int)($row['Rank'] ?? 0),
            'contribution' => (int)($row['Contribution'] ?? 0),
        ];
    }

    /**
     * Retrieve Guild information by guild name.
     *
     * @return array<string, mixed>|null
     */
    public function getGuild(string $guildName): ?array
    {
        if (!$this->isDomainAvailable('guild', '_TBL_GUILD_')) {
            return null;
        }
        $conn = $this->domainConnection('guild', 'MuOnline', '_TBL_GUILD_');
        $table = $this->quote($this->domainTable('guild', '_TBL_GUILD_', 'Guild'));
        $nameCol = $this->quote($this->domainColumn('guild', 'name', '_CLMN_GUILD_NAME_', 'G_Name'));
        $masterCol = $this->quote($this->domainColumn('guild', 'master', '_CLMN_GUILD_MASTER_', 'G_Master'));

        $select = [$nameCol . ' AS [name]', $masterCol . ' AS [master]'];
        $scoreCol = $this->tryDomainColumn('guild', 'score', '_CLMN_GUILD_SCORE_');
        if ($scoreCol !== null) {
            $select[] = $this->quote($scoreCol) . ' AS [score]';
        }
        $logoCol = $this->tryDomainColumn('guild', 'logo', '_CLMN_GUILD_LOGO_');
        if ($logoCol !== null) {
            $select[] = 'CONVERT(varchar(max), ' . $this->quote($logoCol) . ', 2) AS [logo_hex]';
        }
        $unionCol = $this->tryDomainColumn('guild', 'union', '_CLMN_GUILD_UNION_');
        if ($unionCol !== null) {
            $select[] = $this->quote($unionCol) . ' AS [union_id]';
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' WHERE ' . $nameCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$guildName]);
        return is_array($row) ? $row : null;
    }

    /**
     * Retrieve guild membership for a character.
     *
     * @return array<string, mixed>|null
     */
    public function getCharacterGuild(string $character): ?array
    {
        if (!$this->isDomainAvailable('guild_member', '_TBL_GUILDMEMB_')) {
            return null;
        }
        $conn = $this->domainConnection('guild_member', 'MuOnline', '_TBL_GUILDMEMB_');
        $table = $this->quote($this->domainTable('guild_member', '_TBL_GUILDMEMB_', 'GuildMember'));
        $charCol = $this->quote($this->domainColumn('guild_member', 'character_name', '_CLMN_GUILDMEMB_CHAR_', 'Name'));
        $guildCol = $this->quote($this->domainColumn('guild_member', 'guild_name', '_CLMN_GUILDMEMB_NAME_', 'G_Name'));

        $select = [$charCol . ' AS [character]', $guildCol . ' AS [guild_name]'];
        $statusCol = $this->tryDomainColumn('guild_member', 'status', '_CLMN_GUILDMEMB_STATUS_');
        if ($statusCol !== null) {
            $select[] = $this->quote($statusCol) . ' AS [status]';
        } else {
            $levelCol = $this->tryDomainColumn('guild_member', 'level', '_CLMN_GUILDMEMB_LEVEL_');
            if ($levelCol !== null) {
                $select[] = '(CASE WHEN ' . $this->quote($levelCol) . ' = 1 THEN 128 ELSE 0 END) AS [status]';
            }
        }

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $table . ' WHERE ' . $charCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$character]);
        return is_array($row) ? $row : null;
    }

    /**
     * Retrieve normalized guild roster for a guild.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getGuildRoster(string $guildName): array
    {
        if (!$this->isDomainAvailable('guild_member', '_TBL_GUILDMEMB_')) {
            return [];
        }
        $conn = $this->domainConnection('guild_member', 'MuOnline', '_TBL_GUILDMEMB_');
        $memberTable = $this->quote($this->domainTable('guild_member', '_TBL_GUILDMEMB_', 'GuildMember'));
        $charTable = $this->quote($this->domainTable('character', '_TBL_CHR_', 'Character'));
        $charNameCol = $this->quote($this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name'));
        $memberCharCol = $this->quote($this->domainColumn('guild_member', 'character_name', '_CLMN_GUILDMEMB_CHAR_', 'Name'));
        $guildCol = $this->quote($this->domainColumn('guild_member', 'guild_name', '_CLMN_GUILDMEMB_NAME_', 'G_Name'));

        $statusCol = $this->tryDomainColumn('guild_member', 'status', '_CLMN_GUILDMEMB_STATUS_');
        if ($statusCol !== null) {
            $statusSelect = 'm.' . $this->quote($statusCol) . ' AS [status]';
            $statusOrder = 'm.' . $this->quote($statusCol) . ' DESC';
        } else {
            $levelCol = $this->tryDomainColumn('guild_member', 'level', '_CLMN_GUILDMEMB_LEVEL_');
            if ($levelCol !== null) {
                $statusSelect = '(CASE WHEN m.' . $this->quote($levelCol) . ' = 1 THEN 128 ELSE 0 END) AS [status]';
                $statusOrder = 'm.' . $this->quote($levelCol) . ' DESC';
            } else {
                $statusSelect = '0 AS [status]';
                $statusOrder = 'm.' . $memberCharCol . ' ASC';
            }
        }

        $lvlCol = $this->tryDomainColumn('character', 'level', '_CLMN_CHR_LVL_') ?? 'cLevel';
        $clsCol = $this->tryDomainColumn('character', 'class', '_CLMN_CHR_CLASS_') ?? 'Class';
        $rstCol = $this->tryDomainColumn('character', 'resets', '_CLMN_CHR_RSTS_') ?? 'ResetCount';

        $sql = 'SELECT m.' . $memberCharCol . ' AS [character], ' . $statusSelect . ', c.' . $this->quote($lvlCol) . ' AS [level], c.' . $this->quote($clsCol) . ' AS [class], c.' . $this->quote($rstCol) . ' AS [resets] FROM ' . $memberTable . ' m LEFT JOIN ' . $charTable . ' c ON c.' . $charNameCol . ' = m.' . $memberCharCol . ' WHERE m.' . $guildCol . ' = ? ORDER BY ' . $statusOrder . ', m.' . $memberCharCol;

        $rows = $this->connections->get($conn)->fetchAllOrFail($sql, [$guildName]);
        return is_array($rows) ? $rows : [];
    }

    /**
     * Retrieve VIP status for an account (returns null if VIP subsystem is absent).
     *
     * @return array<string, mixed>|null
     */
    public function getVipStatus(string $account): ?array
    {
        if (!$this->isDomainAvailable('vip', '_TBL_VIP_')) {
            return null;
        }
        $conn = $this->domainConnection('vip', 'Me_MuOnline', '_TBL_VIP_');
        $table = $this->quote($this->domainTable('vip', '_TBL_VIP_', 'T_VIPList'));
        $idCol = $this->quote($this->domainColumn('vip', 'account_id', '_CLMN_VIP_ID_', 'AccountID'));
        $dateCol = $this->quote($this->domainColumn('vip', 'vip_date', '_CLMN_VIP_DATE_', 'Date'));
        $typeCol = $this->quote($this->domainColumn('vip', 'vip_type', '_CLMN_VIP_TYPE_', 'Type'));

        $sql = 'SELECT ' . $idCol . ' AS [account_id], ' . $typeCol . ' AS [vip_type], ' . $dateCol . ' AS [vip_date] FROM ' . $table . ' WHERE ' . $idCol . ' = ?';
        $row = $this->connections->get($conn)->fetchOneOrFail($sql, [$account]);
        if (!is_array($row)) {
            return null;
        }
        return [
            'account_id' => (string)($row['account_id'] ?? $account),
            'vip_type' => (int)($row['vip_type'] ?? 0),
            'vip_date' => $row['vip_date'] ?? null,
        ];
    }

    /**
     * Retrieve Castle Siege state (returns null if Castle Siege subsystem is absent).
     *
     * @return array<string, mixed>|null
     */
    public function getCastleSiegeState(): ?array
    {
        if (!$this->capability('castle_siege')) {
            return null;
        }
        if (!$this->isDomainAvailable('castle_siege', '_TBL_MUCASTLE_DATA_')) {
            return null;
        }

        $conn = $this->domainConnection('castle_siege', 'MuOnline', '_TBL_MUCASTLE_DATA_');
        $table = $this->quote($this->domainTable('castle_siege', '_TBL_MUCASTLE_DATA_', 'MuCastle_DATA'));
        $ownerCol = $this->quote($this->domainColumn('castle_siege', 'owner_guild', '_CLMN_MCD_GUILD_OWNER_', 'OWNER_GUILD'));
        $moneyCol = $this->quote($this->domainColumn('castle_siege', 'money', '_CLMN_MCD_MONEY_', 'MONEY'));

        $select = [$ownerCol . ' AS [owner_guild]', $moneyCol . ' AS [money]'];
        foreach ([
            'occupy' => ['_CLMN_MCD_OCCUPY_', 'occupy'],
            'tax_chaos' => ['_CLMN_MCD_TRC_', 'tax_chaos'],
            'tax_store' => ['_CLMN_MCD_TRS_', 'tax_store'],
            'tax_hunt' => ['_CLMN_MCD_THZ_', 'tax_hunt'],
        ] as $role => [$const, $alias]) {
            $c = $this->tryDomainColumn('castle_siege', $role, $const);
            if ($c !== null) {
                $select[] = $this->quote($c) . ' AS [' . $alias . ']';
            }
        }

        $sql = 'SELECT TOP 1 ' . implode(', ', $select) . ' FROM ' . $table;
        $row = $this->connections->get($conn)->fetchOneOrFail($sql);
        return is_array($row) ? $row : null;
    }

    /**
     * Build the dynamic SELECT column list for the Character table based on mapped & supported columns.
     *
     * @return array<int, string>
     */
    private function buildCharacterSelectList(): array
    {
        $select = [
            $this->quote($this->domainColumn('character', 'name', '_CLMN_CHR_NAME_', 'Name')) . ' AS [name]',
            $this->quote($this->domainColumn('character', 'account_id', '_CLMN_CHR_ACCID_', 'AccountID')) . ' AS [account_id]',
            $this->quote($this->domainColumn('character', 'class', '_CLMN_CHR_CLASS_', 'Class')) . ' AS [class]',
            $this->quote($this->domainColumn('character', 'level', '_CLMN_CHR_LVL_', 'cLevel')) . ' AS [level]',
            $this->quote($this->domainColumn('character', 'zen', '_CLMN_CHR_ZEN_', 'Money')) . ' AS [zen]',
            $this->quote($this->domainColumn('character', 'levelup_points', '_CLMN_CHR_LVLUP_POINT_', 'LevelUpPoint')) . ' AS [levelup_points]',
            $this->quote($this->domainColumn('character', 'strength', '_CLMN_CHR_STAT_STR_', 'Strength')) . ' AS [strength]',
            $this->quote($this->domainColumn('character', 'agility', '_CLMN_CHR_STAT_AGI_', 'Dexterity')) . ' AS [agility]',
            $this->quote($this->domainColumn('character', 'vitality', '_CLMN_CHR_STAT_VIT_', 'Vitality')) . ' AS [vitality]',
            $this->quote($this->domainColumn('character', 'energy', '_CLMN_CHR_STAT_ENE_', 'Energy')) . ' AS [energy]',
        ];

        $optional = [
            'leadership' => ['_CLMN_CHR_STAT_CMD_', 'leadership'],
            'resets' => ['_CLMN_CHR_RSTS_', 'resets'],
            'grand_resets' => ['_CLMN_CHR_GRSTS_', 'grand_resets'],
            'pk_kills' => ['_CLMN_CHR_PK_KILLS_', 'pk_kills'],
            'pk_level' => ['_CLMN_CHR_PK_LEVEL_', 'pk_level'],
            'pk_time' => ['_CLMN_CHR_PK_TIME_', 'pk_time'],
            'map_number' => ['_CLMN_CHR_MAP_', 'map_number'],
            'map_x' => ['_CLMN_CHR_MAP_X_', 'map_x'],
            'map_y' => ['_CLMN_CHR_MAP_Y_', 'map_y'],
        ];

        foreach ($optional as $role => [$const, $alias]) {
            if ($role === 'resets' && !$this->capability('resets')) {
                $select[] = '0 AS [resets]';
                continue;
            }
            if ($role === 'grand_resets' && !$this->capability('grand_resets')) {
                $select[] = '0 AS [grand_resets]';
                continue;
            }
            if ($role === 'leadership' && !$this->capability('leadership')) {
                $select[] = '0 AS [leadership]';
                continue;
            }
            $col = $this->tryDomainColumn('character', $role, $const);
            if ($col !== null) {
                $select[] = $this->quote($col) . ' AS [' . $alias . ']';
            } else {
                $select[] = '0 AS [' . $alias . ']';
            }
        }

        return $select;
    }

    /**
     * Resolve currency descriptor by code from universal mapping or runtime constants.
     *
     * @return array<string, mixed>|null
     */
    private function resolveCurrencyDescriptor(string $currency): ?array
    {
        // One owner resolves a currency, so the read path and the write
        // path cannot answer with different identifiers.
        return CurrencyMap::descriptor($currency, $this->mapping);
    }

    /** Private, normalized account history. Discovery evidence never falls back to profile guesses. */
    public function getConnectionHistory(string $account, int $limit = 10): ?array
    {
        if (trim($account) === '' || strlen($account) > 50 || preg_match('/[\x00-\x1f\x7f]/', $account)) {
            throw new \InvalidArgumentException('A valid account is required for connection history.');
        }
        if ($limit < 1 || $limit > 100) throw new \InvalidArgumentException('Invalid connection history limit.');
        $domain = 'connection_history';
        $mapped = array_key_exists($domain, $this->mapping['domains'] ?? []);
        if (!$mapped && $this->mapping !== []) return null;
        if (!$mapped && !defined('_TBL_CH_') && !isset($this->mapping['constants']['_TBL_CH_'])) return null;
        // The activated draft is the compatibility authority for this read. A
        // draft that names the history table but not the columns the read
        // needs states that this deployment keeps no connection history, so
        // the read is unsupported: it answers nothing instead of failing as a
        // broken section of an account overview. A draft that maps the read
        // completely keeps answering it, and a deployment without a draft
        // keeps the discovery verdict that decides it.
        if (PublishedAuthority::isDraft() && $this->draftValue('_TBL_CH_') !== null
            && !$this->draftCovers(['table'=>'_TBL_CH_','columns'=>['_CLMN_CH_ACCID_','_CLMN_CH_ID_']])) {
            return null;
        }
        $this->requireReadMapping($domain, ['account_id','id'], ['table'=>'_TBL_CH_','columns'=>['_CLMN_CH_ACCID_','_CLMN_CH_ID_']]);
        if ($mapped) {
            $connection = $this->mapping['domains'][$domain]['connection'] ?? null;
            if (!is_string($connection) || !in_array($connection, ['MuOnline','Me_MuOnline','ZendaWeb','WebEngine'], true)) {
                throw new \DomainException('The SDK history connection is not mapped.');
            }
        } else {
            $connection = 'Me_MuOnline';
            foreach (['_CLMN_CH_ACCID_','_CLMN_CH_ID_'] as $required) {
                if (!defined($required)) throw new \DomainException('A required SDK history column is not configured.');
            }
        }
        $table = $this->quote($this->domainTable($domain, '_TBL_CH_', 'ConnectionHistory'));
        $owner = $this->quote($this->domainColumn($domain, 'account_id', '_CLMN_CH_ACCID_', 'AccountID'));
        $order = $this->quote($this->domainColumn($domain, 'id', '_CLMN_CH_ID_', 'ID'));
        $select = [];
        foreach (['date'=>['_CLMN_CH_DATE_','date'], 'server_name'=>['_CLMN_CH_SRVNM_','server'],
            'ip'=>['_CLMN_CH_IP_','ip'], 'state'=>['_CLMN_CH_STATE_','state']] as $role=>[$constant,$alias]) {
            $column = $this->tryDomainColumn($domain, $role, $constant);
            $select[] = ($column !== null ? $this->quote($column) : 'NULL').' AS ['.$alias.']';
        }
        $db = $this->connections->get($connection);
        return $db->withOperation('account.connection-history.read', static function($db) use ($select,$table,$owner,$order,$limit,$account): array {
            $rows = $db->fetchAllOrFail('SELECT TOP '.$limit.' '.implode(', ', $select).' FROM '.$table.' WHERE '.$owner.' = ? ORDER BY '.$order.' DESC', [$account]);
            return array_map(static function(array $row): array {
                return ['date'=>$row['date']??null,'server'=>(string)($row['server']??''),
                    'ip'=>(string)($row['ip']??''),'state'=>(string)($row['state']??'')];
            }, $rows);
        });
    }

    private function isDomainAvailable(string $domain, ?string $constant): bool
    {
        if (isset($this->mapping['domains'][$domain])) {
            return ($this->mapping['domains'][$domain]['status'] ?? '') === 'matched'
                && !empty($this->mapping['domains'][$domain]['table']);
        }
        if ($constant !== null) {
            return defined($constant);
        }
        return true;
    }

    /** Explicit discovery evidence must not fall back to guessed ownership columns. */
    private function requireReadMapping(string $domain, array $roles, array $draftCoverage = []): void
    {
        // The draft is the mapping authority where it speaks, so its own
        // coverage replaces the discovery verdict for that domain.
        if ($this->draftCovers($draftCoverage)) return;
        if (!isset($this->mapping['domains'][$domain])) return;
        $mapping = $this->mapping['domains'][$domain];
        if (($mapping['status'] ?? '') !== 'matched' || empty($mapping['table'])) {
            throw new \DomainException('The requested SDK read domain is not mapped.');
        }
        foreach ($roles as $role) {
            if ($this->tryDomainColumn($domain, $role, null) === null) throw new \DomainException('A required SDK read column is not mapped.');
        }
    }

    private function domainConnection(string $domain, string $fallback, ?string $tableConstant = null): string
    {
        $draft = $this->draftConnection($tableConstant);
        if ($draft !== null) return $draft;
        $conn = $this->mapping['domains'][$domain]['connection'] ?? null;
        if (is_string($conn) && in_array($conn, ['MuOnline', 'Me_MuOnline', 'ZendaWeb', 'WebEngine'], true)) {
            return $conn;
        }
        return $fallback;
    }

    private function domainTable(string $domain, ?string $constant, string $fallback): string
    {
        $draft = $this->draftValue($constant);
        if ($draft !== null) return $draft;
        $mapped = $this->mapping['domains'][$domain]['table'] ?? null;
        if (is_string($mapped) && $mapped !== '') {
            return $mapped;
        }
        if ($constant !== null && isset($this->mapping['constants'][$constant])) {
            return (string)$this->mapping['constants'][$constant];
        }
        if ($constant !== null && defined($constant)) {
            return (string)constant($constant);
        }
        return $fallback;
    }

    private function domainColumn(string $domain, string $role, ?string $constant, string $fallback): string
    {
        $col = $this->tryDomainColumn($domain, $role, $constant);
        if ($col !== null) {
            return $col;
        }
        return $fallback;
    }

    private function tryDomainColumn(string $domain, string $role, ?string $constant): ?string
    {
        $draft = $this->draftValue($constant);
        if ($draft !== null) return $draft;
        if (isset($this->mapping['domains'][$domain])) {
            $colInfo = $this->mapping['domains'][$domain]['columns'][$role] ?? null;
            if (is_array($colInfo) && ($colInfo['status'] ?? '') === 'matched' && is_string($colInfo['column'] ?? null) && $colInfo['column'] !== '') {
                return $colInfo['column'];
            }
            return null;
        }
        if ($constant !== null && isset($this->mapping['constants'][$constant])) {
            return (string)$this->mapping['constants'][$constant];
        }
        if ($constant !== null && defined($constant)) {
            return (string)constant($constant);
        }
        return null;
    }

    private function quote(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $identifier)) {
            throw new \DomainException('Invalid SQL identifier in UniversalDataAccess: ' . $identifier);
        }
        return '[' . $identifier . ']';
    }
    /**
     * The draft's value for a mapping constant.
     *
     * An activated draft owns the mapping it declares, so its reviewed table
     * and column names answer a read instead of the discovery inference. A
     * constant the draft does not map stays silent, and the discovery mapping
     * answers it exactly as it did before.
     */
    private function draftValue(?string $constant): ?string
    {
        if ($constant === null) return null;
        return PublishedAuthority::mapping($constant);
    }

    /** The draft's logical connection for a table constant. */
    private function draftConnection(?string $tableConstant): ?string
    {
        if ($tableConstant === null) return null;
        $connection = PublishedAuthority::connections()[$tableConstant] ?? null;
        return is_string($connection) && $connection !== '' ? $connection : null;
    }

    /**
     * Whether the draft maps a read completely.
     *
     * The draft maps a table and the columns a read needs, so it answers that
     * read on its own. The discovery verdict for that domain is evidence about
     * another source and no longer decides it.
     */
    private function draftCovers(array $coverage): bool
    {
        if ($coverage === [] || !PublishedAuthority::isDraft()) return false;
        $table = $coverage['table'] ?? null;
        if (!is_string($table) || $this->draftValue($table) === null) return false;
        foreach (($coverage['columns'] ?? []) as $constant) {
            if (!is_string($constant) || $this->draftValue($constant) === null) return false;
        }
        return true;
    }
}

