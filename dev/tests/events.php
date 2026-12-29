<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__, 2).'/includes/classes/class.events.php';
$checks=0; function eventCheck($ok,$label){global $checks;if(!$ok)throw new Exception('FAIL: '.$label);$checks++;echo 'PASS: '.$label.PHP_EOL;}
// Never load installed settings: this offline fixture must work with any site's calendar.
$tmp=tempnam(sys_get_temp_dir(),'webengine-events-');
if($tmp===false)throw new RuntimeException('Could not create isolated calendar fixture.');
try{
 $cfg=array('active'=>true,'timezone'=>'America/Argentina/Buenos_Aires','homepage_limit'=>6,'events'=>array());
 for($i=0;$i<17;$i++)$cfg['events'][]=array('active'=>true,'name'=>'Fixture '.($i+1),'category'=>'event','icon'=>'fa-bolt','art'=>'battle','times'=>array(sprintf('%02d:00',$i)));
 if(file_put_contents($tmp,json_encode($cfg,JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Could not write isolated calendar fixture.');
 $calendar=new EventCalendar($tmp);
 eventCheck($calendar->config()===$cfg,'Isolated calendar configuration loads unchanged');
 eventCheck(count($calendar->events())===17,'Seventeen synthetic events loaded');
 $at=new DateTimeImmutable('2026-10-02T11:30:00-03:00');
 eventCheck(count($calendar->upcoming(6,$at))===6,'Homepage limit produces six events');
 $upcoming=$calendar->upcoming(0,$at);
 for($i=1;$i<count($upcoming);$i++)eventCheck($upcoming[$i-1]['next']<=$upcoming[$i]['next'],'Upcoming events sorted '.$i);
 $editable=new EventCalendar($tmp);
 $editable->save(array('active'=>true,'timezone'=>'UTC','homepage_limit'=>3,'events'=>array(array('active'=>true,'name'=>'Test Event','category'=>'event','icon'=>'fa-bolt','art'=>'battle','times'=>'12:00, 18:30'))));
 $saved=$editable->config();
 eventCheck($saved['timezone']==='UTC'&&$saved['homepage_limit']===3,'Admin settings persist');
 eventCheck($saved['events'][0]['times']===array('12:00','18:30'),'Times normalize and persist');
 try{$editable->save(array('active'=>true,'timezone'=>'Invalid/Zone','homepage_limit'=>3,'events'=>array()));throw new Exception('FAIL: invalid timezone accepted');}catch(DomainException $e){eventCheck(true,'Invalid timezone rejected');}
 $fixture=function(string $timezone,string $times,string $category='event')use($editable):void{
  $editable->save(array('active'=>true,'timezone'=>$timezone,'homepage_limit'=>3,'events'=>array(array('active'=>true,'name'=>'Fixture','category'=>$category,'icon'=>'fa-bolt','art'=>'battle','times'=>$times))));
 };
 $state=function(string $instant)use($editable):array{return $editable->upcoming(0,new DateTimeImmutable($instant))[0];};
 foreach(array('event','invasion','boss') as $category){
  $fixture('America/Argentina/Buenos_Aires','12:00',$category);
  foreach(array('11:59:59'=>false,'12:00:00'=>true,'12:04:59'=>true,'12:05:00'=>false,'12:05:01'=>false) as $time=>$expected){
   $event=$state('2026-10-02T'.$time.'-03:00');
   eventCheck($event['running']===$expected,$category.' state at '.$time);
   eventCheck($event['active_until']->getTimestamp()-$event['last']->getTimestamp()===300,'Active window is exactly 300 seconds');
  }
  $event=$state('2026-10-02T15:03:00Z');eventCheck($event['running']&&$event['last']->format('H:i')==='12:00','UTC clocks use the configured server timezone');
 }
 $fixture('America/Argentina/Buenos_Aires','23:58');
 $event=$state('2026-10-03T00:02:59-03:00');
 eventCheck($event['running']&&$event['last']->format('Y-m-d H:i')==='2026-10-02 23:58','A recent start stays active across midnight');
 eventCheck($event['next']->format('Y-m-d H:i')==='2026-10-03 23:58','The next daily start survives midnight');
 eventCheck(!$state('2026-10-03T00:03:00-03:00')['running'],'Midnight activity ends at the five-minute cutoff');
 $event=$state('2027-01-01T00:01:00-03:00');eventCheck($event['running']&&$event['last']->format('Y-m-d')==='2026-12-31','Year rollover uses yesterday’s actual date');
 $fixture('America/Argentina/Buenos_Aires','12:00, 12:03, 18:00');
 $event=$state('2026-10-02T12:05:00-03:00');
 eventCheck($event['running']&&$event['last']->format('H:i')==='12:03'&&$event['active_until']->format('H:i')==='12:08','The most recent of overlapping starts owns the active window');
 $fixture('America/New_York','01:58');$event=$state('2026-11-01T06:00:00Z');
 eventCheck($event['running']&&$event['active_until']->getTimestamp()-$event['last']->getTimestamp()===300,'Daylight-saving fallback preserves the five-minute interval');
}finally{@unlink($tmp);}
echo $checks.' checks passed.'.PHP_EOL;
