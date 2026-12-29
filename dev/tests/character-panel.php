<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__, 2).'/includes/classes/class.characterpanel.php';
$n=0; function cp($ok,$label){global $n;if(!$ok)throw new Exception('FAIL: '.$label);$n++;echo 'PASS: '.$label.PHP_EOL;}
function denied($fn,$label){try{$fn();}catch(DomainException $e){cp(true,$label);return;}throw new Exception('FAIL: '.$label);}
cp(CharacterPanel::name('Knight_1')==='Knight_1','Valid character name');
foreach(array('abc','too_long_name','bad-name','ábcde','')as $bad) denied(function()use($bad){CharacterPanel::name($bad);},'Reject invalid name '.$bad);
cp(CharacterPanel::number('0')===0 && CharacterPanel::number('32767')===32767,'Valid unsigned numbers');
foreach(array('-1','1.5','abc',array())as $bad) denied(function()use($bad){CharacterPanel::number($bad);},'Reject invalid number');
cp(CharacterPanel::emptyEquipment(str_repeat('FF',192),192),'Empty equipped bytes accepted');
cp(!CharacterPanel::emptyEquipment(str_repeat('FF',191).'00',192),'Equipped item detected');
cp(!CharacterPanel::emptyEquipment(str_repeat('FF',191),192),'Unexpected equipment layout rejected');
cp(CharacterPanel::emptyEquipment(null,160,true) && !CharacterPanel::emptyEquipment(null,160,false),'Nullable extra slot policy');
cp(CharacterPanel::id('MasterSkillTree')==='[MasterSkillTree]','Safe SQL identifier');
try{CharacterPanel::id('Character;DROP');throw new Exception('FAIL: unsafe identifier');}catch(RuntimeException $e){cp(true,'Unsafe SQL identifier rejected');}
$cfg=json_decode(file_get_contents(dirname(__DIR__, 2).'/includes/config/characterpanel.json'),true);
cp(is_array($cfg)&&isset($cfg['actions']['classchange'])&&$cfg['classchange']['inventory_bytes']===3776,'Server inventory layout configured');
cp(count(array_filter($cfg['classchange']['allowed_classes'],static function($class){return is_int($class)&&$class>=0&&$class<=240&&$class%16===0;}))===count($cfg['classchange']['allowed_classes']),'Configured targets are valid base classes');
echo $n.' checks passed.'.PHP_EOL;
