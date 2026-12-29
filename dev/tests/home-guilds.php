<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/classes/class.newrankings.php';
class GuildDefinitionFixture extends NewRankings {
    private $definitions;
    public function __construct(array $definitions){$this->definitions=$definitions;}
    public function loadAll(){return $this->definitions;}
}
$checks=0;
function guildHomeCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
$players=['slug'=>'players','display_template'=>'simple_list','columns_definition'=>'[{"col":"Name","type":"character_name"}]'];
$custom=['slug'=>'custom-guilds','display_template'=>'guild_list','columns_definition'=>'[]'];
$columnDefinition=['slug'=>'by-score','display_template'=>'simple_list','columns_definition'=>'[{"col":"G_Name","type":"guild_name"}]'];
guildHomeCheck((new GuildDefinitionFixture([$players,$custom,$columnDefinition]))->guildDefinition()===$custom,'Use first active guild ranking in navigation order');
guildHomeCheck((new GuildDefinitionFixture([$players,$columnDefinition]))->guildDefinition()===$columnDefinition,'Detect guild ranking by configured columns');
guildHomeCheck((new GuildDefinitionFixture([$players]))->guildDefinition()===null,'No active guild ranking stays empty');
guildHomeCheck((new GuildDefinitionFixture([]))->guildDefinition()===null,'No definitions stays empty');
echo "PASS: $checks guild ranking selection checks. No database writes.\n";
