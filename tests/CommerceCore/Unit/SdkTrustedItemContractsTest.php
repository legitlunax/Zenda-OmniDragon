<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\Commerce\TrustedItemContracts;
use WebEngine\Backend\Database\Universal\ItemCodecFramework;

return static function(callable $check,callable $throws):void{
    $root=dirname(__DIR__,3);
    $resources=$root.'/includes/backend/src/Database/Universal/Commerce/Resources';
    $layouts=TrustedItemContracts::layouts();$serials=TrustedItemContracts::serialAllocators();
    $check($layouts===(require $resources.'/codec-layouts.php'),'SDK loads exact authored layout records.');
    $check($serials===(require $resources.'/serial-allocators.php'),'SDK loads exact allocator hashes and contracts.');
    $check($layouts===(require $root.'/includes/commerce-core/Resources/codec-layouts.php'),'Historical layout path delegates to SDK records.');
    $check($serials===(require $root.'/includes/commerce-core/Resources/serial-allocators.php'),'Historical serial path delegates to SDK records.');
    $check(TrustedItemContracts::validateLayouts([])===[]&&TrustedItemContracts::validateSerialAllocators([])===[],'Explicit empty reviewed registries grant no approval.');
    foreach($serials as $hash=>$record){
        $check(preg_match('/\A[a-f0-9]{64}\z/D',$hash)===1&&in_array($record['bits'],[32,64],true),'Exact serial fingerprint and width preserved: '.$hash);
    }
    foreach(['id'=>'other','profile'=>'','item_bytes'=>16,'verified_by_deployment'=>'true','evidence'=>''] as $key=>$value){
        $invalid=$layouts;$id=key($invalid);$invalid[$id][$key]=$value;
        $throws(static function()use($invalid){TrustedItemContracts::validateLayouts($invalid);},'Malformed layout refuses: '.$key,DomainException::class);
    }
    $entry=reset($serials);
    foreach(['profile'=>'','bits'=>'64','result_column'=>'ItemSerial]; DROP'] as $key=>$value){
        $bad=$entry;$bad[$key]=$value;
        $throws(static function()use($bad){TrustedItemContracts::validateSerialAllocators([str_repeat('a',64)=>$bad]);},'Malformed allocator refuses: '.$key);
    }
    $throws(static function()use($entry){TrustedItemContracts::validateSerialAllocators(['guessed'=>$entry]);},'Allocator hash cannot be guessed.',InvalidArgumentException::class);
    $temporary=sys_get_temp_dir().'/sdk-trusted-items-'.bin2hex(random_bytes(8));
    $target=$temporary.'/includes/backend/src/Database/Universal/Commerce/Resources';
    $legacy=$temporary.'/includes/commerce-core/Resources';mkdir($target,0700,true);mkdir($legacy,0700,true);
    $write=static function(string $path,$value):void{file_put_contents($path,"<?php\nreturn ".var_export($value,true).";\n");};
    // Tripwires prove neither legacy path nor generated approval PHP is executed.
    foreach(['codec-layouts.php','serial-allocators.php','serial-allocators-dynamic.php'] as $name){
        file_put_contents($legacy.'/'.$name,"<?php\nthrow new LogicException('Legacy registry executed.');\n");
    }
    try{
        $framework=new ItemCodecFramework($temporary);
        $throws(static function()use($temporary){TrustedItemContracts::layouts($temporary);},'Missing SDK layout refuses without legacy fallback.',DomainException::class);
        $throws(static function()use($temporary){TrustedItemContracts::serialAllocators($temporary);},'Missing SDK allocator refuses without generated fallback.',DomainException::class);
        $throws(static function()use($framework){$framework->trustedLayouts();},'Editor framework shares missing-registry refusal.',DomainException::class);
        foreach([false,'approved',1] as $bad){
            $write($target.'/codec-layouts.php',$bad);$before=hash_file('sha256',$target.'/codec-layouts.php');
            $throws(static function()use($framework){$framework->trustedLayouts();},'Malformed SDK return never becomes approval.',DomainException::class);
            $check(hash_file('sha256',$target.'/codec-layouts.php')===$before,'Refusal never rewrites registry.');
        }
        file_put_contents($target.'/serial-allocators.php','<?php invalid PHP source');
        $throws(static function()use($temporary){TrustedItemContracts::serialAllocators($temporary);},'Registry parse failure propagates explicit refusal.',DomainException::class);
        $write($target.'/serial-allocators.php',$serials);$write($target.'/codec-layouts.php',$layouts);
        $check(TrustedItemContracts::serialAllocators($temporary)===$serials,'Corrected allocator source retries without poisoned cache.');
        $check($framework->trustedLayouts()===$layouts,'Editor loads SDK registry with unusable legacy resources.');
        foreach($layouts as $id=>$record){
            $codec=$framework->resolveCodec($record['item_bytes']===25?'mudevs-25':'custom-32',$id);
            $check($codec->writable()===$record['verified_by_deployment'],'Writer approval remains exact: '.$id);
            if(!$codec->writable()){
                $raw=(new \WebEngine\Backend\Commerce\Domain\Items\Hex16ByteCodec())->encode(['group'=>0,'index'=>0,'level'=>3,'durability'=>40,'serial'=>'77']).str_repeat("\x01",9);$decoded=$codec->decode($raw);
                $check($decoded['raw']===$raw,'Unreviewed 25-byte extension stays byte-preserving.');
                $throws(static function()use($codec){$codec->encode(['group'=>0,'index'=>0]);},'Unreviewed layout cannot encode.',DomainException::class);
                continue;
            }
            $binary=$codec->encode(['group'=>0,'index'=>0,'level'=>3,'durability'=>40,'serial'=>'4294967301']);
            $decoded=$codec->decode($binary);
            $check(strlen($binary)===32&&$decoded['serial']==='4294967301','Reviewed 64-bit serial and item width survive SDK loading: '.$id);
            $check($codec->encode($decoded)===$binary,'Reviewed round trip preserves every byte: '.$id);
            $bad=substr_replace($binary,"\x00",31,1);
            $throws(static function()use($codec,$bad){$codec->decode($bad);},'Unexpected extension tail still refuses: '.$id,DomainException::class);
        }
        $unknown=$framework->resolveCodec('custom-32','not-reviewed');
        $check(!$unknown->writable()&&$unknown->decode(str_repeat("\x01",32))['opaque'],'Unknown layout remains opaque and read-only.');
        $write($target.'/codec-layouts.php',[]);
        $check($framework->trustedLayouts()===[],'Registry reads are fresh; earlier approval is not cached.');
        $check(!$framework->resolveCodec('custom-32','modern32-serial64-tailff-v1')->writable(),'Removing reviewed source removes writer approval.');
        foreach(['includes/backend/src/Commerce/ItemCommerceRuntime.php','includes/backend/src/Kernel.php','includes/backend/src/Database/Universal/ItemCodecFramework.php','includes/backend/src/Database/Universal/Commerce/MappingValidator.php'] as $path){
            $source=file_get_contents($root.'/'.$path);
            $check(strpos($source,'commerce-core/Resources/')===false,'Production consumer has no legacy registry dependency: '.$path);
            $check(strpos($source,'TrustedItemContracts::')!==false,'Production consumer uses the shared SDK loader: '.$path);
        }
    }finally{
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($iterator as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($temporary);
    }
};