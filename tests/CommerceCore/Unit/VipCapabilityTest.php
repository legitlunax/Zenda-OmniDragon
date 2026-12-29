<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\VipConfiguration;

/**
 * Unit tests for VipConfiguration capability probing and safe account column fallback
 * across databases with and without native VIP columns or memb_guid.
 */
return static function(callable $check, callable $throws): void {
    $standardMapping = VipConfiguration::resolve([
        'vip_database' => 'MuOnline',
        'vip_table' => 'MEMB_INFO',
        'vip_id_col' => 'memb___id',
        'vip_level_col' => 'AccountLevel',
        'vip_expire_col' => 'AccountExpireDate',
        'vip_user_id' => 'username',
    ]);

    // 1. isVipSupported checks
    $modernCols = ['memb___id', 'memb__pwd', 'AccountLevel', 'AccountExpireDate', 'memb_guid'];
    $check(VipConfiguration::isVipSupported($standardMapping, $modernCols), 'isVipSupported returns true when AccountLevel and AccountExpireDate are present');

    $mixedCaseCols = ['MEMB___ID', 'MEMB__PWD', 'accountlevel', 'accountEXPIREdate'];
    $check(VipConfiguration::isVipSupported($standardMapping, $mixedCaseCols), 'isVipSupported is case-insensitive');

    $darksTeamCols = ['memb___id', 'memb__pwd', 'memb_guid', 'sno__numb', 'mail_addr'];
    $check(!VipConfiguration::isVipSupported($standardMapping, $darksTeamCols), 'isVipSupported returns false when native VIP columns are missing (DarksTeam)');

    $partialCols = ['memb___id', 'AccountLevel'];
    $check(!VipConfiguration::isVipSupported($standardMapping, $partialCols), 'isVipSupported returns false when expire column is missing');

    // 2. safeAccountColumn checks
    $usernameMapping = array_merge($standardMapping, ['vip_user_id' => 'username']);
    $check(VipConfiguration::safeAccountColumn($usernameMapping, $modernCols) === 'memb___id', 'safeAccountColumn returns memb___id for username mode');

    $useridMapping = array_merge($standardMapping, ['vip_user_id' => 'userid']);
    $check(VipConfiguration::safeAccountColumn($useridMapping, $modernCols) === 'memb_guid', 'safeAccountColumn returns memb_guid when present in columns');

    // Kayito97k: lacks memb_guid
    $kayitoCols = ['memb___id', 'memb__pwd', 'mail_addr', 'AccountLevel', 'AccountExpireDate'];
    $check(VipConfiguration::safeAccountColumn($useridMapping, $kayitoCols) === 'memb___id', 'safeAccountColumn falls back to memb___id when memb_guid is missing');

    // 3. probeVipCapability with mock DB
    $mockSuccessDb = new class {
        public function fetchOneOrFail(string $sql, array $params = []): array {
            return ['lvl_len' => 4, 'exp_len' => 16];
        }
    };
    $check(VipConfiguration::probeVipCapability($mockSuccessDb, $standardMapping), 'probeVipCapability returns true when COL_LENGTH returns positive length');

    $mockMissingDb = new class {
        public function fetchOneOrFail(string $sql, array $params = []): array {
            return ['lvl_len' => null, 'exp_len' => null];
        }
    };
    $check(!VipConfiguration::probeVipCapability($mockMissingDb, $standardMapping), 'probeVipCapability returns false when columns do not exist');

    $mockErrorDb = new class {
        public function fetchOneOrFail(string $sql, array $params = []): array {
            throw new \RuntimeException('DB offline');
        }
    };
    $check(!VipConfiguration::probeVipCapability($mockErrorDb, $standardMapping), 'probeVipCapability handles DB exceptions safely and returns false');

    $metadata = ['MEMB___ID' => ['type' => 'varchar'], 'MEMB_GUID' => ['type' => 'int'],
        'AccountLevel' => 4, 'AccountExpireDate' => 16];
    $check(VipConfiguration::safeAccountColumn($useridMapping, $metadata) === 'memb_guid', 'Keyed schema metadata retains the numeric account column');
    $check(VipConfiguration::isVipSupported($standardMapping, $metadata), 'VIP and account detection share keyed metadata semantics');
    $check(VipConfiguration::safeAccountColumn($useridMapping, [null, false, []]) === 'memb___id', 'Malformed metadata safely falls back to username');
    $check(!VipConfiguration::isVipSupported($standardMapping, []), 'Empty schema has no native VIP capability');

    // Collect warnings without throwing: catching ErrorException alone would hide
    // undefined array keys in the probe while production still emits a warning.
    $warnings = [];
    set_error_handler(static function($level, $message) use (&$warnings): bool {
        $warnings[] = $message;
        return true;
    });
    try {
        foreach ([[], ['lvl_len' => 4], ['exp_len' => 16], ['lvl_len' => null, 'exp_len' => 16],
            ['lvl_len' => 0, 'exp_len' => 16], ['lvl_len' => -1, 'exp_len' => 16]] as $row) {
            $db = new class($row) {
                private array $row;
                public function __construct(array $row) { $this->row = $row; }
                public function fetchOneOrFail(string $sql, array $params): array { return $this->row; }
            };
            $check(!VipConfiguration::probeVipCapability($db, $standardMapping), 'Incomplete or nonpositive schema lengths disable native VIP');
        }
        $check(!VipConfiguration::probeVipCapability($mockSuccessDb, []), 'Incomplete mapping fails closed before a query');
        $check(!VipConfiguration::probeVipCapability($mockSuccessDb, array_replace($standardMapping, ['vip_table' => []])), 'Non-string mapping fails closed');
    } finally {
        restore_error_handler();
    }
    $check($warnings === [], 'Malformed schema responses and mappings do not emit warnings');

    $legacyDb = new class {
        public array $queries = [];
        public function query_fetch_single(string $sql): array {
            $this->queries[] = $sql;
            return ['lvl_len' => '4', 'exp_len' => '16'];
        }
    };
    $check(VipConfiguration::probeVipCapability($legacyDb, $standardMapping), 'Legacy adapter still supports numeric string lengths');
    $check(strpos($legacyDb->queries[0], "COL_LENGTH('dbo.MEMB_INFO', 'AccountLevel')") !== false, 'Legacy query preserves schema-qualified table mapping');
    foreach (['vip_table', 'vip_level_col', 'vip_expire_col'] as $key) {
        $check(!VipConfiguration::probeVipCapability($legacyDb, array_replace($standardMapping, [$key => "invalid'name"])), 'Malformed ' . $key . ' is rejected before legacy query');
    }
    $check(count($legacyDb->queries) === 1, 'Invalid mappings never reach the legacy adapter');
    $check(!VipConfiguration::probeVipCapability(new stdClass(), $standardMapping), 'Unsupported database adapter fails closed');
};

