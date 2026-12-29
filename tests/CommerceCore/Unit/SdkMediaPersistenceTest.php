<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\Media\MediaService;
use WebEngine\Backend\Commerce\Security\UploadSanitizer;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\MediaRepository;

return static function(callable $check,callable $throws):void {
    $db=new class implements SqlConnectionInterface {
        public bool $active=false;public bool $failAudit=false;public int $rollbacks=0;public array $aliases=[];public array $audits=[];public array $queries=[];
        public function driver():string{return 'synthetic';}
        public function inTransaction():bool{return $this->active;}
        public function fetchAll(string $sql,array $params=[]):array{throw new LogicException('Unexpected query.');}
        public function fetchOne(string $sql,array $params=[]):?array{
            $this->queries[]=$sql;
            if(strpos($sql,'UPDLOCK,HOLDLOCK')!==false&&!$this->active)throw new LogicException('Alias locking requires transaction.');
            return isset($this->aliases[$params['key']])?['config_value'=>$this->aliases[$params['key']]]:null;
        }
        public function execute(string $sql,array $params=[]):int{
            if(!$this->active)throw new LogicException('Write outside transaction.');$this->queries[]=$sql;
            if(strpos($sql,'ZendaWeb_audit_logs')!==false){if($this->failAudit)throw new RuntimeException('Synthetic audit refusal.');$this->audits[]=$params;}
            elseif(strpos($sql,'ZendaWeb_core_config')!==false)$this->aliases[$params['key']]=$params['value'];
            else throw new LogicException('Unexpected table.');return 1;
        }
        public function transaction(callable $operation){
            if($this->active)throw new LogicException('Unexpected nested transaction.');$before=[$this->aliases,$this->audits];$this->active=true;
            try{return $operation();}catch(Throwable $error){[$this->aliases,$this->audits]=$before;++$this->rollbacks;throw $error;}finally{$this->active=false;}
        }
    };
    $directory=sys_get_temp_dir().'/sdk-media-'.bin2hex(random_bytes(8));mkdir($directory,0700);
    try {
        $image=imagecreatetruecolor(2,2);ob_start();imagepng($image);$png=(string)ob_get_clean();imagedestroy($image);
        $sanitizer=new UploadSanitizer(static function(string $path)use($directory):bool{return $path===$directory.'/upload.png';});
        $service=new MediaService($db,$directory.'/managed','website',$sanitizer);
        $check($db->queries===[]&&!is_dir($directory.'/managed'),'Media construction performs no I/O.');
        $throws(static function()use($service,$png){$service->uploadBytes($png,'png',0,1,'','');},'Empty audit actor refuses before file creation.',DomainException::class);
        $throws(static function()use($service,$png){$service->uploadBytes($png,'png',0,1,'owner','bad address');},'Bad audit address refuses before file creation.',DomainException::class);
        $check($db->queries===[]&&!is_dir($directory.'/managed'),'Invalid identity leaves both filesystem and persistence untouched.');
        $first=$service->uploadBytes($png,'png',0,1,'owner','127.0.0.1');
        $check($service->find(0,1)===$first&&count($db->audits)===1,'Programmatic upload commits metadata and mandatory audit.');
        $check(file_get_contents($service->storedPath(0,1))===$png,'Managed alias resolves exact stored image bytes.');
        $check(strpos(implode(' ',$db->queries),'[website].[ZendaWeb_core_config]')!==false,'Media repository uses the supplied website schema.');
        file_put_contents($directory.'/upload.png',$png);
        $uploaded=$service->upload(['tmp_name'=>$directory.'/upload.png','name'=>'arbitrary.png','error'=>UPLOAD_ERR_OK],0,1,'owner','');
        $check($uploaded===$first&&count($db->audits)===2,'HTTP upload and byte upload share the alias/audit contract.');
        $db->failAudit=true;$before=$db->aliases;
        $image=imagecreatetruecolor(3,3);ob_start();imagepng($image);$replacement=(string)ob_get_clean();imagedestroy($image);
        $throws(static function()use($service,$replacement){$service->uploadBytes($replacement,'png',0,1,'owner','');},'Audit failure rejects replacement.',RuntimeException::class);
        $check($db->aliases===$before&&count($db->audits)===2&&$db->rollbacks===1&&!$db->active,'Audit failure rolls back alias and audit on the owning session.');
        $check($service->find(0,1)===$first&&file_get_contents($service->storedPath(0,1))===$png,'Previous referenced immutable file survives failed replacement.');
        $check(count(glob($directory.'/managed/*'))===2,'Failed commit may retain safe immutable orphan; does not delete concurrent references.');
        $db->failAudit=false;
        $filename=$directory.'/managed/'.$first['filename'];file_put_contents($filename,'tampered');$queries=count($db->queries);
        $throws(static function()use($service,$png){$service->uploadBytes($png,'png',0,1,'owner','');},'Existing content hash mismatch refuses.',RuntimeException::class);
        $check(count($db->queries)===$queries,'Integrity refusal does not change database aliases.');
        $db->aliases['media.0.1']=json_encode(['filename'=>'../outside.png']);
        $throws(static function()use($service){$service->find(0,1);},'Stored path traversal refuses.',RuntimeException::class);
        $repository=new MediaRepository($db,'website');
        $throws(static function()use($repository){$repository->find(256,0);},'Repository independently bounds item addresses.',DomainException::class);
        $source=(string)file_get_contents(dirname(__DIR__,3).'/includes/backend/src/Commerce/Media/MediaService.php');
        $check(!preg_match('/->(?:fetchOne|fetchAll|execute)\s*\(/',$source),'Media orchestration no longer contains alias SQL.');
    } finally {
        foreach(glob($directory.'/managed/*')?:[] as $file)unlink($file);
        if(is_dir($directory.'/managed'))rmdir($directory.'/managed');
        if(is_file($directory.'/upload.png'))unlink($directory.'/upload.png');rmdir($directory);
    }
};