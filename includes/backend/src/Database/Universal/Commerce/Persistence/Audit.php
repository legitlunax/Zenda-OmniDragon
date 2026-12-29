<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

final class Audit
{
    public static function record(SqlConnectionInterface $db,string $schema,string $actor,string $ip,string $action,string $target,array $before,array $after): void
    {
        if(!$db->inTransaction())throw new \LogicException('Core audit must share the owning transaction.');
        Sql::text($actor,50,'actor');Sql::text($action,50,'audit action');Sql::text($target,100,'audit target');
        if($ip!==''&&!filter_var($ip,FILTER_VALIDATE_IP))throw new \DomainException('Invalid audit address.');
        $before=Sql::json(self::redact($before));$after=Sql::json(self::redact($after));
        if(strlen($before)>1048576||strlen($after)>1048576)throw new \DomainException('The audit state is too large.');
        $db->execute('INSERT INTO '.Sql::table($schema,'ZendaWeb_audit_logs').' (actor_id,actor_ip,action_type,target_entity,before_state,after_state) VALUES (:actor,:ip,:action,:target,:before,:after)',[
            'actor'=>$actor,'ip'=>$ip,'action'=>$action,'target'=>$target,'before'=>$before,'after'=>$after]);
    }
    private static function redact(array $state):array
    {
        $result=[];foreach($state as $key=>$value){
            if(preg_match('/password|passwd|secret|credential|token|private.?key|dsn|binary|serial|sno__numb|SQL_DB_USER|SQL_DB_HOST/i',(string)$key))continue;
            if(is_array($value))$result[$key]=self::redact($value);
            elseif(is_scalar($value)||$value===null)$result[$key]=$value;
            else throw new \DomainException('Invalid audit value.');
        }return $result;
    }
}
