<?php
declare(strict_types=1);
namespace WebEngine\Backend\Character;

/** Live public read model, independent of sale snapshots and private account fields. */
final class PublicArmory
{
    private $db;
    public function __construct($db){$this->db=$db;}
    private static function id(string $key,string $fallback):string{return ServiceRepository::mappedId($key,$fallback);}
    public function inventory(string $name):string
    {
        if(!preg_match('/^[A-Za-z0-9_\-\[\]]{1,16}$/D',$name))throw new \DomainException('Invalid character name.');
        $row=$this->db->fetchOneOrFail('SELECT CONVERT(varchar(max),'.self::id('_CLMN_CHR_INV_','Inventory').',2) AS inventory_hex FROM '.self::id('_TBL_CHR_','Character').' WHERE '.self::id('_CLMN_CHR_NAME_','Name').'=?',[$name]);
        $hex = $row['inventory_hex'] ?? '';
        if ($hex === null || $hex === false) {
            $hex = '';
        }
        if (is_string($hex) && strncasecmp($hex, '0x', 2) === 0) {
            $hex = substr($hex, 2);
        }
        $hex = is_string($hex) ? strtoupper($hex) : '';
        if ($hex === '' || !ctype_xdigit($hex)) {
            $codec = function_exists('backend') && function_exists('omniversalSdk') && backend()->services()->has('omniversal.item-commerce-runtime') ? omniversalSdk()->itemCommerce()->codec() : null;
            $slotHexLen = ($codec ? $codec->byteSize() : 16) * 2;
            return str_repeat('F', 76 * $slotHexLen);
        }
        return InventorySnapshot::normalizeHex($hex);
    }
    public function guild(string $name):?array
    {
        $row=$this->db->fetchOneOrFail('SELECT g.'.self::id('_CLMN_GUILD_NAME_','G_Name').' AS guild_name,CONVERT(varchar(64),g.'.self::id('_CLMN_GUILD_LOGO_','G_Mark').',2) AS mark,g.'.self::id('_CLMN_GUILD_MASTER_','G_Master').' AS master FROM '.self::id('_TBL_GUILDMEMB_','GuildMember').' m JOIN '.self::id('_TBL_GUILD_','Guild').' g ON m.'.self::id('_CLMN_GUILDMEMB_NAME_','G_Name').'=g.'.self::id('_CLMN_GUILD_NAME_','G_Name').' WHERE m.'.self::id('_CLMN_GUILDMEMB_CHAR_','Name').'=?',[$name]);
        if($row){
            // Role is optional on older schemas; do not guess a missing status.
            try{
                $role=$this->db->fetchOneOrFail('SELECT '.self::id('_CLMN_GUILDMEMB_STATUS_','G_Status').' AS role FROM '.self::id('_TBL_GUILDMEMB_','GuildMember').' WHERE '.self::id('_CLMN_GUILDMEMB_CHAR_','Name').'=?',[$name]);
                $row['role']=$role['role']??null;
            }catch(\Throwable $error){$row['role']=null;}
        }
        return $row?:null;
    }
    public function telemetry(string $name,$accounts):array
    {
        $row=$this->db->fetchOneOrFail('SELECT '.self::id('_CLMN_CHR_ACCID_','AccountID').' AS account_id,'.self::id('_CLMN_CHR_PK_LEVEL_','PkLevel').' AS pk_level,'.self::id('_CLMN_CHR_PK_KILLS_','PkCount').' AS pk_kills FROM '.self::id('_TBL_CHR_','Character').' WHERE '.self::id('_CLMN_CHR_NAME_','Name').'=?',[$name]);
        if(!$row)throw new \DomainException('Character telemetry is unavailable.');
        $status=null;
        try{
            $status=$accounts->fetchOneOrFail('SELECT '.self::id('_CLMN_CONNSTAT_','ConnectStat').' AS connected,'.self::id('_CLMN_MS_GS_','ServerName').' AS server_name FROM '.self::id('_TBL_MS_','MEMB_STAT').' WHERE '.self::id('_CLMN_MS_MEMBID_','memb___id').'=?',[$row['account_id']]);
        }catch(\Throwable $e){
            try{
                $status=$accounts->fetchOneOrFail('SELECT '.self::id('_CLMN_CONNSTAT_','ConnectStat').' AS connected FROM '.self::id('_TBL_MS_','MEMB_STAT').' WHERE '.self::id('_CLMN_MS_MEMBID_','memb___id').'=?',[$row['account_id']]);
            }catch(\Throwable $e2){
                $status=null;
            }
        }
        unset($row['account_id']);
        // MEMB_STAT describes the account, not which character is active.
        return $row+['online'=>$status&&((int)$status['connected']===1),'server'=>$status['server_name']??''];
    }
    public static function crest(string $hex):string
    {
        $hex=trim($hex);
        if(strncasecmp($hex,'0x',2)===0)$hex=substr($hex,2);
        if(!preg_match('/^[a-f0-9]{64}$/iD',$hex))return '';
        $colors=['#111111','#000000','#808080','#ffffff','#fe0000','#ff7f00','#ffff00','#80ff00','#00ff01','#00fe81','#00ffff','#0080ff','#0000fe','#7f00ff','#ff00fe','#ff0080'];
        $svg='<svg class="armory-crest" viewBox="0 0 8 8" width="28" height="28" role="img" aria-label="Guild crest" shape-rendering="crispEdges">';
        for($i=0;$i<64;$i++)$svg.='<rect x="'.($i%8).'" y="'.intdiv($i,8).'" width="1" height="1" fill="'.$colors[hexdec($hex[$i])].'"'.($hex[$i]==='0'?' fill-opacity="0"':'').'/>';
        return $svg.'</svg>';
    }
}
