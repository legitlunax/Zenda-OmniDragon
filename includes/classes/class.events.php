<?php
class EventCalendar {
    public const ACTIVE_SECONDS=300;
    private $path,$config;
    public function __construct($path=null) {
        $this->path=$path?:__PATH_CONFIGS__.'events.json';
        $this->config=json_decode((string)@file_get_contents($this->path),true);
        if(!is_array($this->config)) throw new RuntimeException('Events configuration could not be loaded.');
    }
    public function config(){return $this->config;}
    public function events(){
        return array_values(array_filter($this->config['events']??array(),function($event){return !empty($event['active']);}));
    }
    private static function instant(DateTimeImmutable $date):DateTimeImmutable{
        // Keep the resolved UTC offset stable during PHP 7.4 daylight-saving folds.
        return new DateTimeImmutable($date->format(DATE_ATOM));
    }
    public function upcoming($limit=0,?DateTimeImmutable $at=null){
        $zone=new DateTimeZone($this->config['timezone']??'UTC');
        $now=self::instant($at?$at->setTimezone($zone):new DateTimeImmutable('now',$zone)); $result=array();
        foreach($this->events() as $event){
            $times=array_values(array_unique($event['times']));sort($times);
            if(!$times)continue;
            $next=null;$last=null;
            foreach($times as $time){
                $candidate=self::instant(new DateTimeImmutable($now->format('Y-m-d').' '.$time.':00',$zone));
                if($candidate<=$now)$last=$candidate;
                elseif($next===null)$next=$candidate;
            }
            if($last===null)$last=self::instant(new DateTimeImmutable($now->modify('-1 day')->format('Y-m-d').' '.end($times).':00',$zone));
            if($next===null)$next=self::instant(new DateTimeImmutable($now->modify('+1 day')->format('Y-m-d').' '.$times[0].':00',$zone));
            $event['times']=$times;
            $event['last']=$last;$event['next']=$next;
            $event['active_until']=self::instant((new DateTimeImmutable('@'.($last->getTimestamp()+self::ACTIVE_SECONDS)))->setTimezone($zone));
            $event['running']=$now<$event['active_until'];
            $result[]=$event;
        }
        usort($result,function($a,$b){return $a['next']<=>$b['next'];});
        return $limit>0?array_slice($result,0,$limit):$result;
    }
    public function save(array $input){
        $timezone=(string)($input['timezone']??'');
        if(!in_array($timezone,DateTimeZone::listIdentifiers(),true)) throw new DomainException('Select a valid timezone.');
        $limit=filter_var($input['homepage_limit']??null,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1,'max_range'=>12)));
        if($limit===false) throw new DomainException('Homepage limit must be between 1 and 12.');
        $rows=$input['events']??array(); if(!is_array($rows)) throw new DomainException('Invalid event list.');
        $events=array();
        foreach($rows as $row){
            if(!is_array($row)) continue;
            $name=trim((string)($row['name']??'')); if($name==='') continue;
            if(mb_strlen($name,'UTF-8')>40) throw new DomainException('Event names may contain up to 40 characters.');
            $category=(string)($row['category']??'event'); if(!in_array($category,array('event','invasion','boss'),true)) throw new DomainException('Invalid event category.');
            $icon=trim((string)($row['icon']??'fa-shield-halved')); if(!preg_match('/^fa-[a-z0-9-]+$/D',$icon)) throw new DomainException('Invalid Font Awesome icon.');
            $art=(string)($row['art']??'battle'); if(!in_array($art,array('blood','devil','chaos','battle','king','skeleton','dragon','golden','wizard','rabbits','kundun'),true)) throw new DomainException('Invalid event artwork.');
            $times=array(); foreach(preg_split('/[\s,;]+/',trim((string)($row['times']??''))) as $time){if($time==='')continue;if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time))throw new DomainException($name.': invalid time '.$time);$times[]=$time;}
            $times=array_values(array_unique($times)); sort($times); if(!$times) throw new DomainException($name.': add at least one time.');
            $events[]=array('active'=>!empty($row['active']),'name'=>$name,'category'=>$category,'icon'=>$icon,'art'=>$art,'times'=>$times);
        }
        if(!$events) throw new DomainException('Configure at least one event.');
        $new=array('active'=>!empty($input['active']),'timezone'=>$timezone,'homepage_limit'=>(int)$limit,'events'=>$events);
        $json=json_encode($new,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if($json===false||file_put_contents($this->path,$json.PHP_EOL,LOCK_EX)===false) throw new RuntimeException('Could not save events configuration.');
        $this->config=$new;
    }
}
