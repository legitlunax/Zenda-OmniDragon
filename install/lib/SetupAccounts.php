<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2).'/includes/backend/src/Game/PasswordCodec.php';
require_once __DIR__.'/SetupRuntime.php';

use WebEngine\Backend\Game\PasswordCodec;

/** Account recovery persistence only. The installer must authorize and CSRF-protect its caller. */
final class SetupAccounts
{
    private $db;
    private array $mapping;
    private array $settings;
    private PasswordCodec $codec;
    private bool $kayito;

    public function __construct($db, array $mapping, array $settings)
    {
        foreach (['fetchAllTypedOrFail', 'fetchOneTypedOrFail', 'executeTypedOrFail', 'transaction'] as $method) {
            if (!is_object($db) || !is_callable([$db, $method])) throw new InvalidArgumentException('A setup account database connection is required.');
        }
        foreach (['_TBL_MI_', '_CLMN_MEMBID_', '_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_BLOCCODE_', '_TBL_MS_', '_CLMN_MS_MEMBID_', '_CLMN_CONNSTAT_'] as $key) {
            self::identifier($mapping[$key] ?? null);
        }
        $this->db = $db;
        $this->mapping = $mapping;
        $this->settings = $settings;
        $this->codec = PasswordCodec::fromConfig($settings);
        $this->kayito = self::isKayito($settings);
    }

    /** Setup parses mappings without loading request-global game capabilities. */
    public static function isKayito(array $settings): bool
    {
        if (isset($settings['game_autodraft']['active'])) {
            try {
                return (\WebEngine\Backend\Game\AutoDraftRuntime::validate($settings['game_autodraft']['active'])['capabilities']['website_account_identity'] ?? false) === true;
            } catch (\Throwable $e) {
                return false;
            }
        }
        $id=$settings['server_files']??null;
        if(!is_string($id))return false;
        $record=$settings['server_modes']['profiles'][$id]??null;
        return (is_array($record)?($record['base']??null):$id)==='kayito97k';
    }

    /** Read trusted adapter literals and committed overrides; never execute a mapping file or use a pending draft. */
    public static function mappings(string $root, array $settings, array $registered): array
    {
        if (isset($settings['game_autodraft']['active'])) {
            try {
                $contract = \WebEngine\Backend\Game\AutoDraftRuntime::validate($settings['game_autodraft']['active']);
                if (hash_equals($contract['target'], \WebEngine\Backend\Game\AutoDraftRuntime::target(SetupRuntime::effective($settings)))) {
                    return $contract['mappings'];
                }
            } catch (\DomainException $e) {
                // Invalid or stale active draft in setup settings: fall through to discovery/profiles
            }
        }
        $id = $settings['server_files'] ?? null;
        if (!is_string($id) || !preg_match('/\A[a-z][a-z0-9-]{0,47}\z/D', $id)) throw new DomainException('Choose a deployed server mode.');
        $profiles = $settings['server_modes']['profiles'] ?? [];
        if (!is_array($profiles) || count($profiles) > 32) throw new DomainException('Invalid saved server mode profiles.');
        $base = $id;
        $overrides = [];
        if (array_key_exists($id, $profiles)) {
            $record = $profiles[$id];
            if (!is_array($record) || !is_string($record['base'] ?? null) || !isset($registered[$record['base']]) || !is_array($record['overrides'] ?? null) || !is_bool($record['activated'] ?? null)) throw new DomainException('Invalid saved server mode.');
            $base = $record['base'];
            if (isset($registered[$id]) && $base !== $id && !in_array($base, $registered[$id]['legacy_bases'] ?? [], true)) throw new DomainException('Invalid saved server mode base.');
            if (!isset($registered[$id]) && !$record['activated']) throw new DomainException('The selected custom server mode has not been activated.');
            $overrides = $record['overrides'];
        }
        if (!isset($registered[$base]) || !is_string($registered[$base]['file'] ?? null)) throw new DomainException('The selected server mode is not deployed.');
        $file = $registered[$base]['file'];
        if (!preg_match('/\A[A-Za-z0-9_.-]+\.php\z/D', $file)) throw new DomainException('Invalid deployed mapping file.');
        $directory = realpath(rtrim($root, '/\\').'/includes/config');
        $path = $directory === false ? false : realpath($directory.'/'.$file);
        if ($path === false || strcasecmp(dirname($path), $directory) !== 0 || !is_readable($path)) throw new DomainException('The deployed mapping file is unavailable.');
        $source = file_get_contents($path);
        if ($source === false) throw new DomainException('The deployed mapping file could not be read.');
        preg_match_all("/^\\s*webengine_define_game_mapping\\('(_(?:TBL|CLMN)_[A-Z0-9_]+)',\\s*'([A-Za-z_][A-Za-z0-9_]{0,127})'\\);\\s*$/m", $source, $matches, PREG_SET_ORDER);
        $mapping = []; $groups = []; $group = null;
        foreach ($matches as $match) {
            $key = $match[1]; $value = $match[2];
            if (isset($mapping[$key])) throw new DomainException('The deployed mapping contains duplicate fields.');
            $mapping[$key] = $value;
            if (strpos($key, '_TBL_') === 0) $group = $key;
            else {
                if ($group === null) throw new DomainException('The deployed mapping contains an ungrouped column.');
                $groups[$group][] = $key;
            }
        }
        if (!$mapping) throw new DomainException('The deployed mapping has no supported catalog.');
        foreach ($overrides as $key => $value) {
            if (!array_key_exists($key, $mapping)) throw new DomainException('Unknown committed database mapping.');
            self::identifier($value);
            $mapping[$key] = $value;
        }
        foreach ($groups as $keys) {
            $seen = [];
            foreach ($keys as $key) {
                $name = strtolower($mapping[$key]);
                if (isset($seen[$name])) throw new DomainException('Committed fields map to the same database column.');
                $seen[$name] = true;
            }
        }
        return $mapping;
    }

    /** Check whether an account exists in the account database. */
    public function exists(string $username): bool
    {
        $this->username($username);
        $rows = $this->db->fetchAllTypedOrFail('SELECT TOP 2 '.$this->column('_CLMN_MEMBID_').' AS setup_id, '.$this->column('_CLMN_USERNM_').' AS setup_username, '.$this->column('_CLMN_BLOCCODE_').' AS setup_blocked FROM '.$this->table('_TBL_MI_').' WHERE '.$this->column('_CLMN_USERNM_').' = '.$this->nameParameter(), [$username]);
        if (!is_array($rows) || count($rows) === 0) return false;
        if (count($rows) > 1) throw new DomainException('The administrator account must exist exactly once in the account database.');
        return true;
    }

    /** Canonical identity for a config-only owner grant; knowing the old password is not required. */
    public function find(string $username): array
    {
        $this->username($username);
        $account = $this->identity($this->db, $username, false);
        $account['online'] = $this->online($this->db, $account['username'], false);
        return $account;
    }

    /** Create a new unblocked game account for setup administrator access. */
    public function create(string $username, string $password, string $confirmation, ?string $email = null): array
    {
        $this->username($username);
        $this->validatePassword($password, $confirmation);
        if ($email !== null && $email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) throw new DomainException('Enter a valid email address.');
        }
        $this->assertPasswordStorage();
        return $this->db->transaction(function ($owner) use ($username, $password, $email): array {
            $existing = $owner->fetchAllTypedOrFail('SELECT TOP 2 '.$this->column('_CLMN_MEMBID_').' AS setup_id, '.$this->column('_CLMN_USERNM_').' AS setup_username, '.$this->column('_CLMN_BLOCCODE_').' AS setup_blocked FROM '.$this->table('_TBL_MI_').' WITH (UPDLOCK,HOLDLOCK) WHERE '.$this->column('_CLMN_USERNM_').' = '.$this->nameParameter(), [$username]);
            if (is_array($existing) && count($existing) > 0) throw new DomainException('An account with this username already exists.');
            $encoded = $this->codec->sqlValue($password, $username);
            $value = $this->kayito && $encoded['sql'] === '?' ? 'CAST(? AS varchar(8000))' : $encoded['sql'];
            $columns = [$this->column('_CLMN_USERNM_'), $this->column('_CLMN_PASSWD_'), $this->column('_CLMN_BLOCCODE_')];
            $placeholders = [$this->nameParameter(), $value, '0'];
            $params = array_merge([$username], $encoded['params']);
            if (isset($this->mapping['_CLMN_MEMBNAME_'])) {
                $columns[] = $this->column('_CLMN_MEMBNAME_');
                $placeholders[] = $this->nameParameter();
                $params[] = substr($username, 0, 10);
            }
            if (isset($this->mapping['_CLMN_SNONUMBER_'])) {
                $columns[] = $this->column('_CLMN_SNONUMBER_');
                $placeholders[] = '?';
                $params[] = '1111111111111';
            }
            if (isset($this->mapping['_CLMN_EMAIL_'])) {
                $columns[] = $this->column('_CLMN_EMAIL_');
                $placeholders[] = '?';
                $params[] = ($email !== null && $email !== '') ? $email : $username.'@localhost';
            }
            if (isset($this->mapping['_CLMN_CTLCODE_'])) {
                $columns[] = $this->column('_CLMN_CTLCODE_');
                $placeholders[] = '0';
            }
            $owner->executeTypedOrFail('INSERT INTO '.$this->table('_TBL_MI_').' ('.implode(', ', $columns).') VALUES ('.implode(', ', $placeholders).')', $params);
            $account = $this->identity($owner, $username, true);
            $this->assertPassword($owner, $account, $password);
            $account['online'] = false;
            return $account;
        });
    }

    public function verify(string $username, string $password): array
    {
        $this->password($password);
        $account = $this->find($username);
        $this->assertPasswordStorage();
        $this->assertPassword($this->db, $account, $password);
        return $account;
    }

    /** Only an explicitly selected reset writes a credential; balances, email and blocked status stay intact. */
    public function resetPassword(string $username, string $password, string $confirmation): array
    {
        $this->username($username);
        $this->validatePassword($password, $confirmation);
        $this->assertPasswordStorage();
        return $this->db->transaction(function ($owner) use ($username, $password): array {
            $account = $this->identity($owner, $username, true);
            if ($this->online($owner, $account['username'], true)) throw new DomainException('Disconnect this account from the game before resetting its password.');
            $encoded = $this->codec->sqlValue($password, $account['username']);
            $value=$this->kayito&&$encoded['sql']==='?'?'CAST(? AS varchar(8000))':$encoded['sql'];
            $owner->executeTypedOrFail('UPDATE '.$this->table('_TBL_MI_').' SET '.$this->column('_CLMN_PASSWD_').' = '.$value.' WHERE '.$this->column('_CLMN_MEMBID_').' = '.$this->idParameter().' AND '.$this->column('_CLMN_USERNM_').' = '.$this->nameParameter(), array_merge($encoded['params'], [$account['id'], $account['username']]));
            // Some MSSQL drivers/triggers return -1 for rowCount; verify the stored credential instead.
            $this->assertPassword($owner, $account, $password);
            $account['online'] = false;
            return $account;
        });
    }

    /** Validate a proposed final-step reset before any config or database mutation. */
    public function validatePassword(string $password, string $confirmation): void
    {
        $this->password($password);
        if (!hash_equals($password, $confirmation)) throw new DomainException('The new passwords do not match.');
    }

    /** Metadata-only policy adjustment; never infer hashing from column width. */
    public function compatiblePasswordLimits(bool $allowPendingIdentity = false): array
    {
        if ($this->codec->mode() !== 'none') return [];
        $accountTable = $allowPendingIdentity && $this->kayito && $this->mapping['_TBL_MI_'] === 'ZendaWeb_KAYITO_ACCOUNTS' ? 'MEMB_INFO' : $this->mapping['_TBL_MI_'];
        $column = $this->db->fetchOneTypedOrFail('SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['dbo', $accountTable, $this->mapping['_CLMN_PASSWD_']]);
        if (!is_array($column) || !in_array(strtolower((string)($column['DATA_TYPE'] ?? '')), ['char','varchar','nchar','nvarchar'], true) || !is_numeric($column['CHARACTER_MAXIMUM_LENGTH'] ?? null)) return [];
        $capacity = (int)$column['CHARACTER_MAXIMUM_LENGTH'];
        list($minimum, $maximum) = $this->limits('password');
        if ($capacity === -1 || $capacity >= $maximum || $capacity < 1) return [];
        if ($capacity < $minimum) throw new DomainException('The native password column capacity is '.$capacity.' characters, below the configured minimum of '.$minimum.'. Review the password limits in Advanced compatibility & account options.');
        return ['password_max_len'=>$capacity];
    }

    public function assertPasswordStorage(?string $accountTable=null): void
    {
        $accountTable=$accountTable??$this->mapping['_TBL_MI_'];self::identifier($accountTable);
        $column = $this->db->fetchOneTypedOrFail('SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['dbo', $accountTable, $this->mapping['_CLMN_PASSWD_']]);
        if (!is_array($column)) throw new DomainException('The configured password column is missing or not visible.');
        try { $this->codec->assertStorage($column, $this->limits('password')[1]); }
        catch (DomainException $error) {
            $type = strtolower((string)($column['DATA_TYPE'] ?? 'unknown'));
            $length = $column['CHARACTER_MAXIMUM_LENGTH'] ?? null;
            $shape = preg_match('/^[a-z]+$/D', $type) ? $type : 'unknown';
            if (is_numeric($length)) $shape .= '('.((int)$length === -1 ? 'max' : (string)(int)$length).')';
            throw new DomainException('Password storage mismatch: dbo.'.$accountTable.'.'.$this->mapping['_CLMN_PASSWD_'].' is '.$shape.'; selected format is '.$this->codec->mode().' with maximum input length '.$this->limits('password')[1].'. '.$error->getMessage().' Review Game password format and Maximum password length in Advanced compatibility & account options. The format must match your game server; setup does not convert passwords.');
        }
        if ($this->codec->mode() === 'wzmd5') {
            $function = $this->db->fetchOneTypedOrFail("SELECT CASE WHEN OBJECT_ID('dbo.fn_md5') IS NOT NULL AND OBJECTPROPERTY(OBJECT_ID('dbo.fn_md5'), 'IsScalarFunction') = 1 THEN 1 ELSE 0 END AS has_wzmd5", []);
            if (!is_array($function) || (int)($function['has_wzmd5'] ?? 0) !== 1) throw new DomainException('Webzen MD5 requires the game server dbo.fn_md5 scalar function in the account database.');
        }
    }

    /** Connection-step validation, including config-only recovery where no password will be written. */
    public function assertStorage(bool $allowPendingIdentity=false): void
    {
        $native=$allowPendingIdentity&&$this->kayito&&$this->mapping['_TBL_MI_']==='ZendaWeb_KAYITO_ACCOUNTS'&&$this->mapping['_CLMN_MEMBID_']==='memb_guid'&&$this->mapping['_CLMN_USERNM_']==='memb___id'&&$this->mapping['_CLMN_PASSWD_']==='memb__pwd'&&$this->mapping['_CLMN_BLOCCODE_']==='bloc_code';
        $accountTable=$native?'MEMB_INFO':$this->mapping['_TBL_MI_'];
        $rows = $this->db->fetchAllTypedOrFail('SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN (?, ?)', ['dbo', $accountTable, $this->mapping['_TBL_MS_']]);
        $columns = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['TABLE_NAME'] ?? null) || !is_string($row['COLUMN_NAME'] ?? null)) throw new DomainException('The configured account schema could not be verified.');
            $columns[strtolower($row['TABLE_NAME'])][strtolower($row['COLUMN_NAME'])] = $row;
        }
        foreach (['_TBL_MI_'=>($native?['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_BLOCCODE_']:['_CLMN_MEMBID_', '_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_BLOCCODE_']), '_TBL_MS_'=>['_CLMN_MS_MEMBID_', '_CLMN_CONNSTAT_']] as $table=>$keys) {
            $name=$table==='_TBL_MI_'?$accountTable:$this->mapping[$table];
            foreach ($keys as $key) if (!isset($columns[strtolower($name)][strtolower($this->mapping[$key])])) throw new DomainException('Required column dbo.'.$name.'.'.$this->mapping[$key].' is missing or not visible.'.($this->kayito?' Use the same native database for both connections and install the Kayito account addon in Website schemas.':''));
        }
        foreach (['_TBL_MI_'=>'_CLMN_USERNM_', '_TBL_MS_'=>'_CLMN_MS_MEMBID_'] as $table=>$key) {
            $column = $columns[strtolower($table==='_TBL_MI_'?$accountTable:$this->mapping[$table])][strtolower($this->mapping[$key])];
            $length = $column['CHARACTER_MAXIMUM_LENGTH'] ?? null;
            if (!in_array(strtolower((string)($column['DATA_TYPE'] ?? '')), ['char','varchar','nchar','nvarchar'], true) || !is_numeric($length) || ((int)$length !== -1 && (int)$length < $this->limits('username')[1])) throw new DomainException('The configured username limit does not match the account or online-status column.');
        }
        $this->assertPasswordStorage($accountTable);
    }

    private function identity($db, string $username, bool $lock): array
    {
        $rows = $db->fetchAllTypedOrFail('SELECT TOP 2 '.$this->column('_CLMN_MEMBID_').' AS setup_id, '.$this->column('_CLMN_USERNM_').' AS setup_username, '.$this->column('_CLMN_BLOCCODE_').' AS setup_blocked FROM '.$this->table('_TBL_MI_').($lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '').' WHERE '.$this->column('_CLMN_USERNM_').' = '.$this->nameParameter(), [$username]);
        if (!is_array($rows) || count($rows) !== 1) throw new DomainException('The administrator account must exist exactly once in the account database.');
        $row = $rows[0];
        if($this->kayito&&is_array($row)&&!isset($row['setup_id'])&&is_string($row['setup_username']??null)){
            $this->username($row['setup_username']);
            if((int)($row['setup_blocked']??0)!==0)throw new DomainException('This account is blocked. Select an active administrator account.');
            $identity=$db->fetchOneTypedOrFail('EXEC dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT @AccountID=?',[$row['setup_username']]);
            $row['setup_id']=$identity['memb_guid']??null;
            if(!is_scalar($row['setup_id'])||(float)$row['setup_id']>2147483647)throw new DomainException('The website account identity could not be verified. Install the Kayito account addon first.');
        }
        if (!is_array($row) || !isset($row['setup_id'], $row['setup_username']) || (!is_int($row['setup_id']) && !is_string($row['setup_id'])) || !preg_match('/\A[1-9][0-9]*\z/D', (string)$row['setup_id']) || !is_string($row['setup_username'])) throw new DomainException('The administrator account identity could not be verified.');
        $this->username($row['setup_username']);
        return ['id'=>$row['setup_id'], 'username'=>$row['setup_username'], 'blocked'=>(int)($row['setup_blocked'] ?? 0) !== 0];
    }

    private function online($db, string $username, bool $lock): bool
    {
        $rows = $db->fetchAllTypedOrFail('SELECT '.$this->column('_CLMN_CONNSTAT_').' AS setup_online FROM '.$this->table('_TBL_MS_').($lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '').' WHERE '.$this->column('_CLMN_MS_MEMBID_').' = '.$this->nameParameter(), [$username]);
        foreach ($rows as $row) if (!is_array($row) || !isset($row['setup_online']) || (!is_int($row['setup_online']) && !is_string($row['setup_online'])) || (string)$row['setup_online'] !== '0') return true;
        return false;
    }

    private function assertPassword($db, array $account, string $password): void
    {
        $comparison = $this->codec->sqlComparison($this->column('_CLMN_PASSWD_'), $password, $account['username'],$this->kayito);
        $rows = $db->fetchAllTypedOrFail('SELECT TOP 2 '.$this->column('_CLMN_MEMBID_').' AS setup_id FROM '.$this->table('_TBL_MI_').' WHERE '.$this->column('_CLMN_MEMBID_').' = '.$this->idParameter().' AND '.$this->column('_CLMN_USERNM_').' = '.$this->nameParameter().' AND '.$comparison['sql'], array_merge([$account['id'], $account['username']], $comparison['params']));
        if (!is_array($rows) || count($rows) !== 1 || (string)($rows[0]['setup_id'] ?? '') !== (string)$account['id']) throw new DomainException('The account password could not be verified.');
    }

    private static function identifier($value): string
    {
        if (!is_string($value) || !preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D', $value)) throw new DomainException('The account mapping must use simple database identifiers.');
        return '['.$value.']';
    }
    private function table(string $key): string { return '[dbo].'.self::identifier($this->mapping[$key]); }
    private function nameParameter(): string{return $this->kayito?'CAST(? AS varchar(10))':'?';}
    private function idParameter(): string{return $this->kayito?'CAST(CAST(? AS varchar(20)) AS int)':'?';}
    private function column(string $key): string { return self::identifier($this->mapping[$key]); }
    private function limits(string $kind): array
    {
        $minimum = $this->settings[$kind.'_min_len'] ?? 4;
        $maximum = $this->settings[$kind.'_max_len'] ?? 10;
        if ((!is_int($minimum) && !(is_string($minimum) && ctype_digit($minimum))) || (!is_int($maximum) && !(is_string($maximum) && ctype_digit($maximum))) || (int)$minimum < 1 || (int)$maximum < (int)$minimum || (int)$maximum > 128) throw new DomainException('The configured account length limits are invalid.');
        return [(int)$minimum, (int)$maximum];
    }
    private function username(string $username): void
    {
        [$minimum, $maximum] = $this->limits('username');
        if (strlen($username) < $minimum || strlen($username) > $maximum || !preg_match('/\A[a-zA-Z0-9]+\z/D', $username)) throw new DomainException('Enter an alphanumeric administrator account within the configured username limits.');
    }
    private function password(string $password): void
    {
        [$minimum, $maximum] = $this->limits('password');
        if (strlen($password) < $minimum || strlen($password) > $maximum || preg_match('/[\x00-\x1f\x7f]/', $password)) throw new DomainException('The password must meet the configured game account length limits and contain no control characters.');
    }
}
