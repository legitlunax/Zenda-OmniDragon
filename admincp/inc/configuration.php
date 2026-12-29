<?php
declare(strict_types=1);

/** Shared typed configuration controls. Validate values before any write. */
function admincfg_escape($value): string { return htmlspecialchars(is_scalar($value)?(string)$value:'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
/**
 * The CSRF headers a command dispatched from this workspace must carry.
 *
 * The API protects every mutating command with the CSRF token of the session
 * that owns it, and the administration workspace signs its forms with that same
 * token. A command that presents the token is accepted; one that does not is
 * refused with "Invalid CSRF token." before it reaches its handler.
 */
function admincfg_csrf_headers(): array
{
    $token=is_string($_SESSION['csrf_token']??null)?(string)$_SESSION['csrf_token']:'';
    return $token!==''?['x-csrf-token'=>$token]:[];
}
/**
 * The client address the administration workspace is bound to.
 *
 * The API protects every administration command with the address the
 * administrator session is bound to, and the workspace binds that session to
 * the address the browser used. A command dispatched from this workspace has
 * to carry the same address: the API reads a different one as a changed
 * network, ends the elevation and asks the administrator to renew the session
 * on every change.
 */
function admincfg_client_ip(): string
{
    // The address the API sees is the address a trusted proxy reports, not the
    // address of the proxy itself. The workspace uses the same resolution, so
    // the command and the session it is bound to always agree.
    $server = (function_exists('backend') && method_exists(backend(), 'normalizeProxy')) ? backend()->normalizeProxy($_SERVER) : $_SERVER;
    $ip = $server['REMOTE_ADDR'] ?? '';
    return is_string($ip) && $ip !== '' ? $ip : 'unknown';
}
function admincfg_icon(string $category): string
{
    $icons=[
        'home'=>'home','players'=>'users','managenews'=>'newspaper','addnews'=>'plus-circle','newssettings'=>'sliders-h',
        'website_settings'=>'globe','navbar'=>'bars','usercp'=>'id-card','modules_manager'=>'cubes','accountservices'=>'user-circle','character'=>'user',
        'admincp_access'=>'user','connection_settings'=>'database','backend'=>'server','cachemanager'=>'sync-alt','cronmanager'=>'clock','phrases'=>'language','creditsconfigs'=>'money-bill-alt','vipconfigs'=>'gem','emaildelivery'=>'paper-plane',
        'voteshop'=>'gift','giftcodes'=>'gift','lottery'=>'ticket-alt','socialshares'=>'share-alt','discordlink'=>'comments','vipshop'=>'gem','guilds'=>'flag','marketchar'=>'shopping-bag','events'=>'calendar-alt','battlepass'=>'fire','supporttickets'=>'life-ring',
        'accounts'=>'users','characters'=>'user','online'=>'signal','bans'=>'ban','ban'=>'gavel','ip'=>'sitemap','accountsfromip'=>'sitemap','ipblocks'=>'shield-alt','balances'=>'money-bill-wave',
        'account'=>'user','security'=>'lock','vip'=>'crown','coins'=>'coins','identity'=>'id-card','progression'=>'chart-line','stats'=>'sliders-h','master'=>'sitemap','location'=>'map-marker-alt','control'=>'shield-alt',
        'login'=>'sign-in-alt','register'=>'user-plus','myemail'=>'envelope','mypassword'=>'lock','contact'=>'comment','myaccount'=>'user','forgotpassword'=>'key','rankings'=>'trophy','downloads'=>'download','castlesiege'=>'chess-rook','profiles'=>'address-card',
        // Navigation aliases used by legacy modules and extension menus.
        'news'=>'newspaper','website'=>'globe','navigation'=>'bars','panel'=>'id-card','modules'=>'cubes','settings'=>'sliders-h',
        'rewards'=>'gift','sharing'=>'share-alt','support'=>'headset','tasks'=>'clock','staff'=>'user-tie','database'=>'database','api'=>'plug',
        'email'=>'paper-plane','market'=>'store','marketplace'=>'store','community'=>'users','server'=>'server','system'=>'cogs',
    ];
    return '<i class="fas fa-'.($icons[$category]??'cube').' admin-category-icon" aria-hidden="true"></i> ';
}
function admincfg_account_services(): array
{
    return ['login','register','myemail','mypassword','contact','myaccount','forgotpassword'];
}
function admincfg_text($value,string $label,int $max=255,bool $required=true): string
{
    if(!is_string($value)&&!is_int($value))throw new DomainException($label.' must be text.');
    $value=trim((string)$value);
    if(($required&&$value==='')||strlen($value)>$max||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))throw new DomainException($label.' is empty, too long or contains invalid characters.');
    return $value;
}
function admincfg_integer($value,string $label,int $min,int $max): int
{
    $text=admincfg_text($value,$label,20);
    if(!preg_match('/^-?(?:0|[1-9][0-9]*)$/D',$text)||strlen(ltrim($text,'-'))>10||(int)$text<$min||(int)$text>$max)throw new DomainException($label.' must be a whole number between '.$min.' and '.$max.'.');
    return (int)$text;
}
function admincfg_choice($value,string $label,array $allowedValues): string
{
    $text=admincfg_text($value,$label,2048,false);
    if(!in_array($text,array_map('strval',$allowedValues),true))throw new DomainException('Choose an available '.$label.'.');
    return $text;
}
function admincfg_bool($value,string $label): bool { return admincfg_choice($value,$label,['0','1'])==='1'; }
function admincfg_identifier($value,string $label): string
{
    $text=admincfg_text($value,$label,64);
    if(!preg_match('/^[A-Za-z0-9_-]+$/D',$text))throw new DomainException($label.' may contain only letters, numbers, dashes and underscores.');
    return $text;
}
function admincfg_url($value,string $label,bool $required=false): string
{
    $text=admincfg_text($value,$label,2048,$required);if($text==='')return '';$parts=parse_url($text);
    if(filter_var($text,FILTER_VALIDATE_URL)===false||!is_array($parts)||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||preg_match('/[\x00-\x20\x7f]/',$text))throw new DomainException($label.' must be a complete HTTP or HTTPS URL without login details.');
    return $text;
}
function admincfg_secret($submitted,$existing,string $label,int $max=1024): string
{
    if(!is_string($submitted))throw new DomainException($label.' must be text.');if($submitted==='')return (string)$existing;
    if(strlen($submitted)>$max||strpos($submitted,"\0")!==false)throw new DomainException($label.' is too long or invalid.');return $submitted;
}
function admincfg_validate(array $schema,array $input,array $current=[]): array
{
    $advancedTypes=['switch','boolean','select','dropdown','search_select','slider','range_number','bitmask','multi_select','tag_input'];
    foreach($schema as $rule){
        if(is_array($rule)&&(in_array($rule['type']??'', $advancedTypes, true)||isset($rule['depends_on'],$rule['options_source'],$rule['impact'],$rule['validation']))){
            return admincfg_schema_handler()->validate($schema,$input,$current);
        }
    }
    $values=[];
    foreach($schema as $name=>$rule){$label=$rule['label']??$name;$raw=$input[$name]??null;
        switch($rule['type']??'text'){
            case 'bool':$values[$name]=admincfg_bool($raw,$label);break;
            case 'int':$values[$name]=($rule['required']??true)===false&&$raw===''?'':admincfg_integer($raw,$label,(int)($rule['min']??0),(int)($rule['max']??2100000000));break;
            case 'number':$text=admincfg_text($raw,$label,40);if(!preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D',$text)||!is_finite((float)$text)||(float)$text<($rule['min']??0)||(float)$text>($rule['max']??2100000000))throw new DomainException($label.' must be a number in the allowed range.');$values[$name]=$text;break;
            case 'choice':$choices=array_keys($rule['choices']??[]);if(!empty($rule['allow_saved'])&&isset($current[$name]))$choices[]=(string)$current[$name];$values[$name]=admincfg_choice($raw,$label,$choices);break;
            case 'url':$values[$name]=admincfg_url($raw,$label,!empty($rule['required']));break;
            case 'secret':
                $clear=$input[$name.'_clear']??'0';if(!in_array($clear,['0','1'],true))throw new DomainException($label.' clear option is invalid.');
                $secret=admincfg_secret($raw??'',$current[$name]??'',$label,(int)($rule['max']??1024));$values[$name]=$clear==='1'?'':$secret;break;
            default:$values[$name]=admincfg_text($raw,$label,(int)($rule['max']??255),$rule['required']??true);
        }
    }return $values;
}
function admincfg_select(string $name,array $choices,$current,bool $allowSaved=true): string
{
    $current=is_scalar($current)?(string)$current:'';if($allowSaved&&!array_key_exists($current,$choices))$choices[$current]='Saved custom value: '.$current;
    $html='<select class="form-select form-control" name="'.admincfg_escape($name).'" id="'.admincfg_escape($name).'">';
    foreach($choices as $value=>$label)$html.='<option value="'.admincfg_escape($value).'"'.((string)$value===$current?' selected':'').'>'.admincfg_escape($label).'</option>';return $html.'</select>';
}
function admincfg_input(string $name,$value,string $type='text',array $attributes=[]): string
{
    if(!in_array($type,['text','number','url','password','color','email','hidden','datetime-local'],true))throw new InvalidArgumentException('Invalid configuration input type.');
    $html='<input type="'.$type.'" class="form-control" name="'.admincfg_escape($name).'" id="'.admincfg_escape($name).'" value="'.admincfg_escape($value).'"';
    foreach($attributes as $key=>$attribute){if(!in_array($key,['min','max','step','minlength','maxlength','placeholder','autocomplete','required','readonly','pattern','inputmode'],true))throw new InvalidArgumentException('Invalid configuration input attribute.');if($attribute===false)continue;$html.=' '.admincfg_escape($key).($attribute===true?'':'="'.admincfg_escape($attribute).'"');}return $html.'>';
}
function admincfg_field(string $name,string $label,string $description,string $control): string
{
    $help=$description!==''?'<p class="setting-description">'.admincfg_escape($description).'</p>':'';
    return '<div class="admin-config-field"><label for="'.admincfg_escape($name).'">'.admincfg_escape($label).'</label>'.$control.$help.'</div>';
}
function admincfg_render_fields(array $schema,array $values): string
{
    $advancedTypes=['switch','boolean','select','dropdown','search_select','slider','range_number','bitmask','multi_select','tag_input'];
    foreach($schema as $rule){
        if(is_array($rule)&&(in_array($rule['type']??'', $advancedTypes, true)||isset($rule['depends_on'],$rule['options_source'],$rule['impact'],$rule['unit']))){
            return admincfg_schema_renderer()->renderFields($schema,$values);
        }
    }
    $html='';foreach($schema as $name=>$rule){$value=$values[$name]??'';$type=$rule['type']??'text';
        if($type==='bool')$control=admincfg_select($name,['1'=>'Enabled','0'=>'Disabled'],(bool)$value?'1':'0',false);
        elseif($type==='choice')$control=admincfg_select($name,$rule['choices']??[],$value,$rule['allow_saved']??true);
        elseif($type==='textarea')$control='<textarea class="form-control" name="'.admincfg_escape($name).'" id="'.admincfg_escape($name).'" maxlength="'.(int)($rule['max']??2000).'" rows="3">'.admincfg_escape($value).'</textarea>';
        else{$attributes=['maxlength'=>$rule['max']??255,'required'=>$rule['required']??true];if(in_array($type,['int','number'],true))$attributes=['min'=>$rule['min']??0,'max'=>$rule['max']??2100000000,'step'=>$type==='int'?'1':($rule['step']??'any'),'required'=>$rule['required']??true];if($type==='secret'){$value='';$attributes=['autocomplete'=>'new-password','maxlength'=>$rule['max']??1024,'placeholder'=>'Leave blank to keep the current value'];}$control=admincfg_input($name,$value,in_array($type,['int','number'],true)?'number':($type==='secret'?'password':(in_array($type,['url','color','email'],true)?$type:'text')),$attributes);}
        $html.=admincfg_field($name,$rule['label']??$name,$rule['description']??'',$control);
    }return $html;
}
function admincfg_lookup_registry(): \WebEngine\Backend\Config\LookupRegistry
{
    static $instance = null;
    if ($instance === null) {
        $instance = new \WebEngine\Backend\Config\LookupRegistry();
    }
    return $instance;
}
function admincfg_schema_registry(array $definitions = [], array $presets = []): \WebEngine\Backend\Config\SchemaRegistry
{
    return new \WebEngine\Backend\Config\SchemaRegistry($definitions, $presets);
}
function admincfg_schema_renderer(?\WebEngine\Backend\Config\LookupRegistry $lookups = null): \WebEngine\Backend\Config\SchemaRenderer
{
    return new \WebEngine\Backend\Config\SchemaRenderer($lookups ?? admincfg_lookup_registry());
}
function admincfg_schema_handler(?\WebEngine\Backend\Config\LookupRegistry $lookups = null): \WebEngine\Backend\Config\SchemaHandler
{
    $repo = (function_exists('backend') && method_exists(backend(), 'config')) ? backend()->config() : null;
    $repoObj = $repo instanceof \WebEngine\Backend\Config\Repository ? $repo : null;
    $logger = (function_exists('backend') && method_exists(backend(), 'logger')) ? backend()->logger() : null;
    $loggerObj = $logger instanceof \WebEngine\Backend\Support\Logger ? $logger : null;
    return new \WebEngine\Backend\Config\SchemaHandler($lookups ?? admincfg_lookup_registry(), $repoObj, $loggerObj);
}
function admincfg_installed(string $directory,string $entry,array $labels=[]): array
{
    $choices=[];foreach(glob(rtrim($directory,'/\\').'/*',GLOB_ONLYDIR)?:[] as $path){$name=basename($path);if(preg_match('/^[A-Za-z0-9_-]+$/D',$name)&&is_file($path.'/'.$entry))$choices[$name]=$labels[$name]??ucwords(str_replace(['_','-'],' ',$name));}asort($choices,SORT_NATURAL|SORT_FLAG_CASE);return $choices;
}
function admincfg_database_choices(): array
{
    $choices=[];
    try{
        if(!class_exists('Connection'))return [];
        $rows=Connection::Database('MuOnline')->query_fetch('SELECT name FROM sys.databases WHERE state = 0 ORDER BY name');
        foreach(is_array($rows)?$rows:[] as $row)if(is_string($row['name']??null))$choices[$row['name']]=$row['name'];
    }catch(Throwable $error){/* A new deployment may not have a working current connection. */}
    return $choices;
}
function admincfg_search_term($value,string $label): string
{
    $term=admincfg_text($value,$label,10);
    if(!preg_match('/^[A-Za-z0-9_]{3,10}$/D',$term))throw new DomainException($label.' must contain 3–10 letters, numbers or underscores.');return $term;
}
function admincfg_account_url($id, string $account = ''): string
{
    if(is_scalar($id)) {
        $value = (string)$id;
        if(ctype_digit($value) && (int)$value > 0) return admincp_base('players&view=accounts&id='.rawurlencode($value));
    }
    if($account !== '') {
        return admincp_base('players&view=accounts&account='.rawurlencode($account));
    }
    return '';
}
function admincfg_search_page(string $kind,$gameDb,$accountDb,$common,string $action=''): void
{
    $settings=['account'=>['Search accounts','Account username','search_request','search_account',50],'character'=>['Search characters','Character name','search_request','search_character',10],'ban'=>['Search bans','Account username','search_request','search_ban',25],'ip'=>['Accounts from IP','IP address','ip_address','search_ip',200]];
    if(!isset($settings[$kind]))throw new InvalidArgumentException('Invalid search page.');
    [$title,$label,$name,$button,$limit]=$settings[$kind];$raw=$_POST[$name]??'';
    echo '<h1 class="page-header">'.admincfg_escape($title).'</h1><section class="card admin-config-card"><div class="card-body"><form method="post"'.($action!==''?' action="'.admincfg_escape($action).'"':'').'>'.csrf_field();
    echo admincfg_field($name,$label,$kind==='ip'?'Enter a complete IPv4 or IPv6 address.':'Enter 3–10 letters, numbers or underscores. Partial names are supported.',admincfg_input($name,is_string($raw)?$raw:'','text',['maxlength'=>$kind==='ip'?45:10,'required'=>true]));
    echo '<button type="submit" class="btn btn-primary" name="'.admincfg_escape($button).'" value="1">Search</button></form>';
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        try{
            if(!csrf_validate())throw new DomainException('Invalid CSRF token. Refresh and try again.');$database=config('SQL_USE_2_DB',true)?$accountDb:$gameDb;
            if($kind==='ip'){$term=admincfg_text($raw,'IP address',45);if(!filter_var($term,FILTER_VALIDATE_IP))throw new DomainException('Enter a valid IPv4 or IPv6 address.');$pattern=$term;}
            else{$term=admincfg_search_term($raw,$label);$pattern='%'.strtr($term,['_'=>'[_]']).'%';}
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
            $guidSelect = $hasGuid ? '[' . $guidCol . ']' : ('[' . $userCol . '] AS [' . $guidCol . ']');
            if($kind==='account')$sql='SELECT TOP 50 ' . $guidSelect . ', [' . $userCol . '] FROM '._TBL_MI_.' WHERE [' . $userCol . '] LIKE ? ORDER BY [' . $userCol . ']';
            elseif($kind==='character'){$database=$gameDb;$sql='SELECT TOP 10 '._CLMN_CHR_NAME_.', '._CLMN_CHR_ACCID_.' FROM '._TBL_CHR_.' WHERE '._CLMN_CHR_NAME_.' LIKE ? ORDER BY '._CLMN_CHR_NAME_;}
            elseif($kind==='ban')$sql='SELECT TOP 25 account_id, banned_by, ban_type, ban_date, ban_days, ban_reason FROM '.ZendaWeb_BAN_LOG.' WHERE account_id LIKE ? ORDER BY ban_date DESC';
            else $sql='SELECT TOP 200 '._CLMN_MS_MEMBID_.' FROM '._TBL_MS_.' WHERE '._CLMN_MS_IP_.' = ? GROUP BY '._CLMN_MS_MEMBID_.' ORDER BY '._CLMN_MS_MEMBID_;
            $rows=method_exists($database,'fetchAllOrFail')?$database->fetchAllOrFail($sql,[$pattern]):$database->query_fetch($sql,[$pattern]);if($rows===false)throw new DomainException('The database search is unavailable. Try again.');
            if(!$rows)message('warning','No matching records found.');else{
                echo '<h2 class="h5 mt-4">Results for '.admincfg_escape($term).' (up to '.$limit.')</h2><div class="table-responsive"><table class="table table-striped"><thead><tr>';
                if($kind==='ban')echo '<th>Account</th><th>Banned by</th><th>Type</th><th>Date</th><th>Days</th><th>Reason</th>';else echo '<th>'.($kind==='character'?'Character':'Account').'</th><th>Details</th>';echo '</tr></thead><tbody>';
                foreach($rows as $row){echo '<tr>';
                    if($kind==='ban'){
                        foreach(['account_id','banned_by'] as $column){$username=(string)($row[$column]??'');$url=admincfg_account_url($common->retrieveUserID($username), $username);echo '<td>'.($url!==''?'<a href="'.admincfg_escape($url).'">'.admincfg_escape($username).'</a>':admincfg_escape($username)).'</td>';}
                        $timestamp=is_numeric($row['ban_date']??null)?(int)$row['ban_date']:0;echo '<td>'.(($row['ban_type']??'')==='temporal'?'Temporary':'Permanent').'</td><td>'.admincfg_escape($timestamp>0?date('Y-m-d H:i',$timestamp):'Unknown').'</td><td>'.admincfg_escape($row['ban_days']??'').'</td><td><details><summary>View reason</summary><p>'.admincfg_escape($row['ban_reason']??'').'</p></details></td>';
                    }else{
                        $username=(string)($row[$kind==='character'?_CLMN_CHR_NAME_:($kind==='ip'?_CLMN_MS_MEMBID_:_CLMN_USERNM_)]??'');$id=$kind==='account'?($row[_CLMN_MEMBID_]??null):$common->retrieveUserID((string)($row[$kind==='character'?_CLMN_CHR_ACCID_:_CLMN_MS_MEMBID_]??''));$url=admincfg_account_url($id, $username);
                        echo '<td>'.admincfg_escape($username).'</td><td>'.($url!==''?'<a class="btn btn-sm btn-outline-primary" href="'.admincfg_escape($url).'">Account information</a>':'Account unavailable');
                        if($kind==='character'&&(!function_exists('admincp_allowed')||admincp_allowed('players')))echo ' <a class="btn btn-sm btn-outline-primary" href="'.admincfg_escape(admincp_base('players&view=characters&name='.rawurlencode($username))).'">Edit character</a>';echo '</td>';
                    }echo '</tr>';
                }echo '</tbody></table></div>';
            }
        }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
    }echo '</div></section>';
}
function admincfg_internal_link($value): string
{
    $text=admincfg_text($value,'Internal page',1024,false);if($text==='')return '';
    if(preg_match('/[\x00-\x20\x7f\\\\]/',$text))throw new DomainException('Internal pages must be relative website paths.');$parts=parse_url($text);
    if(!is_array($parts)||isset($parts['scheme'])||isset($parts['host'])||isset($parts['user'])||isset($parts['pass']))throw new DomainException('Use the External link type for complete URLs.');$path=rawurldecode($parts['path']??'');
    if($path!==''&&!preg_match('/^[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)*\/?$/D',$path))throw new DomainException('Internal pages must use safe relative paths, without parent folders.');return $text;
}
function admincfg_pages(string $directory): array
{
    $labels=['events'=>'Event calendar','rankings'=>'Rankings','myaccount'=>'My Account','character'=>'Character panel','guilds'=>'Guild panel','voteshop'=>'Community Rewards','vipshop'=>'VIP store','supporttickets'=>'Support tickets','mypassword'=>'Change password','myemail'=>'Change email','addstats'=>'Add stats','clearpk'=>'Clear PK','resetstats'=>'Reset stats','clearskilltree'=>'Clear skill tree','forgotpassword'=>'Password recovery','buyzen'=>'Buy Zen','castlesiege'=>'Castle Siege','changelogs'=>'Changelogs'];
    $choices=[''=>'Home'];foreach([''=>'Website','usercp/'=>'Player account'] as $prefix=>$group){foreach(glob(rtrim($directory,'/\\').'/'.$prefix.'*.php')?:[] as $path){$name=basename($path,'.php');if(in_array($name,['usercp','verifyemail','logout','newrankings'],true))continue;$choices[$prefix.$name]=$group.' — '.($labels[$name]??ucwords(str_replace(['_','-'],' ',$name)));}}return $choices;
}
function admincfg_phrases(string $languageDirectory): array
{
    require_once dirname(__DIR__,2).'/includes/backend/src/Localization/Catalog.php';
    $phrases=(new \WebEngine\Backend\Localization\Catalog($languageDirectory))->bundle('en')['legacy']??[];$choices=[];
    foreach($phrases as $key=>$value)if(is_string($value)&&preg_match('/^(?:menu_txt_|usercp_menu_txt_|character_menu_title$|guilds_menu_title$)/',$key))$choices[$key]=strip_tags($value).' — '.$key;return $choices;
}
function admincfg_menu_icon($value,string $menu): string
{
    $icon=admincfg_text($value,'Icon',200,false);if($icon==='')return $menu==='usercp'?'usercp_default.png':'';
    if($menu==='usercp'&&preg_match('/^[A-Za-z0-9_-]+\.(?:png|jpg|jpeg|gif|svg|webp)$/Di',$icon))return $icon;$classes=$icon;
    if(preg_match('/^<i\s+class=(?:"([^"]+)"|\x27([^\x27]+)\x27)\s*>\s*<\/i>$/D',$icon,$match))$classes=$match[1]!==''?$match[1]:$match[2];
    if(!preg_match('/^(?:fa|fas|far|fab|fa-solid|fa-regular|fa-brands)(?:\s+fa-[a-z0-9-]+)+$/D',$classes))throw new DomainException('Choose a Font Awesome icon or a template image filename.');return $menu==='navbar'?'<i class="'.$classes.'"></i>':$classes;
}
function admincfg_menu_icons(string $menu,string $template): array
{
    $icons=[];if($menu==='navbar')foreach(['fa-home'=>'Home','fa-user'=>'Account','fa-users'=>'Community','fa-trophy'=>'Rankings','fa-crown'=>'VIP','fa-calendar-days'=>'Events','fa-download'=>'Downloads','fa-circle-info'=>'Information','fa-headset'=>'Support','fa-gift'=>'Rewards','fa-gamepad'=>'Game','fa-shield'=>'Guild','fa-store'=>'Store','fa-coins'=>'Coins','fa-right-to-bracket'=>'Log in','fa-right-from-bracket'=>'Log out'] as $class=>$label)$icons['<i class="fa-solid '.$class.'"></i>']=$label;
    if($menu==='navbar')$icons=[''=>'No icon','<i class="fa-solid fa-ticket"></i>'=>'Lottery']+$icons;else foreach(glob(rtrim($template,'/\\').'/img/icons/*')?:[] as $path)if(is_file($path)&&preg_match('/\.(?:png|jpg|jpeg|gif|svg|webp)$/i',$path))$icons[basename($path)]='Image — '.ucwords(str_replace(['_','-'],' ',pathinfo($path,PATHINFO_FILENAME)));return $icons;
}
function admincfg_menu_element(array $input,string $menu,array $existing=[]): array
{
    $type=admincfg_choice($input['type']??null,'link type',['internal','external']);$phrase=admincfg_identifier($input['phrase']??null,'Menu phrase');
    $link=$type==='external'?admincfg_url($input['external_url']??null,'External link',true):admincfg_internal_link(($input['page']??'')==='__custom__'?($input['custom_path']??null):($input['page']??null));
    return array_replace($existing,['active'=>admincfg_bool($input['active']??null,'visibility status'),'type'=>$type,'phrase'=>$phrase,'icon'=>admincfg_menu_icon($input['icon']??'',$menu),'link'=>$link,'visibility'=>admincfg_choice($input['visibility']??null,'audience',['user','guest','always']),'newtab'=>admincfg_bool($input['newtab']??null,'new tab'),'order'=>admincfg_integer($input['order']??null,'Menu order',0,99999),'group'=>admincfg_choice($input['group']??'main','menu group',['main','extras']),'glow'=>admincfg_glow_color($input['glow']??'',(string)($existing['glow']??''))]);
}

/** Neon tone of a menu entry; an empty value keeps the automatic palette tone. */
function admincfg_glow_color($value,string $fallback=''): string
{
    $value=is_string($value)||is_int($value)?trim((string)$value):'';
    if($value===''&&$fallback!=='')$value=$fallback;
    if($value==='')return '';
    if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$value))throw new DomainException('Choose a valid glow colour for this menu entry.');
    return strtolower($value);
}

/** @return array<string,string> */
function admincfg_glow_choices(): array
{
    $names=['#4ac7ff'=>'Cyan','#a78bfa'=>'Violet','#34d399'=>'Emerald','#fbbf24'=>'Gold','#fb7185'=>'Rose','#22d3ee'=>'Sky','#f97316'=>'Orange','#a3e635'=>'Lime','#f472b6'=>'Pink','#38bdf8'=>'Azure'];
    $choices=[''=>'Automatic'];
    foreach(\WebEngine\Backend\PublicSite\Presentation::instance()->navbarGlow()['palette'] as $tone)$choices[$tone]=$names[$tone]??'';
    return $choices;
}
function admincfg_admin_accounts(array $levels,array $current,string $self,$newUser='',$newLevel='1'): array
{
    $owner=\WebEngine\Backend\Security\AdminPolicy::ownerLevel($current);$updated=$current;
    foreach($levels as $username=>$level){
        if(!array_key_exists($username,$current))throw new DomainException('Refresh the administrator list before changing an unknown account.');
        $level=admincfg_integer($level,'Access level',0,100);if($level===0)unset($updated[$username]);else $updated[$username]=$level;
    }
    $newUser=admincfg_text($newUser,'New administrator account',10,false);
    if($newUser!==''){
        if(!preg_match('/^[A-Za-z0-9_]{1,10}$/D',$newUser))throw new DomainException('Use a valid game account name for the new administrator.');
        foreach(array_keys($current) as $username)if(strcasecmp((string)$username,$newUser)===0)throw new DomainException('This account is already an administrator.');
        $updated[$newUser]=admincfg_integer($newLevel,'New access level',1,100);
    }
    if(!$updated)throw new DomainException('Keep at least one administrator.');
    if(\WebEngine\Backend\Security\AdminPolicy::level($updated,$self)<$owner||!\WebEngine\Backend\Security\AdminPolicy::isOwner($updated,$self))throw new DomainException('Keep your own account at owner level to avoid losing configuration access. Raise your level first when adding an owner with a higher level.');
    return $updated;
}
function admincfg_menu_page(string $menu,string $title): void
{
    echo '<section class="admin-menu-workspace"><header class="menu-workspace-heading"><div><span class="menu-eyebrow">WEBSITE EXPERIENCE</span><h1>'.admincfg_escape($title).'</h1><p>'.($menu==='navbar'?'Shape the links visitors use to explore your website.':'Organize the services players see in their account panel.').'</p></div><a class="btn btn-primary" href="#'.admincfg_escape($menu).'-new-entry"><i class="fas fa-plus" aria-hidden="true"></i> Add menu entry</a></header>';
    try{
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{
            if(!csrf_validate())throw new DomainException('Invalid CSRF token. Refresh and try again.');
            $action=admincfg_choice($_POST['action']??null,'menu action',['save','add','delete']);
            backend()->config()->update($menu,static function(array $old)use($action,$menu):array{
                if($action!=='add'){$id=admincfg_text($_POST['id']??null,'Menu entry',20);if(!ctype_digit($id)||!array_key_exists((int)$id,$old))throw new DomainException('That menu entry no longer exists. Refresh and try again.');$id=(int)$id;}
                if($action==='delete')unset($old[$id]);elseif($action==='add')$old[]=admincfg_menu_element($_POST,$menu);else $old[$id]=admincfg_menu_element($_POST,$menu,$old[$id]);
                uasort($old,static function($left,$right):int{return (int)($left['order']??0)<=>(int)($right['order']??0);});return $old;
            });message('success','Menu changes saved.');
            }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
        }
        $entries=backend()->config()->json($menu);$pages=admincfg_pages(__PATH_MODULES__);$pages['__custom__']='Custom internal path';
        $phrases=admincfg_phrases(__PATH_LANGUAGES__);$icons=admincfg_menu_icons($menu,__PATH_TEMPLATES__.config('website_template',true));
        $shown=count(array_filter($entries,static function($entry):bool{return !empty($entry['active']);}));
        echo '<div class="menu-workspace-stats"><div><strong>'.count($entries).'</strong><span>Total entries</span></div><div><strong>'.$shown.'</strong><span>Shown in menu</span></div><div><strong>'.(count($entries)-$shown).'</strong><span>Hidden entries</span></div><p><i class="fas fa-sort-amount-down" aria-hidden="true"></i> Lower display order values appear first.<small>Save each entry to apply its changes.</small></p></div>';
        echo '<div class="menu-workspace-tools"><label class="menu-entry-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" data-menu-search placeholder="Find a label or destination" aria-label="Search menu entries" autocomplete="off"></label><select data-menu-status aria-label="Filter menu entries by status"><option value="all">All entries</option><option value="shown">Shown entries</option><option value="hidden">Hidden entries</option></select><button type="button" class="menu-expand-all" data-menu-expand>Expand all</button></div><div class="menu-entry-list">';
        $position=0;
        foreach($entries+['new'=>['active'=>true,'type'=>'internal','phrase'=>'menu_txt_1','icon'=>$menu==='usercp'?'usercp_default.png':'','link'=>'','visibility'=>$menu==='usercp'?'user':'always','newtab'=>false,'order'=>100]] as $id=>$entry){
            $new=$id==='new';$entry=array_replace(['active'=>true,'type'=>'internal','phrase'=>'menu_txt_1','icon'=>'','link'=>'','visibility'=>'always','newtab'=>false,'order'=>100],$entry);
            $titleText=$new?'Add menu entry':($phrases[$entry['phrase']]??$entry['phrase']);
            $titleParts=explode(' — ',$titleText,2);$titleText=$titleParts[0];
            $audience=['always'=>'Everyone','user'=>'Signed-in players','guest'=>'Guests'];
            $html='<details class="menu-entry'.($new?' menu-entry-new':'').'"'.($new?' id="entry" open':' data-menu-entry data-menu-state="'.(!empty($entry['active'])?'shown':'hidden').'"'.($position===0?' open':'')).'><summary class="menu-entry-summary"><span class="menu-entry-symbol"><i class="'.($new?'fas fa-plus':($entry['type']==='external'?'fas fa-external-link-alt':'fas fa-link')).'" aria-hidden="true"></i></span><span class="menu-entry-summary-copy"><b>'.admincfg_escape($titleText).'</b><small>'.($new?'Choose a destination, label and audience.':admincfg_escape($entry['link']===''?'Home /':$entry['link'])).'</small></span>';
            if(!$new)$html.='<span class="menu-entry-audience">'.admincfg_escape($audience[$entry['visibility']]??$entry['visibility']).'</span><span class="menu-entry-order">Order <b>'.(int)$entry['order'].'</b></span><span class="menu-entry-state'.(!empty($entry['active'])?' is-shown':'').'">'.(!empty($entry['active'])?'Shown':'Hidden').'</span>';
            $html.='<i class="fas fa-chevron-down menu-entry-chevron" aria-hidden="true"></i></summary><div class="menu-entry-editor"><form method="post" action="'.admincfg_escape(admincp_base('navbar&menu='.$menu)).'">'.csrf_field();
            if(!$new)$html.='<input type="hidden" name="id" value="'.admincfg_escape($id).'">';$html.='<div class="admin-config-grid">';
            $html.=admincfg_field('type','Link type','Internal opens a page on this website; external opens another website.',str_replace('<select ','<select data-admin-link-type ',admincfg_select('type',['internal'=>'Website page','external'=>'External website'],$entry['type'],false)));
            $internal=$entry['type']==='internal'?(string)$entry['link']:'';$selectedPage=array_key_exists($internal,$pages)?$internal:'__custom__';
            $html.='<div data-admin-link-internal'.($entry['type']!=='internal'?' hidden':'').'>'.admincfg_field('page','Website page','Select any installed public or account page.',admincfg_select('page',$pages,$selectedPage,false)).'<div data-menu-custom-path'.($selectedPage!=='__custom__'?' hidden':'').'>'.admincfg_field('custom_path','Custom internal path','Example: rankings/top-resets.',admincfg_input('custom_path',$selectedPage==='__custom__'?$internal:'','text',['maxlength'=>1024])).'</div></div>';
            $html.='<div data-admin-link-external'.($entry['type']!=='external'?' hidden':'').'>'.admincfg_field('external_url','External URL','Example: https://your-community.example/.',admincfg_input('external_url',$entry['type']==='external'?$entry['link']:'','url',['maxlength'=>2048])).'</div>';
            $html.=admincfg_field('phrase','Translated label','Each phrase uses the visitor’s website language. Existing custom phrase IDs remain available.',admincfg_select('phrase',$phrases,$entry['phrase']));
            $html.=admincfg_field('icon','Icon','Choose a supported symbol or an image installed with the template.',admincfg_select('icon',$icons,$entry['icon']));
            if($menu==='navbar'){
                $html.=admincfg_field('group','Menu group','Main menu entries stay in the navigation strip. EXTRAS entries move into the extras dropdown.',admincfg_select('group',['main'=>'Main menu','extras'=>'EXTRAS dropdown'],(string)($entry['group']??'main')));
                $html.=admincfg_field('glow','Glow colour','Neon tone of this tab in the website menu. Automatic assigns the next tone of the palette.',admincfg_select('glow',admincfg_glow_choices(),(string)($entry['glow']??'')));
            }
            $html.=admincfg_field('visibility','Audience','Show this entry to everyone, signed-in players or guests.',admincfg_select('visibility',['always'=>'Everyone','user'=>'Signed-in players','guest'=>'Guests'],$entry['visibility'],false));
            $html.=admincfg_field('active','Status','Hidden entries stay configured for later use.',admincfg_select('active',['1'=>'Shown','0'=>'Hidden'],$entry['active']?'1':'0',false));
            $html.=admincfg_field('newtab','Open in','Choose where the destination opens.',admincfg_select('newtab',['0'=>'Current tab','1'=>'New tab'],$entry['newtab']?'1':'0',false));
            $html.=admincfg_field('order','Display order','Lower values come first. Entries with equal values keep their relative order.',admincfg_input('order',$entry['order'],'number',['min'=>0,'max'=>99999,'step'=>1,'required'=>true]));
            $html.='</div><div class="admin-config-actions"><button class="btn btn-primary" type="submit" name="action" value="'.($new?'add':'save').'">'.($new?'Add entry':'Save entry').'</button>';
            if(!$new)$html.='<button class="btn btn-outline-danger" type="submit" name="action" value="delete" formnovalidate data-admin-confirm="Remove this menu entry?">Remove entry</button>';
            $html.='</div></form></div></details>';
            // Each card has its own form; labels and controls need unique document IDs.
            echo preg_replace_callback('/\b(id|for)="([^"]+)"/',static function(array $match)use($menu,$id):string{return $match[1].'="'.admincfg_escape($menu.'-'.$id.'-').$match[2].'"';},$html);
            $position++;
        }
        echo '</div><p class="menu-search-empty" data-menu-empty role="status" hidden>No menu entries match your filters.</p><aside class="menu-workspace-tip"><i class="far fa-lightbulb" aria-hidden="true"></i><p><strong>Labels follow the visitor’s language.</strong> Choose a translated label for each entry. Hidden entries keep their settings, so you can show them again later.</p></aside>';
    }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
    echo '</section>';
}
