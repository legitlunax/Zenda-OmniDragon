<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/http-config.php';
$url=webengineTestBaseUrl().'rankings/hall-of-honor/';$checks=0;
function honorHttpCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
$curl=curl_init($url);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15]);$html=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
honorHttpCheck($status===200,'Hall of Honor must render');
$document=new DOMDocument();libxml_use_internal_errors(true);$document->loadHTML($html);libxml_clear_errors();$xpath=new DOMXPath($document);
$honor=$xpath->query('//nav[contains(@class,"nr-nav")]//a[contains(@href,"/hall-of-honor/")]')->item(0);
honorHttpCheck($honor!==null&&strpos($honor->getAttribute('class'),'active')!==false,'Hall of Honor tab must be active');
honorHttpCheck($xpath->query('//a[contains(@href,"/hall-of-fame/")]/following-sibling::a[1][contains(@href,"/hall-of-honor/")]')->length===1,'Honor must appear immediately beside Fame');
honorHttpCheck($xpath->query('//link[contains(@href,"/templates/default/css/components/hall-of-honor.css")]')->length===1,'Hall styles must belong to the active template');
honorHttpCheck(strpos($html,'no está disponible temporalmente')===false&&strpos($html,'temporarily unavailable')===false&&strpos($html,'temporariamente indisponível')===false,'Live read-only payment data must load successfully');

require_once dirname(__DIR__,2).'/includes/backend/bootstrap.php';
WebEngine\Backend\Payments\Runtime::boot(false);
$service=backend()->services()->get('rankings.honor');
$visible=array_slice($service->entries(),0,$service->pageSize());
$cards=$xpath->query('//article[contains(concat(" ",normalize-space(@class)," ")," nr-honor-card ")]');
honorHttpCheck($cards->length===count($visible),'Every contributor on the first page must render a card');
foreach($visible as $index=>$entry){
    $names=[];
    foreach($xpath->query('.//a[contains(concat(" ",normalize-space(@class)," ")," nr-honor-character ")]//strong',$cards->item($index)) as $name)$names[]=$name->textContent;
    honorHttpCheck($names===array_column($entry['characters'],'name'),'Every character of the contributor must be visible in the correct order');
}
echo "PASS: $checks Hall of Honor HTTP checks. No charges or account writes.\n";
