<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Admin\MediaService;
use ZendaMod\CommerceCore\Admin\Workspace;
use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Security\AuditLogger;
use ZendaMod\CommerceCore\Security\CredentialVault;
use ZendaMod\CommerceCore\Security\Guard;
use ZendaMod\CommerceCore\Security\UploadSanitizer;

/** Pure identity/configuration and owned-file fixtures. No installed bootstrap or connection. */
return static function(callable $check,callable $throws):void {
    $administrators=['Owner'=>100,'Admin'=>50,'Moderator'=>1];$now=1600000000;$token=str_repeat('a',64);
    $session=['valid'=>true,'userid'=>1,'username'=>'Owner','csrf_token'=>$token,'admincp_verified_at'=>$now,'admincp_verified_user'=>'Owner'];
    $check(Guard::owner($administrators,$session,$now)==='Owner','Owner identity uses native elevation.');
    foreach (['Admin','Moderator','Missing'] as $actor) {
        $other=$session;$other['username']=$actor;$other['admincp_verified_user']=$actor;
        $throws(static function()use($administrators,$other,$now){Guard::owner($administrators,$other,$now);},'Lower roles cannot enter Core administration.');
    }
    $throws(static function()use($administrators,$session,$now){Guard::owner($administrators,$session,$now+\WebEngine\Backend\Security\AdminElevation::LIFETIME);},'Expired elevation is rejected.');
    $loggedOut=$session;$loggedOut['valid']=false;
    $throws(static function()use($administrators,$loggedOut,$now){Guard::owner($administrators,$loggedOut,$now);},'A stale elevated username is not authentication.');
    $input=['csrf_token'=>$token,'commerce_complete'=>'1'];
    $check(Guard::mutation($administrators,$session,['REQUEST_METHOD'=>'POST'],$input,$now)==='Owner','A complete token-protected native POST is authorized.');
    foreach ([['REQUEST_METHOD'=>'GET'],['REQUEST_METHOD'=>'PUT']] as $server) $throws(static function()use($administrators,$session,$input,$now,$server){Guard::mutation($administrators,$session,$server,$input,$now);},'Mutation method must be POST.');
    foreach ([['csrf_token'=>'bad','commerce_complete'=>'1'],['csrf_token'=>[$token],'commerce_complete'=>'1'],['csrf_token'=>$token],['csrf_token'=>$token,'commerce_complete'=>['1']]] as $invalid) {
        $throws(static function()use($administrators,$session,$invalid,$now){Guard::mutation($administrators,$session,['REQUEST_METHOD'=>'POST'],$invalid,$now);},'Invalid tokens and truncated forms are rejected.');
    }
    $check(Workspace::tab('catalog')==='catalog','Catalog tab is allowlisted.');
    foreach (['../setup',['setup'],'unsupported'] as $invalid) $throws(static function()use($invalid){Workspace::tab($invalid);},'Arbitrary admin tab paths are rejected.');
    $check(Workspace::integer('9223372036854775807','ID')===PHP_INT_MAX,'BIGINT queue IDs retain full native precision.');
    foreach (['9223372036854775808','1e3','01',-1,[],null] as $invalid) $throws(static function()use($invalid){Workspace::integer($invalid,'ID');},'Ambiguous and overflowing IDs are rejected.');
    $check(Workspace::json('{"ZEN":{"maximum":2000000000,"active":false}}','Currencies')['ZEN']['active']===false,'JSON editor retains booleans and integer types.');
    foreach (['null','true','{bad',str_repeat(' ',524289)] as $invalid) $throws(static function()use($invalid){Workspace::json($invalid,'JSON');},'Invalid and oversized editor input is rejected.');
    $fake=new class {
        public array $saved=[];public array $calls=[];
        public function settings():array{return Settings::defaults();}
        public function saveSettings(array $values,string $actor,string $ip):void{$this->saved=$values;$this->calls[]=['settings',$actor,$ip];}
        public function diagnose():array{return ['verified'=>false,'read_only'=>true];}
        public function migrations(){return new class {public function apply(string $actor,string $ip):array{return [];}public function status():array{return [['version'=>'001_core','status'=>'PENDING']];}};}
        public function economy(){return new class {public function retry(int $id,string $actor,string $ip):void{}public function refund(int $id,string $actor,string $ip):void{}public function history():array{return [];}public function queue():array{return [];}};}
        public function recipes(){return new class {public function save(array $recipe,string $actor,string $ip):array{return $recipe;}public function list():array{return [];}};}
        public function catalog(){return new class {public function versions():array{return [];}public function active():?array{return null;}};}
        public function validateCompatibility(array $settings = []): array {
            return [
                'ok' => true,
                'compatible' => true,
                'profile' => $settings['profile'] ?? 'kayito97k',
                'subsystems' => [
                    'storage' => ['enabled' => false, 'compatible' => true, 'errors' => []],
                    'economy' => ['enabled' => false, 'compatible' => true, 'errors' => []],
                    'recipes' => ['enabled' => false, 'compatible' => true, 'errors' => []],
                ],
                'errors' => [],
                'warnings' => [],
            ];
        }
    };
    $workspace=new Workspace($fake);
    $throws(static function()use($workspace){$workspace->dispatch(['commerce_action'=>'arbitrary'],[],'Owner','127.0.0.1');},'Unknown state-changing actions are rejected.');
    foreach (['migrate','retry','refund'] as $action) $throws(static function()use($workspace,$action){$workspace->dispatch(['commerce_action'=>$action],[],'Owner','127.0.0.1');},'Schema/delivery/compensation requires an explicit confirmation.');
    $check($workspace->dispatch(['commerce_action'=>'diagnose'],[],'Owner','127.0.0.1')['diagnostics']['read_only'],'Diagnostics return schema evidence without enabling writes.');
    $check($workspace->view('catalog')['items']===[],'An empty catalog does not invent active items.');
    $values=['profile'=>'kayito97k','codec'=>'kayito97k-10','item_bytes'=>'10','disconnect_grace_seconds'=>'60','enabled'=>'0','format_verified'=>'0','format_evidence'=>'','mappings'=>'{}','serial'=>'{}','offline_activity'=>'[]','codec_layout'=>'{}','subsystems'=>['storage'=>'0','economy'=>'0','recipes'=>'0']];
    $valTest=$values; $valTest['commerce_action']='validate_settings';
    $valOutcome=$workspace->dispatch($valTest,[],'Owner','127.0.0.1');
    $check($valOutcome['validation']['compatible']===true,'validate_settings returns database compatibility report without saving');
    $extracted=$workspace->extractSettings($values);
    $check($extracted['enabled']===false&&$extracted['item_bytes']===10,'Settings convert native controls into typed domain values.');
    $unsafeValues=$values;$unsafeValues['allow_unreviewed_serial_allocator']='1';
    $check($workspace->extractSettings($unsafeValues)['allow_unreviewed_serial_allocator']===true,'Admin settings read explicit unsafe override as boolean');
    $check($workspace->extractSettings($values)['allow_unreviewed_serial_allocator']===false,'Missing unchecked admin control restores strict mode');
    $unsafeValues['allow_unreviewed_serial_allocator']=['1'];
    $throws(static function()use($workspace,$unsafeValues){$workspace->extractSettings($unsafeValues);},'Malformed override checkbox cannot enable allocation');
    $weakApproval=$values;$weakApproval['format_verified']='1';$weakApproval['format_evidence']='test';
    $throws(static function()use($workspace,$weakApproval){Settings::assertFormatApproval($workspace->extractSettings($weakApproval));},'A format approval whose evidence is a placeholder is refused instead of being saved.');
    $statedApproval=$values;$statedApproval['format_verified']='1';$statedApproval['format_evidence']='Kayito 97k ten-byte layout verified against the live inventory column width.';
    Settings::assertFormatApproval($workspace->extractSettings($statedApproval));
    $check(true,'A format approval with substantive evidence is accepted as a grant.');
    $bad=$values;$bad['enabled']='yes';
    $throws(static function()use($workspace,$bad){$workspace->extractSettings($bad);},'Unknown boolean values are rejected instead of disabling silently.');
    // The universal draft is the only authority that sets up and configures commerce.
    foreach (['save_settings','preset','sync_server_mode','auto_configure','easy_setup'] as $action) {
        $refused=null;
        $request=$values;$request['commerce_action']=$action;
        try{$workspace->dispatch($request,[],'Owner','127.0.0.1');}catch(\DomainException $error){$refused=$error;}
        $check($refused instanceof \DomainException&&strpos($refused->getMessage(),'universal draft')!==false,
            'Commerce Core setup refuses and names the universal draft: '.$action);
        $check(empty($fake->saved),'Commerce Core setup writes nothing: '.$action);
    }
    $autoDetectRes=$workspace->dispatch(['commerce_action'=>'auto_detect'],[],'Owner','127.0.0.1');
    $check(isset($autoDetectRes['auto_detect']['settings'])&&isset($autoDetectRes['validation']['compatible']),'auto_detect previews detected configuration and compatibility without mutating state.');
    $detectorDb=new class implements SqlConnectionInterface {
        public function driver():string{return 'synthetic';}
        public function inTransaction():bool{return false;}
        public function fetchAll(string $sql,array $params=[]):array{
            if(strpos($sql,'sys.indexes')!==false){
                return [
                    ['schema_name'=>'dbo','table_name'=>'MEMB_INFO','index_id'=>1,'column_name'=>'memb___id'],
                    ['schema_name'=>'dbo','table_name'=>'MEMB_STAT','index_id'=>1,'column_name'=>'memb___id'],
                    ['schema_name'=>'dbo','table_name'=>'Character','index_id'=>1,'column_name'=>'Name'],
                    ['schema_name'=>'dbo','table_name'=>'warehouse','index_id'=>1,'column_name'=>'AccountID'],
                    ['schema_name'=>'dbo','table_name'=>'GoldenArcherCoin','index_id'=>1,'column_name'=>'AccountID'],
                ];
            }
            if(strpos($sql,'sys.columns')!==false){
                return [
                    ['schema_name'=>'dbo','table_name'=>'MEMB_INFO','column_name'=>'memb___id','data_type'=>'varchar','max_length'=>10,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'MEMB_INFO','column_name'=>'bloc_code','data_type'=>'char','max_length'=>1,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'MEMB_INFO','column_name'=>'sno__numb','data_type'=>'char','max_length'=>13,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'MEMB_STAT','column_name'=>'memb___id','data_type'=>'varchar','max_length'=>10,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'MEMB_STAT','column_name'=>'ConnectStat','data_type'=>'tinyint','max_length'=>1,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>3,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'MEMB_STAT','column_name'=>'DisConnectTM','data_type'=>'smalldatetime','max_length'=>4,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>16,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'AccountID','data_type'=>'varchar','max_length'=>10,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'Name','data_type'=>'varchar','max_length'=>10,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'cLevel','data_type'=>'smallint','max_length'=>2,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>5,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'Class','data_type'=>'tinyint','max_length'=>1,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>3,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'Resets','data_type'=>'int','max_length'=>4,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'GrandResets','data_type'=>'int','max_length'=>4,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'CtlCode','data_type'=>'tinyint','max_length'=>1,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>3,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'Inventory','data_type'=>'varbinary','max_length'=>760,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'Character','column_name'=>'Money','data_type'=>'int','max_length'=>4,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'warehouse','column_name'=>'AccountID','data_type'=>'varchar','max_length'=>10,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'warehouse','column_name'=>'Items','data_type'=>'varbinary','max_length'=>1200,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'warehouse','column_name'=>'Money','data_type'=>'int','max_length'=>4,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'warehouse','column_name'=>'pw','data_type'=>'smallint','max_length'=>2,'is_nullable'=>1,'is_identity'=>0,'is_computed'=>0,'precision'=>5,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'GoldenArcherCoin','column_name'=>'AccountID','data_type'=>'varchar','max_length'=>10,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>0,'scale'=>0],
                    ['schema_name'=>'dbo','table_name'=>'GoldenArcherCoin','column_name'=>'Renas','data_type'=>'int','max_length'=>4,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0],
                ];
            }
            if(strpos($sql,'sys.procedures')!==false){
                return [
                    ['schema_name'=>'dbo','procedure_name'=>'WZ_GetItemSerial','definition'=>'CREATE PROCEDURE WZ_GetItemSerial AS BEGIN SELECT @ItemSerial AS Result END'],
                ];
            }
            return [];
        }
        public function fetchOne(string $sql,array $params=[]):?array{return ['engine_edition'=>3,'database_name'=>'MuOnline','db'=>'MuOnline'];}
        public function execute(string $sql,array $params=[]):int{return 0;}
        public function transaction(callable $operation){return $operation($this);}
    };
    $detector=new \ZendaMod\CommerceCore\Domain\Diagnostics\SchemaAutoDetector($detectorDb);
    $detected=$detector->detect(Settings::defaults());
    $check($detected['ok']===true&&$detected['settings']['profile']==='kayito97k'&&$detected['settings']['item_bytes']===10&&$detected['settings']['serial']['column']==='Result'&&!empty($detected['settings']['currencies']['ZEN']['active'])&&!empty($detected['settings']['currencies']['RENAS']['active'])&&!$detected['settings']['enabled'],'SchemaAutoDetector discovers profile, byte width, procedure alias, and currencies from SQL catalog metadata.');
    $formValues=['profile'=>'kayito97k','codec'=>'kayito97k-10','item_bytes'=>'10','disconnect_grace_seconds'=>'60','enabled'=>'0','format_verified'=>'0','format_evidence'=>'','mappings_form'=>['account'=>['table'=>'MEMB_INFO','key'=>'memb___id']],'serial_form'=>['schema'=>'dbo','procedure'=>'WZ_GetItemSerial','column'=>'ItemCount'],'offline_activity'=>'[]','codec_layout'=>'{}','subsystems'=>['storage'=>'0','economy'=>'0','recipes'=>'0']];
    $formExtracted=$workspace->extractSettings($formValues);
    $check($formExtracted['mappings']['account']['table']==='MEMB_INFO'&&$formExtracted['serial']['bits']===32,'Structured form inputs for mappings and serial settings are normalized.');
    $workspace->dispatch(['commerce_action'=>'save_currencies','currencies'=>'{"ZEN":{"active":false,"maximum":2000000000}}'],[],'Owner','127.0.0.1');
    $check($fake->saved['currencies']['ZEN']['maximum']===2000000000,'Currency editor retains the Zen safety ceiling.');
    $workspace->dispatch(['commerce_action'=>'save_currencies','currencies_form'=>['ZEN'=>['database'=>'game','schema'=>'dbo','table'=>'Character','key'=>'Name','column'=>'Money','owner'=>'character','maximum'=>'2000000000','active'=>'1']]],[],'Owner','127.0.0.1');
    $check($fake->saved['currencies']['ZEN']['active']===true&&$fake->saved['currencies']['ZEN']['maximum']===2000000000,'Structured currency form inputs are normalized and validated.');
    $throws(static function()use($workspace){$workspace->dispatch(['commerce_action'=>'save_currencies','currencies'=>'{"ZEN":{"active":true,"maximum":2000000001}}'],[],'Owner','127.0.0.1');},'Over-limit currencies never reach persistence.');

    // -- The administration panel resolves the gateway one way --
    // The read path handed the deployment's gateway resolver to the feature
    // section and the write path did not, so a products mutation was written
    // through the global gateway while the screen that offered it had been
    // read through the deployment's. One page, two gateways.
    $asked=0;
    $resolver=static function()use(&$asked){++$asked;return new stdClass();};
    $resolved=new Workspace($fake,$resolver);
    $resolved->view('products');
    $refusal=null;
    try{$resolved->dispatch(['catalog_action'=>'product_status','product_id'=>'1','enabled'=>'1'],[],'Owner','127.0.0.1');}
    catch(\Throwable $error){$refusal=$error;}
    $check($asked===2,'The administration panel reads and writes through the same gateway resolver');
    $check($refusal instanceof \DomainException&&strpos($refusal->getMessage(),'cannot be used by the administration panel')!==false,
        'A gateway the deployment cannot use is reported instead of being replaced by the global one');

    // -- A feature section only calls a feature the gateway serves --
    // The section used to call the gateway by whatever name its
    // configuration carried, so an unknown name became a PHP error inside
    // the page rather than an answer the administrator could read.
    $unknown=new \ZendaMod\CommerceCore\Admin\AdminFeatureWorkspace($fake,['module'=>'mystery','label'=>'Mystery','feature'=>'mystery'],$resolver);
    $unknownView=$unknown->view('overview');
    $check(($unknownView['status']['available']??true)===false&&strpos((string)($unknownView['status']['detail']??''),'not available on this installation')!==false,
        'A feature section names an unknown feature instead of calling the gateway with it');

    $vault=new CredentialVault(base64_encode(str_repeat('K',32)));$ciphertext=$vault->encrypt('synthetic-credential');
    $check(strpos($ciphertext,'synthetic-credential')===false&&$vault->decrypt($ciphertext)==='synthetic-credential','Optional credentials use authenticated encryption.');
    $check($vault->encrypt('synthetic-credential')!==$ciphertext,'Encryption uses fresh nonces.');
    $tampered=$ciphertext;$tampered[10]=$tampered[10]==='A'?'B':'A';
    $throws(static function()use($vault,$tampered){$vault->decrypt($tampered);},'Credential tampering fails authentication.');
    $throws(static function(){new CredentialVault('not-a-key');},'The vault refuses a missing independent deployment key.');

    $directory=sys_get_temp_dir().DIRECTORY_SEPARATOR.'zendamod-commerce-admin-'.bin2hex(random_bytes(6));
    if (!mkdir($directory,0700)) throw new RuntimeException('Cannot create the owned administration fixture.');
    $files=[];
    try {
        $text=$directory.'/definition.txt';$files[]=$text;file_put_contents($text,"0\n0 1 1 \"Synthetic Sword\"\nend\n");
        $sanitizer=new UploadSanitizer(static function(string $path)use($directory):bool{return strpos($path,$directory.DIRECTORY_SEPARATOR)===0||strpos($path,$directory.'/')===0;});
        $upload=['tmp_name'=>$text,'name'=>'../../Item.txt','error'=>UPLOAD_ERR_OK];
        $check($sanitizer->inspect($upload,'definition')['extension']==='txt','Uploaded names never determine filesystem destinations.');
        $badUpload=$upload;$badUpload['name']='Item.php';$throws(static function()use($sanitizer,$badUpload){$sanitizer->inspect($badUpload,'definition');},'Executable upload extensions are rejected.');
        file_put_contents($text,'<?php echo "unsafe";');$throws(static function()use($sanitizer,$upload){$sanitizer->inspect($upload,'definition');},'Executable content hidden in a TXT definition is rejected.');
        file_put_contents($text,'<!DOCTYPE x [<!ENTITY a SYSTEM "file:///private">]><x/>');$upload['name']='Item.xml';$throws(static function()use($sanitizer,$upload){$sanitizer->inspect($upload,'definition');},'XML DTDs and external entities are rejected.');
        file_put_contents($text,str_repeat('a',UploadSanitizer::MAX_BYTES+1));$throws(static function()use($sanitizer,$upload){$sanitizer->inspect($upload,'definition');},'The upload cap is enforced on actual bytes.');
        $png=$directory.'/image.png';$files[]=$png;file_put_contents($png,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aLf8AAAAASUVORK5CYII='));
        $imageUpload=['tmp_name'=>$png,'name'=>'../../any-name.png','error'=>UPLOAD_ERR_OK];
        $check($sanitizer->inspect($imageUpload,'image')['mime']==='image/png','Image MIME and header are both verified.');
        $db=new class implements SqlConnectionInterface {
            public array $queries=[];public bool $active=false;public bool $fail=false;public ?array $alias=null;
            public function driver():string{return 'synthetic';}public function inTransaction():bool{return $this->active;}
            public function fetchAll(string $sql,array $params=[]):array{return [];}
            public function fetchOne(string $sql,array $params=[]):?array{return $this->alias;}
            public function execute(string $sql,array $params=[]):int{$this->queries[]=[$sql,$params];if($this->fail)throw new RuntimeException('Synthetic audit failure.');return 1;}
            public function transaction(callable $operation){$this->active=true;try{return $operation($this);}finally{$this->active=false;}}
        };
        $media=new MediaService($db,$directory,'dbo',$sanitizer);$metadata=$media->upload($imageUpload,0,1,'Owner','127.0.0.1');$files[]=$directory.'/'.$metadata['filename'];
        $check((bool)preg_match('/^0_1-[a-f0-9]{64}\.png$/D',$metadata['filename'])&&is_file(end($files)),'Media names depend only on validated address and content hash.');
        $check(count($db->queries)===2&&strpos($db->queries[1][0],'ZendaWeb_audit_logs')!==false,'Media alias and mandatory audit share one transaction.');
        $db->fail=true;$throws(static function()use($media,$imageUpload){$media->upload($imageUpload,0,1,'Owner','127.0.0.1');},'Audit failure rejects a media update.');
        $check(is_file($directory.'/'.$metadata['filename']),'A failed concurrent update cannot remove already referenced immutable content.');
        $throws(static function()use($db){(new AuditLogger($db))->record('Owner','127.0.0.1','config.save','core',[],[]);},'Audit cannot silently use another transaction owner.');
        $db->fail=false;$db->transaction(static function()use($db):void{(new AuditLogger($db))->record('Owner','127.0.0.1','config.save','core',[],['nested'=>['password'=>'hidden','value'=>1]]);});
        $last=$db->queries[count($db->queries)-1][1];$check(strpos($last['after'],'hidden')===false&&strpos($last['after'],'password')===false,'Administrative audit states redact nested credentials.');
    } finally {
        foreach (array_unique($files) as $file) if (is_file($file)) unlink($file);
        rmdir($directory);
    }
    $controller=file_get_contents(dirname(__DIR__,3).'/admincp/modules/commerce_core.php');
    $resolution=strpos($controller,'omniversalSdk()->itemCommerce()');
    $check($resolution!==false && strpos($controller,'Guard::owner')<$resolution,'Native controller authorizes before resolving SDK-backed services.');
    $check(strpos($controller,'Guard::mutation')!==false&&strpos($controller,"'/commerce_core/workspace.php'")!==false,'Native controller applies CSRF/completeness and a fixed view path.');

    // GalleryAssetService unit tests
    $galRefDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zm-gal-ref-' . bin2hex(random_bytes(4));
    $galCacheDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zm-gal-cache-' . bin2hex(random_bytes(4));
    $galItemDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zm-gal-items-' . bin2hex(random_bytes(4));
    try {
    mkdir($galRefDir . '/CollectionA/item_images/0', 0700, true);
    mkdir($galCacheDir, 0700, true);
    mkdir($galItemDir, 0700, true);
    file_put_contents($galRefDir . '/CollectionA/item_images/0/16.gif', 'GIF89a synthetic sword image');
    
    $galService = new \ZendaMod\CommerceCore\Admin\GalleryAssetService($galRefDir, $galCacheDir, $galItemDir);
    $indexed = $galService->index();
    $check($indexed['count'] === 1 && $indexed['items'][0]['g'] === 0 && $indexed['items'][0]['i'] === 16, 'GalleryAssetService indexes reference assets and identifies categories.');
    
    $searchRes = $galService->search(0);
    $check($searchRes['total'] === 1 && $searchRes['items'][0]['n'] === '16.gif', 'GalleryAssetService search filters by category.');
    
    $check($galService->resolvePath('../../escape') === null, 'GalleryAssetService rejects directory traversal.');
    
    $applied = $galService->applyToItem(0, 16, 'CollectionA/item_images/0/16.gif');
    $check($applied['ok'] && is_file($galItemDir . '/0_16.gif'), 'GalleryAssetService applies gallery asset to target item image.');
    $activeOnly = new \ZendaMod\CommerceCore\Admin\GalleryAssetService($galRefDir . '/not-installed', $galCacheDir . '/active-only', $galItemDir);
    $activeIndex = $activeOnly->index(true);
    $check($activeIndex['count'] === 1 && $activeIndex['items'][0]['p'] === '__active__/0_16.gif', 'Installed item miniatures remain available without developer reference assets.');
    $check($activeOnly->resolvePath('__active__/0_16.gif') === realpath($galItemDir . '/0_16.gif'), 'Active thumbnail paths resolve to the actual installed artwork.');
    } finally {
        // Active-only indexing may return without publishing a cache. Clean only
        // files this fixture owns and that actually exist, even after assertions fail.
        foreach ([$galCacheDir . '/active-only/gallery-index.json', $galRefDir . '/CollectionA/item_images/0/16.gif', $galCacheDir . '/gallery-index.json', $galItemDir . '/0_16.gif'] as $file) {
            if (is_file($file)) unlink($file);
        }
        foreach ([$galCacheDir . '/active-only', $galRefDir . '/CollectionA/item_images/0', $galRefDir . '/CollectionA/item_images', $galRefDir . '/CollectionA', $galRefDir, $galCacheDir, $galItemDir] as $dir) {
            if (is_dir($dir)) rmdir($dir);
        }
    }
};
