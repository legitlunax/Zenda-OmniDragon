<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\CharacterLimits;
use WebEngine\Backend\Game\Features;
use WebEngine\Backend\Game\Schema;

/** Optional profile reads retain their existing unavailable-data fallbacks. */
final class Profiles
{
    private ConnectionProvider $connections;
    private Repository $config;
    private $links;
    public function __construct(ConnectionProvider $connections,Repository $config,callable $links)
    {
        $this->connections=$connections;$this->config=$config;$this->links=$links;
    }
    public function maximumStats():int { return CharacterLimits::maximum($this->config->json('characterpanel',[])); }
    private static function mapped(string $constant,string $fallback):string
    {
        $value=Schema::reviewed($constant,$fallback);
        if(!is_string($value)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$value))throw new \RuntimeException('Invalid guild schema identifier.');
        return '['.$value.']';
    }
    public function discord(string $character):?array
    {
        try {
            // Resolve before connecting: an unreviewed owner must never reach
            // SQL or private Discord-link resolution. Keep legacy SQL rendering.
            $account=Schema::reviewed('_CLMN_CHR_ACCID_','AccountID');
            $table=Schema::reviewed('_TBL_CHR_','Character');
            $name=Schema::reviewed('_CLMN_CHR_NAME_','Name');
            $owner=$this->connections->get('MuOnline')->query_fetch_single('SELECT '.$account.' AS owner_account FROM '.$table.' WHERE '.$name.' = ?',[$character]);
            if(!is_array($owner)||!is_string($owner['owner_account']??null)||trim($owner['owner_account'])==='')return null;
            return ($this->links)()->findForAccount(trim($owner['owner_account']));
        }catch(\Throwable $error){return null;}
    }
    private function webTable(string $table): string
    {
        $config = $this->config->legacy();
        $use3 = !empty($config['SQL_USE_3_DB']) || !empty($config['SQL_USE_WEB_DB']);
        $db3 = (string)($config['SQL_DB_3_NAME'] ?? $config['SQL_DB_WEB_NAME'] ?? '');
        $database = $use3 && $db3 !== '' ? $db3 : (!empty($config['SQL_USE_2_DB']) ? (string)($config['SQL_DB_2_NAME'] ?? '') : (string)($config['SQL_DB_NAME'] ?? ''));
        if($database !== '') {
            return '['.str_replace(']', ']]', $database).'].dbo.['.$table.']';
        }
        return '['.$table.']';
    }
    public function guild(string $name,int $members):array
    {
        $info=['Admission'=>'open','Members'=>$members];
        try {
            $guild=self::mapped('_TBL_GUILD_','Guild');$membersTable=self::mapped('_TBL_GUILDMEMB_','GuildMember');
            $guildName=self::mapped('_CLMN_GUILD_NAME_','G_Name');$memberGuild=self::mapped('_CLMN_GUILDMEMB_NAME_','G_Name');
            $number=self::mapped('_CLMN_GUILD_NUMBER_','Number');$master=self::mapped('_CLMN_GUILD_MASTER_','G_Master');
            $settingsTable=$this->webTable('ZendaWeb_GUILD_SETTINGS');
            $rows=$this->connections->get('MuOnline')->query_fetch("SELECT TOP 1 COALESCE(s.Admission,'open') AS Admission,(SELECT COUNT(*) FROM ".$membersTable.' gm WHERE gm.'.$memberGuild.'=g.'.$guildName.') AS Members FROM '.$guild.' g LEFT JOIN '.$settingsTable.' s ON s.GuildId=g.'.$number.' AND s.GuildName=g.'.$guildName.' AND s.MasterName=g.'.$master.' WHERE g.'.$guildName.'=CAST(? AS varchar(8))',[$name]);
            if(is_array($rows)&&!empty($rows))$info=$rows[0];
        }catch(\Throwable $error){}
        $settings=$this->config->json('guilds',[]);
        $info['Capacity']=max(1,min(Features::limit('guild_members')??65535,(int)($settings['max_members']??40)));
        return $info;
    }
}
