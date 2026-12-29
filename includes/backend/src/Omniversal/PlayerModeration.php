<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Game\Schema;

/** Account bans and website IP blocks use the account connection's transaction. */
final class PlayerModeration implements PlayerModerationInterface
{
    private $database;
    private $cacheRefresh;
    private $schedulerInvalidate;
    private $blockedIpCacheWriter;
    private string $gamePrefix = '';
    private string $webPrefix = '';
    private array $metadata = [];

    public function __construct($accountDb, ?callable $cacheRefresh = null, ?callable $schedulerInvalidate = null, ?callable $blockedIpCacheWriter = null)
    {
        $this->database = $accountDb;
        $this->cacheRefresh = $cacheRefresh;
        $this->schedulerInvalidate = $schedulerInvalidate;
        if ($cacheRefresh !== null && $blockedIpCacheWriter !== null) throw new \InvalidArgumentException('Choose one blocked IP cache refresh owner.');
        $this->blockedIpCacheWriter = $blockedIpCacheWriter;
        // The account connection can lock the game tables on the same SQL Server.
        if (function_exists('config') && \config('SQL_USE_2_DB', true)) {
            $this->gamePrefix = self::id((string)\config('SQL_DB_NAME', true)).'.';
        }
        $use3 = function_exists('config') && (\config('SQL_USE_3_DB', true) || \config('SQL_USE_WEB_DB', true));
        $db3 = function_exists('config') ? (string)(\config('SQL_DB_3_NAME', true) ?? \config('SQL_DB_WEB_NAME', true) ?? '') : '';
        if ($use3 && $db3 !== '') {
            $this->webPrefix = self::id($db3).'.';
        }
    }

    /**
     * One identifier of the authority in force.
     *
     * The authority in force owns the identifier. An activated draft that
     * does not review it refuses, because a moderation write must never
     * name a column the authority never reviewed, and the offline proof
     * must never join on a guessed key. A legacy installation keeps the
     * profile identifier it always had.
     */
    private static function constant(string $key, string $fallback): string
    { return Schema::reviewed($key, $fallback); }

    private static function id(string $value): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) throw new \DomainException('Invalid database identifier.');
        return '['.$value.']';
    }

    /**
     * A mapped table of the authority in force.
     *
     * The authority in force owns the identifier, so an activated draft
     * that does not review it refuses and a legacy installation keeps the
     * table its profile names.
     */
    private function table(string $constant, string $fallback, bool $game = false): string
    {
        $name = self::constant($constant, $fallback);
        $prefix = $game ? $this->gamePrefix : '';
        return $prefix.'dbo.'.self::id($name);
    }

    /**
     * A website table of the deployment.
     *
     * A website table is not a game mapping, so it keeps the name the
     * deployment publishes and never asks the draft for a review.
     */
    private function websiteTable(string $constant, string $fallback): string
    {
        $name = defined($constant) ? (string)constant($constant) : $fallback;
        $prefix = preg_match('/^(?:ZendaWeb|WEBENGINE)_/i', $name) ? $this->webPrefix : '';
        return $prefix.'dbo.'.self::id($name);
    }

    /**
     * Every identifier a ban or an unban names.
     *
     * They are resolved before the transaction opens, so an authority that
     * does not review one of them cannot leave a transaction open or reach
     * a mutation. The character identifiers are not among them: the
     * offline store check resolves them only when the deployment has the
     * tables that check reads.
     *
     * @return array<string,string>
     */
    private function moderationIdentifiers(): array
    {
        return [
            'account_table' => self::constant('_TBL_MI_', 'MEMB_INFO'),
            'username' => self::constant('_CLMN_USERNM_', 'memb___id'),
            'blocked' => self::constant('_CLMN_BLOCCODE_', 'bloc_code'),
            'status_table' => self::constant('_TBL_MS_', 'MEMB_STAT'),
            'online' => self::constant('_CLMN_CONNSTAT_', 'ConnectStat'),
            'status_account' => self::constant('_CLMN_MS_MEMBID_', 'memb___id'),
        ];
    }

    private function rows(string $sql, array $parameters = []): array
    {
        if (method_exists($this->database, 'fetchAllOrFail')) return $this->database->fetchAllOrFail($sql, $parameters);
        $statement = $this->statement($sql, $parameters);
        try {
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) throw new \RuntimeException('Could not read player moderation records.');
            return $rows;
        } finally { $statement->closeCursor(); }
    }

    private function one(string $sql, array $parameters = []): ?array
    {
        if (method_exists($this->database, 'fetchOneOrFail')) return $this->database->fetchOneOrFail($sql, $parameters);
        return $this->rows($sql, $parameters)[0] ?? null;
    }

    private function statement(string $sql, array $parameters)
    {
        $statement = $this->database->prepare($sql);
        if (!$statement || !$statement->execute($parameters)) throw new \RuntimeException('Player moderation database operation failed.');
        return $statement;
    }

    private function write(string $sql, array $parameters = []): void
    {
        if (method_exists($this->database, 'executeOrFail')) {
            $this->database->executeOrFail($sql, $parameters);
            return;
        }
        $statement = $this->statement($sql, $parameters);
        $statement->closeCursor();
    }

    private function transaction(callable $operation): void
    {
        if (method_exists($this->database, 'transaction')) {
            $this->database->transaction($operation);
            return;
        }
        if ($this->database->inTransaction()) throw new \LogicException('Player moderation cannot start inside another transaction.');
        if (!$this->database->beginTransaction()) throw new \RuntimeException('Could not start the player moderation transaction.');
        try {
            $operation();
            if (!$this->database->commit()) throw new \RuntimeException('Could not commit the player moderation transaction.');
        } catch (\Throwable $error) {
            if ($this->database->inTransaction()) $this->database->rollBack();
            throw $error;
        }
    }

    private static function accountName(string $account): string
    {
        $account = trim($account);
        if (!preg_match('/^[A-Za-z0-9_]{1,10}$/D', $account)) throw new \DomainException('Enter a valid account username.');
        return $account;
    }

    private static function staffName(string $staff): string
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,10}$/D', $staff)) throw new \DomainException('The staff account is invalid.');
        return $staff;
    }

    private function account(string $account, bool $lock = false): array
    {
        $row = $this->one('SELECT '.self::id(self::constant('_CLMN_USERNM_', 'memb___id')).' AS account,'.self::id(self::constant('_CLMN_BLOCCODE_', 'bloc_code')).' AS blocked FROM '.$this->table('_TBL_MI_', 'MEMB_INFO').($lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '').' WHERE '.self::id(self::constant('_CLMN_USERNM_', 'memb___id')).'=?', [$account]);
        if (!$row) throw new \DomainException('Account not found.');
        return $row;
    }

    private function columns(string $table): array
    {
        if (!isset($this->metadata[$table])) {
            $rows = $this->rows('SELECT COLUMN_NAME FROM '.$this->gamePrefix.'INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=?', ['dbo', $table]);
            $this->metadata[$table] = array_fill_keys(array_column($rows, 'COLUMN_NAME'), true);
        }
        return $this->metadata[$table];
    }

    private function offline(string $account): void
    {
        $status = $this->one('SELECT '.self::id(self::constant('_CLMN_CONNSTAT_', 'ConnectStat')).' AS online FROM '.$this->table('_TBL_MS_', 'MEMB_STAT').' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id(self::constant('_CLMN_MS_MEMBID_', 'memb___id')).'=?', [$account]);
        // A ban may only change a confirmed offline account; an online or unknown status is rejected.
        if (!$status || !isset($status['online']) || $status['online'] === null || (int)$status['online'] !== 0) throw new \DomainException('The account must be confirmed offline before changing a ban.');
        foreach (['CustomAttackOffline', 'CustomStoreOffline'] as $table) {
            if (!isset($this->columns($table)['Name'])) continue;
            $sql = 'SELECT TOP 1 o.[Name] FROM '.$this->gamePrefix.'dbo.'.self::id($table).' o WITH (UPDLOCK,HOLDLOCK) JOIN '.$this->table('_TBL_CHR_', 'Character', true).' c ON c.'.self::id(self::constant('_CLMN_CHR_NAME_', 'Name')).'=o.[Name] WHERE c.'.self::id(self::constant('_CLMN_CHR_ACCID_', 'AccountID')).'=?';
            if ($this->one($sql, [$account])) throw new \DomainException('Disable offline attack and offline stores on this account first.');
        }
    }

    private function scheduledBan(string $account, bool $lock = false): ?array
    {
        return $this->one('SELECT TOP 1 [account_id],[banned_by],[ban_date],[ban_days],[ban_reason] FROM '.$this->websiteTable('ZendaWeb_BANS', 'ZendaWeb_BANS').($lock ? ' WITH (UPDLOCK,HOLDLOCK)' : '').' WHERE [account_id]=? ORDER BY [ban_date] DESC', [$account]);
    }

    /** The scheduled record describes a temporary ban; history is retained after lifting it. */
    public function banState(string $account): array
    {
        $account = self::accountName($account);
        $state = $this->account($account);
        return ['blocked' => (int)$state['blocked'] !== 0, 'scheduled' => $this->scheduledBan($account)];
    }

    public function ban(string $account, int $days, string $reason, string $staff): void
    {
        $account = self::accountName($account);
        $staff = self::staffName($staff);
        $reason = trim($reason);
        if ($days < 0 || $days > 36500) throw new \DomainException('Choose 0 days for a permanent ban or 1–36500 days for a temporary ban.');
        if (!preg_match('//u', $reason) || preg_match('/[\x00-\x1f\x7f]/u', $reason) || mb_strlen($reason, 'UTF-8') > 100) throw new \DomainException('The ban reason must contain at most 100 characters without control characters.');
        $date = time();
        // The authority in force owns every identifier this operation names.
        // They are resolved before the transaction opens, so a refusal
        // cannot leave a transaction open or reach a mutation.
        $this->moderationIdentifiers();
        $this->transaction(function () use ($account, $days, $reason, $staff, $date): void {
            $state = $this->account($account, true);
            if ((int)$state['blocked'] !== 0) throw new \DomainException('This account is already blocked. Lift its current ban before applying a new one.');
            $this->offline($account);
            $bans = $this->websiteTable('ZendaWeb_BANS', 'ZendaWeb_BANS');
            // Remove stale timers before either kind of ban so an old task cannot undo it.
            $this->write('DELETE FROM '.$bans.' WHERE [account_id]=?', [$account]);
            if ($days > 0) {
                $this->ensureTimedBanTask();
                $this->write('INSERT INTO '.$bans.' ([account_id],[banned_by],[ban_date],[ban_days],[ban_reason]) VALUES (?,?,?,?,?)', [$account, $staff, $date, $days, $reason]);
            }
            $this->write('INSERT INTO '.$this->websiteTable('ZendaWeb_BAN_LOG', 'ZendaWeb_BAN_LOG').' ([account_id],[banned_by],[ban_type],[ban_date],[ban_days],[ban_reason]) VALUES (?,?,?,?,?,?)', [$account, $staff, $days > 0 ? 'temporal' : 'permanent', $date, $days, $reason]);
            $this->write('UPDATE '.$this->table('_TBL_MI_', 'MEMB_INFO').' SET '.self::id(self::constant('_CLMN_BLOCCODE_', 'bloc_code')).'=? WHERE '.self::id(self::constant('_CLMN_USERNM_', 'memb___id')).'=?', [1, $account]);
        });
        if ($days > 0 && $this->schedulerInvalidate !== null) ($this->schedulerInvalidate)();
    }

    public function unban(string $account, string $staff): void
    {
        $account = self::accountName($account);
        self::staffName($staff);
        // The authority in force owns every identifier this operation names.
        // They are resolved before the transaction opens, so a refusal
        // cannot leave a transaction open or reach a mutation.
        $this->moderationIdentifiers();
        $this->transaction(function () use ($account): void {
            $this->account($account, true);
            $this->offline($account);
            $this->write('DELETE FROM '.$this->websiteTable('ZendaWeb_BANS', 'ZendaWeb_BANS').' WHERE [account_id]=?', [$account]);
            $this->write('UPDATE '.$this->table('_TBL_MI_', 'MEMB_INFO').' SET '.self::id(self::constant('_CLMN_BLOCCODE_', 'bloc_code')).'=? WHERE '.self::id(self::constant('_CLMN_USERNM_', 'memb___id')).'=?', [0, $account]);
        });
    }

    private function ensureTimedBanTask(): void
    {
        $table = $this->websiteTable('ZendaWeb_CRON', 'ZendaWeb_CRON');
        // The legacy cron_file_run column is TEXT, so it needs a cast before comparison.
        $task = $this->one('SELECT TOP 1 [cron_id],[cron_status],[cron_run_time] FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE CAST([cron_file_run] AS VARCHAR(260))=? ORDER BY [cron_id]', ['temporal_bans.php']);
        if ($task) {
            if ((int)$task['cron_status'] !== 1 || (int)$task['cron_run_time'] < 60) {
                $this->write('UPDATE '.$table.' SET [cron_status]=?,[cron_run_time]=? WHERE [cron_id]=?', [1, max(60, (int)$task['cron_run_time']), (int)$task['cron_id']]);
            }
            return;
        }
        $path = defined('__PATH_CRON__') ? __PATH_CRON__.'temporal_bans.php' : dirname(__DIR__, 3).'/cron/temporal_bans.php';
        $digest = is_file($path) ? md5_file($path) : false;
        if ($digest === false) throw new \RuntimeException('The scheduled unban task is unavailable.');
        $this->write('INSERT INTO '.$table.' ([cron_name],[cron_description],[cron_file_run],[cron_run_time],[cron_status],[cron_protected],[cron_file_md5]) VALUES (?,?,?,?,?,?,?)', ['Ban System', 'Scheduled task to lift temporary bans', 'temporal_bans.php', 3600, 1, 1, $digest]);
    }

    private static function ip(string $ip): string
    {
        $ip = trim($ip);
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) throw new \DomainException('Enter a valid IPv4 or IPv6 address.');
        $packed = inet_pton($ip);
        if ($packed === false) throw new \DomainException('Enter a valid IPv4 or IPv6 address.');
        return (string)inet_ntop($packed);
    }

    public function blockIp(string $ip, string $staff): void
    {
        $ip = self::ip($ip);
        $staff = self::staffName($staff);
        $this->transaction(function () use ($ip, $staff): void {
            $table = $this->websiteTable('ZendaWeb_BLOCKED_IP', 'ZendaWeb_BLOCKED_IP');
            if ($this->one('SELECT TOP 1 [id] FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE [block_ip]=?', [$ip])) throw new \DomainException('This IP address is already blocked.');
            $this->write('INSERT INTO '.$table.' ([block_ip],[block_by],[block_date]) VALUES (?,?,?)', [$ip, $staff, time()]);
        });
        $this->refreshBlockedIps();
    }

    public function unblockIp(int $id, string $staff): void
    {
        if ($id < 1 || $id > 2147483647) throw new \DomainException('Select a valid blocked IP entry.');
        self::staffName($staff);
        $this->transaction(function () use ($id): void {
            $table = $this->websiteTable('ZendaWeb_BLOCKED_IP', 'ZendaWeb_BLOCKED_IP');
            if (!$this->one('SELECT [id] FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE [id]=?', [$id])) throw new \DomainException('This blocked IP entry no longer exists. Reload the list.');
            $this->write('DELETE FROM '.$table.' WHERE [id]=?', [$id]);
        });
        $this->refreshBlockedIps();
    }

    private function refreshBlockedIps(): void
    {
        if ($this->cacheRefresh === null && $this->blockedIpCacheWriter === null) return;
        try {
            if ($this->blockedIpCacheWriter !== null) {
                // Persisted rows, not submitted input, are the cache authority.
                // This read occurs after the mutation transaction commits.
                $rows = $this->rows('SELECT [block_ip] FROM '.$this->websiteTable('ZendaWeb_BLOCKED_IP', 'ZendaWeb_BLOCKED_IP').' ORDER BY [id]');
                if (($this->blockedIpCacheWriter)(array_column($rows, 'block_ip')) === false) throw new \RuntimeException('Cache refresh failed.');
            } elseif (($this->cacheRefresh)() === false) throw new \RuntimeException('Cache refresh failed.');
        } catch (\Throwable $error) {
            throw new \RuntimeException('The IP block change was saved, but the website IP cache could not be refreshed. Reload before retrying.', 0, $error);
        }
    }

    public function blockedIps(int $page = 1): array
    {
        if ($page < 1 || $page > 100000) throw new \DomainException('Select a valid IP block page.');
        $limit = 50;
        $offset = ($page - 1) * $limit;
        // Legacy ODBC infers CTE parameters as TEXT, which SQL Server cannot
        // compare/cast directly to BIGINT. These bounds are validated integers.
        $rows = $this->rows('WITH blocks AS (SELECT [id],[block_ip],[block_by],[block_date],ROW_NUMBER() OVER (ORDER BY [id] DESC) AS row_num FROM '.$this->websiteTable('ZendaWeb_BLOCKED_IP', 'ZendaWeb_BLOCKED_IP').') SELECT [id],[block_ip],[block_by],[block_date] FROM blocks WHERE row_num>'.$offset.' AND row_num<='.($offset + $limit + 1).' ORDER BY row_num');
        return ['rows' => array_slice($rows, 0, $limit), 'page' => $page, 'has_more' => count($rows) > $limit, 'limit' => $limit];
    }
}
