<?php
require_once dirname(__DIR__).'/inc/configuration.php';
echo '<h1 class="page-header">Top voters</h1>';
try{
    $database=$dB3 ?? (config('SQL_USE_2_DB',true)?$dB2:$dB);
    $start=new DateTimeImmutable('first day of this month 00:00:00');$end=$start->modify('first day of next month');
    $sql='SELECT TOP 100 user_id, COUNT(*) AS totalvotes FROM '.ZendaWeb_VOTE_LOGS.' WHERE timestamp >= ? AND timestamp < ? GROUP BY user_id ORDER BY totalvotes DESC, user_id';
    $rows=method_exists($database,'fetchAllOrFail')?$database->fetchAllOrFail($sql,[$start->getTimestamp(),$end->getTimestamp()]):$database->query_fetch($sql,[$start->getTimestamp(),$end->getTimestamp()]);
    if($rows===false)throw new DomainException('Voting history is temporarily unavailable.');
    echo '<p>'.admincfg_escape($start->format('F Y')).' — up to 100 accounts, ranked by recorded votes.</p>';
    if(!$rows)message('warning','No votes recorded this month. Vote history must be enabled.');
    else{
        echo '<section class="card admin-config-card"><div class="card-body"><table class="table table-striped"><thead><tr><th>Rank</th><th>Account</th><th>Votes</th></tr></thead><tbody>';
        foreach($rows as $rank=>$row){$id=(int)($row['user_id']??0);$info=$id>0?$common->accountInformation($id):null;$username=is_array($info)?($info[_CLMN_USERNM_]??'Unknown account'):'Deleted account';$url=admincfg_account_url($id);echo '<tr><td>'.((int)$rank+1).'</td><td>'.($url!==''?'<a href="'.admincfg_escape($url).'">'.admincfg_escape($username).'</a>':admincfg_escape($username)).'</td><td>'.number_format(max(0,(int)($row['totalvotes']??0))).'</td></tr>';}
        echo '</tbody></table></div></section>';
    }
}catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}