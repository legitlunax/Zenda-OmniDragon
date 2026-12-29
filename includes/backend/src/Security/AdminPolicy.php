<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;

/** Central AdminCP authorization. Existing numeric levels remain valid. */
final class AdminPolicy
{
    private const MODERATOR = ['home','addnews','managenews','editnews','addnewstranslation','editnewstranslation','searchaccount','accountsfromip','onlineaccounts','searchcharacter','searchban','latestbans','newregistrations','topvotes','phrases','supporttickets'];
    private const ADMINISTRATOR = ['accountinfo','editcharacter','character','banaccount','blockedips','creditsmanager','gmmanager','gmsettings','marketchar','giftcodes','lottery','voteshop','socialshares','events','newrankings_manager','rankings_manager','grandreset','webshop','playerinventory','commerceconfig','playermarket','workshop','battlepass'];

    public static function level(array $admins, string $username): int
    {
        $value=$admins[$username]??null;
        if(!is_int($value)&&!(is_string($value)&&preg_match('/\A\d{1,3}\z/D',$value)))return 0;
        $level=(int)$value;return $level>=1&&$level<=100?$level:0;
    }
    public static function ownerLevel(array $admins): int
    {
        $level=0;
        foreach($admins as $username=>$value)$level=max($level,self::level($admins,(string)$username));
        // Preserve access for installations whose original highest level was below 100.
        return $level?:100;
    }
    public static function isOwner(array $admins,string $username): bool
    {
        return self::level($admins,$username)>=self::ownerLevel($admins);
    }
    public static function allows(array $admins,string $username,string $module,string $method='GET'): bool
    {
        if(!preg_match('/\A[a-zA-Z0-9_-]+\z/D',$module))return false;
        $level=self::level($admins,$username);
        if(!$level)return false;
        // Shell lock/unlock forms POST to the current page before native dispatch.
        // The Control Center dispatcher separately rejects landing mutations.
        if($module==='control_center')return true;
        if($module==='admin_pin')return true;
        if(self::isOwner($admins,$username))return true;
        if($module==='phrases'&&!in_array($method,['GET','HEAD'],true))return false;
        // The directory/controller separately guards each selected module before including it.
        if($module==='modules_manager')return $level>=50;
        if($module==='players')return in_array($method,['GET','HEAD'],true)||$level>=50;
        if(in_array($module,self::MODERATOR,true))return true;
        if($module==='accountinfo'&&in_array($method,['GET','HEAD'],true))return true;
        return $level>=50&&in_array($module,self::ADMINISTRATOR,true);
    }
    public static function role(array $admins,string $username): string
    {
        if(self::isOwner($admins,$username))return 'Owner';
        return self::level($admins,$username)>=50?'Administrator':'Moderator';
    }
}
