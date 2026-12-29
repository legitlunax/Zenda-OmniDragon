<?php
declare(strict_types=1);
/** Actual player profile markup with synthetic read adapters; no SQL, HTTP or writes. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
define('access','index');
define('__BASE_URL__','https://fixture.invalid/realm/');
$guildProfiles=true;$guildRow=['guild_name'=>'A&B"<>','mark'=>str_repeat('0',64),'master'=>'Hero','role'=>null];
function config($key,$return=false){return $key==='guild_profiles'?$GLOBALS['guildProfiles']:null;}
function mconfig($key){return false;}
function backend(){return new class{
    public function connections(){return $this;}
    public function get($alias){return new class{
        public function fetchOneOrFail($sql,$args){
            if(strpos($sql,'AS guild_name')!==false)return $GLOBALS['guildRow'];
            if(strpos($sql,'AS role')!==false)return ['role'=>null];
            throw new RuntimeException('Optional telemetry unavailable in fixture');
        }
    };}
};}
function renderGuildProfileFixture():string{
    global $root;
    $cData=array_fill(0,17,0);$cData[1]='Hero';$classCode=0;$avatarUrl='avatar.png';$className='Wizard';$isOnline=false;
    $profileDiscord=null;$rankingPositions=[];$maxStatLimit=32767;$custom=['map_list'=>[0=>'Lorencia']];
    ob_start();require $root.'/templates/default/inc/character-profile-armory.php';return ob_get_clean();
}
function guildLinkCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);}
set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
try{
    $html=renderGuildProfileFixture();
    guildLinkCheck(strpos($html,'href="'.__BASE_URL__.'profile/guild/req/'.rawurlencode($guildRow['guild_name']).'/"')!==false,'Guild name links to the encoded guild profile under the installation base');
    guildLinkCheck(strpos($html,'A&amp;B&quot;&lt;&gt;</a>')!==false,'Guild link text is HTML escaped');
    guildLinkCheck(strpos($html,'<small>Guild Master</small>')!==false&&strpos($html,'armory-crest')!==false,'Guild role and crest remain visible');
    $guildProfiles=false;$html=renderGuildProfileFixture();
    guildLinkCheck(strpos($html,'profile/guild/req/')===false&&strpos($html,'A&amp;B&quot;&lt;&gt;')!==false,'Disabled guild profiles retain an unlinked escaped name');
    $guildProfiles=true;$guildRow=null;$html=renderGuildProfileFixture();
    guildLinkCheck(strpos($html,'class="armory-guild"')===false,'Guildless characters do not render an empty guild link');
    echo 'PASS: 5 player profile guild-link rendering checks. Synthetic adapters only.'.PHP_EOL;
}finally{restore_error_handler();}