<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Game\Schema;

/** Existing history query isolated from composition; no driver/result-contract changes. */
final class LegacyConnectionHistoryReader
{
    private $databaseFactory;
    public function __construct(callable $databaseFactory) { $this->databaseFactory = $databaseFactory; }
    public function recent(string $username)
    {
        // The connection log belongs to the authority in force. A deployment
        // without a reviewed log table, or without a reviewed column of it,
        // has no connection history, which is an empty answer and not a
        // failure.
        $table=Schema::reviewedOptional('_TBL_CH_');
        $date=Schema::reviewedOptional('_CLMN_CH_DATE_');
        $server=Schema::reviewedOptional('_CLMN_CH_SRVNM_');
        $address=Schema::reviewedOptional('_CLMN_CH_IP_');
        $state=Schema::reviewedOptional('_CLMN_CH_STATE_');
        $account=Schema::reviewedOptional('_CLMN_CH_ACCID_');
        $identifier=Schema::reviewedOptional('_CLMN_CH_ID_');
        if($table===null||$date===null||$server===null||$address===null||$state===null||$account===null||$identifier===null)return null;
        $database = ($this->databaseFactory)();
        $read = static function ($owner) use ($username, $table, $date, $server, $address, $state, $account, $identifier) {
            return $owner->query_fetch('SELECT TOP 10 '.$date.', '.$server.', '.$address.', '.$state.' FROM '.$table.' WHERE '.$account.' = ? ORDER BY '.$identifier.' DESC', [$username]);
        };
        return $database instanceof \dB
            ? $database->withOperation('account.connection-history.read', $read)
            : $read($database);
    }
}
