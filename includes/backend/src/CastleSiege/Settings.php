<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

/** Website presentation/claim policy; never changes the emulator's event configuration. */
final class Settings
{
    public static function defaults():array
    {
        return ['active'=>true,'rewards_enabled'=>false,'map_group'=>0,'timezone'=>'UTC','battle_day'=>0,'battle_time'=>'16:00','battle_duration_minutes'=>60,'battle_cycle_week'=>0,
            'registration_start_day'=>1,'registration_start_time'=>'00:00','registration_end_day'=>2,'registration_end_time'=>'23:59',
            'registration_start_week'=>0,'registration_end_week'=>0,'phase_schedule'=>[],'website_requests_enabled'=>true,
            'min_level'=>200,'min_members'=>20,'claim_days'=>14,'member_rewards'=>[],'master_rewards'=>[],
            'benefits'=>'','rules'=>'','message'=>'','show_widget'=>true];
    }
    public static function load(array $stored):array
    {
        $data=array_replace(self::defaults(),$stored);
        $days=['Sunday'=>0,'Monday'=>1,'Tuesday'=>2,'Wednesday'=>3,'Thursday'=>4,'Friday'=>5,'Saturday'=>6];
        if(!isset($stored['battle_time']))foreach($stored['stages']??[] as $stage)if(!empty($stage['is_battle'])){
            $data['battle_day']=$days[$stage['start_day']]??0;$data['battle_time']=$stage['start_time']??'16:00';
            $start=strtotime('2000-01-02 '.$data['battle_time']);$end=strtotime('2000-01-02 '.($stage['end_time']??'17:00'));
            if($start!==false&&$end!==false&&$end>$start)$data['battle_duration_minutes']=(int)(($end-$start)/60);break;
        }
        if(!isset($stored['registration_start_day'])&&isset($stored['stages'][0])){
            $stage=$stored['stages'][0];$data['registration_start_day']=$days[$stage['start_day']]??1;$data['registration_start_time']=$stage['start_time']??'00:00';
            $data['registration_end_day']=$days[$stage['end_day']]??2;$data['registration_end_time']=$stage['end_time']??'23:59';
        }
        foreach(['active','rewards_enabled','show_widget','website_requests_enabled'] as $key)$data[$key]=self::flag($data[$key]);
        return self::validate($data);
    }
    private static function flag($value):bool
    {
        if(!in_array($value,[true,false,1,0,'1','0'],true))throw new \DomainException('Invalid Castle Siege switch.');return in_array($value,[true,1,'1'],true);
    }
    public static function validate(array $data):array
    {
        foreach(['active','rewards_enabled','show_widget','website_requests_enabled'] as $key)$data[$key]=self::flag($data[$key]??false);
        foreach(['map_group'=>[0,32767],'battle_day'=>[0,6],'battle_duration_minutes'=>[1,1440],'registration_start_day'=>[0,6],'registration_end_day'=>[0,6],
            'battle_cycle_week'=>[0,52],'registration_start_week'=>[0,52],'registration_end_week'=>[0,52],
            'min_level'=>[1,1000000],'min_members'=>[1,1000],'claim_days'=>[1,365]] as $key=>$bounds)$data[$key]=Rules::integer($data[$key]??null,$key,$bounds[0],$bounds[1]);
        foreach(['battle_time','registration_start_time','registration_end_time'] as $key)if(!is_string($data[$key]??null)||!preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D',$data[$key]))throw new \DomainException('Enter valid Castle Siege times (HH:mm).');
        if(!is_array($data['phase_schedule']??null)||array_diff(array_keys($data['phase_schedule']),['signs','qualification','preparation']))throw new \DomainException('Invalid Castle Siege phase calendar.');
        $phases=[];
        foreach(['signs','qualification','preparation'] as $name){
            if(!isset($data['phase_schedule'][$name]))continue;$phase=$data['phase_schedule'][$name];
            if(!is_array($phase))throw new \DomainException('Invalid Castle Siege phase calendar.');
            if(!self::flag($phase['enabled']??true))continue;
            $phases[$name]=[];
            foreach(['start','end'] as $boundary){
                $phases[$name][$boundary.'_day']=Rules::integer($phase[$boundary.'_day']??null,'phase weekday',0,6);
                $phases[$name][$boundary.'_week']=Rules::integer($phase[$boundary.'_week']??null,'phase cycle week',0,52);
                $time=$phase[$boundary.'_time']??null;
                if(!is_string($time)||!preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D',$time))throw new \DomainException('Enter valid Castle Siege phase times (HH:mm).');
                $phases[$name][$boundary.'_time']=$time;
            }
        }
        $data['phase_schedule']=$phases;
        if(!is_string($data['timezone']??null)||!in_array($data['timezone'],\DateTimeZone::listIdentifiers(),true))throw new \DomainException('Select a valid event timezone.');
        foreach(['benefits'=>4000,'rules'=>8000,'message'=>2000] as $key=>$max){$value=$data[$key]??'';if(!is_string($value)||strlen($value)>$max||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value))throw new \DomainException('Castle Siege text exceeds its allowed length.');$data[$key]=trim($value);}
        foreach(['member_rewards','master_rewards'] as $key)if(!is_array($data[$key]??null))throw new \DomainException('Invalid Castle Siege reward list.');
        if($data['rewards_enabled']&&(!$data['member_rewards']||!$data['master_rewards']||$data['member_rewards']===$data['master_rewards']))throw new \DomainException('Configure different, nonempty member and Guild Master rewards.');
        return $data;
    }
    public static function input(array $input,array $old):array
    {
        $data=$old;
        foreach(array_keys(self::defaults()) as $key)if(array_key_exists($key,$input))$data[$key]=$input[$key];
        foreach(['member_rewards','master_rewards'] as $key){$json=$input[$key.'_json']??null;if($json!==null){if(!is_string($json)||strlen($json)>16384)throw new \DomainException('Invalid reward configuration.');try{$data[$key]=json_decode($json,true,16,JSON_THROW_ON_ERROR);}catch(\Throwable $error){throw new \DomainException('Invalid reward configuration.');}}}
        return self::validate($data);
    }
}
