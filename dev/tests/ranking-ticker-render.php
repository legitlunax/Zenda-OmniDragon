<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
define('access',true);define('__BASE_URL__','https://fixture.invalid/');
// The controller supplies prepared public entries; rendering must not resolve infrastructure.
function backend(){throw new LogicException('The ticker view must use prepared data.');}
$baseLeaders=[['title'=>'Levels','slug'=>'levels','name'=>'Leader','fame'=>false,'guild'=>false],['title'=>'Levels','slug'=>'hall-of-fame','name'=>'Leader','fame'=>true,'guild'=>false]];
$tickerLeaders=$baseLeaders;
$tickerLeaders[]=['title'=>'Hall of Honor','slug'=>'hall-of-honor','name'=>'Honor<One> · OtherCharacter','guild'=>false,'fame'=>false,'honor'=>true];
ob_start();require dirname(__DIR__,2).'/templates/default/inc/ranking-ticker.php';$html=ob_get_clean();
$dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();$xpath=new DOMXPath($dom);
if($xpath->query('//div[contains(@class,"ranking-ticker-group") and @inert]')->length!==0)throw new RuntimeException('Neither visible loop copy may block clicks with inert.');
if($xpath->query('//div[contains(@class,"ranking-ticker-group") and @aria-hidden="true"]//a[@href and @tabindex="-1"]')->length!==3)throw new RuntimeException('Loop duplicates retain clickable links while staying outside duplicate keyboard navigation.');
if($xpath->query('//a[contains(@class,"ranking-ticker-tone-gold") and contains(@href,"hall-of-honor")]')->length!==2)throw new RuntimeException('Honor leader must use gold in both loop copies.');
if($xpath->query('//a[contains(@href,"hall-of-fame") and contains(@class,"ranking-ticker-tone-gold")]')->length!==0)throw new RuntimeException('Gold is reserved for Hall of Honor.');
if(strpos($html,'Honor&lt;One&gt;')===false||strpos($html,'OtherCharacter')===false||strpos($html,'PRIVATE-ACCOUNT')!==false||strpos($html,'987654')!==false)throw new RuntimeException('Only escaped public character names may appear.');
$tickerLeaders=$baseLeaders;ob_start();require dirname(__DIR__,2).'/templates/default/inc/ranking-ticker.php';$empty=ob_get_clean();
if(strpos($empty,'ranking-ticker-tone-gold')!==false)throw new RuntimeException('Empty Honor cannot invent a first-place supporter.');
echo 'PASS: 6 ticker link and Hall of Honor rendering checks. Isolated public fixtures.'.PHP_EOL;
