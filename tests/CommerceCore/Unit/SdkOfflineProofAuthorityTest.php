<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\Commerce\AdapterFactory;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Omniversal\Accounts\OfflineProof;

/**
 * One offline proof.
 *
 * The commerce path and the SDK path each carried their own copy of the same
 * four rules, and the two copies disagreed on two edge cases: an activity flag
 * that could not be read, and a disconnect timestamp from the future. The rule
 * is now implemented once, and the two copies collect their own evidence and
 * ask it for the decision.
 *
 * These checks prove the shared rule, prove that the commerce verifier reads
 * the evidence the way the rule expects, and prove that the two cases that
 * used to disagree now refuse on both sides.
 */
return static function (callable $check, callable $throws): void {
    // ---------------------------------------------------------------------
    // The shared rule
    // ---------------------------------------------------------------------

    $proven = ['status_records' => 1, 'online' => 0, 'elapsed_seconds' => 120, 'active' => false, 'unreadable' => false];
    $check(OfflineProof::prove($proven, 60) === OfflineProof::PROVEN_OFFLINE, 'one offline record past the grace period proves the account is offline');
    $check(OfflineProof::isProvenOffline($proven, 60), 'the rule answers the same question as the decision');

    $missing = $proven; $missing['status_records'] = 0;
    $check(OfflineProof::prove($missing, 60) === OfflineProof::NO_SINGLE_SESSION, 'no status record cannot describe a session');
    $duplicate = $proven; $duplicate['status_records'] = 2;
    $check(OfflineProof::prove($duplicate, 60) === OfflineProof::NO_SINGLE_SESSION, 'a second status record could hide an active session');

    $online = $proven; $online['online'] = 1;
    $check(OfflineProof::prove($online, 60) === OfflineProof::NOT_OFFLINE, 'a connected record does not prove an offline account');
    $unknown = $proven; $unknown['online'] = null;
    $check(OfflineProof::prove($unknown, 60) === OfflineProof::NOT_OFFLINE, 'an unknown state is not an offline state');

    $early = $proven; $early['elapsed_seconds'] = 30;
    $check(OfflineProof::prove($early, 60) === OfflineProof::GRACE_NOT_ELAPSED, 'the grace period has to elapse');
    $absent = $proven; $absent['elapsed_seconds'] = null;
    $check(OfflineProof::prove($absent, 60) === OfflineProof::GRACE_NOT_ELAPSED, 'a missing disconnect timestamp proves nothing');

    // The first divergence: a timestamp from the future.
    $future = $proven; $future['elapsed_seconds'] = -120;
    $check(OfflineProof::prove($future, 60) === OfflineProof::GRACE_NOT_ELAPSED, 'a disconnect timestamp from the future does not prove the grace elapsed');

    // The second divergence: a flag that could not be read.
    $unreadable = $proven; $unreadable['unreadable'] = true;
    $check(OfflineProof::prove($unreadable, 60) === OfflineProof::ACTIVITY_UNREADABLE, 'an activity flag that could not be read proves nothing');
    $observed = $proven; $observed['active'] = true;
    $check(OfflineProof::prove($observed, 60) === OfflineProof::ACTIVITY_ACTIVE, 'observed offline gameplay keeps the account online');

    // A deployment that configures no grace removes the wait, not the evidence.
    $check(OfflineProof::prove($proven, 0) === OfflineProof::PROVEN_OFFLINE, 'a zero grace period accepts the record as it is');
    $noGrace = $proven; $noGrace['elapsed_seconds'] = null;
    $check(OfflineProof::prove($noGrace, 0) === OfflineProof::PROVEN_OFFLINE, 'a zero grace period does not need a disconnect timestamp');
    $noGraceOnline = $noGrace; $noGraceOnline['online'] = 1;
    $check(OfflineProof::prove($noGraceOnline, 0) === OfflineProof::NOT_OFFLINE, 'a zero grace period still needs an offline record');

    // ---------------------------------------------------------------------
    // The commerce verifier reads the evidence the way the rule expects
    // ---------------------------------------------------------------------

    $make = static function (array $scenario): SqlConnectionInterface {
        return new class ($scenario) implements SqlConnectionInterface {
            public array $scenario;
            public array $queries = [];
            public function __construct(array $scenario) { $this->scenario = $scenario; }
            public function driver(): string { return 'pdo_sqlsrv'; }
            public function inTransaction(): bool { return false; }
            public function transaction(callable $operation) { return $operation($this); }
            public function execute(string $sql, array $params = []): int { throw new LogicException('No write is authorized by this suite.'); }
            public function fetchOne(string $sql, array $params = []): ?array { $rows = $this->fetchAll($sql, $params); return $rows[0] ?? null; }
            public function fetchAll(string $sql, array $params = []): array {
                $this->queries[] = $sql;
                if (strpos($sql, 'AS account') !== false) {
                    return [['account' => 'Tester', 'blocked' => 0, 'personal_id' => '1234567890123']];
                }
                if (strpos($sql, 'AS online') !== false) {
                    $rows = [];
                    for ($index = 0; $index < (int)($this->scenario['status_records'] ?? 1); $index++) {
                        $rows[] = ['online' => $this->scenario['online'] ?? 0, 'disconnected_seconds' => $this->scenario['elapsed'] ?? 120];
                    }
                    return $rows;
                }
                if (strpos($sql, 'AS activity_flag') !== false) {
                    if (!array_key_exists('activity_flag', $this->scenario)) return [];
                    return [['active' => 'Tester', 'activity_flag' => $this->scenario['activity_flag']]];
                }
                return [];
            }
        };
    };

    $settings = Presets::defaults('muemu');
    $settings['game_database'] = 'SyntheticGame';
    $settings['account_database'] = 'SyntheticAccount';
    $settings['enabled'] = true;
    $settings['format_verified'] = true;
    $settings['disconnect_grace_seconds'] = 60;
    $settings['currencies'] = ['ZEN' => ['label' => 'Zen', 'database' => 'game', 'schema' => 'dbo',
        'table' => 'Character', 'key' => 'Name', 'column' => 'Money', 'owner' => 'character',
        'maximum' => 2000000000, 'active' => true]];
    $settings['offline_activity'] = [[
        'schema' => 'dbo', 'table' => 'OfflineTrade', 'key' => 'AccountID',
        'owner' => 'account', 'active_column' => 'Number',
    ]];

    $verifier = static function (array $scenario) use ($make, $settings) {
        $db = $make($scenario);
        $adapter = AdapterFactory::create($db, $settings);
        return [$adapter->online(), $db];
    };

    [$online, $db] = $verifier(['status_records' => 1, 'online' => 0, 'elapsed' => 120]);
    $check($online->isAccountOnline('Tester') === false, 'the commerce verifier proves an offline account offline');

    [$connected, ] = $verifier(['status_records' => 1, 'online' => 1, 'elapsed' => 120]);
    $check($connected->isAccountOnline('Tester') === true, 'the commerce verifier keeps a connected account online');

    [$early, ] = $verifier(['status_records' => 1, 'online' => 0, 'elapsed' => 30]);
    $check($early->isAccountOnline('Tester') === true, 'the commerce verifier keeps an account inside the grace period online');

    // The first divergence, on the commerce side: a timestamp from the future.
    [$future, ] = $verifier(['status_records' => 1, 'online' => 0, 'elapsed' => -120]);
    $check($future->isAccountOnline('Tester') === true, 'a disconnect timestamp from the future keeps the account online');

    // The second divergence, on the commerce side: a flag that could not be read.
    [$unreadable, ] = $verifier(['status_records' => 1, 'online' => 0, 'elapsed' => 120, 'activity_flag' => null]);
    $check($unreadable->isAccountOnline('Tester') === true, 'an activity flag that could not be read keeps the account online');

    [$active, ] = $verifier(['status_records' => 1, 'online' => 0, 'elapsed' => 120, 'activity_flag' => 7]);
    $check($active->isAccountOnline('Tester') === true, 'observed offline gameplay keeps the account online');

    [$quiet, ] = $verifier(['status_records' => 1, 'online' => 0, 'elapsed' => 120, 'activity_flag' => 0]);
    $check($quiet->isAccountOnline('Tester') === false, 'an inactive activity flag proves nothing against the account');

    // The commerce refusal keeps its own sentence and its own rule.
    [$refused, ] = $verifier(['status_records' => 1, 'online' => 1, 'elapsed' => 120]);
    $throws(static function () use ($refused) { $refused->assertOffline('Tester', false); },
        'the commerce refusal is the offline rule a consumer recognises',
        \WebEngine\Backend\Commerce\Domain\AccountOfflineRequiredException::class);

    // The evidence the commerce verifier collects is the evidence the rule reads.
    $check(strpos(implode("\n", $db->queries), 'activity_flag') !== false,
        'the commerce verifier asks for the activity flag it has to read');
    $check(strpos(implode("\n", $db->queries), 'IS NULL') !== false,
        'the commerce verifier keeps the rows whose flag could not be read');
};
