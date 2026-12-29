<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

/** Shared physical VIP mapping. Existing installations retain their store mapping until saved. */
final class VipConfiguration
{
    public static function resolve(array $shop, ?array $settings = null): array
    {
        if($settings===null)$settings=defined('__PATH_CONFIGS__')
            ?(new \WebEngine\Backend\Config\Repository(__PATH_CONFIGS__))->json('vip',[]):[];
        $defaults=['vip_database'=>'MuOnline','vip_table'=>'MEMB_INFO','vip_id_col'=>'memb___id',
            'vip_level_col'=>'AccountLevel','vip_expire_col'=>'AccountExpireDate','vip_user_id'=>'username'];
        $mapping=array_replace($defaults,array_intersect_key($shop,$defaults),array_intersect_key($settings,$defaults));
        if(!in_array($mapping['vip_database'],['MuOnline','Me_MuOnline'],true))throw new \DomainException('Choose a VIP database.');
        if(!in_array($mapping['vip_user_id'],['username','userid'],true))throw new \DomainException('Choose a VIP account identifier.');
        self::tableParts($mapping['vip_table']);
        foreach(['vip_id_col','vip_level_col','vip_expire_col'] as $key)self::identifier($mapping[$key]);
        if(count(array_unique(array_map('strtolower',[$mapping['vip_id_col'],$mapping['vip_level_col'],$mapping['vip_expire_col']])))!==3)
            throw new \DomainException('Account, level and expiration columns must be different.');
        return $mapping;
    }
    public static function identifier(string $value): string
    {
        if(!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D',$value))throw new \DomainException('Invalid VIP database identifier.');
        return '['.$value.']';
    }
    public static function tableParts(string $value): array
    {
        $parts=explode('.',$value);if(count($parts)===1)array_unshift($parts,'dbo');
        if(count($parts)!==2)throw new \DomainException('Use a table name, optionally preceded by its schema.');
        foreach($parts as $part)self::identifier($part);
        return $parts;
    }
    public static function accountColumn(array $mapping): string
    {
        $constant=$mapping['vip_user_id']==='userid'?'_CLMN_MEMBID_':'_CLMN_USERNM_';
        return defined($constant)?(string)constant($constant):($mapping['vip_user_id']==='userid'?'memb_guid':'memb___id');
    }

    /**
     * Resolve account column with fallback when numeric guid is absent (e.g. Kayito97k).
     */
    public static function safeAccountColumn(array $mapping, ?array $availableColumns = null): string
    {
        if ($mapping['vip_user_id'] !== 'userid') {
            return defined('_CLMN_USERNM_') ? (string)constant('_CLMN_USERNM_') : 'memb___id';
        }

        $col = self::accountColumn($mapping);
        if ($availableColumns !== null) {
            $lower = self::columnNames($availableColumns);
            if (!isset($lower[strtolower($col)])) {
                // Guid column missing; fall back to username
                return defined('_CLMN_USERNM_') ? (string)constant('_CLMN_USERNM_') : 'memb___id';
            }
        }
        return $col;
    }

    /**
     * Check whether the columns required for native VIP exist in a column list.
     *
     * @param array<string, mixed> $mapping
     * @param array<int|string, string|mixed> $availableColumns
     * @return bool
     */
    public static function isVipSupported(array $mapping, array $availableColumns): bool
    {
        $lower = self::columnNames($availableColumns);

        $level = strtolower((string)($mapping['vip_level_col'] ?? 'accountlevel'));
        $expire = strtolower((string)($mapping['vip_expire_col'] ?? 'accountexpiredate'));

        return isset($lower[$level], $lower[$expire]);
    }

    /** Accept both column-name lists and keyed metadata maps without coercing metadata. */
    private static function columnNames(array $availableColumns): array
    {
        $lower = [];
        foreach ($availableColumns as $k => $v) {
            $name = is_string($v) ? $v : (is_string($k) ? $k : '');
            if ($name !== '') {
                $lower[strtolower($name)] = true;
            }
        }

        return $lower;
    }

    /**
     * Probe database via lightweight schema query to verify if VIP columns exist.
     *
     * @param object $db Database connection with fetchOneOrFail or query method
     * @param array<string, mixed> $mapping
     * @return bool
     */
    public static function probeVipCapability($db, array $mapping): bool
    {
        try {
            foreach (['vip_table', 'vip_level_col', 'vip_expire_col'] as $key) {
                if (!isset($mapping[$key]) || !is_string($mapping[$key])) return false;
            }
            $parts = self::tableParts($mapping['vip_table']);
            $schemaTable = $parts[0] . '.' . $parts[1];
            $levelCol = $mapping['vip_level_col'];
            $expireCol = $mapping['vip_expire_col'];
            // Both adapters require validated identifiers, including the legacy
            // path which embeds these names as COL_LENGTH string arguments.
            self::identifier($levelCol);
            self::identifier($expireCol);

            $sql = "SELECT COL_LENGTH(?, ?) AS lvl_len, COL_LENGTH(?, ?) AS exp_len";
            $row = null;
            if (method_exists($db, 'fetchOneOrFail')) {
                $row = $db->fetchOneOrFail($sql, [$schemaTable, $levelCol, $schemaTable, $expireCol]);
            } elseif (method_exists($db, 'query_fetch_single')) {
                $row = $db->query_fetch_single("SELECT COL_LENGTH('".$schemaTable."', '".$levelCol."') AS lvl_len, COL_LENGTH('".$schemaTable."', '".$expireCol."') AS exp_len");
            }

            if (!is_array($row) || !isset($row['lvl_len'], $row['exp_len'])) {
                return false;
            }
            return (int)$row['lvl_len'] > 0 && (int)$row['exp_len'] > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
