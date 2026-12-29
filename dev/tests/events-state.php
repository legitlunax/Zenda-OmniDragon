<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
define('access',true);define('__BASE_URL__','https://fixture.invalid/');define('__PATH_CLASSES__',$root.'/includes/classes/');
define('__PATH_TEMPLATE_CSS__',__BASE_URL__.'templates/default/css/');define('__PATH_TEMPLATE_JS__',__BASE_URL__.'templates/default/js/');
define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');define('__PATH_LANGUAGES__',$root.'/includes/languages/');
require_once $root.'/includes/backend/autoload.php';
function config($key,$return=false){return 'en';}
function backend(){global $calendarView;return $calendarView;}
function message($type,$text){echo '<p>'.htmlspecialchars($text,ENT_QUOTES,'UTF-8').'</p>';}
final class CalendarViewFixture {
    public $enabled=true,$missingCategory;
    public function services(){return $this;}
    public function get($name){if($name!=='calendar')throw new RuntimeException('Unexpected service');return $this;}
    public function config(){return ['active'=>$this->enabled,'timezone'=>'America/Argentina/Buenos_Aires'];}
    public function upcoming($limit=0,?DateTimeImmutable $now=null){
        $result=[];
        foreach(['event','invasion','boss','event'] as $index=>$category){
            if($category===$this->missingCategory)continue;
            $running=$index<3;$last=$now->setTimestamp($now->getTimestamp()-($running?120:900));
            $result[]=['name'=>'Fixture '.$index,'category'=>$category,'icon'=>'fa-bolt','art'=>'battle','times'=>[$last->format('H:i')],
                'last'=>$last,'next'=>$now->setTimestamp($now->getTimestamp()+3600),'active_until'=>$last->setTimestamp($last->getTimestamp()+300),'running'=>$running];
        }
        return $result;
    }
}
function eventView(string $locale='en',bool $enabled=true,$category='all',?string $missingCategory=null):DOMXPath{
    global $root,$calendarView;$calendarView=new CalendarViewFixture();$calendarView->enabled=$enabled;$calendarView->missingCategory=$missingCategory;$_SESSION=['language_display'=>$locale];$_GET=['category'=>$category];
    // The calendar is rendered by the shared template panel of the information page.
    $eventCopy=\WebEngine\Backend\Localization\Catalog::runtime()->group('events',$locale);
    $eventConfig=$calendarView->config();
    $eventZone=new DateTimeZone($eventConfig['timezone']);
    $eventNow=new DateTimeImmutable((new DateTimeImmutable('now',$eventZone))->format(DATE_ATOM));
    $eventList=$calendarView->upcoming(0,$eventNow);
    $eventFilter=$category;
    $eventCountdown=static function(DateTimeImmutable $target)use($eventNow):string{$seconds=max(0,$target->getTimestamp()-$eventNow->getTimestamp());return sprintf('%02d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60);};
    $eventFilterBase='https://fixture.invalid/info/?tab=events';
    ob_start();require $root.'/templates/default/inc/events/calendar.php';$markup=ob_get_clean();
    $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$markup);libxml_clear_errors();return new DOMXPath($doc);
}
$checks=0;function eventViewCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
foreach(['en'=>'Active','es'=>'Activo','pt'=>'Ativo'] as $locale=>$label){
    $view=eventView($locale);
    eventViewCheck($view->query('//article[contains(@class,"ev-active")]')->length===3,'All event categories show active state for '.$locale);
    eventViewCheck($view->query('//*[@data-event-active and not(@hidden)]')->length===3,'Recent starts show active badges for '.$locale);
    eventViewCheck($view->query('//*[@data-event-active and @hidden]')->length===1,'Older starts keep the active badge hidden');
    eventViewCheck(strpos($view->query('//*[@data-event-active and not(@hidden)]')->item(0)->textContent,$label)!==false,'Activity label is translated for '.$locale);
    eventViewCheck($view->query('//*[@data-event-countdown and text()="00:03:00"]')->length===3,'Server render shows the remaining three minutes');
    eventViewCheck($view->query('//*[@data-event-countdown and text()="01:00:00"]')->length===1,'Inactive events retain their next-start countdown');
    eventViewCheck($view->query('//script|//style|//*[@style]')->length===0,'Calendar presentation and ticking belong to the template');
    eventViewCheck($view->query('//*[@data-event-calendar and @data-event-active-seconds="300"]')->length===1,'Browser receives the same activity interval as PHP');
    eventViewCheck($view->query('//nav/a[@data-event-filter]')->length===4&&$view->query('//a[@data-event-filter="all" and @aria-current="true"]')->length===1,'All is the default among four selectable categories');
}
foreach(['all'=>4,'event'=>2,'invasion'=>1,'boss'=>1] as $category=>$count){
    $view=eventView('en',true,$category);
    eventViewCheck($view->query('//article[@data-event-category and not(@hidden)]')->length===$count,'Server navigation filters '.$category.' without JavaScript');
    eventViewCheck($view->query('//a[@data-event-filter="'.$category.'" and @aria-current="true"]')->length===1,'Selected category is accessible: '.$category);
    eventViewCheck($view->query('//article[@data-event-category]')->length===4,'Unselected entries remain available for instant category changes');
}
foreach(['invalid',['boss']] as $category){$view=eventView('en',true,$category);eventViewCheck($view->query('//article[not(@hidden)]')->length===4,'Invalid category falls back to All');}
$view=eventView('en',true,'boss','boss');eventViewCheck($view->query('//*[@data-event-empty and not(@hidden)]')->length===1&&$view->query('//article[not(@hidden)]')->length===0,'An empty category shows an empty state');
$view=eventView('en',false);eventViewCheck($view->query('//article')->length===0,'An administratively disabled calendar renders no active entries');
$preferencePalettes=json_decode(file_get_contents($root.'/templates/default/css/palettes.json'),true);
$_GET=['page'=>'info'];ob_start();require $root.'/templates/default/inc/stylesheets.php';$assets=ob_get_clean();
eventViewCheck(strpos($assets,'event-calendar.css?v=')!==false&&strpos($assets,'event-calendar.js?v=')!==false,'Information route loads the active template calendar styles and controller');
echo "PASS: $checks event calendar rendering checks. Synthetic schedules only; no database writes.\n";
