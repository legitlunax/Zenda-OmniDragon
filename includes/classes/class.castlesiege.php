<?php
/** Castle Siege compatibility facade. Native reads and rewards are owned by castle.siege. */
class CastleSiege
{
    private $service;
    private $view;
    private array $settings;
    public function __construct(?\WebEngine\Backend\CastleSiege\Service $service=null,?array $settings=null)
    {
        $this->service=$service;$this->settings=\WebEngine\Backend\CastleSiege\Settings::load($settings??loadConfig('castlesiege'));
    }
    private function service():\WebEngine\Backend\CastleSiege\Service{return $this->service??($this->service=backend()->services()->get('castle.siege'));}
    private function view():array{return $this->view??($this->view=$this->service()->publicView());}
    private static function field(string $constant,string $fallback):string{return defined($constant)?constant($constant):$fallback;}
    private static function guild(array $guild):array
    {
        return [self::field('_CLMN_GUILD_NAME_','G_Name')=>$guild['guild_name'],self::field('_CLMN_GUILD_MASTER_','G_Master')=>$guild['master_name'],
            self::field('_CLMN_GUILD_LOGO_','G_Mark')=>$guild['mark'],'member_count'=>$guild['member_count']??0];
    }
    private static function stage(string $title,int $start,int $end):array
    {
        return ['title'=>$title,'start_timestamp'=>$start,'end_timestamp'=>$end,'start_date'=>date('Y/m/d H:i',$start),'end_date'=>date('Y/m/d H:i',$end)];
    }
    public function siegeData():array
    {
        $view=$this->view();$battle=$view['next_battle']??['start_ts'=>0,'end_ts'=>0];$tax=$view['tax'];$owner=$view['owner'];
        $castle=[self::field('_CLMN_MCD_GUILD_OWNER_','OWNER_GUILD')=>$owner['guild_name']??'',self::field('_CLMN_MCD_OCCUPY_','CASTLE_OCCUPY')=>$owner===null?0:1,
            self::field('_CLMN_MCD_MONEY_','MONEY')=>$tax['treasury']??0,self::field('_CLMN_MCD_TRC_','TAX_RATE_CHAOS')=>$tax['chaos']??0,
            self::field('_CLMN_MCD_TRS_','TAX_RATE_STORE')=>$tax['store']??0,self::field('_CLMN_MCD_THZ_','TAX_HUNT_ZONE')=>$tax['hunt']??0];
        $alliance=$owner===null?[]:[self::guild($owner)];foreach($view['alliance'] as $guild)$alliance[]=self::guild($guild);
        $schedule=[];foreach($view['schedule'] as $row)$schedule[]=self::stage($row['title'],$row['start_ts'],$row['end_ts']);
        $timeleft=max(0,$battle['start_ts']-time());$stage=self::stage($view['state']['name'],time(),$battle['start_ts']);
        return ['castle_data'=>$castle,'castle_owner_alliance'=>$alliance,'registered_guilds'=>array_map([self::class,'guild'],$view['registered_guilds']),
            'schedule'=>$schedule,'current_stage'=>$stage,'next_stage'=>self::stage('Battle',$battle['start_ts'],$battle['end_ts']),
            'warfare_stage'=>self::stage('Battle',$battle['start_ts'],$battle['end_ts']),'next_stage_timeleft'=>$timeleft,'warfare_stage_timeleft'=>$timeleft,
            'next_stage_countdown'=>$this->countdown($timeleft),'warfare_stage_countdown'=>$this->countdown($timeleft),'warfare_duration'=>$this->settings['battle_duration_minutes'].' min',
            'castle'=>array_merge($castle,$owner===null?[self::field('_CLMN_GUILD_LOGO_','G_Mark')=>$this->getDefaultGuildLogo(),self::field('_CLMN_GUILD_MASTER_','G_Master')=>'']:self::guild($owner))];
    }
    private function countdown(int $seconds):string{return (int)floor($seconds/86400).'d '.gmdate('H:i:s',$seconds);}
    public function updateSiegeCache():void
    {
        $view=$this->view();if($view['enabled']&&$view['ledgers_ready']&&($view['can_synchronize']??false)){$this->service()->synchronize();$this->view=null;}
        $data=encodeCache($this->siegeData(),true);if(!updateCacheFile('castle_siege.cache',$data))throw new RuntimeException('Could not refresh Castle Siege cache.');
    }
    public function moduleEnabled():bool{return $this->settings['active'];}
    public function getCastleData():array{return $this->siegeData()['castle_data'];}
    public function getCastleOwnerAlliance():array{return $this->siegeData()['castle_owner_alliance'];}
    public function getRegisteredGuildsAndAlliances():array{return $this->siegeData()['registered_guilds'];}
    public function getSchedule():array{return $this->siegeData()['schedule'];}
    public function getCurrentStage():array{return $this->siegeData()['current_stage'];}
    public function getNextStage():array{return $this->siegeData()['next_stage'];}
    public function getWarfareStage():array{return $this->siegeData()['warfare_stage'];}
    public function getWarfareDuration():string{return $this->siegeData()['warfare_duration'];}
    public function getNextStageCountdown():string{return $this->siegeData()['next_stage_countdown'];}
    public function getWarfareStageCountdown():string{return $this->siegeData()['warfare_stage_countdown'];}
    public function friendlyDateFormat($timestamp):string{return date('l, F jS g:i A',(int)$timestamp);}
    public function getDefaultGuildLogo():string{return '1111111111111111111111111114411111144111111111111111111111111111';}
    public function showCastleOwner():bool{return true;}
    public function showCastleOwnerAlliance():bool{return true;}
    public function showBattleCountdown():bool{return true;}
    public function showCastleInformation():bool{return true;}
    public function showCurrentStage():bool{return true;}
    public function showNextStage():bool{return true;}
    public function showRegisteredGuilds():bool{return true;}
    public function showBattleDuration():bool{return true;}
    public function showSchedule():bool{return true;}
    public function showWidget():bool{return $this->settings['show_widget'];}
}
