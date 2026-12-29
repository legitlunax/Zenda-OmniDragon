<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Currency vocabulary unification across SemanticMapper, SchemaAutoDetector,
 * and CommerceCandidate.
 *
 * Proves that:
 * 1. SemanticMapper::currencyVocabulary() defines the single canonical correspondence
 *    between discovery roles/constants and business currency codes (WCOIN, WCOIN_P,
 *    GOBLIN, RUUD, AT, ZEN, CHAR_ZEN, CREDITS).
 * 2. SemanticMapper::currenciesFromDraft() derives exact typed commerce currencies
 *    from a universal draft's table and column mappings.
 * 3. CommerceCandidate::fromDraft() derives currencies directly from the universal draft
 *    without requiring a profile preset or legacy settings seed.
 * 4. The derived currencies pass MappingValidator validation completely.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Database\Universal\SemanticMapper;
use WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Database\Universal\Commerce\MappingValidator;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
function curCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

try {
    // 1. Vocabulary completeness
    $vocab = SemanticMapper::currencyVocabulary();
    $expectedCodes = ['WCOIN', 'WCOIN_P', 'GOBLIN', 'RUUD', 'AT', 'ZEN', 'CHAR_ZEN', 'CREDITS'];
    foreach ($expectedCodes as $code) {
        curCheck(isset($vocab[$code]), 'Vocabulary defines ' . $code);
        curCheck($vocab[$code]['business_code'] === $code, $code . ' business_code matches key');
        curCheck(!empty($vocab[$code]['legacy_code']), $code . ' specifies legacy_code');
        curCheck(!empty($vocab[$code]['domain']), $code . ' specifies domain');
        curCheck(!empty($vocab[$code]['table_constant']), $code . ' specifies table_constant');
        curCheck(!empty($vocab[$code]['column_constant']), $code . ' specifies column_constant');
        curCheck(!empty($vocab[$code]['id_constant']), $code . ' specifies id_constant');
        curCheck(in_array($vocab[$code]['owner'], ['account', 'character'], true), $code . ' specifies valid owner');
    }

    // 2. Draft currency derivation
    $site = ['SQL_DB_NAME' => 'MuOnline', 'SQL_DB_2_NAME' => 'Me_MuOnline', 'SQL_USE_2_DB' => true];
    $tables = [
        '_TBL_MI_' => [
            'conn' => 'Me_MuOnline',
            'table' => 'MEMB_INFO',
            'columns' => [
                '_CLMN_USERNM_' => 'memb___id',
                '_CLMN_PASSWD_' => 'memb__pwd',
                '_CLMN_SNONUMBER_' => 'sno__numb',
                '_CLMN_BLOCCODE_' => 'bloc_code',
                '_CLMN_MEMBID_' => 'memb_guid',
            ],
        ],
        '_TBL_MS_' => [
            'conn' => 'Me_MuOnline',
            'table' => 'MEMB_STAT',
            'columns' => [
                '_CLMN_MS_MEMBID_' => 'memb___id',
                '_CLMN_CONNSTAT_' => 'ConnectStat',
            ],
        ],
        '_TBL_CHR_' => [
            'conn' => 'MuOnline',
            'table' => 'Character',
            'columns' => [
                '_CLMN_CHR_NAME_' => 'Name',
                '_CLMN_CHR_ACCID_' => 'AccountID',
                '_CLMN_CHR_CLASS_' => 'Class',
                '_CLMN_CHR_LVL_' => 'cLevel',
                '_CLMN_CHR_INV_' => 'Inventory',
                '_CLMN_CHR_ZEN_' => 'Money',
            ],
        ],
        '_TBL_VAULT_' => [
            'conn' => 'MuOnline',
            'table' => 'warehouse',
            'columns' => [
                '_CLMN_VAULT_ACCID_' => 'AccountID',
                '_CLMN_VAULT_MONEY_' => 'Money',
            ],
        ],
        '_TBL_CASHSHOP_' => [
            'conn' => 'MuOnline',
            'table' => 'CashShopData',
            'columns' => [
                '_CLMN_CASH_ACCID_' => 'AccountID',
                '_CLMN_CASH_WCOINC_' => 'WCoinC',
                '_CLMN_CASH_WCOINP_' => 'WCoinP',
                '_CLMN_CASH_GOBLIN_' => 'GoblinPoint',
                '_CLMN_CASH_RUUD_' => 'Ruud',
                '_CLMN_CASH_AT_' => 'AT',
            ],
        ],
    ];

    $mappings = [];
    $catalog = [];
    foreach ($tables as $tKey => $tData) {
        $mappings[$tKey] = $tData['table'];
        $cols = [];
        foreach ($tData['columns'] as $cKey => $cVal) {
            $mappings[$cKey] = $cVal;
            $cols[$cKey] = ['label' => $cKey];
        }
        $catalog[$tKey] = [
            'label' => $tData['table'],
            'connection' => $tData['conn'],
            'table' => ['key' => $tKey],
            'columns' => $cols,
        ];
    }

    $contract = [
        'version' => 1,
        'target' => AutoDraftRuntime::target($site),
        'mappings' => $mappings,
        'catalog' => $catalog,
        'adapter' => ['name' => 'Universal', 'commerce_family' => 'unconfigured', 'capabilities' => []],
        'content' => [],
        'capabilities' => [],
        'limits' => ['character_slots' => 5],
        'gens_rank_mode' => 'ordinal',
    ];

    $derived = SemanticMapper::currenciesFromDraft($contract, $site);
    curCheck(isset($derived['WCOIN']), 'Derived WCOIN from draft');
    curCheck($derived['WCOIN']['table'] === 'CashShopData', 'WCOIN table matches mapping');
    curCheck($derived['WCOIN']['key'] === 'AccountID', 'WCOIN key matches mapping');
    curCheck($derived['WCOIN']['column'] === 'WCoinC', 'WCOIN column matches mapping');
    curCheck($derived['WCOIN']['database'] === 'game', 'WCOIN database is game');
    curCheck($derived['WCOIN']['owner'] === 'account', 'WCOIN owner is account');
    curCheck($derived['WCOIN']['active'] === true, 'WCOIN is active by default');

    curCheck(isset($derived['WCOIN_P']), 'Derived WCOIN_P from draft');
    curCheck($derived['WCOIN_P']['column'] === 'WCoinP', 'WCOIN_P column matches mapping');

    curCheck(isset($derived['GOBLIN']), 'Derived GOBLIN from draft');
    curCheck($derived['GOBLIN']['column'] === 'GoblinPoint', 'GOBLIN column matches mapping');

    curCheck(isset($derived['RUUD']), 'Derived RUUD from draft');
    curCheck($derived['RUUD']['column'] === 'Ruud', 'RUUD column matches mapping');

    curCheck(isset($derived['AT']), 'Derived AT from draft');
    curCheck($derived['AT']['column'] === 'AT', 'AT column matches mapping');

    curCheck(isset($derived['ZEN']), 'Derived ZEN from draft');
    curCheck($derived['ZEN']['table'] === 'warehouse', 'ZEN table is warehouse');
    curCheck($derived['ZEN']['column'] === 'Money', 'ZEN column is Money');
    curCheck(!empty($derived['ZEN']['is_native']), 'ZEN is flagged as native');

    curCheck(isset($derived['CHAR_ZEN']), 'Derived CHAR_ZEN from draft');
    curCheck($derived['CHAR_ZEN']['table'] === 'Character', 'CHAR_ZEN table is Character');
    curCheck($derived['CHAR_ZEN']['key'] === 'Name', 'CHAR_ZEN key is Name');
    curCheck($derived['CHAR_ZEN']['owner'] === 'character', 'CHAR_ZEN owner is character');
    curCheck(!empty($derived['CHAR_ZEN']['is_native']), 'CHAR_ZEN is flagged as native');

    // 3. CommerceCandidate integration: prepares complete currencies without seed
    $preset = Presets::defaults('muemu');
    $candidate = CommerceCandidate::fromDraft($contract, ['serial' => $preset['serial']], $site);
    curCheck(is_array($candidate['currencies']), 'Candidate carries currencies array');
    curCheck(isset($candidate['currencies']['WCOIN']), 'Candidate carries WCOIN from draft');
    curCheck(isset($candidate['currencies']['ZEN']), 'Candidate carries ZEN from draft');
    curCheck(isset($candidate['currencies']['CHAR_ZEN']), 'Candidate carries CHAR_ZEN from draft');
    curCheck($candidate['currencies']['WCOIN']['column'] === 'WCoinC', 'Candidate WCOIN has correct column');

    // 4. Candidate currencies validate cleanly
    $validated = MappingValidator::validate($candidate);
    curCheck(isset($validated['currencies']['WCOIN']), 'Validated candidate retains WCOIN');
    curCheck($validated['currencies']['WCOIN']['database'] === 'game', 'Validated candidate has canonical database');
    curCheck($validated['currencies']['CHAR_ZEN']['owner'] === 'character', 'Validated candidate has character owner');

} catch (\Throwable $error) {
    throw new RuntimeException('FAIL: ' . $error->getMessage(), 0, $error);
}

echo 'PASS: ' . $checks . " currency vocabulary unification checks. Synthetic catalog only; no database, HTTP, activation or installed configuration.\n";
