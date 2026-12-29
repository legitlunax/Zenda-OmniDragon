<?php
require_once dirname(__DIR__).'/inc/configuration.php';

// In isolated configuration test mode (cfgRender in dev/tests/admin-config-ux.php):
if(!isset($admincpModule) || !method_exists(backend(), 'settings')) {
    echo '<h1 class="page-header">Database connection</h1><p>Configure the MSSQL databases used by the game and website. Connections are checked before saving. Passwords remain hidden; an empty password field keeps the current value.</p>';
    try {
        $current=backend()->config()->legacy();
        $current['SQL_PASSWORD_ENCRYPTION']=$current['SQL_PASSWORD_ENCRYPTION']??(!empty($current['SQL_ENABLE_MD5'])?'wzmd5':'none');
        $databaseChoices=admincfg_database_choices();$databaseFields=[];
        foreach(['SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME'] as $key){$databaseFields[$key]=$databaseChoices;if(!array_key_exists((string)($current[$key]??''),$databaseFields[$key]))$databaseFields[$key][(string)($current[$key]??'')]='Current database — '.(string)($current[$key]??'');$databaseFields[$key]['__custom__']='Custom database name';}
        $schema=[
            'SQL_DB_HOST'=>['label'=>'MSSQL host','max'=>253,'description'=>'Hostname, IP address or named SQL Server instance. For ODBC, an optional comma and TCP port can be included in the host.'],
            'SQL_DB_PORT'=>['type'=>'int','label'=>'TCP port','min'=>1,'max'=>65535,'description'=>'SQLSRV and DBLIB TCP port, usually 1433. ODBC uses its host or configured server instance.'],
            'SQL_DB_NAME'=>['label'=>'1. Game database (Required)','max'=>128,'description'=>'Database containing game accounts and characters, usually MuOnline.'],
            'SQL_USE_2_DB'=>['type'=>'bool','label'=>'Separate account database','description'=>'Enable when accounts are stored in a second database such as Me_MuOnline.'],
            'SQL_DB_2_NAME'=>['label'=>'2. Account database (Optional)','max'=>128,'required'=>false,'description'=>'Required only when separate account database is enabled. The game database is used otherwise.'],
            'SQL_USE_3_DB'=>['type'=>'bool','label'=>'Exclusive ZendaWeb database','description'=>'Enable when website tables, news, logs, and credits are stored in an exclusive ZendaWeb database.'],
            'SQL_DB_3_NAME'=>['label'=>'3. ZendaWeb database (Exclusive)','max'=>128,'required'=>false,'description'=>'Required only when exclusive ZendaWeb database is enabled. The account or game database is used otherwise.'],
            'SQL_DB_USER'=>['label'=>'Database login','max'=>128,'description'=>'SQL Server login used by the website.'],
            'SQL_DB_PASS'=>['type'=>'secret','label'=>'Database password','max'=>1024,'description'=>'Leave blank to keep the current password. Enter a replacement to update it.'],
            'SQL_PDO_DRIVER'=>['type'=>'choice','label'=>'PHP database driver','allow_saved'=>false,'choices'=>['3'=>'ODBC — SQL Server','2'=>'SQLSRV — Microsoft driver','1'=>'DBLIB — FreeTDS'],'description'=>'Choose a driver available in your PHP installation. The connection check confirms it works.'],
            'SQL_PASSWORD_ENCRYPTION'=>['type'=>'choice','label'=>'Game password format','allow_saved'=>false,'choices'=>['none'=>'Plaintext — server type 0','wzmd5'=>'Webzen MD5 — server type 1','phpmd5'=>'PHP MD5 — server type 2','sha256'=>'IGCN SHA256 — server type 3'],'description'=>'Match the DataServer password configuration and column type. Saving this setting does not convert existing passwords. Legacy SQL_ENABLE_MD5 settings are used until a format is explicitly saved.'],
            'SQL_SHA256_SALT'=>['type'=>'secret','label'=>'SHA256 game salt','max'=>1024,'description'=>'Required for SHA256 and must match PasswordEncryptSalt in the DataServer. Leave blank to preserve it. The value remains hidden; WEBENGINE_SQL_SHA256_SALT can provide it outside the public directory.'],
        ];
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{
                if(!csrf_validate())throw new DomainException('Invalid CSRF token. Refresh and try again.');
                $input=$_POST;
                foreach($databaseFields as $key=>$choices){$selected=admincfg_choice($input[$key]??null,'database selection',array_keys($choices));$input[$key]=$selected==='__custom__'?($input[$key.'_custom']??null):$selected;}
                foreach(['SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME','SQL_DB_USER','SQL_DB_PASS','SQL_PDO_DRIVER','SQL_SHA256_SALT'] as $key)if(getenv('WEBENGINE_'.$key)!==false)$input[$key]=(string)$current[$key];
                $values=admincfg_validate($schema,$input,$current);
                \WebEngine\Backend\Game\PasswordCodec::fromConfig($values);
                if($values['SQL_USE_2_DB']&&$values['SQL_DB_2_NAME']==='')throw new DomainException('Enter the separate account database name.');
                if(!empty($values['SQL_USE_3_DB'])&&empty($values['SQL_DB_3_NAME']))throw new DomainException('Enter the exclusive ZendaWeb database name.');
                foreach(['SQL_DB_HOST','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME'] as $key)if(!empty($values[$key])&&preg_match('/[;{}\\x00-\\x1f\\x7f]/',$values[$key]))throw new DomainException('Database host and names cannot contain connection-string separators.');
                $checkDatabases=[$values['SQL_DB_NAME']];
                if($values['SQL_USE_2_DB']&&!empty($values['SQL_DB_2_NAME']))$checkDatabases[]=$values['SQL_DB_2_NAME'];
                if(!empty($values['SQL_USE_3_DB'])&&!empty($values['SQL_DB_3_NAME']))$checkDatabases[]=$values['SQL_DB_3_NAME'];
                foreach(array_unique(array_filter($checkDatabases)) as $database){
                    $connection=new dB($values['SQL_DB_HOST'],$values['SQL_DB_PORT'],$database,$values['SQL_DB_USER'],$values['SQL_DB_PASS'],$values['SQL_PDO_DRIVER']);
                    if($connection->dead)throw new DomainException('The database connection check failed for "'.$database.'". Confirm the host, database, credentials and installed driver. Existing settings were preserved.');
                }
                backend()->config()->patchLegacy($values);if(method_exists(backend(),'universal')){try{backend()->universal()->cache()->invalidate();backend()->universal()->sync();}catch(Throwable $ignored){}}$current=array_replace($current,$values);message('success','Connection checks passed and settings saved.');
            }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
        }
        echo '<section class="card admin-config-card"><div class="card-body"><form method="post" action="?module=connection_settings">'.csrf_field().'<div class="admin-config-grid">';
        foreach($schema as $key=>$rule){
            if(isset($databaseFields[$key])){
                echo '<div>'.admincfg_field($key,$rule['label'],$rule['description'].' Available databases come from a read-only query on the current SQL Server.',admincfg_select($key,$databaseFields[$key],$current[$key]??'',false));
                echo admincfg_field($key.'_custom','Custom database name','Used only when Custom database name is selected. Choose this when deploying to another SQL Server.',admincfg_input($key.'_custom','','text',['maxlength'=>128])).'</div>';
            }else echo admincfg_render_fields([$key=>$rule],$current);
        }
        echo '</div><p class="setting-description">WEBENGINE_SQL_* environment variables take priority and are preserved when this form is saved.</p><button class="btn btn-primary" type="submit" name="settings_submit" value="1">Check connection and save</button></form></div></section>';
    }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
    return;
}

// In unified AdminCP mode: delegate to the modular backend workspace with database tab active
$_GET['tab'] = $_GET['tab'] ?? 'database';
require __DIR__.'/backend.php';
