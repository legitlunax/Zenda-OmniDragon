<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

/** Deterministic schedule and verification; a website timer never proves a winner. */
final class Rules
{
    public const ROSTER_WINDOW_SECONDS=180;
    public const RESULT_STABILITY_SECONDS=60;
    public static function integer($value,string $label,int $min,int $max):int
    {
        if((!is_int($value)&&!is_string($value))||!preg_match('/\A[0-9]+\z/D',(string)$value)||filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]])===false)throw new \DomainException('Invalid '.$label.'.');return (int)$value;
    }
    public static function cycleKey(array $source):string{return hash('sha256',json_encode([(int)$source['group'],$source['cycle_start'],$source['cycle_end']],JSON_THROW_ON_ERROR));}
    public static function schedule(array $settings,array $source,int $now):array
    {
        $zone=new \DateTimeZone($settings['timezone']);
        $today=(new \DateTimeImmutable('@'.$now))->setTimezone($zone)->format('Y-m-d');
        $anchor=new \DateTimeImmutable(($source['cycle_start']??$today).' 00:00:00',$zone);
        if(!isset($source['cycle_start']))$anchor=$anchor->modify('-'.(((int)$anchor->format('w')+6)%7).' days');
        $at=static function(int $day,string $time)use($anchor):int{$offset=($day-(int)$anchor->format('w')+7)%7;return $anchor->modify('+'.$offset.' days')->setTime((int)substr($time,0,2),(int)substr($time,3,2))->getTimestamp();};
        $weeks=static function(int $timestamp,int $week)use($zone):int{return (new \DateTimeImmutable('@'.$timestamp))->setTimezone($zone)->modify('+'.$week.' weeks')->getTimestamp();};
        $start=$weeks($at($settings['battle_day'],$settings['battle_time']),$settings['battle_cycle_week']);$end=$start+$settings['battle_duration_minutes']*60;
        $registrationStart=$weeks($at($settings['registration_start_day'],$settings['registration_start_time']),$settings['registration_start_week']);
        $registrationEnd=$weeks($at($settings['registration_end_day'],$settings['registration_end_time']),$settings['registration_end_week'])+60;
        if($registrationEnd<=$registrationStart)$registrationEnd=(new \DateTimeImmutable('@'.$registrationEnd))->setTimezone($zone)->modify('+7 days')->getTimestamp();
        if($registrationEnd>$start||$registrationStart>=$start)throw new \DomainException('Registration must finish before the battle in the same event cycle.');
        if(isset($source['cycle_end'])&&$end>(new \DateTimeImmutable($source['cycle_end'].' 00:00:00',$zone))->getTimestamp())throw new \DomainException('The website battle window does not fit the native Castle Siege cycle.');
        $phases=[];$previousEnd=$registrationEnd;
        foreach($settings['phase_schedule']??[] as $name=>$phase){
            $phaseStart=$weeks($at($phase['start_day'],$phase['start_time']),$phase['start_week']);
            $phaseEnd=$weeks($at($phase['end_day'],$phase['end_time']),$phase['end_week']);
            if($phaseStart<$previousEnd||$phaseEnd<=$phaseStart||$phaseEnd>$start)throw new \DomainException('Castle Siege phases must follow registration, remain in order and finish before battle.');
            $phases[]=['name'=>$name,'title'=>['signs'=>'Marks of Lord','qualification'=>'Qualified guild announcement','preparation'=>'Castle preparation'][$name],'start_ts'=>$phaseStart,'end_ts'=>$phaseEnd];$previousEnd=$phaseEnd;
        }
        return ['start_ts'=>$start,'end_ts'=>$end,'registration_start_ts'=>$registrationStart,'registration_end_ts'=>$registrationEnd,'phases'=>$phases,'timezone'=>$settings['timezone'],
            'registration_open'=>$now>=$registrationStart&&$now<$registrationEnd];
    }
    public static function resultDigest(array $source):string
    {
        return hash('sha256',json_encode([self::cycleKey($source),$source['ended'],$source['occupied'],$source['owner']['guild_id']??null],JSON_THROW_ON_ERROR));
    }
    public static function advance(?array $cycle,array $source,array $settings,int $now):array
    {
        $key=self::cycleKey($source);
        if($cycle===null)$cycle=['key'=>$key,'group'=>$source['group'],'start'=>$source['cycle_start'],'end'=>$source['cycle_end'],'state'=>'observing','first_seen'=>$now,'observed_unended'=>false,'roster'=>[],
            'participants'=>[],'reward_roster_verified'=>false,'schedule'=>self::schedule($settings,$source,$now),'rewards_enabled'=>$settings['rewards_enabled'],'member_rewards'=>$settings['member_rewards'],'master_rewards'=>$settings['master_rewards'],'claim_days'=>$settings['claim_days']];
        if(($cycle['key']??null)!==$key)throw new \LogicException('Castle Siege cycle identity changed.');
        $cycle['last_seen']=$now;
        if(in_array($cycle['state'],['verified','conflict'],true)){
            // A recorded victory is historical evidence, not a mirror of mutable ownership.
            // Preserve it, but stop claims if later native evidence contradicts the result.
            if($cycle['state']==='verified'&&($source['ended']!==true||($cycle['result_digest']??null)!==self::resultDigest($source))){$cycle['result_review_required']=true;$cycle['reason']='Native result changed after verification; reward claims require review.';}return $cycle;
        }
        if($source['ended']!==true){
            $cycle['observed_unended']=true;
            if($cycle['state']==='ending'){$cycle['state']='conflict';return $cycle;}
            if($now<$cycle['schedule']['start_ts']&&in_array($cycle['state'],['observing','prepared'],true))$cycle['schedule']=self::schedule($settings,$source,$now);
            $start=$cycle['schedule']['start_ts'];
            if($now<$start&&in_array($cycle['state'],['observing','prepared'],true)){
                foreach(['rewards_enabled','member_rewards','master_rewards','claim_days'] as $field)$cycle[$field]=$settings[$field];
            }
            if($now<$start&&$source['list_set']===true&&!empty($source['participants'])){
                $cycle['participants']=$source['participants'];$cycle['participants_seen']=$now;$cycle['defender_id']=$source['owner']['guild_id']??null;$cycle['state']='prepared';
                // Never keep an earlier roster when a newer observation cannot validate it.
                $cycle['roster']=$source['roster'];$cycle['roster_seen']=empty($source['roster'])?null:$now;
                $cycle['reward_roster_verified']=false;
            }elseif($now>=$start&&$cycle['state']==='prepared'){
                if(($cycle['participants_seen']??$cycle['roster_seen']??PHP_INT_MAX)>=$start){$cycle['state']='unverified';$cycle['reason']='No pre-battle selected participants.';return $cycle;}
                $cycle['state']='frozen';$cycle['frozen_at']=$now;
                $cycle['reward_roster_verified']=!empty($cycle['roster'])&&($cycle['roster_seen']??0)>=$start-self::ROSTER_WINDOW_SECONDS&&$cycle['roster_seen']<$start;
            }elseif($now<$start&&$cycle['state']==='prepared'){
                $cycle['state']='observing';$cycle['participants']=[];$cycle['roster']=[];$cycle['reward_roster_verified']=false;
                unset($cycle['participants_seen'],$cycle['roster_seen'],$cycle['defender_id']);
            }
            if($now<$start){if(isset($source['roster_error']))$cycle['roster_error']=$source['roster_error'];else unset($cycle['roster_error']);}
            return $cycle;
        }
        // A bootstrap snapshot of an already ended cycle cannot create retroactive awards.
        if(empty($cycle['observed_unended'])||!in_array($cycle['state'],['prepared','frozen','ending'],true)){$cycle['state']='unverified';$cycle['reason']='No observed battle transition and selected participants.';return $cycle;}
        if($now<$cycle['schedule']['start_ts']){$cycle['state']='unverified';$cycle['reason']='Native end precedes the configured battle window.';return $cycle;}
        if($cycle['state']==='prepared'){
            if(($cycle['participants_seen']??$cycle['roster_seen']??PHP_INT_MAX)>=$cycle['schedule']['start_ts']){$cycle['state']='unverified';$cycle['reason']='No pre-battle selected participants.';return $cycle;}
            $cycle['frozen_at']=$cycle['schedule']['start_ts'];
            $cycle['reward_roster_verified']=!empty($cycle['roster'])&&($cycle['roster_seen']??0)>=$cycle['schedule']['start_ts']-self::ROSTER_WINDOW_SECONDS&&$cycle['roster_seen']<$cycle['schedule']['start_ts'];
        }
        $owner=$source['owner'];$primary=null;
        foreach($cycle['participants'] as $participant)if($participant['guild_id']===($owner['guild_id']??null)&&$participant['is_primary']===true)$primary=$participant;
        if($source['occupied']!==true||$primary===null){$cycle['state']='unverified';$cycle['reason']='Final owner is not a verified primary participant.';return $cycle;}
        if($now<$cycle['schedule']['end_ts']){
            $uncontested=$primary['side']===1&&($cycle['defender_id']??null)===$primary['guild_id'];
            foreach($cycle['participants'] as $participant)if($participant['side']!==1)$uncontested=false;
            if(!$uncontested){$cycle['state']='unverified';$cycle['reason']='Contested native end precedes the configured battle end.';return $cycle;}
            $cycle['result_type']='uncontested';
        }
        $digest=self::resultDigest($source);
        // Owner/ended are separate native commits: require two stable observations.
        if(($cycle['candidate_digest']??null)!==$digest){$cycle['candidate_digest']=$digest;$cycle['candidate_at']=$now;$cycle['state']='ending';return $cycle;}
        if($now-(int)$cycle['candidate_at']<self::RESULT_STABILITY_SECONDS)return $cycle;
        $cycle['state']='verified';$cycle['verified_at']=$now;$cycle['result_digest']=$digest;$cycle['winner']=$primary;
        $cycle['event_label']=$source['cycle_start'].' / '.$source['cycle_end'];$cycle['expires_at']=$now+$cycle['claim_days']*86400;
        return $cycle;
    }
    public static function awards(array $cycle):array
    {
        if($cycle['state']!=='verified'||empty($cycle['rewards_enabled'])||!empty($cycle['result_review_required'])||(array_key_exists('reward_roster_verified',$cycle)&&$cycle['reward_roster_verified']!==true))return [];$awards=[];$winnerId=$cycle['winner']['guild_id'];
        foreach($cycle['roster'] as $member){if($member['guild_id']!==$winnerId)continue;$id=self::integer($member['user_id'],'account identity',1,2147483647);$role=!empty($member['master'])?'master':'member';
            if(isset($awards[$id])&&$awards[$id]['role']==='master')continue;
            $awards[$id]=['user_id'=>$id,'username'=>$member['username'],'role'=>$role,'rewards'=>$cycle[$role.'_rewards'],'guild_name'=>$cycle['winner']['guild_name'],
                'cycle_key'=>$cycle['key'],'event_label'=>$cycle['event_label'],'expires_at'=>$cycle['expires_at'],'status'=>'available'];
        }
        return array_values($awards);
    }
}
