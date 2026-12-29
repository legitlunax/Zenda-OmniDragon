<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\ItemSerialProviderInterface;
final class MssqlItemSerialProvider implements ItemSerialProviderInterface
{
    private AbstractMssqlAdapter $adapter;
    public function __construct(AbstractMssqlAdapter $adapter){$this->adapter=$adapter;}
    public function next():string
    {
        $this->adapter->requireTransaction();$this->adapter->assertWritable();$settings=$this->adapter->mapping();$map=$settings['serial'];
        $this->adapter->assertSerialAllocator();
        $lock=$this->adapter->connection()->fetchOne("DECLARE @result int; EXEC @result=sys.sp_getapplock @Resource=?,@LockMode='Exclusive',@LockOwner='Transaction',@LockTimeout=10000; SELECT @result AS lock_result;",['ZendaMod.CommerceCore.Serial.'.hash('sha256',$settings['game_database'])]);
        if(!isset($lock['lock_result'])||!is_numeric($lock['lock_result'])||(int)$lock['lock_result']<0)throw new \RuntimeException('Could not acquire the commerce serial allocation lock.');
        // Re-read after waiting for the website lock; it never substitutes for a safe GS contract.
        $this->adapter->assertSerialAllocator();
        $procedure=SqlIdentifier::database($settings['game_database']).'.'.SqlIdentifier::quote($map['schema']).'.'.SqlIdentifier::quote($map['procedure']);
        $rows=$this->adapter->connection()->fetchAll('EXEC '.$procedure.($map['argument']===null?'':' ?'),$map['argument']===null?[]:[$map['argument']]);
        $serial=null;
        if(count($rows)===1&&is_array($rows[0])){
            if(isset($map['column'])&&array_key_exists($map['column'],$rows[0]))$serial=$rows[0][$map['column']];
            elseif(array_key_exists('',$rows[0]))$serial=$rows[0][''];
            elseif(count($rows[0])===1)$serial=reset($rows[0]);
        }
        if((!is_string($serial)&&!is_int($serial))||!preg_match('/^[1-9][0-9]*$/D',(string)$serial))throw new \RuntimeException('The native item serial response is invalid.');
        $serial=(string)$serial;$maximum=$map['bits']===32?'4294967295':'18446744073709551615';
        if(strlen($serial)>strlen($maximum)||(strlen($serial)===strlen($maximum)&&strcmp($serial,$maximum)>0))throw new \RuntimeException('The native item serial exceeds its configured width.');
        return $serial;
    }
}
