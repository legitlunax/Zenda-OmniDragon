<?php
declare(strict_types=1);
/** Owned synthetic declarations only; this is not activation or database compatibility evidence. */
return static function (string $mode='none', bool $caseSensitive=false, bool $websiteIdentity=false): array {
    $settings=['SQL_DB_HOST'=>'fixture.invalid','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
        'SQL_DB_2_NAME'=>$websiteIdentity?'GameFixture':'AccountFixture','SQL_USE_2_DB'=>!$websiteIdentity,
        'SQL_DB_USER'=>'synthetic-user','SQL_DB_PASS'=>'synthetic-db-password','SQL_PDO_DRIVER'=>2,
        'SQL_PASSWORD_ENCRYPTION'=>$mode,'username_min_len'=>1,'username_max_len'=>10,
        'password_min_len'=>1,'password_max_len'=>10,'admins'=>['Owner'=>100,'Staff'=>50],
        'server_files'=>'no-runtime-profile'];
    if ($mode==='sha256') $settings['SQL_SHA256_SALT']='synthetic-salt';
    $mapping=['_TBL_MI_'=>'Accounts','_CLMN_MEMBID_'=>'Identity','_CLMN_USERNM_'=>'Login','_CLMN_PASSWD_'=>'Password',
        '_TBL_MS_'=>'Sessions','_CLMN_CONNSTAT_'=>'Connected','_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'Hero'];
    $catalog=[];
    foreach (['_TBL_MI_'=>['_CLMN_MEMBID_','_CLMN_USERNM_','_CLMN_PASSWD_'],
        '_TBL_MS_'=>['_CLMN_CONNSTAT_'],'_TBL_CHR_'=>['_CLMN_CHR_NAME_']] as $table=>$columns) {
        $owned=[]; foreach ($columns as $key) $owned[$key]=['label'=>$key];
        $catalog[$table]=['label'=>$table,'connection'=>$table==='_TBL_CHR_'?'MuOnline':'Me_MuOnline',
            'table'=>['key'=>$table],'columns'=>$owned];
    }
    $flags=['website_account_identity'=>$websiteIdentity];
    $contract=['version'=>1,'target'=>\WebEngine\Backend\Game\AutoDraftRuntime::target($settings),
        'mappings'=>$mapping,'catalog'=>$catalog,'adapter'=>['name'=>'Reviewed custom','commerce_family'=>'unconfigured','capabilities'=>$flags],
        'content'=>[],'capabilities'=>$flags,'limits'=>['username_min_len'=>1,'username_max_len'=>10,'password_min_len'=>1,'password_max_len'=>10],
        'gens_rank_mode'=>'ordinal','codec'=>['password'=>['mode'=>$mode,'case_sensitive'=>$caseSensitive]]];
    $settings['game_autodraft']=['active'=>$contract];
    return $settings;
};
