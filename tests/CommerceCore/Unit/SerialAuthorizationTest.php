<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\MappingValidator;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Bootstrap;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Diagnostics\SchemaAutoDetector;
use ZendaMod\CommerceCore\Domain\Diagnostics\SchemaDiagnosticService;

/** Metadata double only: allocator SQL is never executed. */
return static function(callable $check,callable $throws):void {
    $db=new class implements SqlConnectionInterface {
        public string $definition='';
        public bool $unreadable=false;
        public function driver():string{return 'synthetic';}
        public function inTransaction():bool{return false;}
        public function fetchOne(string $sql,array $params=[]):?array {
            if($this->unreadable)throw new RuntimeException('Metadata permission denied');
            if(strpos($sql,'module_definition')!==false)return ['module_definition'=>$this->definition];
            if(strpos($sql,'DB_ID')!==false)return ['db_id'=>7];
            return ['engine_edition'=>3,'database_name'=>'SyntheticGame','current_db'=>'SyntheticGame'];
        }
        public function fetchAll(string $sql,array $params=[]):array {
            if(strpos($sql,'procedure_name')!==false)return [['schema_name'=>'dbo','procedure_name'=>'WZ_GetItemSerial','definition'=>$this->definition]];
            return [];
        }
        public function execute(string $sql,array $params=[]):int{throw new LogicException('Diagnostics cannot execute SQL writes or procedures.');}
        public function transaction(callable $operation){throw new LogicException('Diagnostics cannot open transactions.');}
    };
    $settings=MappingValidator::validate(array_replace(Presets::defaults('kayito97k'),['game_database'=>'SyntheticGame','account_database'=>'SyntheticGame']));
    $service=new SchemaDiagnosticService($db,$settings);
    $registry=dirname(__DIR__,3).'/includes/commerce-core/Resources/serial-allocators-dynamic.php';
    $before=is_file($registry)?hash_file('sha256',$registry):null;
    $bodies=[
        'CREATE PROCEDURE dbo.WZ_GetItemSerial AS BEGIN DECLARE @ItemSerial int; UPDATE GameServerInfo SET @ItemSerial = ItemSerial = ItemSerial + 1; SELECT @ItemSerial AS ItemSerial; END',
        'CREATE PROCEDURE dbo.WZ_GetItemSerial AS BEGIN BEGIN TRAN; DECLARE @ItemSerial int; SELECT @ItemSerial = ItemSerial FROM GameServerInfo; UPDATE GameServerInfo SET ItemSerial = @ItemSerial + 1; COMMIT; SELECT @ItemSerial AS ItemSerial; END',
        "CREATE PROCEDURE dbo.WZ_GetItemSerial AS SELECT 'UPDATE GameServerInfo SET ItemSerial = ItemSerial + 1; SELECT ItemSerial' AS ItemSerial;",
    ];
    foreach($bodies as $body){
        $db->definition=$body;$hash=hash('sha256',$body);
        $result=$service->inspectSerialAllocator([]);
        $check(!$result['ok']&&$result['code']==='serial.contract_unverified','Unreviewed SQL text cannot authorize serial allocation');
        $check($result['definition_hash']===$hash,'Unapproved allocator exposes its exact review fingerprint');
        $report=(new SchemaAutoDetector($db))->detect(['game_database'=>'SyntheticGame','account_database'=>'SyntheticGame']);
        $check(!$report['settings']['enabled']&&!$report['settings']['format_verified'],'Discovery remains a disabled unverified draft');
        $check(strpos(implode(' ', $report['summary']??[]),'autocontract created')===false,'Discovery never announces heuristic approval');
    }
    $db->definition=$bodies[0];$hash=hash('sha256',$db->definition);
    $contract=['profile'=>'kayito97k','bits'=>32,'result_column'=>'ItemSerial'];
    $check($service->inspectSerialAllocator([$hash=>$contract])['ok'],'Explicit exact deployment contract remains supported');
    foreach(['profile'=>'muemu','bits'=>64,'result_column'=>'DifferentColumn'] as $key=>$value){
        $check(!$service->inspectSerialAllocator([$hash=>array_replace($contract,[$key=>$value])])['ok'],'Mismatched reviewed contract is not rescued by heuristic approval: '.$key);
    }
    $db->definition.=' -- changed';
    $check(!$service->inspectSerialAllocator([$hash=>$contract])['ok'],'Procedure drift invalidates approval even for plausible allocator SQL');
    $after=is_file($registry)?hash_file('sha256',$registry):null;
    $check($before===$after,'Diagnostics and discovery neither create nor modify the historical dynamic registry');

    // -- The operator review says why, and approves nothing --
    //
    // The compatibility check said only that the contract is unverified. The
    // review has to say which of the four conditions failed, show the operator
    // the exact text a reviewed entry would have to cover, and never hand out
    // an approval of its own.
    $db->definition=$bodies[0];$hash=hash('sha256',$bodies[0]);
    $review=$service->reviewSerialAllocator([]);
    $check(!$review['ok']&&$review['mismatch']==='fingerprint','An allocator no registry covers is reported as an unknown fingerprint');
    $check($review['definition']===$bodies[0],'The review shows the exact procedure text the fingerprint was taken over');
    $check($review['definition_hash']===$hash,'The review exposes the fingerprint the registry is matched by');
    $check(strpos((string)$review['registry_snippet'],$hash)!==false,'The review shows the registry entry this procedure would need');
    $check(($review['candidate']['candidate']??false)===true&&($review['candidate']['review_required']??false)===true,'The review offers a candidate for a person to review, never an approval');
    $check($service->reviewSerialAllocator([$hash=>$contract])['ok'],'A reviewed contract verifies the deployment it covers');
    $check($service->reviewSerialAllocator([$hash=>array_replace($contract,['profile'=>'muemu'])])['mismatch']==='profile','A contract for another profile is reported as a profile mismatch');
    $check($service->reviewSerialAllocator([$hash=>array_replace($contract,['bits'=>64])])['mismatch']==='bits','A contract for another serial width is reported as a width mismatch');
    $check($service->reviewSerialAllocator([$hash=>array_replace($contract,['result_column'=>'Other'])])['mismatch']==='result_column','A contract for another result column is reported as a column mismatch');
    $db->definition='';
    $check($service->reviewSerialAllocator([])['mismatch']==='procedure','A procedure that is not there is reported as missing, not as unreviewed');
    $db->definition=$bodies[0];
    $reviewedRegistry=dirname(__DIR__,3).'/includes/commerce-core/Resources/serial-allocators.php';
    $reviewedBefore=hash_file('sha256',$reviewedRegistry);
    $service->reviewSerialAllocator([]);
    $check($reviewedBefore===hash_file('sha256',$reviewedRegistry),'The operator review never writes to the reviewed registry');

    $unsafeSettings=$settings;$unsafeSettings['allow_unreviewed_serial_allocator']=true;
    $unsafe=new SchemaDiagnosticService($db,$unsafeSettings);
    $permission=$unsafe->inspectSerialAllocator([]);
    $check(!$permission['ok']&&!$permission['contract_verified']&&$permission['override_enabled']&&$permission['override_active']&&$permission['allocation_allowed'],'Explicit override permits unknown fingerprint without pretending verification');
    $check(!$service->inspectSerialAllocator([])['allocation_allowed'],'Missing override retains strict permission');
    $check($unsafe->reviewSerialAllocator([])['override_active'],'Operator review exposes actual override permission');
    foreach(['profile'=>'muemu','bits'=>64,'result_column'=>'Other'] as $key=>$value){
        $denied=$unsafe->inspectSerialAllocator([$hash=>array_replace($contract,[$key=>$value])]);
        $check(!$denied['allocation_allowed']&&!$denied['override_active']&&$denied['mismatch']===$key,'Known contract mismatch cannot be bypassed: '.$key);
    }
    $verified=$unsafe->inspectSerialAllocator([$hash=>$contract]);
    $check($verified['contract_verified']&&$verified['allocation_allowed']&&!$verified['override_active'],'Reviewed contract does not use unsafe override');
    $db->definition.=' -- new unknown fingerprint';
    $check($unsafe->inspectSerialAllocator([$hash=>$contract])['override_active'],'Persistent override also covers changed unknown fingerprints, as warned');
    $db->definition='';
    $check(!$unsafe->inspectSerialAllocator([])['allocation_allowed'],'Missing or invisible definition is never override eligible');
    $db->unreadable=true;
    $check(!$unsafe->inspectSerialAllocator([])['allocation_allowed'],'Metadata query errors cannot be bypassed');
    $db->unreadable=false;
    $draft=(new SchemaAutoDetector($db))->detect($unsafeSettings);
    $check($draft['settings']['allow_unreviewed_serial_allocator']===false,'Detection resets unsafe override even when input has it enabled');
    $db->definition=$bodies[0];
    $check($before===(is_file($registry)?hash_file('sha256',$registry):null)&&$reviewedBefore===hash_file('sha256',$reviewedRegistry),'Override never writes either registry');

    // Exercise the real private composition method without constructing a kernel
    // or connection. Only reviewed source is allowed to enter this trust boundary.
    $reflection=new ReflectionClass(\WebEngine\Backend\Commerce\ItemCommerceRuntime::class);
    $core=$reflection->newInstanceWithoutConstructor();
    $method=$reflection->getMethod('serialContracts');$method->setAccessible(true);
    $expected=require dirname(__DIR__,3).'/includes/commerce-core/Resources/serial-allocators.php';
    $check($method->invoke($core)===$expected,'SDK runtime loads exactly the reviewed registry, not generated approvals');
};
