<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Game\Schema;

/** Bounded, read-only searches across the configured game and account connections. */
final class PlayerDirectory implements PlayerDirectoryInterface
{
    private $gameDb;
    private $accountDb;
    private ?PlayerStorageInterface $storage;
    private const LIMIT = 50;

    public function __construct($gameDb, $accountDb, ?PlayerStorageInterface $storage = null)
    {
        foreach ([$gameDb, $accountDb] as $db) {
            if (!is_object($db) || (!method_exists($db, 'fetchAllOrFail') && !method_exists($db, 'query_fetch'))) {
                throw new \InvalidArgumentException('A database connection is required.');
            }
        }
        $this->gameDb = $gameDb;
        $this->accountDb = $accountDb;
        $this->storage = $storage;
    }

    private function storage(): ?PlayerStorageInterface
    {
        if ($this->storage !== null) {
            return $this->storage;
        }
        if (function_exists('backend')) {
            try {
                return backend()->omniversalSdk()->playerStorage();
            } catch (\Throwable $e) {}
        }
        return null;
    }

    /**
     * A required identifier of the authority in force.
     *
     * The authority in force owns the identifier. An activated draft that
     * does not review it refuses, because a search that states a fact it
     * cannot read must never name a guessed column. A legacy installation
     * keeps the profile identifier it always had.
     */
    private static function identifier(string $constant, string $fallback): string
    {
        $value = Schema::reviewed($constant, $fallback);
        if (!is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) {
            throw new \RuntimeException('The player database mapping is invalid.');
        }
        return '[' . $value . ']';
    }

    /**
     * An optional detail column of the authority in force.
     *
     * A detail the authority in force does not have is absent from the
     * result, so a deployment without it never reads a guessed column.
     */
    private static function optionalIdentifier(string $constant): ?string
    {
        $value = Schema::reviewedOptional($constant);
        if ($value === null) {
            return null;
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) {
            throw new \RuntimeException('The player database mapping is invalid.');
        }
        return '[' . $value . ']';
    }

    /**
     * The projection of one optional detail column.
     *
     * A detail the authority in force does not have is left out of the
     * result entirely, so a consumer reads it as absent and never as a
     * guessed value.
     */
    private static function detail(?string $column, string $source, string $alias): string
    {
        return $column === null ? '' : ',' . $source . $column . ' AS ' . $alias;
    }

    /**
     * A mapped table of the authority in force.
     *
     * The authority in force owns the identifier, so an activated draft
     * that does not review it refuses and a legacy installation keeps the
     * table its profile names.
     */
    private static function table(string $constant, string $fallback): string
    {
        return self::qualified(Schema::reviewed($constant, $fallback));
    }

    /**
     * A website table of the deployment.
     *
     * A website table is not a game mapping, so it keeps the name the
     * deployment publishes and never asks the draft for a review.
     */
    private static function websiteTable(string $constant, string $fallback): string
    {
        return self::qualified(defined($constant) ? constant($constant) : $fallback);
    }

    private static function qualified($value): string
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) {
            throw new \RuntimeException('The player database mapping is invalid.');
        }
        $prefix = '';
        if (preg_match('/^(?:ZendaWeb|WEBENGINE)_/i', $value) && function_exists('config')) {
            $use3 = \config('SQL_USE_3_DB', true) || \config('SQL_USE_WEB_DB', true);
            $db3 = (string)(\config('SQL_DB_3_NAME', true) ?? \config('SQL_DB_WEB_NAME', true) ?? '');
            if ($use3 && $db3 !== '') {
                $prefix = '[' . str_replace(']', ']]', $db3) . '].';
            }
        }
        return $prefix . 'dbo.[' . $value . ']';
    }

    private function rows($db, string $sql, array $params): array
    {
        try {
            $rows = method_exists($db, 'fetchAllOrFail') ? $db->fetchAllOrFail($sql, $params) : $db->query_fetch($sql, $params);
            if ($rows === false || ($rows !== null && !is_array($rows))) {
                throw new \RuntimeException('Database read failed.');
            }
            return $rows ?? [];
        } catch (\Throwable $error) {
            throw new \RuntimeException('Player search is unavailable. Please try again.', 0, $error);
        }
    }

    /**
     * Names are literal partial matches, including underscores. Empty name terms
     * browse the directory; an empty IP waits for a complete address. Page size is
     * fixed and one extra row tells the caller whether another page exists.
     */
    public function search(string $kind, string $term = '', int $page = 1): array
    {
        if (!in_array($kind, ['account', 'character', 'ip', 'online', 'bans', 'warehouse', 'inventory'], true)) {
            throw new \DomainException('Unknown player search.');
        }
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $term)) {
            throw new \DomainException('Invalid player search text.');
        }
        $term = trim($term);
        $page = max(1, min(10000, $page));
        $result = ['rows' => [], 'page' => $page, 'has_more' => false, 'term' => $term, 'limit' => self::LIMIT];
        if ($kind === 'warehouse') {
            if ($term !== '' && !preg_match('/^[A-Za-z0-9_ :,.-]{1,40}$/D', $term)) {
                throw new \DomainException('Use 1–40 letters, numbers or symbols for a warehouse search.');
            }
            return $this->searchWarehouse($term, $page);
        }
        if ($kind === 'inventory') {
            if ($term !== '' && !preg_match('/^[A-Za-z0-9_ :,.-]{1,40}$/D', $term)) {
                throw new \DomainException('Use 1–40 letters, numbers or symbols for an inventory search.');
            }
            return $this->searchInventory($term, $page);
        }
        if ($kind === 'ip') {
            if ($term === '') return $result;
            if (filter_var($term, FILTER_VALIDATE_IP) === false) {
                throw new \DomainException('Enter a complete, valid IPv4 or IPv6 address.');
            }
        } elseif ($term !== '' && !preg_match('/^[A-Za-z0-9_]{1,10}$/D', $term)) {
            throw new \DomainException('Use 1–10 letters, numbers or underscores for a player search.');
        }

        $params = [];
        $where = [];
        $account = self::identifier('_CLMN_USERNM_', 'memb___id');
        $id = self::identifier('_CLMN_MEMBID_', 'memb_guid');
        $accountTable = self::table('_TBL_MI_', 'MEMB_INFO');
        $hasGuid = true;
        if (function_exists('backend')) {
            try {
                if (backend()->has('universal_db')) {
                    $hasGuid = (bool)backend()->universalDb()->capabilities()->has('account_guid');
                }
            } catch (\Throwable $e) {}
        }
        $idExpr = $hasGuid ? 'a.' . $id . ' AS id' : '0 AS id';
        if ($kind === 'character') {
            // The character view states the name, the owning account, the
            // level and the class of every character it lists, so each one
            // is refused when the authority in force does not review it.
            $name = self::identifier('_CLMN_CHR_NAME_', 'Name');
            $owner = self::identifier('_CLMN_CHR_ACCID_', 'AccountID');
            $level = self::identifier('_CLMN_CHR_LVL_', 'cLevel');
            $class = self::identifier('_CLMN_CHR_CLASS_', 'Class');
            $fields = 'c.' . $name . ' AS name,c.' . $owner . ' AS account,c.' . $level . ' AS level,c.' . $class . ' AS class';
            $from = self::table('_TBL_CHR_', 'Character') . ' c';
            $order = 'c.' . $name . ',c.' . $owner;
            $searchColumn = 'c.' . $name;
            $db = $this->gameDb;
        } elseif ($kind === 'bans') {
            // The ban view states the current access of every banned
            // account, so the blocked state is refused without it.
            $blocked = self::identifier('_CLMN_BLOCCODE_', 'bloc_code');
            $fields = 'b.account_id,b.banned_by,b.ban_type,b.ban_date,b.ban_days,b.ban_reason,b.account_id AS account,' . $idExpr . ',a.' . $blocked . ' AS blocked,t.scheduled_until';
            $from = self::websiteTable('ZendaWeb_BAN_LOG', 'ZendaWeb_BAN_LOG') . ' b LEFT JOIN ' . $accountTable . ' a ON a.' . $account . '=b.account_id LEFT JOIN (SELECT account_id,MAX(CAST(ban_date AS BIGINT)+CAST(ban_days AS BIGINT)*86400) AS scheduled_until FROM ' . self::websiteTable('ZendaWeb_BANS', 'ZendaWeb_BANS') . ' GROUP BY account_id) t ON t.account_id=b.account_id';
            $order = 'b.ban_date DESC,b.account_id,b.banned_by,b.ban_type,b.ban_days';
            $searchColumn = 'b.account_id';
            $db = $this->accountDb;
        } else {
            // The account view states the blocked state of every account it
            // lists, so it is refused without it. The address is the
            // predicate of the address view and a detail everywhere else,
            // and the address and the server are details that may be
            // absent, so they are left out of the result when they are.
            $blocked = self::identifier('_CLMN_BLOCCODE_', 'bloc_code');
            $statusAccount = self::identifier('_CLMN_MS_MEMBID_', 'memb___id');
            $online = self::identifier('_CLMN_CONNSTAT_', 'ConnectStat');
            $ip = $kind === 'ip' ? self::identifier('_CLMN_MS_IP_', 'IP') : self::optionalIdentifier('_CLMN_MS_IP_');
            $server = self::optionalIdentifier('_CLMN_MS_GS_');
            $email = self::optionalIdentifier('_CLMN_EMAIL_');
            $fields = 'a.' . $account . ' AS account,' . $idExpr
                . self::detail($email, 'a.', 'email')
                . ',a.' . $blocked . ' AS blocked'
                . ',s.' . $online . ' AS online'
                . self::detail($ip, 's.', 'ip')
                . self::detail($server, 's.', 'server');
            $from = $accountTable . ' a LEFT JOIN ' . self::table('_TBL_MS_', 'MEMB_STAT') . ' s ON s.' . $statusAccount . '=a.' . $account;
            $order = $hasGuid ? ('a.' . $account . ',a.' . $id) : ('a.' . $account);
            $searchColumn = 'a.' . $account;
            $db = $this->accountDb;
            if ($kind === 'online') $where[] = 's.' . $online . '=1';
            if ($kind === 'ip') {
                // The legacy ODBC driver can infer a text parameter inside a
                // paged join. Its explicit scalar type preserves exact matching.
                $where[] = 's.' . $ip . '=CAST(? AS VARCHAR(45))';
                $params[] = $term;
            }
        }
        if ($kind !== 'ip' && $term !== '') {
            $where[] = $searchColumn . ' LIKE ?';
            $params[] = '%' . strtr($term, ['_' => '[_]']) . '%';
        }

        // ROW_NUMBER works on SQL Server 2005+, including installations without
        // OFFSET/FETCH. Paging values are clamped integers, never submitted SQL.
        $sql = 'SELECT TOP ' . (self::LIMIT + 1) . ' * FROM (SELECT ' . $fields . ',ROW_NUMBER() OVER (ORDER BY ' . $order . ') AS directory_row FROM ' . $from . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ') directory WHERE directory_row>' . (($page - 1) * self::LIMIT) . ' ORDER BY directory_row';
        $rows = $this->rows($db, $sql, $params);
        $result['has_more'] = count($rows) > self::LIMIT;
        $result['rows'] = array_slice($rows, 0, self::LIMIT);
        foreach ($result['rows'] as &$row) unset($row['directory_row']);
        unset($row);
        return $result;
    }

    private function searchWarehouse(string $term, int $page): array
    {
        $whDomain = [];
        if (function_exists('backend')) {
            try { $whDomain = (array)(backend()->universalDb()->mapping()['domains']['warehouse'] ?? []); } catch (\Throwable $e) {}
        }
        $table = self::qualified((string)($whDomain['table'] ?? 'Warehouse'));
        $accCol = '[' . (string)($whDomain['columns']['account_id']['column'] ?? 'AccountID') . ']';
        $itemsCol = '[' . (string)($whDomain['columns']['items']['column'] ?? 'Items') . ']';

        $where = $itemsCol . ' IS NOT NULL AND DATALENGTH(' . $itemsCol . ') > 0';
        $params = [];
        $sql = 'SELECT TOP 250 ' . $accCol . ' AS account, ' . $itemsCol . ' AS items FROM ' . $table . ' WHERE ' . $where . ' ORDER BY ' . $accCol . ' ASC';
        $rows = $this->rows($this->gameDb, $sql, $params);

        $allMatches = [];
        foreach ($rows as $r) {
            $acc = (string)$r['account'];
            $raw = $r['items'];
            $items = $this->extractItems('warehouse', $raw, $acc, '', 0);
            foreach ($items as $slot => $it) {
                if ($this->matchItem($it, $term, $acc)) {
                    $allMatches[] = [
                        'account' => $acc,
                        'item_name' => $it['name'],
                        'slot' => $slot,
                        'level' => $it['level'] ?? 0,
                        'container' => 'warehouse',
                        'vault' => 0,
                        'group' => $it['group'] ?? 0,
                        'index' => $it['index'] ?? 0,
                    ];
                }
            }
        }

        try {
            $extDomain = [];
            if (function_exists('backend')) {
                try { $extDomain = (array)(backend()->universalDb()->mapping()['domains']['ext_warehouse'] ?? []); } catch (\Throwable $e) {}
            }
            $extTable = self::qualified((string)($extDomain['table'] ?? 'ExtWarehouse'));
            $extAccCol = '[' . (string)($extDomain['columns']['account_id']['column'] ?? 'AccountID') . ']';
            $extItemsCol = '[' . (string)($extDomain['columns']['items']['column'] ?? 'Items') . ']';
            $extNumCol = '[' . (string)($extDomain['columns']['vault_number']['column'] ?? 'Number') . ']';
            $extSql = 'SELECT TOP 250 ' . $extAccCol . ' AS account, ' . $extItemsCol . ' AS items, ' . $extNumCol . ' AS number FROM ' . $extTable . ' WHERE ' . $extItemsCol . ' IS NOT NULL AND DATALENGTH(' . $extItemsCol . ') > 0 ORDER BY ' . $extAccCol . ' ASC';
            $extRows = $this->rows($this->gameDb, $extSql, []);
            foreach ($extRows as $r) {
                $acc = (string)$r['account'];
                $vault = max(1, (int)($r['number'] ?? 1));
                $raw = $r['items'];
                $items = $this->extractItems('ext_warehouse', $raw, $acc, '', $vault);
                foreach ($items as $slot => $it) {
                    if ($this->matchItem($it, $term, $acc)) {
                        $allMatches[] = [
                            'account' => $acc,
                            'item_name' => $it['name'],
                            'slot' => $slot,
                            'level' => $it['level'] ?? 0,
                            'container' => 'ext_warehouse',
                            'vault' => $vault,
                            'group' => $it['group'] ?? 0,
                            'index' => $it['index'] ?? 0,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {}

        $offset = ($page - 1) * self::LIMIT;
        return [
            'rows' => array_slice($allMatches, $offset, self::LIMIT),
            'page' => $page,
            'has_more' => count($allMatches) > ($offset + self::LIMIT),
            'term' => $term,
            'limit' => self::LIMIT,
        ];
    }

    private function searchInventory(string $term, int $page): array
    {
        $table = self::table('_TBL_CHR_', 'Character');
        $nameCol = self::identifier('_CLMN_CHR_NAME_', 'Name');
        $accCol = self::identifier('_CLMN_CHR_ACCID_', 'AccountID');
        $invCol = self::identifier('_CLMN_CHR_INV_', 'Inventory');

        $where = $invCol . ' IS NOT NULL AND DATALENGTH(' . $invCol . ') > 0';
        $params = [];
        $sql = 'SELECT TOP 250 ' . $accCol . ' AS account, ' . $nameCol . ' AS name, ' . $invCol . ' AS inventory FROM ' . $table . ' WHERE ' . $where . ' ORDER BY ' . $accCol . ' ASC, ' . $nameCol . ' ASC';
        $rows = $this->rows($this->gameDb, $sql, $params);

        $allMatches = [];
        foreach ($rows as $r) {
            $acc = (string)$r['account'];
            $charName = (string)$r['name'];
            $raw = $r['inventory'];
            $items = $this->extractItems('inventory', $raw, $acc, $charName, 1);
            foreach ($items as $slot => $it) {
                if ($this->matchItem($it, $term, $acc, $charName)) {
                    $allMatches[] = [
                        'account' => $acc,
                        'name' => $charName,
                        'item_name' => $it['name'],
                        'slot' => $slot,
                        'level' => $it['level'] ?? 0,
                        'container' => 'inventory',
                        'group' => $it['group'] ?? 0,
                        'index' => $it['index'] ?? 0,
                    ];
                }
            }
        }

        $offset = ($page - 1) * self::LIMIT;
        return [
            'rows' => array_slice($allMatches, $offset, self::LIMIT),
            'page' => $page,
            'has_more' => count($allMatches) > ($offset + self::LIMIT),
            'term' => $term,
            'limit' => self::LIMIT,
        ];
    }

    private function extractItems(string $container, $raw, string $account, string $character = '', int $vault = 1): array
    {
        if (is_resource($raw)) {
            $raw = stream_get_contents($raw);
        }
        $rawStr = (string)$raw;
        $storage = $this->storage();
        if ($storage !== null && $account !== '') {
            try {
                $data = $storage->read($container, $account, $character, $vault);
                if ($data !== null) {
                    $rawItems = $storage->items($data);
                    $result = [];
                    foreach ($rawItems as $slot => $it) {
                        $grp = (int)($it['group'] ?? 0);
                        $idx = (int)($it['index'] ?? 0);
                        $name = !empty($it['name']) ? (string)$it['name'] : self::resolveItemName($grp, $idx);
                        $result[$slot] = [
                            'slot' => (int)$slot,
                            'name' => $name,
                            'level' => (int)($it['level'] ?? 0),
                            'group' => $grp,
                            'index' => $idx,
                            'serial' => (string)($it['serial'] ?? ''),
                        ];
                    }
                    if (!empty($result) || $rawStr === '') {
                        return $result;
                    }
                }
            } catch (\Throwable $e) {}
        }
        if ($rawStr === '') {
            return [];
        }

        if (substr($rawStr, 0, 2) === '0x' || substr($rawStr, 0, 2) === '0X') {
            $rawStr = substr($rawStr, 2);
        }
        $isHex = ctype_xdigit($rawStr) && strlen($rawStr) % 2 === 0;
        $bytes = $isHex ? hex2bin($rawStr) : $rawStr;
        if ($bytes === false || strlen($bytes) < 10) {
            return [];
        }
        $len = strlen($bytes);
        $cellWidth = 16;
        if ($len % 25 === 0 && ($len === 6000 || $len === 5975 || $len === 3000 || $len === 1900)) {
            $cellWidth = 25;
        } elseif ($len % 10 === 0 && ($len === 1200 || $len === 760 || $len === 640 || $len % 16 !== 0)) {
            $cellWidth = 10;
        } elseif ($len === 2432 || $len === 3456 || $len === 3840) {
            $cellWidth = 32;
        } elseif ($len === 1216 || $len === 1728 || $len === 1920) {
            $cellWidth = 16;
        } elseif ($len % 32 === 0 && $len >= 3840) {
            $cellWidth = 32;
        } elseif ($len % 16 === 0) {
            $cellWidth = 16;
        } elseif ($len % 10 === 0) {
            $cellWidth = 10;
        }
        $slots = intdiv($len, $cellWidth);
        $result = [];
        for ($s = 0; $s < $slots; $s++) {
            $cell = substr($bytes, $s * $cellWidth, $cellWidth);
            if ($cell === str_repeat("\xFF", $cellWidth) || $cell === str_repeat("\x00", $cellWidth)) continue;
            $grp = 0; $idx = 0; $lvl = 0; $serial = '';
            if ($cellWidth >= 16) {
                $b0 = ord($cell[0]);
                $b1 = ord($cell[1]);
                $b7 = ord($cell[7] ?? "\x00");
                $b9 = ord($cell[9] ?? "\x00");
                $grp = ($b7 >> 4) & 0x0F;
                $idx = $b0 | (($b7 & 0x80) ? 256 : 0) | (($b9 & 0x01) ? 512 : 0);
                $lvl = ($b1 >> 3) & 0x0F;
                $serialVal = unpack('N', substr($cell, 3, 4))[1] ?? 0;
                $serial = $serialVal > 0 ? sprintf('%08X', $serialVal) : '';
            } elseif ($cellWidth === 10) {
                $b0 = ord($cell[0]);
                $b1 = ord($cell[1]);
                $b7 = ord($cell[7] ?? "\x00");
                $number = $b0 + (($b7 & 128) << 1);
                $grp = intdiv($number, 32);
                $idx = $number % 32;
                $lvl = ($b1 >> 3) & 15;
                $serialVal = unpack('N', substr($cell, 3, 4))[1] ?? 0;
                $serial = $serialVal > 0 ? sprintf('%08X', $serialVal) : '';
            }
            $result[$s] = [
                'slot' => $s,
                'name' => self::resolveItemName($grp, $idx),
                'level' => $lvl,
                'group' => $grp,
                'index' => $idx,
                'serial' => $serial,
            ];
        }
        return $result;
    }

    private function matchItem(array $item, string $term, string $account, string $character = ''): bool
    {
        if ($term === '') {
            return true;
        }
        $termLower = strtolower($term);
        $name = strtolower($item['name'] ?? '');
        if (strpos($name, $termLower) !== false) {
            return true;
        }
        $grp = (int)($item['group'] ?? -1);
        $idx = (int)($item['index'] ?? -1);
        if ($termLower === "$grp:$idx" || $termLower === "$grp,$idx" || $termLower === "$grp-$idx") {
            return true;
        }
        if (strpos(strtolower($account), $termLower) !== false) {
            return true;
        }
        if ($character !== '' && strpos(strtolower($character), $termLower) !== false) {
            return true;
        }
        $serial = (string)($item['serial'] ?? '');
        if ($serial !== '' && strpos(strtolower($serial), $termLower) !== false) {
            return true;
        }
        return false;
    }

    public static function resolveItemName(int $group, int $index): string
    {
        foreach (PlayerVisual::defaultCatalogItems($group) as $ci) {
            if ($ci['index'] === $index) {
                return $ci['name'];
            }
        }
        return 'Item (' . $group . ',' . $index . ')';
    }
}
