<?php
declare(strict_types=1);
namespace WebEngine\Backend\Lottery;

/** Pure input and eligibility policies, independent of controllers and SQL. */
final class Rules
{
    public static function integer($value,string $label,int $min,int $max):int
    {
        if(!is_scalar($value)||!preg_match('/^[0-9]+$/D',(string)$value)||(float)$value<$min||(float)$value>$max)
            throw new \DomainException($label.' must be between '.$min.' and '.$max.'.');
        return (int)$value;
    }
    public static function text($value,string $label,int $max,bool $required=false):string
    {
        if(!is_string($value)||preg_match('//u',$value)!==1||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value)
            ||count(preg_split('//u',$value,-1,PREG_SPLIT_NO_EMPTY))>$max||($required&&trim($value)===''))
            throw new \DomainException($label.' must contain '.($required?'1–':'at most ').$max.' characters.');
        return trim($value);
    }
    public static function input(array $input,RewardGateway $rewards,int $now):array
    {
        $levels=$input['vip_levels']??[];
        if(!is_array($levels))throw new \DomainException('Select valid VIP eligibility levels.');
        $choices=$rewards->vipChoices();$allowed=[];
        foreach($levels as $level){$level=self::integer($level,'VIP level',1,255);if(!isset($choices[$level]))throw new \DomainException('Select a configured VIP level.');$allowed[]=$level;}
        $mode=$input['end_mode']??'manual';
        if(!in_array($mode,['automatic','manual'],true))throw new \DomainException('Select an ending mode.');
        $duration=0;
        if($mode==='automatic'){
            $unit=$input['duration_unit']??'hours';if(!in_array($unit,['hours','days'],true))throw new \DomainException('Select hours or days.');
            $duration=self::integer($input['duration']??null,'Duration',1,$unit==='days'?365:8760)*($unit==='days'?86400:3600);
        }
        $prizes=$input['prizes']??null;
        if(!is_array($prizes)||!$prizes||count($prizes)>10)throw new \DomainException('Configure one to ten prize groups.');
        $normalized=[];$total=0;
        foreach($prizes as $prize){
            if(!is_array($prize)||!is_array($prize['rewards']??null))throw new \DomainException('Configure valid prizes.');
            $count=self::integer($prize['winners']??null,'Prize winners',1,1000);$total+=$count;
            $normalized[]=['label'=>self::text($prize['label']??'','Prize name',80,true),'winners'=>$count,'rewards'=>$rewards->normalize($prize['rewards'])];
        }
        if($total>1000)throw new \DomainException('A lottery supports at most 1,000 winners.');
        $limit=self::integer($input['max_participants']??0,'Participant limit (0 means unlimited)',0,100000);
        if($limit&&$total>$limit)throw new \DomainException('The winner count cannot exceed the participant limit.');
        $expiry=self::integer($input['claim_hours']??0,'Claim expiration hours (0 means no expiration)',0,87600);
        return ['title'=>self::text($input['title']??'','Lottery title',80,true),
            'description'=>self::text($input['description']??'','Description',2000),
            'admin_message'=>self::text($input['admin_message']??'','Winner message',2000),
            'vip_levels'=>array_values(array_unique($allowed)),
            'min_level'=>self::integer($input['min_level']??0,'Minimum character level',0,100000),
            'min_resets'=>self::integer($input['min_resets']??0,'Minimum resets',0,1000000),
            'min_grand_resets'=>self::integer($input['min_grand_resets']??0,'Minimum grand resets',0,1000000),
            'max_participants'=>$limit,'end_mode'=>$mode,'duration_seconds'=>$duration,'ends_at'=>$duration?$now+$duration:null,
            'claim_seconds'=>$expiry*3600,'prizes'=>$normalized];
    }
    /** null = not eligible; empty string = account-only eligibility. Same character must meet every threshold. */
    public static function qualifyingCharacter(array $lottery,array $player):?string
    {
        if(!empty($player['blocked']))return null;
        if($lottery['vip_levels']&&!in_array((int)$player['vip_level'],$lottery['vip_levels'],true))return null;
        if(!$lottery['min_level']&&!$lottery['min_resets']&&!$lottery['min_grand_resets'])return '';
        foreach($player['characters'] as $character){
            if(empty($character['blocked'])&&(int)$character['level']>=$lottery['min_level']&&(int)$character['resets']>=$lottery['min_resets']
                &&(int)$character['grand_resets']>=$lottery['min_grand_resets'])return (string)$character['name'];
        }
        return null;
    }
    public static function rewardLabel(array $reward):string
    {
        return $reward['type']==='vip'?($reward['title']??('VIP '.$reward['level'])).' · '.$reward['days'].' days':number_format($reward['amount']).' '.$reward['title'];
    }
}
