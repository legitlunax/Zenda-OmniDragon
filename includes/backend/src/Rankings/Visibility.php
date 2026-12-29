<?php
declare(strict_types=1);
namespace WebEngine\Backend\Rankings;

/** Independent public module availability and rankings navigation preferences. */
final class Visibility
{
    private array $fame,$honor,$guilds;
    public function __construct(array $fame=[],array $honor=[],array $guilds=[])
    {$this->fame=$fame;$this->honor=$honor;$this->guilds=$guilds;}
    private static function flag(array $settings,string $key):bool
    {return !array_key_exists($key,$settings)||in_array($settings[$key],[true,1,'1'],true);}
    public function hallEnabled(string $module):bool
    {
        if($module==='halloffame')return self::flag($this->fame,'active');
        if($module==='hallofhonor')return self::flag($this->honor,'active');
        throw new \InvalidArgumentException('Unknown ranking hall.');
    }
    public function hallShown(string $module):bool
    {return $this->hallEnabled($module)&&self::flag($module==='halloffame'?$this->fame:$this->honor,'show_in_rankings');}
    public function guildsShown():bool{return self::flag($this->guilds,'show_in_rankings');}
}
