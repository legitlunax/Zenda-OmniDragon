<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('access','fixture');
$fixtureRoot=str_replace('\\','/',dirname(__DIR__,2));
require $fixtureRoot.'/includes/backend/autoload.php';
function getPlayerClassAvatar($class,$unused){global $fixtureRoot;return 'file:///'.$fixtureRoot.'/templates/default/img/character-avatars/dw.jpg';}
function custom($key){return [0=>['Dark Wizard'],16=>['Dark Knight']];}
function renderCharacterPicker(string $selected,string $context='guild'):string{
    $pickerCharacters=[['Name'=>'Alpha','Class'=>0,'cLevel'=>400,'ResetCount'=>10,'G_Name'=>'GuildOne'],['Name'=>'Beta','Class'=>16,'cLevel'=>200,'ResetCount'=>3,'G_Name'=>null]];
    $pickerSelected=$selected;$pickerAction='https://fixture.invalid/usercp/'.$context.'/';$pickerContext=$context;$pickerQuery=$context==='guild'?['tab'=>'home']:[];$pickerLabel='Character';$pickerNoGuild='No guild';
    ob_start();require dirname(__DIR__,2).'/templates/default/inc/character-picker.php';return ob_get_clean();
}
$checks=0;
function pickerCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
foreach(['guild','character'] as $context){
    $html=renderCharacterPicker('Beta',$context);$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML($html);libxml_clear_errors();$xpath=new DOMXPath($doc);
    pickerCheck($xpath->query('//button[contains(@class,"cp-character")]')->length===2,'Every account character has a card');
    pickerCheck($xpath->query('//button[@aria-pressed="true"]//strong[text()="Beta"]')->length===1,'Selected character is unambiguous');
    pickerCheck($xpath->query('//form[@method="get"]')->length===2,'Character choice works without JavaScript');
    pickerCheck($xpath->query('//input[@name="'.($context==='guild'?'character':'char').'"]')->length===2,'Each card posts the appropriate character field');
}
pickerCheck(strpos(renderCharacterPicker('Alpha'),'No guild')!==false,'Guild card identifies characters without a guild');
echo "PASS: $checks shared character picker checks. No accounts or game writes.\n";
