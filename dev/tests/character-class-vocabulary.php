<?php
declare(strict_types=1);
/**
 * The class vocabulary of the platform. No bootstrap, HTTP, SQL or configuration writes.
 */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Game\CharacterClasses;
use WebEngine\Backend\Game\UniversalDraftCreator;
$checks=0;
function classCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}

// The sixteen base class families of MU Online publish their standard English names.
$families=[0=>'Dark Wizard',16=>'Dark Knight',32=>'Fairy Elf',48=>'Magic Gladiator',64=>'Dark Lord',
    80=>'Summoner',96=>'Rage Fighter',112=>'Grow Lancer',128=>'Rune Mage',144=>'Slayer',
    160=>'Gun Crusher',176=>'Light Wizard',192=>'Lemuria Mage',208=>'Illusion Knight',
    224=>'Alchemist',240=>'Crusader'];
foreach($families as $code=>$name)classCheck(CharacterClasses::name($code)===$name,'The vocabulary publishes the standard English name of a base class: '.$code);
classCheck(CharacterClasses::families()===$families,'The vocabulary publishes exactly the sixteen base class families');

// A neutral numeric label is a placeholder, never a class name.
classCheck(CharacterClasses::isPlaceholder('Class 16')&&!CharacterClasses::isPlaceholder('Dark Knight')&&!CharacterClasses::isPlaceholder('Renamed Class 0'),'Only the neutral numeric labels are placeholders');
classCheck(CharacterClasses::name(16,[16=>['Class 16','C16','dw.jpg']])==='Dark Knight','A neutral placeholder is published as the standard class name');
classCheck(CharacterClasses::name(16,[16=>['Dark Lord','DL','dl.jpg']])==='Dark Lord','A reviewed class name always wins');
classCheck(CharacterClasses::name(250,[250=>['Class 250']])==='Class 250','A class code outside the vocabulary keeps its own neutral label');
classCheck(CharacterClasses::name(250)==='Class 250','A class code outside the vocabulary without content keeps a neutral label');

// The avatar of a class follows its family when the deployment holds a neutral entry.
classCheck(CharacterClasses::image(16,[16=>['Class 16','C16','dw.jpg']])==='dk.jpg','A neutral entry takes the avatar of its family');
classCheck(CharacterClasses::image(16,[16=>['Dark Knight','DK','dk.jpg']])==='dk.jpg','A reviewed entry keeps its own avatar');
foreach(CharacterClasses::catalog() as $entry)classCheck(is_file($root.'/templates/default/img/character-avatars/'.$entry[2]),'Every published avatar exists: '.$entry[2]);

// An advancement belongs to its base class family.
classCheck(CharacterClasses::family(1)===0&&CharacterClasses::family(17)===16&&CharacterClasses::family(255)===240,'An advancement belongs to its base class family');

// A fresh draft publishes the vocabulary and never invents class base statistics.
$neutral=new ReflectionMethod(UniversalDraftCreator::class,'neutralContent');
$neutral->setAccessible(true);
$content=$neutral->invoke(null);
classCheck(($content['character_class'][0][0]??'')==='Dark Wizard','A fresh draft publishes the standard class names');
classCheck(($content['character_class'][16][0]??'')==='Dark Knight','A fresh draft publishes the standard class names of every base class');
classCheck(!isset($content['character_class'][0]['base_stats']),'The neutral draft content still never invents class base statistics');
classCheck(count($content['character_class'])===256,'The neutral draft content keeps every class code of the game');
classCheck(($content['character_class'][250][0]??'')==='Class 250','A class code outside the vocabulary keeps its neutral label in a fresh draft');

echo 'PASS: '.$checks." class vocabulary checks. Synthetic content only; no bootstrap, HTTP, SQL or configuration writes.\n";
