<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\Setup\GuidedSetup;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\Presets;

return static function(callable $check,callable $throws):void{
    $check(is_a('ZendaMod\\CommerceCore\\Admin\\EasySetup',GuidedSetup::class,true),'Historical setup identity aliases SDK execution.');
    $check(strpos(str_replace('\\','/',(new ReflectionClass('ZendaMod\\CommerceCore\\Admin\\EasySetup'))->getFileName()),'/includes/backend/src/Commerce/Setup/GuidedSetup.php')!==false,'SDK file owns the actual setup algorithm.');
    $make=static function(){return new class{
        public array $values;public array $calls=[];public bool $changeDuringDetection=false;public bool $changeDuringValidation=false;
        public bool $failDetect=false;public bool $failMigrate=false;public bool $failSave=false;public bool $compatible=true;
        public function __construct(){
            $this->values=array_intersect_key(Presets::defaults('muemu'),\WebEngine\Backend\Commerce\Config\Settings::defaults());$this->values['enabled']=false;
            $this->values['format_verified']=true;$this->values['format_evidence']='Synthetic deployment byte layout verified against reviewed vectors.';
            $this->values['subsystems']=['storage'=>false,'economy'=>false,'recipes'=>false];
        }
        public function settings():array{return $this->values;}
        public function autoDetect():array{
            $this->calls[]='detect';if($this->failDetect)throw new RuntimeException('PRIVATE fixture detection');
            if($this->changeDuringDetection)$this->values['disconnect_grace_seconds']=125;
            return ['settings'=>$this->values];
        }
        public function migrations(){return new class($this){
            private $owner;
            public function __construct($owner){$this->owner=$owner;}
            public function status():array{$this->owner->calls[]='status';return [['status'=>'APPLIED']];}
            public function apply(string $actor,string $ip):array{
                $this->owner->calls[]='migrate';if($this->owner->failMigrate)throw new RuntimeException('PRIVATE fixture migration');return ['fixture'];
            }
        };}
        public function validateCompatibility(array $settings):array{
            $this->calls[]='validate';if($this->changeDuringValidation)$this->values['disconnect_grace_seconds']=126;
            return ['compatible'=>$this->compatible,'errors'=>[],
                'serial'=>['contract_verified'=>true,'override_active'=>false],
                'subsystems'=>['storage'=>['compatible'=>true],'economy'=>['compatible'=>true],'recipes'=>['compatible'=>true]],
                'diagnostics'=>['ok'=>true,'read_only'=>false]];
        }
        public function catalog(){return new class{public function active():?array{return ['id'=>1];}};}
        public function saveSettings(array $next,string $actor,string $ip):void{
            $this->calls[]='save';if($this->failSave)throw new RuntimeException('PRIVATE fixture save');$this->values=$next;
        }
    };};
    $core=$make();$setup=new GuidedSetup($core);$check($core->calls===[],'Constructing SDK setup has no side effects.');
    $result=$setup->run('owner','127.0.0.1');
    $check($result['easy_setup']['complete']&&$result['easy_setup']['saved']&&$core->values['enabled'],'Verified SDK setup reaches activation through the supplied settings writer.');
    $check($core->calls===['detect','migrate','validate','validate','save'],'Discovery and readiness precede the only settings write.');
    $check($core->values['subsystems']===['storage'=>true,'economy'=>true,'recipes'=>true],'Selected subsystems preserved by the transferred operation.');
    $core->calls=[];$result=$setup->run('owner','127.0.0.1');
    $check(!$result['easy_setup']['saved']&&!in_array('save',$core->calls,true),'Unchanged rerun does not rewrite active settings.');
    $core=$make();$before=$core->values;$result=(new GuidedSetup($core))->run('owner','',['setup_preview'=>'1','setup_approve_serial'=>'1']);
    $check($core->values===$before&&!in_array('migrate',$core->calls,true)&&!in_array('save',$core->calls,true),'Preview never migrates, approves or saves.');
    $check($result['easy_setup']['state']==='preview','Preview reports its read-only state.');
    foreach(['setup_activate','setup_preview','setup_recipes'] as $key){
        $core=$make();$setup=new GuidedSetup($core);$before=$core->values;
        $throws(static function()use($setup,$key){$setup->run('owner','',[$key=>[]]);},'Malformed option refuses before discovery: '.$key,DomainException::class);
        $check($core->calls===[]&&$core->values===$before,'Malformed option preserves configuration: '.$key);
    }
    $core=$make();$setup=new GuidedSetup($core);
    $throws(static function()use($setup){$setup->run('owner','',['setup_revision'=>str_repeat('0',64)]);},'Stale submitted revision refuses.',DomainException::class);
    $check($core->calls===[],'Stale revision triggers no discovery or migrations.');
    $bad=$core->values;$bad['item_bytes']=17;
    $throws(static function()use($setup,$bad){$setup->run('owner','',[],$bad);},'Invalid declared settings refuse before discovery.',DomainException::class);
    $check($core->calls===[],'Invalid declaration causes no work.');
    $bad=$core->values;$bad['format_evidence']='short';
    $throws(static function()use($setup,$bad){$setup->run('owner','',[],$bad);},'Unsupported declared approval refuses before discovery.',DomainException::class);
    $check($core->calls===[],'Invalid approval causes no work.');
    $core->changeDuringDetection=true;$setup=new GuidedSetup($core);
    $throws(static function()use($setup){$setup->run('owner','');},'Changed settings discovered mid-operation refuse before migrations.',DomainException::class);
    $check($core->calls===['detect']&&$core->values['disconnect_grace_seconds']===125,'Discovery change is preserved, not overwritten by setup.');
    $core->changeDuringDetection=false;$core->calls=[];$setup->run('owner','');
    $check($core->values['enabled']&&$core->values['disconnect_grace_seconds']===125,'Refused setup can retry with the current configuration.');
    $core=$make();$core->changeDuringValidation=true;$setup=new GuidedSetup($core);
    $throws(static function()use($setup){$setup->run('owner','');},'Settings change during validation refuses before save.',DomainException::class);
    $check(!in_array('save',$core->calls,true)&&$core->values['disconnect_grace_seconds']===126,'Post-migration refusal never overwrites changed settings.');
    foreach(['failDetect','failMigrate','failSave'] as $flag){
        $core=$make();$before=$core->values;$core->$flag=true;$setup=new GuidedSetup($core);
        try{$setup->run('owner','');throw new LogicException('Expected setup failure.');}
        catch(DomainException $error){$check(strpos($error->getMessage(),'PRIVATE')===false,'Actionable error hides underlying private details: '.$flag);}
        $check($core->values===$before,'Failure preserves settings: '.$flag);
    }
    $core=$make();$core->values['enabled']=true;$core->compatible=false;$before=$core->values;
    $result=(new GuidedSetup($core))->run('owner','');
    $check($result['easy_setup']['preserved']&&$core->values===$before&&!in_array('save',$core->calls,true),'Blocked candidate never replaces active configuration.');
    $core=$make();$before=$core->values;$setup=new GuidedSetup($core);
    $throws(static function()use($setup){$setup->run('owner','',['setup_approve_serial'=>'1']);},'No serial approval callback means explicit refusal.',DomainException::class);
    $check($core->values===$before&&!in_array('migrate',$core->calls,true),'Unavailable serial approval refuses before migration and settings mutation.');
    $root=dirname(__DIR__,3);$source=file_get_contents($root.'/includes/backend/src/Commerce/Setup/GuidedSetup.php');
    $check(strpos($source,'ZendaMod\\CommerceCore')===false,'Guided execution has no legacy implementation dependency.');
    $workspace=file_get_contents($root.'/includes/backend/src/Commerce/Admin/Workspace.php');
    $check(strpos($workspace,'new \\WebEngine\\Backend\\Commerce\\Setup\\GuidedSetup(')===false,'Commerce Core no longer invokes a setup implementation of its own.');
    $check(strpos($workspace,'draftOwnsSetup')!==false,'The retained admin channel names the universal draft as the owner of commerce setup.');
};