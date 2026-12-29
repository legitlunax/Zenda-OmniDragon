<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/** Assigns website IDs to WebEngine-owned storage; native Kayito account storage is unchanged. */
final class KayitoAccountIdentity
{
    public static function enabled():bool{return Features::supports('website_account_identity',false);}
    public static function ensure($database,string $account):int
    {
        if(!preg_match('/^[A-Za-z0-9]{1,10}$/D',$account))throw new \DomainException('Invalid account identity.');
        $row=$database->fetchOneOrFail('EXEC dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT @AccountID=?',[$account]);
        $value=$row['memb_guid']??null;
        if(!is_scalar($value)||!preg_match('/^[1-9][0-9]*$/D',(string)$value)||(float)$value>2147483647)throw new \RuntimeException('Website account identity is unavailable. Complete the Kayito website database setup.');
        return (int)$value;
    }
}
