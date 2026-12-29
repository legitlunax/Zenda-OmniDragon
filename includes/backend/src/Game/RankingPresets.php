<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;
require_once __DIR__.'/RankingSchema.php';

/** Build new rankings from the active mapping; existing saved SQL is never rewritten. */
final class RankingPresets
{
    private static function field(string $key,string $fallback,string $alias,array $mapping): string
    { return $alias.'.'.Schema::id($key,$fallback,$mapping); }
    public static function generalColumns(array $mapping=[],bool $discovered=true): array
    {
        $schema=$discovered?RankingSchema::active():[];
        $mapping=$mapping+($schema['constants']??[]);
        $columns=[];
        $definitions=[
            'Name'=>['_CLMN_CHR_NAME_','Name','Character Name','character_name'],
            'Class'=>['_CLMN_CHR_CLASS_','Class','Class','character_class'],
            'cLevel'=>['_CLMN_CHR_LVL_','cLevel','Level','number'],
            'ResetCount'=>['_CLMN_CHR_RSTS_','ResetCount','Resets','number'],
            'MasterResetCount'=>['_CLMN_CHR_GRSTS_','MasterResetCount','Grand Resets','number'],
            'PkCount'=>['_CLMN_CHR_PK_KILLS_','PkCount','PK Kills','number'],
            'PkLevel'=>['_CLMN_CHR_PK_LEVEL_','PkLevel','PK Level','pk_level'],
            'Money'=>['_CLMN_CHR_ZEN_','Money','Zen','number'],
            'MapNumber'=>['_CLMN_CHR_MAP_','MapNumber','Map','map_name'],
            'Strength'=>['_CLMN_CHR_STAT_STR_','Strength','STR','number'],
            'Dexterity'=>['_CLMN_CHR_STAT_AGI_','Dexterity','AGI','number'],
            'Vitality'=>['_CLMN_CHR_STAT_VIT_','Vitality','VIT','number'],
            'Energy'=>['_CLMN_CHR_STAT_ENE_','Energy','ENE','number'],
            'Leadership'=>['_CLMN_CHR_STAT_CMD_','Leadership','CMD','number']
        ];
        foreach($definitions as $alias=>$field){
            if($alias==='Leadership'&&!Features::supports('leadership'))continue;
            $columns['C.'.$alias]=[$field[2],$field[3],self::field($field[0],$field[1],'C',$mapping),$alias];
        }
        $same=Schema::mapped('_TBL_MASTERLVL_','MasterSkillTree',$mapping)===Schema::mapped('_TBL_CHR_','Character',$mapping);
        if(Features::supports('master_progression'))$columns['M.MasterLevel']=['Master Level','number',self::field('_CLMN_ML_LVL_','MasterLevel',$same?'C':'M',$mapping),'MasterLevel'];
        if(Features::supports('gens')){
            $columns['G.Family']=['Gens Family','number',self::field('_CLMN_GENS_TYPE_','Family','G',$mapping),'Family'];
            $columns['G.Contribution']=['Gens Contribution','number',self::field('_CLMN_GENS_POINT_','Contribution','G',$mapping),'Contribution'];
        }
        $columns['GD.G_Name']=['Guild','guild_name',self::field('_CLMN_GUILD_NAME_','G_Name','GD',$mapping),'G_Name'];
        $columns['GD.G_Score']=['Guild Score','number',self::field('_CLMN_GUILD_SCORE_','G_Score','GD',$mapping),'G_Score'];
        if(!empty($schema['domains'])){
            // The reviewed domain views decide which native fields exist: an
            // activated draft owns the aliases it names, and the discovery
            // keeps the aliases the draft is silent about.
            $sources=RankingSchema::sources($schema);
            foreach($columns as $key=>$column){
                preg_match('/^(C|M|G|GD)\.\[([^\]]+)\]$/D',$column[2],$field);
                if(!$field||!RankingSchema::hasField($sources[$field[1]]??[],$field[2]))unset($columns[$key]);
            }
        }
        return $columns;
    }
    public static function filters(array $mapping=[]): array
    {
        $columns=self::generalColumns($mapping);$filters=[''=>'All matching characters'];
        foreach(['C.ResetCount'=>'With at least one reset','C.MasterResetCount'=>'With at least one grand reset','C.PkCount'=>'With PK kills','M.MasterLevel'=>'With master levels','G.Contribution'=>'With Gens contribution'] as $key=>$label)if(isset($columns[$key]))$filters[$columns[$key][2].' > 0']=$label;
        return $filters;
    }
    public static function sorts(array $mapping=[]): array
    {
        $sorts=[];foreach(self::generalColumns($mapping) as $column){$sorts[$column[2].' DESC']=$column[0].' — highest first';$sorts[$column[2].' ASC']=$column[0].' — lowest first';}return $sorts;
    }
    public static function expression(array $column): string
    {
        // Native column names already yield the stable result key; avoid needless SQL length.
        if(preg_match('/^[A-Z]+\.\[([A-Za-z_][A-Za-z0-9_]*)\]$/D',$column[2],$match)&&$match[1]===$column[3])return $column[2];
        return $column[2].' AS '.$column[3];
    }
    private static function columns(array $fields,array $catalog): string
    {
        $result=[];foreach($fields as $key){$field=$catalog[$key];$item=['col'=>$field[3],'label'=>$field[0],'type'=>$field[1]];if($field[1]==='number')$item['format']='0,,,.';$result[]=$item;}return json_encode($result,JSON_THROW_ON_ERROR);
    }
    private static function select(array $fields,array $catalog): string
    { $parts=[];foreach($fields as $key)$parts[]=self::expression($catalog[$key]);return implode(', ',$parts); }
    /** Native event score tables, with character/guild joins using the active mapping. */
    public static function eventDefinitions(array $mapping=[],bool $discovered=false): array
    {
        $character=Schema::id('_TBL_CHR_','Character',$mapping);
        $name=self::field('_CLMN_CHR_NAME_','Name','C',$mapping);
        $catalog=self::generalColumns($mapping,false);
        $events=[
            'bloodcastle'=>['BloodCastle','RankingBloodCastle',['Score'=>'Score','Score_semanal'=>'Weekly Score'],'R.[Score_semanal] DESC,R.[Score] DESC'],
            'devilsquare'=>['DevilSquare','RankingDevilSquare',['Score'=>'Score','Score_semanal'=>'Weekly Score'],'R.[Score_semanal] DESC,R.[Score] DESC'],
            'chaoscastle'=>['ChaosCastle','RankingChaosCastle',['Score'=>'Score','Score_semanal'=>'Weekly Score'],'R.[Score_semanal] DESC,R.[Score] DESC'],
            'illusiontemple'=>['Illusion Temple','RankingIllusionTemple',['Score'=>'Score'],'R.[Score] DESC'],
            'duel'=>['Duel','RankingDuel',['WinScore'=>'Wins','LoseScore'=>'Losses','WinScore_semanal'=>'Weekly Wins'],'R.[WinScore_semanal] DESC,R.[WinScore] DESC,R.[LoseScore] ASC'],
            'battleroyale'=>['Battle Royale','RankingBattleRoyale',['Score'=>'Score'],'R.[Score] DESC'],
            'pvpchampionship'=>['PvP Championship','RankingPvpChampionship',['Wins'=>'Wins','Kills'=>'Kills','Deaths'=>'Deaths'],'R.[Wins] DESC,R.[Kills] DESC,R.[Deaths] ASC'],
            'tvt'=>['Team vs Team','RankingTvT',['Kills'=>'Kills','Deads'=>'Deaths'],'R.[Kills] DESC,R.[Deads] ASC']
        ];
        if(!$discovered&&!Features::supports('modern_event_rankings'))$events=array_intersect_key($events,array_flip(['bloodcastle','devilsquare']));
        if(!$discovered&&!Features::supports('event_weekly_scores'))foreach(['bloodcastle','devilsquare'] as $key){
            $events[$key][2]=['Score'=>'Score'];$events[$key][3]='R.[Score] DESC';
        }
        $presets=[];
        foreach($events as $key=>$event) {
            $fields=['C.Name','C.Class'];$columns=$catalog;
            foreach($event[2] as $column=>$label) {
                $field='R.'.$column;$fields[]=$field;
                $columns[$field]=[$label,'number','R.['.$column.']',$column];
            }
            $presets[$key]=[
                'name'=>$event[0],'select'=>self::select($fields,$columns),'from'=>'['.$event[1].'] R',
                'join'=>'INNER JOIN '.$character.' C ON R.[Name]='.$name,'where'=>'',
                'orderby'=>$event[3].','.$name.' ASC','template'=>'character_simple','columns'=>self::columns($fields,$columns)
            ];
        }
        $guildName=self::field('_CLMN_GUILD_NAME_','G_Name','G',$mapping);
        if($discovered||Features::supports('modern_event_rankings'))$presets['gvg']=[
            'name'=>'Guild vs Guild',
            'select'=>$guildName.' AS G_Name,'.self::field('_CLMN_GUILD_MASTER_','G_Master','G',$mapping).' AS G_Master,R.[Score] AS G_Score,CONVERT(varchar(max),'.self::field('_CLMN_GUILD_LOGO_','G_Mark','G',$mapping).',2) AS G_Mark',
            'from'=>'[RankingGvG] R','join'=>'INNER JOIN '.Schema::id('_TBL_GUILD_','Guild',$mapping).' G ON R.[Guild]='.$guildName,
            'where'=>'','orderby'=>'R.[Score] DESC,'.$guildName.' ASC','template'=>'guild_event',
            'columns'=>'[{"col":"G_Name","label":"Guild","type":"guild_name"},{"col":"G_Master","label":"Guild Master","type":"text"},{"col":"G_Score","label":"Score","type":"number","format":"0,,,."},{"col":"G_Mark","label":"Logo","type":"guild_logo"}]'
        ];
        // Keep the requested event order in the creation dropdown.
        if(isset($presets['tvt'])){$tvt=$presets['tvt'];unset($presets['tvt']);$presets['tvt']=$tvt;}
        return $presets;
    }
    public static function definitions(array $mapping=[],?array $schema=null): array
    {
        $schema=$schema??RankingSchema::active();
        $mapping=$mapping+($schema['constants']??[]);
        $c=self::generalColumns($mapping,false);$character=Schema::id('_TBL_CHR_','Character',$mapping);$name=self::field('_CLMN_CHR_NAME_','Name','C',$mapping);
        $master=Schema::id('_TBL_MASTERLVL_','MasterSkillTree',$mapping);$same=$master===$character;
        $masterJoin='';if(Features::supports('master_progression')&&!$same){
            $condition=Schema::has('_CLMN_ML_CHARIDX_',$mapping)&&Schema::has('_CLMN_CHR_CHARIDX_',$mapping)
                ?self::field('_CLMN_ML_CHARIDX_','CharacterIndex','M',$mapping).'='.self::field('_CLMN_CHR_CHARIDX_','CharacterIndex','C',$mapping)
                :self::field('_CLMN_ML_NAME_','Name','M',$mapping).'='.$name;
            $masterJoin='LEFT JOIN '.$master.' M ON '.$condition;
        }
        $gensCondition=Schema::has('_CLMN_GENS_CHARIDX_',$mapping)&&Schema::has('_CLMN_CHR_CHARIDX_',$mapping)
            ?self::field('_CLMN_GENS_CHARIDX_','CharacterIndex','G',$mapping).'='.self::field('_CLMN_CHR_CHARIDX_','CharacterIndex','C',$mapping)
            :self::field('_CLMN_GENS_NAME_','Name','G',$mapping).'='.$name;
        $gensJoin=Features::supports('gens')?'LEFT JOIN '.Schema::id('_TBL_GENS_','Gens_Rank',$mapping).' G ON '.$gensCondition:'';
        $guildJoin='LEFT JOIN '.Schema::id('_TBL_GUILDMEMB_','GuildMember',$mapping).' GM ON '.self::field('_CLMN_GUILDMEMB_CHAR_','Name','GM',$mapping).'='.$name.' LEFT JOIN '.Schema::id('_TBL_GUILD_','Guild',$mapping).' GD ON '.self::field('_CLMN_GUILD_NAME_','G_Name','GD',$mapping).'='.self::field('_CLMN_GUILDMEMB_NAME_','G_Name','GM',$mapping);
        $templates=[
            'levels'=>['Top Levels',['C.Name','C.Class','C.cLevel','C.MapNumber'],'','',$c['C.cLevel'][2].' DESC'],
            'resets'=>['Top Resets',['C.Name','C.Class','C.ResetCount','C.cLevel','C.MapNumber'],'',$c['C.ResetCount'][2].' > 0',$c['C.ResetCount'][2].' DESC,'.$c['C.cLevel'][2].' DESC'],
            'killers'=>['Top Killers (PK)',['C.Name','C.Class','C.PkCount','C.PkLevel','C.cLevel'],'',$c['C.PkCount'][2].' > 0',$c['C.PkCount'][2].' DESC'],
            'grandresets'=>['Top Grand Resets',['C.Name','C.Class','C.MasterResetCount','C.ResetCount','C.cLevel'],'',$c['C.MasterResetCount'][2].' > 0',$c['C.MasterResetCount'][2].' DESC,'.$c['C.ResetCount'][2].' DESC'],
            'wealth'=>['Top Wealth (Zen)',['C.Name','C.Class','C.Money','C.cLevel'],'','',$c['C.Money'][2].' DESC'],
        ];
        if(Features::supports('master_progression')){
            // Preserve the existing creation order for full profiles.
            $templates=array_slice($templates,0,2,true)+['masterlevel'=>['Top Master Levels',['C.Name','C.Class','M.MasterLevel','C.cLevel','C.MapNumber'],$masterJoin,$c['M.MasterLevel'][2].' > 0',$c['M.MasterLevel'][2].' DESC,'.$c['C.cLevel'][2].' DESC']]+array_slice($templates,2,null,true);
        }
        if(Features::supports('gens'))$templates['gens']=['Top Gens',['C.Name','C.Class','G.Family','G.Contribution','C.cLevel'],$gensJoin,'',$c['G.Contribution'][2].' DESC'];
        $presets=[];foreach($templates as $key=>$template)$presets[$key]=['name'=>$template[0],'select'=>self::select($template[1],$c),'from'=>$character.' C','join'=>$template[2],'where'=>$template[3],'orderby'=>$template[4].','.$name.' ASC','template'=>'character_simple','columns'=>self::columns($template[1],$c)];
        $presets['guilds']=['name'=>'Top Guilds','select'=>self::field('_CLMN_GUILD_NAME_','G_Name','G',$mapping).' AS G_Name,'.self::field('_CLMN_GUILD_MASTER_','G_Master','G',$mapping).' AS G_Master,'.self::field('_CLMN_GUILD_SCORE_','G_Score','G',$mapping).' AS G_Score,CONVERT(varchar(max),'.self::field('_CLMN_GUILD_LOGO_','G_Mark','G',$mapping).',2) AS G_Mark','from'=>Schema::id('_TBL_GUILD_','Guild',$mapping).' G','join'=>'','where'=>'','orderby'=>self::field('_CLMN_GUILD_SCORE_','G_Score','G',$mapping).' DESC,'.self::field('_CLMN_GUILD_NAME_','G_Name','G',$mapping).' ASC','template'=>'guild_list','columns'=>'[{"col":"G_Name","label":"Guild","type":"guild_name"},{"col":"G_Master","label":"Guild Master","type":"text"},{"col":"G_Score","label":"Score","type":"number","format":"0,,,."},{"col":"G_Mark","label":"Logo","type":"guild_logo"}]'];
        $online=$presets['levels'];$online['name']='Online Players';$online['query_type']='online';$online['from']=$character;$online['select']=str_replace('C.','',$online['select']);$online['orderby']=str_replace('C.','',$online['orderby']);$presets['onlineplayers']=$online;
        $presets+=self::eventDefinitions($mapping,!empty($schema['domains']));
        $presets['general']=['name'=>'General Ranking (custom columns)','select'=>'','from'=>$character.' C','join'=>trim($masterJoin.' '.$gensJoin.' '.$guildJoin),'where'=>'','orderby'=>$c['C.cLevel'][2].' DESC','template'=>'character_simple','columns'=>''];
        return RankingSchema::adapt($presets,$schema);
    }
    /** Retain saved SQL for administrators, but do not query unavailable native features. */
    public static function compatibleDefinition(array $definition, ?array $schema=null): ?array
    {
        $schema=$schema??RankingSchema::active();
        if(empty($schema['domains']))return $definition;
        $keys=['select','from','join','where','orderby'];
        // Match the complete native query, not the slug: custom queries remain untouched.
        $native=self::definitions([],[]);
        foreach($native as $key=>$preset){
            foreach($keys as $part){
                $saved=trim((string)($definition['query_'.$part]??''));
                $expected=trim($preset[$part]);
                if($part==='select'){
                    $saved=self::nativeSelectIdentity($saved);
                    $expected=self::nativeSelectIdentity($expected);
                }
                if($saved!==$expected)continue 2;
            }
            if(($definition['display_template']??'')!==$preset['template'])continue;
            $adapted=self::definitions([],$schema);
            if(!isset($adapted[$key]))return null;
            foreach($keys as $part)$definition['query_'.$part]=$adapted[$key][$part];
            $definition['columns_definition']=$adapted[$key]['columns'];
            return $definition;
        }
        return $definition;
    }

    /** Older generated presets omitted redundant result aliases and spaced commas. */
    private static function nativeSelectIdentity(string $select): string
    {
        // Never normalize literal contents or SQL comments in administrator queries.
        if(strpos($select,"'")!==false||strpos($select,'"')!==false||strpos($select,'--')!==false||strpos($select,'/*')!==false)return $select;
        $select=preg_replace_callback('/\b([A-Z]+)\.\[([A-Za-z_][A-Za-z0-9_]*)\]\s+AS\s+([A-Za-z_][A-Za-z0-9_]*)\b/i',static function(array $match):string{
            return $match[2]===$match[3]?$match[1].'.['.$match[2].']':$match[0];
        },$select);
        return preg_replace('/\s*,\s*/',',',$select);
    }

    public static function availableDefinition(array $definition): bool
    {
        $sql=implode(' ',array_map(static function(string $key)use($definition):string{return (string)($definition[$key]??'');},['query_select','query_from','query_join','query_where','query_orderby']));
        $unsupported=[];
        if(!Features::supports('leadership'))$unsupported[]='Leadership';
        if(!Features::supports('master_progression'))$unsupported=array_merge($unsupported,['MasterSkillTree','EnhanceSkillTree','MasterLevel','mLevel','MasterPoint','mLevelUpPoint']);
        if(!Features::supports('gens'))$unsupported=array_merge($unsupported,['Gens_Rank','IGC_Gens','GensUserInfo','WebEngineGensRank']);
        if(!Features::supports('guild_unions'))$unsupported[]='G_Union';
        $discovered=!empty(RankingSchema::active()['domains']);
        if(!$discovered&&!Features::supports('event_weekly_scores'))$unsupported=array_merge($unsupported,['Score_semanal','WinScore_semanal']);
        if(!$discovered&&!Features::supports('modern_event_rankings'))$unsupported=array_merge($unsupported,['RankingChaosCastle','RankingIllusionTemple','RankingDuel','RankingBattleRoyale','RankingPvpChampionship','RankingGvG','RankingTvT']);
        foreach($unsupported as $identifier)if(preg_match('/(?<![A-Za-z0-9_])'.preg_quote($identifier,'/').'(?![A-Za-z0-9_])/i',$sql))return false;
        return true;
    }
}
