<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\OnlineStatusVerifierInterface;
use WebEngine\Backend\Commerce\Domain\AccountOfflineRequiredException;
use WebEngine\Backend\Omniversal\Accounts\OfflineProof;
final class MssqlOnlineStatusVerifier implements OnlineStatusVerifierInterface
{
    private AbstractMssqlAdapter $adapter;
    private string $lastRefusal = '';
    public function __construct(AbstractMssqlAdapter $adapter){$this->adapter=$adapter;}
    /**
     * The reason the last proof failed, in the owner's words.
     *
     * A write that is refused because the evidence could not be read has to
     * say which column could not be read: that is the difference between a
     * clock that disagrees and an activity flag the deployment never filled in.
     */
    public function lastRefusal(): string { return $this->lastRefusal; }
    /**
     * Offline authorization policy.
     *
     * A commerce write may only touch a game row while the account is provably
     * offline, so this method answers a narrower question than "is the player
     * connected": it answers "does the native evidence prove the account is
     * offline". The rules are deliberately one-directional.
     *
     * 1. Exactly one status record must exist for the identity. A missing
     *    record cannot describe a session (the table may be stale, unmaintained
     *    by this server or mapped to the wrong identity) and a second record
     *    means an offline first row could be hiding an active session.
     * 2. The record must state the account is not connected. An unknown or
     *    null state is not an offline state.
     * 3. When a disconnect grace period is configured, the record must show
     *    that the grace actually elapsed. A missing or unusable disconnect
     *    timestamp proves nothing, so it is treated as "not proven offline".
     *    Deployments whose game server never publishes a disconnect timestamp
     *    configure a zero grace period, which is an explicit operator decision
     *    that removes the wait instead of the evidence.
     * 4. No configured offline-activity table may show the account still
     *    active in the game.
     *
     * Anything that is not proven offline keeps the account online, so a write
     * is never authorized by an incomplete record.
     */
    public function isAccountOnline(string $account,bool $lock=false):bool
    {
        SqlIdentifier::account($account);if($lock)$this->adapter->requireTransaction();
        $this->adapter->accounts()->assertUsable($account,$lock);
        $settings=$this->adapter->mapping();$map=$settings['mappings']['status'];$hint=$lock?' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)':'';
        $rows=$this->adapter->connection()->fetchAll('SELECT TOP 2 '.SqlIdentifier::quote($map['online']).' AS online,DATEDIFF(SECOND,'.SqlIdentifier::quote($map['disconnected_at']).',GETDATE()) AS disconnected_seconds FROM '.$this->adapter->table($map).$hint.' WHERE '.SqlIdentifier::quote($map['key']).'=?',[$account]);
        $grace=(int)($settings['disconnect_grace_seconds']??0);
        // The rule is one rule and it lives in the SDK. This class gathers the
        // evidence; it does not decide what the evidence means.
        $evidence=[
            'status_records'=>count($rows),
            'online'=>$rows[0]['online']??null,
            'elapsed_seconds'=>$rows[0]['disconnected_seconds']??null,
            'active'=>false,
            'unreadable'=>false,
        ];
        $unreadable='';$active='';
        // Rule 4: recent in-game activity also keeps the account online.
        foreach($settings['offline_activity'] as $activity){
            if(isset($activity['table'])&&strcasecmp($activity['table'],'ReconnectData')===0)continue;
            $table=$this->adapter->table(array_replace($activity,['database'=>'game']));
            $flag=null;$flagClause='';$flagFilter='';
            if(!empty($activity['active_column'])){
                $flag=$activity['active_column'];
                $flagClause=','.SqlIdentifier::quote($flag).' AS activity_flag';
                // The interesting rows are the ones that carry a flag, and a
                // flag that could not be read is interesting too: it proves
                // nothing, so the account stays online.
                $flagFilter=' AND ('.SqlIdentifier::quote($flag).'<>0 OR '.SqlIdentifier::quote($flag).' IS NULL)';
            }else{
                $tName=strtolower($activity['table']??'');
                if(!preg_match('/(?:offline|offtrade|offlevel)/',$tName))continue;
            }
            if($activity['owner']==='account')$sql='SELECT TOP 1 '.SqlIdentifier::quote($activity['key']).' AS active'.$flagClause.' FROM '.$table.$hint.' WHERE '.SqlIdentifier::quote($activity['key']).'=?'.$flagFilter;
            else {
                $character=$settings['mappings']['character'];
                $oFlagClause='';$oFlagFilter='';
                if($flag!==null){
                    $oFlagClause=',o.'.SqlIdentifier::quote($flag).' AS activity_flag';
                    $oFlagFilter=' AND (o.'.SqlIdentifier::quote($flag).'<>0 OR o.'.SqlIdentifier::quote($flag).' IS NULL)';
                }
                $sql='SELECT TOP 1 o.'.SqlIdentifier::quote($activity['key']).' AS active'.$oFlagClause.' FROM '.$table.' o'.$hint.' JOIN '.$this->adapter->table($character).' c'.$hint.' ON c.'.SqlIdentifier::quote($character['key']).'=o.'.SqlIdentifier::quote($activity['key']).' WHERE c.'.SqlIdentifier::quote($character['owner']).'=?'.$oFlagFilter;
            }
            $activityRows=$this->adapter->connection()->fetchAll($sql,[$account]);
            if(!$activityRows)continue;
            $value=$activityRows[0]['activity_flag']??null;
            if($flag===null){
                // The activity row itself is the evidence: the account has an
                // offline record.
                $evidence['active']=true;continue;
            }
            // A flag that could not be read proves nothing, so the account
            // stays online. The column is named, because a deployment fixes
            // this by mapping a column it actually fills in.
            if($value===null){$evidence['unreadable']=true;$unreadable=$activity['table'].'.'.$flag;continue;}
            if((int)$value!==0){$evidence['active']=true;$active=$activity['table'];}
        }
        $reason=OfflineProof::prove($evidence,$grace);
        if($reason===OfflineProof::NO_SINGLE_SESSION)$this->lastRefusal='The account has no single status record, so its offline state is not proven.';
        elseif($reason===OfflineProof::NOT_OFFLINE)$this->lastRefusal='The account status record does not state an offline session.';
        elseif($reason===OfflineProof::GRACE_NOT_ELAPSED)$this->lastRefusal='The disconnect grace period is not proven elapsed for this account.';
        elseif($reason===OfflineProof::ACTIVITY_UNREADABLE)$this->lastRefusal='The offline activity flag '.$unreadable.' could not be read, so the offline state is not proven. Map a column the deployment fills in, or remove that activity table from the commerce contract.';
        elseif($reason===OfflineProof::ACTIVITY_ACTIVE)$this->lastRefusal='The account is active in the game, according to '.$active.'.';
        else $this->lastRefusal='';
        return $reason!==OfflineProof::PROVEN_OFFLINE;
    }
    public function assertOffline(string $account,bool $lock=true):void
    {
        // The same rule the market refuses with, so a consumer recognises one
        // rule rather than two sentences that happen to mean the same thing.
        if($this->isAccountOnline($account,$lock))throw new AccountOfflineRequiredException($this->lastRefusal!==''?$this->lastRefusal:'The account must be confirmed offline past the disconnect grace period.');
    }
}
