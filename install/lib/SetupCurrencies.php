<?php
declare(strict_types=1);

/**
 * Installer-only currency discovery and registration.
 * Reads schema metadata and website definitions; never reads or changes balances.
 * Existing definitions are immutable because saved purchases bind to their IDs.
 */
final class SetupCurrencies
{
    private $database;
    private array $settings;
    private array $shop;
    private array $community;
    private array $mappings;
    private array $metadata = [];
    private ?array $definitions = null;
    private const KEYS = ['wcoinc', 'wcoinp', 'goblinpoint', 'ruud', 'points'];
    private const FIELDS = ['config_title', 'config_database', 'config_table', 'config_credits_col', 'config_user_col', 'config_user_col_id', 'config_checkonline', 'config_display'];

    public function __construct($database, array $settings, array $shop = [], array $community = [], array $mappings = [])
    {
        $this->database = $database;
        $this->settings = $settings;
        $this->shop = $shop;
        $this->community = $community;
        $this->mappings = $mappings;
    }

    private function mapping(string $key, string $fallback): string
    {
        return (string)($this->mappings[$key] ?? $fallback);
    }

    private function databaseName(string $logical): string
    {
        if (!in_array($logical, ['MuOnline', 'Me_MuOnline', 'ZendaWeb'], true)) throw new DomainException('Choose MuOnline, Me_MuOnline or ZendaWeb for the currency.');
        if ($logical === 'ZendaWeb') {
            $use3 = !empty($this->settings['SQL_USE_3_DB']) || !empty($this->settings['SQL_USE_WEB_DB']);
            $db3 = (string)($this->settings['SQL_DB_3_NAME'] ?? $this->settings['SQL_DB_WEB_NAME'] ?? '');
            $name = $use3 && $db3 !== '' ? $db3 : (!empty($this->settings['SQL_USE_2_DB']) ? (string)($this->settings['SQL_DB_2_NAME'] ?? '') : (string)($this->settings['SQL_DB_NAME'] ?? ''));
        } elseif ($logical === 'Me_MuOnline') {
            $key = !empty($this->settings['SQL_USE_2_DB']) ? 'SQL_DB_2_NAME' : 'SQL_DB_NAME';
            $name = (string)($this->settings[$key] ?? '');
        } else {
            $name = (string)($this->settings['SQL_DB_NAME'] ?? '');
        }
        if ($name === '' || strlen($name) > 128 || preg_match('/[\x00-\x1f\x7f]/', $name)) throw new DomainException('Currency database settings are unavailable.');
        return $name;
    }

    private static function identifier(string $value): string
    {
        if (preg_match('/\A\[[A-Za-z_][A-Za-z0-9_]{0,127}\]\z/D', $value)) $value = substr($value, 1, -1);
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D', $value)) throw new DomainException('Currency table and column names must be SQL identifiers.');
        return $value;
    }

    private static function tableParts(string $value): array
    {
        $parts = explode('.', $value);
        if (count($parts) === 1) array_unshift($parts, 'dbo');
        if (count($parts) !== 2) throw new DomainException('Use a table name or schema.table for the currency.');
        return array_map([self::class, 'identifier'], $parts);
    }

    private function prefix(string $logical): string
    {
        return '['.str_replace(']', ']]', $this->databaseName($logical)).'].';
    }

    private function table(string $logical, string $value): string
    {
        [$schema, $name] = self::tableParts($value);
        return $this->prefix($logical).'['.$schema.'].['.$name.']';
    }

    private function configTable(): string
    {
        $logical = (!empty($this->settings['SQL_USE_3_DB']) || !empty($this->settings['SQL_USE_WEB_DB'])) ? 'ZendaWeb' : 'Me_MuOnline';
        return $this->table($logical, $this->mapping('ZendaWeb_CREDITS_CONFIG', 'ZendaWeb_CREDITS_CONFIG'));
    }

    private function columns(string $logical, string $table): array
    {
        [$schema, $name] = self::tableParts($table);
        $key = strtolower($this->databaseName($logical).'.'.$schema.'.'.$name);
        if (!array_key_exists($key, $this->metadata)) {
            $prefix = $this->prefix($logical);
            $sql = 'SELECT c.name AS [name], t.name AS [type], c.precision AS [precision], c.scale AS [scale], c.is_computed AS computed, c.is_identity AS identity_col, c.is_nullable AS nullable, c.default_object_id AS default_id FROM '.$prefix.'sys.columns c JOIN '.$prefix.'sys.tables o ON o.object_id=c.object_id JOIN '.$prefix.'sys.schemas s ON s.schema_id=o.schema_id JOIN '.$prefix.'sys.types t ON t.user_type_id=c.user_type_id WHERE s.name=? AND o.name=?';
            $columns = [];
            foreach ($this->database->fetchAllOrFail($sql, [$schema, $name]) as $column) $columns[strtolower((string)$column['name'])] = $column;
            $this->metadata[$key] = $columns;
        }
        return $this->metadata[$key];
    }

    private function catalog(bool $lock = false): array
    {
        if ($lock || $this->definitions === null) {
            $logical = (!empty($this->settings['SQL_USE_3_DB']) || !empty($this->settings['SQL_USE_WEB_DB'])) ? 'ZendaWeb' : 'Me_MuOnline';
            $columns = $this->columns($logical, $this->mapping('ZendaWeb_CREDITS_CONFIG', 'ZendaWeb_CREDITS_CONFIG'));
            if (!$columns) return $this->definitions = [];
            foreach (array_merge(['config_id'], self::FIELDS) as $field) if (!isset($columns[$field])) throw new DomainException('The Credits Configurations table requires the website schema installation.');
            $rows = $this->database->fetchAllOrFail('SELECT * FROM '.$this->configTable().($lock ? ' WITH (TABLOCKX,HOLDLOCK)' : '').' ORDER BY config_id ASC');
            $this->definitions = [];
            foreach ($rows as $row) {
                $id = filter_var($row['config_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);
                if ($id === false) throw new DomainException('A saved currency definition has an invalid ID.');
                $this->definitions[$id] = $row;
            }
        }
        return $this->definitions;
    }

    private function fingerprint(array $row): string
    {
        return strtolower(implode('|', [$this->databaseName((string)($row['config_database'] ?? '')), implode('.', self::tableParts((string)($row['config_table'] ?? ''))), self::identifier((string)($row['config_credits_col'] ?? '')), self::identifier((string)($row['config_user_col'] ?? '')), (string)($row['config_user_col_id'] ?? '')]));
    }

    /** Reconfiguration reuses the existing ID for the same physical balance. */
    public function matching(array $mapping): ?array
    {
        $fingerprint = $this->fingerprint($mapping);
        $matches = [];
        foreach ($this->catalog() as $row) {
            try { if ($this->fingerprint($row) === $fingerprint) $matches[] = $row; }
            catch (DomainException $ignored) { /* An unrelated broken definition is preserved. */ }
        }
        if (count($matches) > 1) throw new DomainException('Multiple Credits Configurations use this balance. Resolve the duplicate definitions before registering it.');
        return $matches[0] ?? null;
    }

    private static function wholeNumber(array $column): bool
    {
        $type = strtolower((string)($column['type'] ?? ''));
        return in_array($type, ['tinyint', 'smallint', 'int', 'bigint'], true) || (in_array($type, ['decimal', 'numeric'], true) && (int)($column['scale'] ?? -1) === 0 && (int)($column['precision'] ?? 0) > 0);
    }

    private function requireColumns(string $logical, string $table, array $names, string $message): array
    {
        $columns = $this->columns($logical, $table);
        foreach ($names as $name) if (!isset($columns[strtolower(self::identifier($name))])) throw new DomainException($message);
        return $columns;
    }

    /** Validate metadata only, including the owner and optional online guard. */
    public function validate(array $mapping): array
    {
        $row = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $mapping)) throw new DomainException('Complete every currency configuration field.');
            $row[$field] = $mapping[$field];
        }
        foreach (['config_title', 'config_database', 'config_table', 'config_credits_col', 'config_user_col', 'config_user_col_id'] as $field) if (!is_string($row[$field])) throw new DomainException('Currency names and mapping fields must be text.');
        $title = $row['config_title'];
        if (!is_string($title) || trim($title) === '' || strlen($title) > 50 || preg_match('/[\x00-\x1f\x7f]/', $title)) throw new DomainException('Currency titles require 1 to 50 characters.');
        $this->databaseName((string)$row['config_database']);
        self::tableParts((string)$row['config_table']);
        $row['config_table'] = str_replace(['[', ']'], '', (string)$row['config_table']);
        foreach (['config_credits_col', 'config_user_col'] as $field) $row[$field] = self::identifier((string)$row[$field]);
        foreach (['config_table', 'config_credits_col', 'config_user_col'] as $field) if (strlen($row[$field]) > 50) throw new DomainException('The website currency configuration supports table and column names up to 50 characters.');
        if (strcasecmp($row['config_credits_col'], $row['config_user_col']) === 0) throw new DomainException('Currency balance and owner columns must differ.');
        if (!in_array($row['config_user_col_id'], ['username', 'userid', 'email', 'character'], true)) throw new DomainException('Choose an account username, member ID, email or character owner.');
        foreach (['config_checkonline', 'config_display'] as $field) {
            if (!in_array($row[$field], [0, 1, '0', '1', false, true], true)) throw new DomainException('Currency display and offline settings must be 0 or 1.');
            $row[$field] = (int)$row[$field];
        }
        $columns = $this->requireColumns($row['config_database'], $row['config_table'], [$row['config_credits_col'], $row['config_user_col']], 'The currency table or selected columns are unavailable.');
        $balance = $columns[strtolower($row['config_credits_col'])];
        if (!self::wholeNumber($balance) || !empty($balance['computed']) || !empty($balance['identity_col'])) throw new DomainException('Choose a writable whole-number currency balance column.');
        $owner = $columns[strtolower($row['config_user_col'])];
        if ($row['config_user_col_id'] === 'userid') {
            if (!self::wholeNumber($owner)) throw new DomainException('Member ID currencies require a whole-number owner column.');
        } elseif (!in_array(strtolower((string)$owner['type']), ['char', 'varchar', 'nchar', 'nvarchar'], true)) throw new DomainException('Username, email and character currencies require a text owner column.');
        $account = $this->requireColumns('Me_MuOnline', $this->mapping('_TBL_MI_', 'MEMB_INFO'), [$this->mapping('_CLMN_USERNM_', 'memb___id'), $this->mapping('_CLMN_MEMBID_', 'memb_guid'), $this->mapping('_CLMN_EMAIL_', 'mail_addr')], 'The account identity columns required by the currency service are unavailable.');
        if (!self::wholeNumber($account[strtolower($this->mapping('_CLMN_MEMBID_', 'memb_guid'))])) throw new DomainException('The account member ID requires a whole-number column.');
        if ($row['config_user_col_id'] === 'character') $this->requireColumns('MuOnline', $this->mapping('_TBL_CHR_', 'Character'), [$this->mapping('_CLMN_CHR_NAME_', 'Name'), $this->mapping('_CLMN_CHR_ACCID_', 'AccountID')], 'Character ownership metadata is unavailable.');
        if ($row['config_checkonline'] === 1) $this->requireColumns('Me_MuOnline', $this->mapping('_TBL_MS_', 'MEMB_STAT'), [$this->mapping('_CLMN_MS_MEMBID_', 'memb___id'), $this->mapping('_CLMN_CONNSTAT_', 'ConnectStat')], 'The offline guard requires the account online-status table and columns.');
        // Preserve actual column spelling for installations with case-sensitive SQL names.
        $row['config_credits_col'] = $balance['name'];
        $row['config_user_col'] = $owner['name'];
        $row['account_usable'] = $row['config_user_col_id'] !== 'character';
        return $row;
    }

    private function candidate(string $title, string $logical, string $table, string $balance, string $owner, string $ownerType = 'username', int $offline = 1): array
    {
        return ['config_title'=>$title, 'config_database'=>$logical, 'config_table'=>$table, 'config_credits_col'=>$balance, 'config_user_col'=>$owner, 'config_user_col_id'=>$ownerType, 'config_checkonline'=>$offline, 'config_display'=>1];
    }

    /** Presets prefer saved bindings, then explicit shop/profile mappings, then known schemas. */
    public function suggestions(): array
    {
        $names = ['wcoinc'=>'WCoinC', 'wcoinp'=>'WCoinP', 'goblinpoint'=>'GoblinPoint', 'ruud'=>'Ruud'];
        $profileKeys = ['wcoinc'=>'_CLMN_CASH_WCOINC_', 'wcoinp'=>'_CLMN_CASH_WCOINP_', 'goblinpoint'=>'_CLMN_CASH_GOBLIN_'];
        $result = [];
        foreach (self::KEYS as $key) {
            $candidates = [];
            if ($key === 'points') {
                $reference = (string)($this->community['points_credit_config'] ?? '');
                if (preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D', $reference, $match)) {
                    $catalog = $this->catalog();
                    if (isset($catalog[(int)$match[1]])) $candidates[] = $catalog[(int)$match[1]];
                }
                $title = (string)($this->community['points_name'] ?? 'Community Point');
                if ($title === '') $title = 'Community Point';
                $pointsDb = (!empty($this->settings['SQL_USE_3_DB']) || !empty($this->settings['SQL_USE_WEB_DB'])) ? 'ZendaWeb' : 'Me_MuOnline';
                $candidates[] = $this->candidate($title, $pointsDb, $this->mapping('ZendaWeb_VOTESHOP_POINTS', 'ZendaWeb_VOTESHOP_POINTS'), 'points', 'user_id', 'userid', 0);
            } else {
                $candidates[] = $this->candidate($names[$key], 'MuOnline', (string)($this->shop['cashshop_table'] ?? 'CashShopData'), (string)($this->shop['cashshop_coin_col_'.$key] ?? $names[$key]), (string)($this->shop['cashshop_id_col'] ?? 'AccountID'));
                if (isset($profileKeys[$key], $this->mappings[$profileKeys[$key]])) $candidates[] = $this->candidate($names[$key], 'MuOnline', $this->mapping('_TBL_CASHSHOP_', 'CashShopData'), $this->mapping($profileKeys[$key], $names[$key]), $this->mapping('_CLMN_CASH_ACCOUNT_', 'AccountID'));
                $candidates[] = $this->candidate($names[$key], 'MuOnline', 'CashShopData', $names[$key], 'AccountID');
                $igcn = ['wcoinc'=>'WCoin', 'wcoinp'=>'WCoinP', 'goblinpoint'=>'GoblinPoint', 'ruud'=>'Ruud'];
                $candidates[] = $this->candidate($names[$key], 'MuOnline', 'T_InGameShop_Point', $igcn[$key], 'AccountID');
                if ($key === 'wcoinc') $candidates[] = $this->candidate('WCoinC', 'MuOnline', 'T_InGameShop_Point', 'WCoinC', 'AccountID');
                if ($key === 'ruud') $candidates[] = $this->candidate('Ruud', 'MuOnline', $this->mapping('_TBL_CHR_', 'Character'), 'Ruud', $this->mapping('_CLMN_CHR_NAME_', 'Name'), 'character');
            }
            $first = $candidates[0];
            $reason = 'The balance schema was not detected. Choose an existing game table and column manually.';
            foreach ($candidates as $candidate) {
                try {
                    $existing = $this->matching($candidate);
                    $validated = $this->validate($existing ?? $candidate);
                    if ($key === 'points' && !$validated['account_usable']) throw new DomainException('Community Rewards require an account currency.');
                    $result[$key] = array_merge($validated, ['detected'=>true, 'valid'=>true, 'existing_id'=>$existing ? (int)$existing['config_id'] : null, 'reference'=>$existing ? 'credit:'.(int)$existing['config_id'] : null, 'reason'=>$validated['account_usable'] ? '' : 'Character currency: requires a selected character and cannot be used by account-only shops or Community Rewards.']);
                    break;
                } catch (DomainException $error) { $reason = $error->getMessage(); }
            }
            if (!isset($result[$key])) $result[$key] = array_merge($first, ['detected'=>false, 'valid'=>false, 'existing_id'=>null, 'reference'=>null, 'account_usable'=>$first['config_user_col_id'] !== 'character', 'reason'=>$reason]);
        }
        return $result;
    }

    /** The review plan performs no writes. Existing definitions retain all saved fields. */
    public function plan(array $selected): array
    {
        $entries = [];
        $destinations = [];
        foreach ($selected as $key=>$mapping) {
            if (!in_array($key, self::KEYS, true) || !is_array($mapping)) throw new DomainException('Unknown setup currency.');
            $validated = $this->validate($mapping);
            if ($key === 'points' && !$validated['account_usable']) throw new DomainException('Community Points requires an account currency.');
            $fingerprint = $this->fingerprint($validated);
            $existing = $this->matching($validated);
            if (array_key_exists($fingerprint, $destinations) && (!$existing || $destinations[$fingerprint] !== (int)$existing['config_id'])) throw new DomainException('Two new presets use the same balance. Register a single definition first, then select its saved reference.');
            $destinations[$fingerprint] = $existing ? (int)$existing['config_id'] : null;
            if (!empty($mapping['existing_id']) && (!$existing || (int)$mapping['existing_id'] !== (int)$existing['config_id'])) throw new DomainException('A saved currency destination cannot be changed during setup. Create a separate definition to protect existing purchases.');
            if ($existing) $validated = $this->validate($existing);
            $entries[$key] = ['operation'=>$existing ? 'preserve' : 'create', 'configuration'=>$validated, 'id'=>$existing ? (int)$existing['config_id'] : null, 'reference'=>$existing ? 'credit:'.(int)$existing['config_id'] : null];
        }
        return ['entries'=>$entries];
    }

    /** Registers selected definitions, skipping IDs reserved by unbound copied references. */
    public function register(array $selected, array $protectedReferences = []): array
    {
        $this->plan($selected);
        if (!$selected) return ['references'=>[], 'created'=>[], 'preserved'=>[]];
        $apply = function () use ($selected, $protectedReferences): array {
            $logical = (!empty($this->settings['SQL_USE_3_DB']) || !empty($this->settings['SQL_USE_WEB_DB'])) ? 'ZendaWeb' : 'Me_MuOnline';
            if (!$this->columns($logical, $this->mapping('ZendaWeb_CREDITS_CONFIG', 'ZendaWeb_CREDITS_CONFIG'))) throw new DomainException('Install the Credits Configurations schema before registering currencies.');
            $this->catalog(true);
            $plan = $this->plan($selected);
            $result = ['references'=>[], 'created'=>[], 'preserved'=>[]];
            foreach ($plan['entries'] as $key=>$entry) {
                $row = $entry['configuration'];
                if ($entry['operation'] === 'create') {
                    for ($attempt = 0; $attempt <= count($protectedReferences); $attempt++) {
                        $this->database->executeOrFail('INSERT INTO '.$this->configTable().' ('.implode(',', self::FIELDS).') VALUES (?,?,?,?,?,?,?,?)', array_map(static function (string $field) use ($row) { return $row[$field]; }, self::FIELDS));
                        $this->catalog(true);
                        $saved = $this->matching($row);
                        if (!$saved) throw new RuntimeException('Could not confirm the registered currency definition.');
                        $id = (int)$saved['config_id'];
                        if (!isset($protectedReferences['credit:'.$id])) break;
                        // This row was inserted by this transaction. SQL Server's
                        // identity counter advances after deletion, leaving copied
                        // references unavailable instead of targeting another balance.
                        if ($this->database->executeOrFail('DELETE FROM '.$this->configTable().' WHERE config_id = ?', [$id]) !== 1) throw new RuntimeException('Could not skip a reserved currency ID. No currency definitions were saved.');
                        $this->definitions = null;
                    }
                    if (isset($protectedReferences['credit:'.$id])) throw new RuntimeException('Could not allocate an unused currency ID. No currency definitions were saved.');
                    $result['created'][$key] = $id;
                } else {
                    $id = $entry['id'];
                    $result['preserved'][$key] = $id;
                }
                $reference = 'credit:'.$id;
                $result['references'][$key] = $reference;
            }
            return $result;
        };
        try {
            if (isset($this->database->db) && $this->database->db->inTransaction()) return $apply();
            return $this->database->transaction($apply);
        } finally { $this->definitions = null; }
    }

    /** Future configuration rows only. These references carry no historical destination evidence. */
    public function bindingRows(): array
    {
        $rows = [];
        foreach (['vipshop'=>['coins', $this->shop], 'voteshop'=>['coin_rewards', $this->community]] as $scope=>$source) {
            $packs = $source[1][$source[0]] ?? [];
            if (!is_array($packs)) throw new DomainException('The saved storefront or reward package list is invalid.');
            foreach ($packs as $index=>$pack) {
                if (!is_array($pack)) throw new DomainException('A saved storefront or reward package is invalid.');
                $label = $pack['name'] ?? $pack['code'] ?? ('Package '.((string)$index));
                if (!is_string($label) || trim($label) === '') $label = 'Package '.((string)$index);
                $rows[] = ['scope'=>$scope, 'index'=>$index,
                    'title'=>($scope === 'vipshop' ? 'VIP Store: ' : 'Community reward: ').$label,
                    'current_reference'=>is_string($pack['credit_type'] ?? null) ? $pack['credit_type'] : '',
                    'reference_valid_type'=>is_string($pack['credit_type'] ?? null)];
            }
        }
        $reference = $this->community['points_credit_config'] ?? '';
        $rows[] = ['scope'=>'points', 'index'=>null, 'title'=>'Community Points earning and spending',
            'current_reference'=>is_string($reference) ? $reference : '', 'reference_valid_type'=>is_string($reference)];
        return $rows;
    }

    /** Read this before register(): newly allocated IDs must not validate old deployment refs. */
    public function referenceStatus(): array
    {
        $rows = $this->bindingRows();
        $catalog = []; $catalogAvailable = true;
        try { $catalog = $this->catalog(); }
        catch (Throwable $error) { $catalogAvailable = false; }
        foreach ($rows as &$row) {
            $row += ['available'=>false, 'account_usable'=>false, 'mapping'=>null, 'resolved_reference'=>null,
                'status'=>'missing', 'reason'=>'The saved currency reference is unavailable in the selected database.'];
            if (!$row['reference_valid_type']) {
                $row['status'] = 'invalid'; $row['reason'] = 'The saved currency reference must be text.';
                continue;
            }
            $reference = trim($row['current_reference']);
            if ($row['scope'] !== 'points' && $reference !== $row['current_reference']) {
                $row['status'] = 'invalid'; $row['reason'] = 'A package currency reference contains extra whitespace.';
                continue;
            }
            $definition = null; $legacy = false;
            try {
                if ($row['scope'] === 'points' && $reference === '') {
                    $definition = $this->candidate('Community Points', 'Me_MuOnline', $this->mapping('ZendaWeb_VOTESHOP_POINTS', 'ZendaWeb_VOTESHOP_POINTS'), 'points', 'user_id', 'userid', 0);
                    $legacy = true;
                } elseif (preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D', $reference, $match)) {
                    $id = filter_var($match[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);
                    if ($id !== false && isset($catalog[$id])) {
                        $definition = $catalog[$id];
                        $row['resolved_reference'] = 'credit:'.$id;
                    }
                } elseif ($row['scope'] !== 'points' && in_array($reference, ['wcoinc','wcoinp','goblinpoint','ruud'], true)) {
                    $defaults = ['wcoinc'=>'WCoinC','wcoinp'=>'WCoinP','goblinpoint'=>'GoblinPoint','ruud'=>'Ruud'];
                    $desired = $this->candidate($defaults[$reference], 'MuOnline', (string)($this->shop['cashshop_table'] ?? 'CashShopData'), (string)($this->shop['cashshop_coin_col_'.$reference] ?? $defaults[$reference]), (string)($this->shop['cashshop_id_col'] ?? 'AccountID'));
                    $fingerprint = $this->fingerprint($desired); $matches = [];
                    foreach ($catalog as $saved) {
                        try { if ($this->fingerprint($saved) === $fingerprint) $matches[] = $saved; }
                        catch (DomainException $ignored) { /* Preserve unrelated broken definitions. */ }
                    }
                    if (count($matches) > 1) throw new DomainException('Multiple configured currencies match this legacy balance. Review them in AdminCP.');
                    $definition = $matches[0] ?? null;
                    if ($definition !== null) $row['resolved_reference'] = 'credit:'.(int)$definition['config_id'];
                    $legacy = true;
                } else {
                    $row['status'] = 'invalid'; $row['reason'] = 'The saved currency reference has an unsupported format.';
                    continue;
                }
                if ($definition === null) {
                    if (!$catalogAvailable) $row['reason'] = 'Credits Configurations metadata could not be inspected.';
                    continue;
                }
                $validated = $this->validate($definition);
                $row['available'] = true; $row['account_usable'] = $validated['account_usable'];
                $row['mapping'] = array_intersect_key($validated, array_flip(['config_database','config_table','config_credits_col','config_user_col','config_user_col_id']));
                $row['status'] = $row['account_usable'] ? ($legacy ? 'legacy' : 'ready') : 'incompatible';
                $row['reason'] = $row['account_usable'] ? 'Destination metadata is compatible; database IDs still require review when changing databases.' : 'Storefront and Community Rewards require an account currency.';
            } catch (DomainException $error) {
                $row['status'] = 'incompatible'; $row['reason'] = $error->getMessage();
            } catch (Throwable $error) {
                $row['status'] = 'unavailable'; $row['reason'] = 'Could not validate currency metadata. Check database permissions and mappings.';
            }
        }
        unset($row);
        return $rows;
    }

    /** Validate explicit future bindings before definitions, config, or credentials are written. */
    public function validateBindings(array $selected, array $bindings): array
    {
        $plan = $this->plan($selected);
        $normalized = [];
        $choose = static function ($preset) use ($plan): ?string {
            if ($preset === '') return null;
            if (!is_string($preset) || !isset($plan['entries'][$preset])) throw new DomainException('Choose a selected setup currency for each future binding.');
            if (empty($plan['entries'][$preset]['configuration']['account_usable'])) throw new DomainException('Storefront and Community Rewards bindings require an account currency.');
            return $preset;
        };
        foreach ($bindings as $scope=>$values) {
            if ($scope === 'points') {
                $preset = $choose($values);
                if ($preset !== null) $normalized['points'] = $preset;
                continue;
            }
            if (!in_array($scope, ['vipshop','voteshop'], true) || !is_array($values)) throw new DomainException('An unknown future currency binding was submitted.');
            $packs = $scope === 'vipshop' ? ($this->shop['coins'] ?? []) : ($this->community['coin_rewards'] ?? []);
            if (!is_array($packs)) throw new DomainException('The saved package list is invalid.');
            foreach ($values as $index=>$preset) {
                if (!array_key_exists($index, $packs) || !is_array($packs[$index])) throw new DomainException('A future currency binding refers to an unknown package.');
                $chosen = $choose($preset);
                if ($chosen !== null) $normalized[$scope][$index] = $chosen;
            }
        }
        return $normalized;
    }

    /** Missing defaults plus explicitly chosen future bindings; saved history never changes. */
    public function configurationPatches(array $references, array $bindings = []): array
    {
        if (isset($references['references']) && is_array($references['references'])) $references = $references['references'];
        $patches = ['vipshop'=>[], 'voteshop'=>[]];
        if (!$references) {
            $this->validateBindings([], $bindings);
            return $patches;
        }
        $catalog = $this->catalog();
        foreach ($references as $key=>$reference) {
            if (!in_array($key, self::KEYS, true) || !is_string($reference) || !preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D', $reference, $match) || !isset($catalog[(int)$match[1]])) throw new DomainException('A setup currency reference is unavailable.');
            $row = $this->validate($catalog[(int)$match[1]]);
            if ($key === 'points') {
                if (!$row['account_usable']) throw new DomainException('Community Rewards require an account currency.');
                if (!isset($this->community['points_credit_config']) || trim((string)$this->community['points_credit_config']) === '') $patches['voteshop']['points_credit_config'] = $reference;
                if (!isset($this->community['points_name']) || trim((string)$this->community['points_name']) === '') $patches['voteshop']['points_name'] = $row['config_title'];
            } elseif ($row['config_database'] === 'MuOnline' && $row['config_user_col_id'] === 'username') {
                $table = $this->shop['cashshop_table'] ?? $patches['vipshop']['cashshop_table'] ?? $row['config_table'];
                $owner = $this->shop['cashshop_id_col'] ?? $patches['vipshop']['cashshop_id_col'] ?? $row['config_user_col'];
                if (strcasecmp(implode('.', self::tableParts((string)$table)), implode('.', self::tableParts($row['config_table']))) !== 0 || strcasecmp((string)$owner, $row['config_user_col']) !== 0) continue;
                foreach (['cashshop_table'=>$row['config_table'], 'cashshop_id_col'=>$row['config_user_col'], 'cashshop_coin_col_'.$key=>$row['config_credits_col']] as $field=>$value) if (!array_key_exists($field, $this->shop)) $patches['vipshop'][$field] = $value;
            }
        }
        $selected = [];
        foreach ($references as $key=>$reference) {
            preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D', $reference, $match);
            $selected[$key] = $catalog[(int)$match[1]];
        }
        $bindings = $this->validateBindings($selected, $bindings);
        foreach (['vipshop'=>'coins', 'voteshop'=>'coin_rewards'] as $scope=>$field) {
            if (empty($bindings[$scope])) continue;
            $packs = $scope === 'vipshop' ? $this->shop[$field] : $this->community[$field];
            foreach ($bindings[$scope] as $index=>$preset) $packs[$index]['credit_type'] = $references[$preset];
            $patches[$scope][$field] = $packs;
        }
        if (isset($bindings['points'])) $patches['voteshop']['points_credit_config'] = $references[$bindings['points']];
        return $patches;
    }
}
