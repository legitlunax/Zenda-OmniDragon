<?php
require_once dirname(__DIR__).'/inc/configuration.php';
echo '<h1 class="page-header">New registrations</h1><p>The latest 200 registered game accounts.</p>';
try{
    $database=config('SQL_USE_2_DB',true)?$dB2:$dB;
    $hasGuid = true;
    if (function_exists('backend')) {
        try {
            if (backend()->has('universal_db')) {
                $hasGuid = (bool)backend()->universalDb()->capabilities()->has('account_guid');
            }
        } catch (\Throwable $e) {}
    }
    $guidCol = defined('_CLMN_MEMBID_') ? constant('_CLMN_MEMBID_') : 'memb_guid';
    $userCol = defined('_CLMN_USERNM_') ? constant('_CLMN_USERNM_') : 'memb___id';
    $emailCol = defined('_CLMN_EMAIL_') ? constant('_CLMN_EMAIL_') : 'mail_addr';
    $miTable = defined('_TBL_MI_') ? constant('_TBL_MI_') : 'MEMB_INFO';
    if ($hasGuid) {
        $sql = 'SELECT TOP 200 [' . $guidCol . '], [' . $userCol . '], [' . $emailCol . '] FROM [' . $miTable . '] ORDER BY [' . $guidCol . '] DESC';
    } else {
        $sql = 'SELECT TOP 200 [' . $userCol . '] AS [' . $guidCol . '], [' . $userCol . '], [' . $emailCol . '] FROM [' . $miTable . '] ORDER BY [' . $userCol . '] ASC';
    }
    $rows=method_exists($database,'fetchAllOrFail')?$database->fetchAllOrFail($sql):$database->query_fetch($sql);
    if($rows===false)throw new DomainException('Registration data is temporarily unavailable.');
    if(!$rows)message('warning','No registered accounts found.');
    else{
        echo '<section class="card admin-config-card"><div class="card-body"><div class="table-responsive"><table class="table table-striped"><thead><tr><th>ID</th><th>Account</th><th>Email</th><th>Details</th></tr></thead><tbody>';
        foreach($rows as $row){$url=admincfg_account_url($row[$guidCol]??null, (string)($row[$userCol]??''));echo '<tr><td>'.admincfg_escape($row[$guidCol]??'').'</td><td>'.admincfg_escape($row[$userCol]??'').'</td><td>'.admincfg_escape($row[$emailCol]??'').'</td><td>'.($url!==''?'<a class="btn btn-sm btn-outline-primary" href="'.admincfg_escape($url).'">Account information</a>':'Account unavailable').'</td></tr>';}
        echo '</tbody></table></div></div></section>';
    }
}catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}