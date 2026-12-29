<?php
declare(strict_types=1);
namespace WebEngine\Backend\Localization;

use WebEngine\Backend\Config\Repository;

/** Bounded, optimistic translation edits through the existing atomic file writer. */
final class Editor
{
    private Catalog $catalog;
    public function __construct(Catalog $catalog){$this->catalog=$catalog;}
    public function view(string $locale,string $group='',string $query='',string $filter='all',int $page=1):array
    {
        $this->catalog->localePath($locale);
        if(strlen($query)>200||!preg_match('//u',$query)||!in_array($filter,['all','fallback','overridden'],true))throw new \DomainException('Select valid translation filters.');
        $base=$this->catalog->installed('en');$rows=Catalog::flatten($base);$installed=$this->catalog->installed($locale);$effective=$this->catalog->bundle($locale);$overrides=$this->catalog->overrides($locale);
        $groups=array_keys($base);if($group!==''&&!in_array($group,$groups,true))throw new \DomainException('Select a valid phrase group.');
        $stats=['total'=>count($rows),'provided'=>0,'fallback'=>0,'overridden'=>0];$matches=[];
        $lower=static function(string $value):string{return function_exists('mb_strtolower')?mb_strtolower($value,'UTF-8'):strtolower($value);};$needle=$lower($query);
        foreach($rows as $id=>$row){
            $row['id']=$id;$row['group']=$row['path'][0];$row['key']=implode(' / ',array_slice($row['path'],1));
            $row['value']=Catalog::value($effective,$row['path'])??$row['source'];$row['installed']=Catalog::value($installed,$row['path']);$row['override']=Catalog::value($overrides,$row['path']);
            $row['status']=$row['override']!==null?'overridden':($row['installed']===null?'fallback':'provided');++$stats[$row['status']];
            if($group!==''&&$row['group']!==$group||$filter!=='all'&&$row['status']!==$filter)continue;
            if($needle!==''&&strpos($lower($row['key'].' '.$row['source'].' '.$row['value']),$needle)===false)continue;$matches[]=$row;
        }
        $pages=max(1,(int)ceil(count($matches)/30));$page=max(1,min($pages,$page));$languages=[];
        foreach(Catalog::locales() as $code=>$details)if(is_file($this->catalog->directory().'/'.$code.'/language.php'))$languages[$code]=$details;
        return ['locale'=>$locale,'languages'=>$languages,'groups'=>$groups,'query'=>$query,'group'=>$group,'filter'=>$filter,'stats'=>$stats,'revision'=>$this->catalog->revision($locale),
            'rows'=>array_slice($matches,($page-1)*30,30),'pagination'=>['page'=>$page,'pages'=>$pages,'total'=>count($matches)]];
    }
    public function save(string $locale,string $revision,array $values,array $reset=[]):int
    {
        if(count($values)<1||count($values)>30||array_diff(array_keys($reset),array_keys($values)))throw new \DomainException('Submit a complete page of up to 30 translations.');
        $path=$this->catalog->localePath($locale);$count=0;$repository=new Repository($path);
        $repository->update('overrides',function(array $stored)use($locale,$revision,$values,$reset,&$count):array{
            $fresh=new Catalog($this->catalog->directory());
            if(!hash_equals($fresh->revision($locale),$revision))throw new \DomainException('Translations changed after this page was opened. Reload and review your edits.');
            $rows=Catalog::flatten($fresh->installed('en'));$installed=$fresh->installed($locale);
            foreach($values as $id=>$value){
                if(!is_string($id)||!isset($rows[$id])||!is_string($value)||isset($reset[$id])&&!in_array($reset[$id],['1',1],true))throw new \DomainException('Invalid translation entry.');
                $row=$rows[$id];$builtin=Catalog::value($installed,$row['path'])??Catalog::value($fresh->bundle('en'),$row['path']);$remove=isset($reset[$id])||$value===$builtin;
                if(!$remove)Catalog::compatible($row['source'],$value);
                $cursor=&$stored;foreach(array_slice($row['path'],0,-1) as $key){if(!isset($cursor[$key]))$cursor[$key]=[];if(!is_array($cursor[$key]))throw new \DomainException('The saved translation catalog is invalid.');$cursor=&$cursor[$key];}
                $key=end($row['path']);if($remove)unset($cursor[$key]);else $cursor[$key]=$value;unset($cursor);++$count;
            }
            return $stored;
        },[]);
        $this->catalog->forget();return $count;
    }
}
